<?php
/**
 * FEATURE 1 · Rule-routed approval chain with deadline escalation  (owner: Irtesham Hossain)
 *
 * Input      a draft event (guest speaker?, seats, end time, category)
 * Processing 1. Pre-checks: a room is booked with no clash, the event is at
 *               least MIN_LEAD_DAYS away, the club has a faculty advisor.
 *            2. Every active rule in approval_rules is tested against the
 *               event with a fixed list of operators (never eval). Each
 *               matching rule adds an approver step; steps run in step_order.
 *            3. Only one step is "pending" at a time, with a deadline of
 *               now + its SLA hours. Approving moves to the next step; the
 *               last approval makes the event "approved". Sending back
 *               needs a note and returns the event to the club.
 *            4. A scheduled job reminds the approver once a step is overdue
 *               and escalates to the admin ESCALATE_AFTER_HOURS later.
 * Storage    approval_rules, approval_steps (doubles as the audit log), notifications
 * Output     the route for an event, each approver's queue, reminders
 */

const RULE_FIELDS = ['always', 'has_guest', 'seats', 'end_time', 'category'];
const RULE_OPERATORS = ['always', 'eq', 'gte', 'lte', 'gt', 'lt'];

/** Does one rule apply to this event? Only whitelisted fields and operators. */
function rule_matches(array $rule, array $event): bool
{
    if ($rule['field'] === 'always' || $rule['operator'] === 'always') {
        return true;
    }
    $value = $rule['value'];
    switch ($rule['field']) {
        case 'has_guest':
            $left = (int)$event['has_guest']; $right = (int)$value; break;
        case 'seats':
            $left = (int)$event['seats']; $right = (int)$value; break;
        case 'end_time':
            $left = to_minutes($event['end_time']); $right = to_minutes((string)$value); break;
        case 'category':
            return $rule['operator'] === 'eq' && strcasecmp($event['category'], (string)$value) === 0;
        default:
            return false;
    }
    return match ($rule['operator']) {
        'eq' => $left === $right, 'gte' => $left >= $right, 'lte' => $left <= $right,
        'gt' => $left > $right, 'lt' => $left < $right, default => false,
    };
}

/** The steps an event would go through, in order. Same approver twice = one step. */
function build_route(array $event): array
{
    $rules = db()->query('SELECT * FROM approval_rules WHERE is_active = 1 ORDER BY step_order, rule_id')->fetchAll();
    $route = [];
    foreach ($rules as $r) {
        if (!rule_matches($r, $event)) {
            continue;
        }
        $type = $r['approver_type'];
        if (isset($route[$type])) {
            $route[$type]['reason'] .= '; ' . $r['name'];
            continue;
        }
        $route[$type] = ['approver_type' => $type, 'step_order' => (int)$r['step_order'],
                         'sla_hours' => (int)$r['sla_hours'], 'reason' => $r['name']];
    }
    $route = array_values($route);
    usort($route, fn($a, $b) => $a['step_order'] <=> $b['step_order']);
    return $route;
}

/** Problems that stop an event being sent for approval. Empty = fine. */
function approval_prechecks(array $event): array
{
    $problems = [];
    if (($event['mode'] ?? '') === 'online') {
        // Online (feature 11): no room needed.
    } elseif (empty($event['venue_id'])) {
        $problems[] = 'Book a room first.';
    } elseif ($c = venue_clash((int)$event['venue_id'], $event['event_date'], $event['start_time'], $event['end_time'], (int)$event['event_id'])) {
        $problems[] = 'The room clashes with "' . $c['title'] . '".';
    }
    $earliest = date('Y-m-d', strtotime('+' . MIN_LEAD_DAYS . ' days'));
    if ($event['event_date'] < $earliest) {
        $problems[] = 'Events must be sent at least ' . MIN_LEAD_DAYS . ' days ahead.';
    }
    $org = db()->prepare('SELECT advisor_id FROM users WHERE user_id = ?');
    $org->execute([$event['organizer_id']]);
    if (!$org->fetchColumn()) {
        $problems[] = 'Your club has no faculty advisor. Ask the admin to set one.';
    }
    return $problems;
}

/** People who can act on a step. The advisor step goes to the club's own advisor. */
function step_approvers(string $type, array $event): array
{
    if ($type === 'advisor') {
        $s = db()->prepare('SELECT advisor_id FROM users WHERE user_id = ?');
        $s->execute([$event['organizer_id']]);
        return array_filter([(int)$s->fetchColumn()]);
    }
    $s = db()->prepare("SELECT user_id FROM users WHERE role = 'approver' AND approver_type = ? AND status = 'active'");
    $s->execute([$type]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}


/** Organizer sends a draft (or a sent-back event) into the chain. */
function submit_for_approval(int $eventId, int $organizerId): array
{
    $event = event_row($eventId);
    if (!$event || (int)$event['organizer_id'] !== $organizerId) {
        return ['ok' => false, 'status' => 404, 'message' => 'Event not found.'];
    }
    if (!in_array($event['status'], ['draft', 'sent_back'], true)) {
        return ['ok' => false, 'status' => 409, 'message' => 'Only drafts and sent-back events can be sent.'];
    }
    if ($problems = approval_prechecks($event)) {
        return ['ok' => false, 'status' => 422, 'message' => implode(' ', $problems), 'problems' => $problems];
    }

    $route = build_route($event);
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM approval_steps WHERE event_id = ?')->execute([$eventId]);   // fresh chain
    $ins = $pdo->prepare('INSERT INTO approval_steps (event_id, step_order, approver_type, reason, status, due_at)
                          VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($route as $i => $step) {
        $first = $i === 0;
        $ins->execute([$eventId, $i + 1, $step['approver_type'], $step['reason'],
                       $first ? 'pending' : 'waiting',
                       $first ? date('Y-m-d H:i:s', time() + $step['sla_hours'] * 3600) : null]);
    }
    $pdo->prepare("UPDATE events SET status = 'pending' WHERE event_id = ?")->execute([$eventId]);
    $pdo->commit();

    foreach (step_approvers($route[0]['approver_type'], $event) as $uid) {
        notify($uid, 'New request: "' . $event['title'] . '" is waiting for your approval.');
    }
    return ['ok' => true, 'route' => $route];
}

/** SLA hours for a step type, from the first matching rule. */
function sla_for(string $type): int
{
    $s = db()->prepare('SELECT sla_hours FROM approval_rules WHERE approver_type = ? AND is_active = 1 ORDER BY step_order LIMIT 1');
    $s->execute([$type]);
    return (int)($s->fetchColumn() ?: 48);
}

/** Can this user act on this step? */
function can_decide(array $step, array $event, array $user): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] !== 'approver' || $user['approver_type'] !== $step['approver_type']) {
        return false;
    }
    return in_array((int)$user['user_id'], step_approvers($step['approver_type'], $event), true);
}

/** Approve or send back the pending step. */
function decide_step(int $stepId, array $user, string $decision, string $note): array
{
    $s = db()->prepare('SELECT * FROM approval_steps WHERE step_id = ?');
    $s->execute([$stepId]);
    $step = $s->fetch();
    if (!$step) {
        return ['ok' => false, 'status' => 404, 'message' => 'Request not found.'];
    }
    $event = event_row((int)$step['event_id']);
    if (!can_decide($step, $event, $user)) {
        return ['ok' => false, 'status' => 403, 'message' => 'This request is not waiting for you.'];
    }
    if ($step['status'] !== 'pending') {
        return ['ok' => false, 'status' => 409, 'message' => 'This step has already been decided.'];
    }
    if ($decision === 'send_back' && mb_strlen(trim($note)) < 5) {
        return ['ok' => false, 'status' => 422, 'message' => 'Write a short note so the club knows what to fix.',
                'errors' => ['note' => 'At least 5 characters.']];
    }

    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE approval_steps SET status = ?, decided_by = ?, decided_at = ?, note = ? WHERE step_id = ?')
        ->execute([$decision === 'approve' ? 'approved' : 'sent_back', $user['user_id'], now(), trim($note) ?: null, $stepId]);

    $result = 'sent_back';
    if ($decision === 'approve') {
        $n = $pdo->prepare("SELECT * FROM approval_steps WHERE event_id = ? AND status = 'waiting' ORDER BY step_order LIMIT 1");
        $n->execute([$step['event_id']]);
        if ($next = $n->fetch()) {
            $pdo->prepare("UPDATE approval_steps SET status = 'pending', due_at = ? WHERE step_id = ?")
                ->execute([date('Y-m-d H:i:s', time() + sla_for($next['approver_type']) * 3600), $next['step_id']]);
            $result = 'next';
        } else {
            $pdo->prepare("UPDATE events SET status = 'approved' WHERE event_id = ?")->execute([$step['event_id']]);
            $result = 'approved';
        }
    } else {
        $pdo->prepare("UPDATE approval_steps SET status = 'cancelled' WHERE event_id = ? AND status = 'waiting'")->execute([$step['event_id']]);
        $pdo->prepare("UPDATE events SET status = 'sent_back' WHERE event_id = ?")->execute([$step['event_id']]);
    }
    $pdo->commit();

    if ($result === 'next') {
        foreach (step_approvers($next['approver_type'], $event) as $uid) {
            notify($uid, 'New request: "' . $event['title'] . '" is waiting for your approval.');
        }
    }
    $msg = match ($result) {
        'approved' => '"' . $event['title'] . '" is fully approved. Students can now register.',
        'next'     => '"' . $event['title'] . '" passed one approval step.',
        default    => '"' . $event['title'] . '" was sent back: ' . trim($note),
    };
    notify((int)$event['organizer_id'], $msg);
    return ['ok' => true, 'result' => $result];
}

/** Steps waiting for this user, with the facts an approver needs. */
function approval_queue(array $user): array
{
    $rows = db()->query("SELECT s.*, e.title, e.event_date, e.start_time, e.end_time, e.seats, e.reg_limit,
                                e.has_guest, e.category, e.organizer_id, e.venue_id, e.description, e.mode, e.online_provider,
                                v.name AS venue_name, u.club_name, u.advisor_id
                         FROM approval_steps s
                         JOIN events e ON e.event_id = s.event_id
                         JOIN users u ON u.user_id = e.organizer_id
                         LEFT JOIN venues v ON v.venue_id = e.venue_id
                         WHERE s.status = 'pending' ORDER BY s.due_at")->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        if (!can_decide($r, $r, $user)) {
            continue;
        }
        $left = strtotime($r['due_at']) - time();
        $checks = [];
        $clash = $r['venue_id'] ? venue_clash((int)$r['venue_id'], $r['event_date'], $r['start_time'], $r['end_time'], (int)$r['event_id']) : null;
        $checks[] = $r['mode'] === 'online'
            ? ['ok' => true, 'text' => 'Online event (' . ($r['online_provider'] ?: 'stream') . '), no room needed']
            : ['ok' => $r['venue_id'] && !$clash, 'text' => $r['venue_id'] ? ($clash ? 'Room clash with ' . $clash['title'] : 'Room booked, no clash') : 'No room booked'];
        $days = (int)floor((strtotime($r['event_date']) - strtotime('today')) / 86400);
        $checks[] = ['ok' => $days >= MIN_LEAD_DAYS, 'text' => "Event is $days days away (needs " . MIN_LEAD_DAYS . ')'];
        $checks[] = ['ok' => true, 'text' => 'Seat limit ' . $r['reg_limit'] . ' for ' . $r['seats'] . ' seats (turnout forecast)'];

        $route = db()->prepare('SELECT approver_type, status, reason FROM approval_steps WHERE event_id = ? ORDER BY step_order');
        $route->execute([$r['event_id']]);
        $out[] = [
            'step_id' => (int)$r['step_id'], 'event_id' => (int)$r['event_id'], 'title' => $r['title'],
            'club' => $r['club_name'], 'category' => $r['category'], 'description' => $r['description'],
            'date' => $r['event_date'], 'date_label' => fmt_date($r['event_date']),
            'time' => fmt_time($r['start_time']) . '–' . fmt_time($r['end_time']),
            'venue' => $r['mode'] === 'online' ? 'Online' : $r['venue_name'], 'seats' => (int)$r['seats'], 'reg_limit' => (int)$r['reg_limit'],
            'has_guest' => (bool)$r['has_guest'], 'reason' => $r['reason'],
            'due_at' => $r['due_at'], 'hours_left' => (int)round($left / 3600), 'overdue' => $left < 0,
            'escalated' => (bool)$r['escalated_at'], 'checks' => $checks, 'route' => $route->fetchAll(),
        ];
    }
    return $out;
}

/** Run by the scheduled job: remind once when overdue, escalate later. */
function run_escalations(): array
{
    $now = now();
    $done = ['reminded' => 0, 'escalated' => 0];
    $s = db()->prepare("SELECT s.*, e.title, e.organizer_id FROM approval_steps s JOIN events e ON e.event_id = s.event_id
                        WHERE s.status = 'pending' AND s.due_at < ?");
    $s->execute([$now]);
    foreach ($s->fetchAll() as $step) {
        if (!$step['reminded_at']) {
            foreach (step_approvers($step['approver_type'], $step) as $uid) {
                notify($uid, 'Overdue: "' . $step['title'] . '" is past its approval deadline.');
            }
            db()->prepare('UPDATE approval_steps SET reminded_at = ? WHERE step_id = ?')->execute([$now, $step['step_id']]);
            $done['reminded']++;
        } elseif (!$step['escalated_at'] && strtotime($step['due_at']) < time() - ESCALATE_AFTER_HOURS * 3600) {
            foreach (db()->query("SELECT user_id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
                notify((int)$uid, 'Escalated: "' . $step['title'] . '" has waited too long at the ' . $step['approver_type'] . ' step.');
            }
            db()->prepare('UPDATE approval_steps SET escalated_at = ? WHERE step_id = ?')->execute([$now, $step['step_id']]);
            $done['escalated']++;
        }
    }
    return $done;
}
