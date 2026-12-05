<?php
/**
 * FEATURE 4 · Fair volunteer roster  (owner: Maliha Rahman)
 *
 * Input      the event's shifts (task, time, people needed) and which
 *            students said they are available for which shift
 * Processing 1. Scarcity of a shift = available people / people needed.
 *               Hardest shifts (lowest scarcity) are filled first.
 *            2. Each place goes to the available volunteer with the FEWEST
 *               volunteer hours so far this semester (ties: lower user id),
 *               skipping anyone already on an overlapping shift.
 *            3. Their hours go up as they are given shifts, so work spreads
 *               out instead of landing on the same few people.
 * Storage    shifts, shift_offers, shift_assignments
 * Output     filled/needed, unfilled shifts, spread of hours (min to max)
 */

function shift_hours(array $shift): float
{
    return hours_between($shift['start_time'], $shift['end_time']);
}

/** Volunteer hours each student already has this semester, from other events. */
function volunteer_load(int $exceptEventId): array
{
    $s = db()->prepare('SELECT a.user_id, s.start_time, s.end_time FROM shift_assignments a
                        JOIN shifts s ON s.shift_id = a.shift_id JOIN events e ON e.event_id = s.event_id
                        WHERE e.event_id <> ? AND e.event_date >= ?');
    $s->execute([$exceptEventId, date('Y-m-d', strtotime('-6 months'))]);
    $load = [];
    foreach ($s->fetchAll() as $r) {
        $load[(int)$r['user_id']] = ($load[(int)$r['user_id']] ?? 0) + shift_hours($r);
    }
    return $load;
}

function roster_for_event(int $eventId): array
{
    $s = db()->prepare('SELECT * FROM shifts WHERE event_id = ? ORDER BY start_time, shift_id');
    $s->execute([$eventId]);
    $shifts = $s->fetchAll();
    $load = volunteer_load($eventId);
    $out = [];
    foreach ($shifts as $sh) {
        $a = db()->prepare('SELECT u.user_id, u.name FROM shift_assignments a JOIN users u ON u.user_id = a.user_id WHERE a.shift_id = ? ORDER BY u.name');
        $a->execute([$sh['shift_id']]);
        $o = db()->prepare('SELECT COUNT(*) FROM shift_offers WHERE shift_id = ?');
        $o->execute([$sh['shift_id']]);
        $offers = (int)$o->fetchColumn();
        $out[] = [
            'shift_id' => (int)$sh['shift_id'], 'task' => $sh['task'],
            'start' => substr($sh['start_time'], 0, 5), 'end' => substr($sh['end_time'], 0, 5),
            'time' => fmt_time($sh['start_time']) . '–' . fmt_time($sh['end_time']),
            'needed' => (int)$sh['needed'], 'available' => $offers,
            'hard' => $offers <= (int)$sh['needed'],
            'assigned' => array_map(fn($p) => ['user_id' => (int)$p['user_id'], 'name' => $p['name']], $a->fetchAll()),
        ];
    }
    // Hours per volunteer: earlier events plus this event's assignments.
    $people = [];
    foreach ($out as $sh) {
        foreach ($sh['assigned'] as $p) {
            $people[$p['user_id']] = ['name' => $p['name'], 'hours' => ($people[$p['user_id']]['hours'] ?? ($load[$p['user_id']] ?? 0))
                                      + hours_between($sh['start'], $sh['end'])];
        }
    }
    uasort($people, fn($a, $b) => $b['hours'] <=> $a['hours']);
    $filled = array_sum(array_map(fn($s) => count($s['assigned']), $out));
    $needed = array_sum(array_map(fn($s) => $s['needed'], $out));
    $hours = array_column($people, 'hours');
    return ['shifts' => $out, 'filled' => $filled, 'needed' => $needed,
            'spread' => $hours ? [min($hours), max($hours)] : null, 'volunteers' => array_values($people)];
}

/** The fair-assignment algorithm. Replaces this event's assignments. */
function auto_assign(int $eventId): array
{
    $s = db()->prepare('SELECT * FROM shifts WHERE event_id = ?');
    $s->execute([$eventId]);
    $shifts = $s->fetchAll();

    $offers = [];
    foreach ($shifts as $sh) {
        $o = db()->prepare('SELECT user_id FROM shift_offers WHERE shift_id = ?');
        $o->execute([$sh['shift_id']]);
        $offers[(int)$sh['shift_id']] = array_map('intval', $o->fetchAll(PDO::FETCH_COLUMN));
    }

    // 1. Hardest shifts first.
    usort($shifts, function ($a, $b) use ($offers) {
        $sa = count($offers[(int)$a['shift_id']]) / max(1, (int)$a['needed']);
        $sb = count($offers[(int)$b['shift_id']]) / max(1, (int)$b['needed']);
        return [$sa, $a['start_time']] <=> [$sb, $b['start_time']];
    });

    $load = volunteer_load($eventId);
    $taken = [];        // user_id => list of [startMin, endMin] in this event
    $plan = [];         // shift_id => [user_ids]
    foreach ($shifts as $sh) {
        $from = to_minutes($sh['start_time']);
        $to = to_minutes($sh['end_time']);
        $pool = array_values(array_filter($offers[(int)$sh['shift_id']], function ($uid) use ($taken, $from, $to) {
            foreach ($taken[$uid] ?? [] as [$s, $e]) {
                if ($s < $to && $e > $from) {
                    return false;       // already on an overlapping shift
                }
            }
            return true;
        }));
        // 2. Fewest hours first, ties by user id so the result is repeatable.
        usort($pool, fn($a, $b) => [$load[$a] ?? 0, $a] <=> [$load[$b] ?? 0, $b]);
        $plan[(int)$sh['shift_id']] = array_slice($pool, 0, (int)$sh['needed']);
        foreach ($plan[(int)$sh['shift_id']] as $uid) {
            $load[$uid] = ($load[$uid] ?? 0) + shift_hours($sh);     // 3. update the load
            $taken[$uid][] = [$from, $to];
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    foreach ($shifts as $sh) {
        $pdo->prepare('DELETE FROM shift_assignments WHERE shift_id = ?')->execute([$sh['shift_id']]);
    }
    $ins = $pdo->prepare('INSERT INTO shift_assignments (shift_id, user_id, assigned_at) VALUES (?, ?, ?)');
    foreach ($plan as $shiftId => $uids) {
        foreach ($uids as $uid) {
            $ins->execute([$shiftId, $uid, now()]);
        }
    }
    $pdo->commit();

    $event = event_row($eventId);
    foreach (array_unique(array_merge(...array_values($plan ?: [[]]))) as $uid) {
        notify($uid, 'You have a volunteer shift at "' . $event['title'] . '" on ' . fmt_date($event['event_date']) . '.');
    }
    return roster_for_event($eventId);
}

/** Shifts of an event as a student sees them, with their own offer and assignment. */
function shifts_for_student(int $eventId, int $userId): array
{
    $s = db()->prepare('SELECT s.*,
                          (SELECT COUNT(*) FROM shift_offers o WHERE o.shift_id = s.shift_id AND o.user_id = ?) AS offered,
                          (SELECT COUNT(*) FROM shift_assignments a WHERE a.shift_id = s.shift_id AND a.user_id = ?) AS assigned
                        FROM shifts s WHERE s.event_id = ? ORDER BY s.start_time');
    $s->execute([$userId, $userId, $eventId]);
    return array_map(fn($r) => [
        'shift_id' => (int)$r['shift_id'], 'task' => $r['task'],
        'time' => fmt_time($r['start_time']) . '–' . fmt_time($r['end_time']),
        'needed' => (int)$r['needed'], 'offered' => (bool)$r['offered'], 'assigned' => (bool)$r['assigned'],
    ], $s->fetchAll());
}
