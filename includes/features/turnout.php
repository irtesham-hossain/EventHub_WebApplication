<?php
/**
 * FEATURE 5 · Turnout forecast, safe registration limit and automatic waitlist  (owner: Irtesham Hossain)
 *
 * Input      event category and seats; a student's register/cancel click
 * Processing 1. Show-up rate = people who checked in / people registered,
 *               over completed events of the same category. Fewer than
 *               MIN_HISTORY_EVENTS such events: use all categories; no
 *               history at all: DEFAULT_SHOW_RATE.
 *            2. Registration limit = min( floor(seats / rate), floor(seats x MAX_OVERBOOK) ),
 *               never below the seats. Free events lose 25-40% of sign-ups,
 *               so this fills the room instead of leaving seats empty.
 *            3. Registering locks the event row and counts places taken:
 *               under the limit = registered, otherwise waitlisted.
 *            4. A cancellation promotes the earliest waitlisted student.
 * Storage    events.reg_limit / forecast_rate, registrations, notifications
 * Output     expected turnout, limit, registered or waitlist position
 */

/** ['rate' => 0.72, 'events' => 6, 'source' => 'Workshop history'] */
function show_rate(string $category): array
{
    $sql = "SELECT COUNT(*) AS n,
                   SUM((SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.event_id AND r.status <> 'cancelled')) AS reg,
                   SUM((SELECT COUNT(*) FROM checkins c WHERE c.event_id = e.event_id AND c.role = 'participant')) AS came
            FROM events e WHERE e.status = 'completed'";

    $s = db()->prepare($sql . ' AND e.category = ?');
    $s->execute([$category]);
    $row = $s->fetch();
    if ((int)$row['n'] >= MIN_HISTORY_EVENTS && (int)$row['reg'] > 0) {
        return ['rate' => round($row['came'] / $row['reg'], 3), 'events' => (int)$row['n'], 'source' => $category . ' history'];
    }
    $row = db()->query($sql)->fetch();
    if ((int)$row['n'] > 0 && (int)$row['reg'] > 0) {
        return ['rate' => round($row['came'] / $row['reg'], 3), 'events' => (int)$row['n'], 'source' => 'all past events'];
    }
    return ['rate' => DEFAULT_SHOW_RATE, 'events' => 0, 'source' => 'default'];
}

function registration_limit(int $seats, float $rate): int
{
    $rate = max(0.1, min(1.0, $rate));
    return max($seats, min((int)floor($seats / $rate), (int)floor($seats * MAX_OVERBOOK)));
}

function forecast(string $category, int $seats): array
{
    $r = show_rate($category);
    $limit = registration_limit($seats, $r['rate']);
    return $r + ['seats' => $seats, 'limit' => $limit, 'expected' => (int)round($limit * $r['rate'])];
}

function event_counts(int $eventId): array
{
    $s = db()->prepare("SELECT
        (SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'registered') AS registered,
        (SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'waitlisted') AS waitlisted,
        (SELECT COUNT(*) FROM checkins WHERE event_id = ?) AS checked_in");
    $s->execute([$eventId, $eventId, $eventId]);
    return array_map('intval', $s->fetch());
}

/** 1-based place in the waitlist, or 0 if not waitlisted. */
function waitlist_position(int $eventId, int $userId): int
{
    $s = db()->prepare("SELECT created_at, reg_id FROM registrations WHERE event_id = ? AND user_id = ? AND status = 'waitlisted'");
    $s->execute([$eventId, $userId]);
    $me = $s->fetch();
    if (!$me) {
        return 0;
    }
    $s = db()->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'waitlisted'
                        AND (created_at < ? OR (created_at = ? AND reg_id < ?))");
    $s->execute([$eventId, $me['created_at'], $me['created_at'], $me['reg_id']]);
    return (int)$s->fetchColumn() + 1;
}

function register_for_event(int $eventId, int $userId): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the event so two students cannot take the last place together.
        $s = $pdo->prepare('SELECT * FROM events WHERE event_id = ? FOR UPDATE');
        $s->execute([$eventId]);
        $event = $s->fetch();
        if (!$event || $event['status'] !== 'approved' || $event['event_date'] < date('Y-m-d')) {
            $pdo->rollBack();
            return ['ok' => false, 'status' => 404, 'message' => 'This event is not open for registration.'];
        }
        $s = $pdo->prepare('SELECT * FROM registrations WHERE event_id = ? AND user_id = ?');
        $s->execute([$eventId, $userId]);
        $existing = $s->fetch();
        if ($existing && $existing['status'] !== 'cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'status' => 409, 'message' => 'You are already ' . $existing['status'] . '.'];
        }

        $s = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'registered'");
        $s->execute([$eventId]);
        $status = (int)$s->fetchColumn() < (int)$event['reg_limit'] ? 'registered' : 'waitlisted';

        if ($existing) {
            $pdo->prepare('UPDATE registrations SET status = ?, created_at = ?, promoted_at = NULL WHERE reg_id = ?')
                ->execute([$status, now(), $existing['reg_id']]);
        } else {
            $pdo->prepare('INSERT INTO registrations (event_id, user_id, status, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$eventId, $userId, $status, now()]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['ok' => true, 'status' => $status, 'position' => waitlist_position($eventId, $userId)];
}

function cancel_registration(int $eventId, int $userId): array
{
    $s = db()->prepare("SELECT status FROM registrations WHERE event_id = ? AND user_id = ? AND status <> 'cancelled'");
    $s->execute([$eventId, $userId]);
    $was = $s->fetchColumn();
    if (!$was) {
        return ['ok' => false, 'status' => 404, 'message' => 'You are not registered for this event.'];
    }
    db()->prepare("UPDATE registrations SET status = 'cancelled' WHERE event_id = ? AND user_id = ?")->execute([$eventId, $userId]);
    $promoted = $was === 'registered' ? promote_waitlist($eventId) : [];
    return ['ok' => true, 'promoted' => count($promoted)];
}

/** Move people up from the waitlist while there is room. Returns their user ids. */
function promote_waitlist(int $eventId): array
{
    $pdo = db();
    $promoted = [];
    $pdo->beginTransaction();
    $s = $pdo->prepare('SELECT title, reg_limit FROM events WHERE event_id = ? FOR UPDATE');
    $s->execute([$eventId]);
    $event = $s->fetch();
    while (true) {
        $c = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'registered'");
        $c->execute([$eventId]);
        if ((int)$c->fetchColumn() >= (int)$event['reg_limit']) {
            break;
        }
        $n = $pdo->prepare("SELECT reg_id, user_id FROM registrations WHERE event_id = ? AND status = 'waitlisted'
                            ORDER BY created_at, reg_id LIMIT 1");
        $n->execute([$eventId]);
        $next = $n->fetch();
        if (!$next) {
            break;
        }
        $pdo->prepare("UPDATE registrations SET status = 'registered', promoted_at = ? WHERE reg_id = ?")->execute([now(), $next['reg_id']]);
        $promoted[] = (int)$next['user_id'];
    }
    $pdo->commit();
    foreach ($promoted as $uid) {
        notify($uid, 'Good news: a place opened up and you are now registered for "' . $event['title'] . '".');
    }
    return $promoted;
}

/** Recalculate the forecast for an event (organizer button) and promote if the limit grew. */
function refresh_forecast(int $eventId): array
{
    $e = event_row($eventId);
    $f = forecast($e['category'], (int)$e['seats']);
    db()->prepare('UPDATE events SET forecast_rate = ?, reg_limit = ? WHERE event_id = ?')->execute([$f['rate'], $f['limit'], $eventId]);
    $f['promoted'] = count(promote_waitlist($eventId));
    return $f;
}

/** Common shape for an event shown to a student. */
function event_card(array $e, array $counts, int $userId): array
{
    $s = db()->prepare('SELECT status FROM registrations WHERE event_id = ? AND user_id = ?');
    $s->execute([$e['event_id'], $userId]);
    $mine = $s->fetchColumn() ?: null;
    $left = (int)$e['reg_limit'] - $counts['registered'];
    $hasShifts = db()->prepare('SELECT COUNT(*) FROM shifts WHERE event_id = ?');
    $hasShifts->execute([$e['event_id']]);
    return [
        'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'category' => $e['category'],
        'description' => $e['description'], 'club' => $e['club_name'] ?? '',
        'venue' => ($e['mode'] ?? '') === 'online' ? 'Online' : ($e['venue_name'] ?? ''),
        'online' => ($e['mode'] ?? '') === 'online',                                             // feature 11
        'materials' => event_material_count((int)$e['event_id']),                                  // feature 9
        'date' => $e['event_date'], 'day' => date('d', strtotime($e['event_date'])),
        'month' => strtoupper(date('M D', strtotime($e['event_date']))),
        'time' => fmt_time($e['start_time']) . '–' . fmt_time($e['end_time']),
        'limit' => (int)$e['reg_limit'], 'registered' => $counts['registered'], 'waitlisted' => $counts['waitlisted'],
        'left' => max(0, $left), 'full' => $left <= 0,
        'my_status' => $mine === 'cancelled' ? null : $mine,
        'position' => $mine === 'waitlisted' ? waitlist_position((int)$e['event_id'], $userId) : 0,
        'next_position' => $counts['waitlisted'] + 1,
        'has_shifts' => (int)$hasShifts->fetchColumn() > 0,
    ];
}
