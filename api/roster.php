<?php
/**
 * Volunteer roster REST API (owner: Maliha Rahman) - feature 4
 *
 *   GET    api/roster.php?event_id=14                         roster (organizer) or my shifts (student)
 *   POST   api/roster.php {action:"shift", event_id, task, start, end, needed}    add a shift (organizer)
 *   POST   api/roster.php {action:"auto", event_id}           run the fair assignment     (organizer)
 *   POST   api/roster.php {action:"offer", shift_id, available}  say you can do a shift  (student)
 *   DELETE api/roster.php?shift_id=3                          remove a shift              (organizer)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'DELETE'], ['organizer', 'student']);
$uid = user_id();

function own_event_or_404(int $eventId, int $uid): array
{
    $e = event_row($eventId);
    if (!$e || (int)$e['organizer_id'] !== $uid) api_error('Event not found.', 404);
    return $e;
}

switch (api_method()) {
    case 'GET':
        $eventId = (int)($_GET['event_id'] ?? 0);
        if (has_role('organizer')) {
            own_event_or_404($eventId, $uid);
            api_json(roster_for_event($eventId));
        }
        $e = event_row($eventId);
        if (!$e || $e['status'] !== 'approved') api_error('Event not found.', 404);
        api_json(['event_id' => $eventId, 'title' => $e['title'], 'shifts' => shifts_for_student($eventId, $uid)]);

    case 'POST':
        $b = api_body();
        switch ($b['action'] ?? '') {
            case 'shift':
                api_require_role('organizer');
                $e = own_event_or_404((int)($b['event_id'] ?? 0), $uid);
                $task = trim((string)($b['task'] ?? ''));
                $start = clean_time($b['start'] ?? '');
                $end = clean_time($b['end'] ?? '');
                $needed = (int)($b['needed'] ?? 0);
                $err = [];
                if ($task === '' || mb_strlen($task) > 100) $err['task'] = 'Describe the task.';
                if (!$start) $err['start'] = 'Pick a start time.';
                if (!$end || ($start && $end <= $start)) $err['end'] = 'The end must be after the start.';
                if ($needed < 1 || $needed > 50) $err['needed'] = '1 to 50 people.';
                if ($err) api_error('Please fix the highlighted fields.', 422, $err);
                db()->prepare('INSERT INTO shifts (event_id, task, start_time, end_time, needed) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$e['event_id'], $task, $start, $end, $needed]);
                api_json(roster_for_event((int)$e['event_id']), 201);
            case 'auto':
                api_require_role('organizer');
                $e = own_event_or_404((int)($b['event_id'] ?? 0), $uid);
                api_json(auto_assign((int)$e['event_id']));
            case 'offer':
                api_require_role('student');
                $s = db()->prepare("SELECT s.shift_id, s.event_id FROM shifts s JOIN events e ON e.event_id = s.event_id
                                    WHERE s.shift_id = ? AND e.status = 'approved' AND e.event_date >= ?");
                $s->execute([(int)($b['shift_id'] ?? 0), date('Y-m-d')]);
                $shift = $s->fetch() ?: api_error('Shift not found.', 404);
                db()->prepare('DELETE FROM shift_offers WHERE shift_id = ? AND user_id = ?')->execute([$shift['shift_id'], $uid]);
                if (!empty($b['available'])) {
                    db()->prepare('INSERT INTO shift_offers (shift_id, user_id) VALUES (?, ?)')->execute([$shift['shift_id'], $uid]);
                }
                api_json(['shifts' => shifts_for_student((int)$shift['event_id'], $uid)]);
            default:
                api_error('Unknown action.', 422);
        }

    case 'DELETE':
        api_require_role('organizer');
        $s = db()->prepare('SELECT event_id FROM shifts WHERE shift_id = ?');
        $s->execute([(int)($_GET['shift_id'] ?? 0)]);
        $eventId = (int)$s->fetchColumn();
        own_event_or_404($eventId, $uid);
        db()->prepare('DELETE FROM shifts WHERE shift_id = ?')->execute([(int)$_GET['shift_id']]);
        api_json(roster_for_event($eventId));
}
