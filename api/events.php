<?php
/**
 * Events REST API (owner: Irtesham Hossain) - API-based CRUD
 *
 *   GET    api/events.php                 approved upcoming events for students (?category=&q=&free=1)
 *   GET    api/events.php?mine=1          the organizer's own events with counts and approval route
 *   GET    api/events.php?id=7            one event
 *   POST   api/events.php                 create a draft and hold its room           (organizer)
 *   PUT    api/events.php?id=7            edit a draft or sent-back event            (organizer, owner)
 *   DELETE api/events.php?id=7            cancel an event, which frees its room      (organizer, owner)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'PUT', 'DELETE'], ['student', 'organizer', 'approver', 'admin']);
$id = (int)($_GET['id'] ?? 0);
$me = current_user();

const CATEGORIES = ['Workshop', 'Seminar', 'Competition', 'Cultural', 'Volunteering'];

/** Check the form. Returns [clean values, errors by field]. */
function validate_event(array $in, int $eventId): array
{
    $err = [];
    $f = [
        'title' => trim((string)($in['title'] ?? '')),
        'description' => trim((string)($in['description'] ?? '')),
        'category' => (string)($in['category'] ?? ''),
        'target_department' => in_array($in['target_department'] ?? '', ['CSE', 'EEE', 'BBA'], true) ? $in['target_department'] : null,
        'target_sem_min' => max(1, min(12, (int)($in['target_sem_min'] ?? 1))),
        'target_sem_max' => max(1, min(12, (int)($in['target_sem_max'] ?? 12))),
        'event_date' => clean_date($in['event_date'] ?? ''),
        'start_time' => clean_time($in['start_time'] ?? ''),
        'end_time' => clean_time($in['end_time'] ?? ''),
        'venue_id' => (int)($in['venue_id'] ?? 0),
        'seats' => filter_var($in['seats'] ?? null, FILTER_VALIDATE_INT),
        'has_guest' => !empty($in['has_guest']) ? 1 : 0,
        'mode' => ($in['mode'] ?? '') === 'online' ? 'online' : 'in_person',                  // feature 11
        'online_provider' => null,
        'meeting_url' => null,
    ];
    if (mb_strlen($f['title']) < 3 || mb_strlen($f['title']) > 150) $err['title'] = 'Give the event a title (3 to 150 characters).';
    if (!in_array($f['category'], CATEGORIES, true)) $err['category'] = 'Pick a type.';
    if ($f['target_sem_min'] > $f['target_sem_max']) $err['target_sem_max'] = 'The semester range is the wrong way round.';
    if (!$f['event_date'] || $f['event_date'] < date('Y-m-d')) $err['event_date'] = 'Pick a date from today on.';
    if (!$f['start_time']) $err['start_time'] = 'Pick a start time.';
    if (!$f['end_time']) $err['end_time'] = 'Pick an end time.';
    if ($f['start_time'] && $f['end_time'] && $f['end_time'] <= $f['start_time']) $err['end_time'] = 'The end time must be after the start.';
    if ($f['seats'] === false || $f['seats'] < 1 || $f['seats'] > 2000) $err['seats'] = 'Seats must be a whole number from 1 to 2000.';

    if ($f['mode'] === 'online') {
        // Online: no room to book; the stream address can be added later in the live room.
        $f['venue_id'] = null;
        $f['online_provider'] = (string)($in['online_provider'] ?? 'youtube');
        $url = trim((string)($in['meeting_url'] ?? ''));
        $err += validate_online($f['online_provider'], $url);
        $f['meeting_url'] = $f['online_provider'] === 'jitsi' ? null : ($url ?: null);
    } elseif (!($venue = $f['venue_id'] ? venue_find($f['venue_id']) : null) || (!$venue['is_active'] && !$eventId)) {
        $err['venue_id'] = 'Pick a room.';
    } elseif (!isset($err['seats']) && $f['seats'] > (int)$venue['capacity']) {
        $err['seats'] = $venue['name'] . ' holds only ' . $venue['capacity'] . ' people.';
    }
    if (!$err) {
        $fc = forecast($f['category'], (int)$f['seats']);         // feature 5
        $f['forecast_rate'] = $fc['rate'];
        $f['reg_limit'] = $fc['limit'];
    }
    return [$f, $err];
}

function own_event(int $id, int $organizerId): array
{
    $e = event_row($id);
    if (!$e || (int)$e['organizer_id'] !== $organizerId) {
        api_error('Event not found.', 404);
    }
    return $e;
}

function organizer_event_json(array $e): array
{
    $route = db()->prepare('SELECT approver_type, status, reason, due_at, note FROM approval_steps WHERE event_id = ? ORDER BY step_order');
    $route->execute([$e['event_id']]);
    return [
        'event_id' => (int)$e['event_id'], 'title' => $e['title'], 'category' => $e['category'], 'status' => $e['status'],
        'description' => $e['description'], 'target_department' => $e['target_department'],
        'target_sem_min' => (int)$e['target_sem_min'], 'target_sem_max' => (int)$e['target_sem_max'],
        'event_date' => $e['event_date'], 'date_label' => fmt_date($e['event_date']),
        'start_time' => substr($e['start_time'], 0, 5), 'end_time' => substr($e['end_time'], 0, 5),
        'time' => fmt_time($e['start_time']) . '–' . fmt_time($e['end_time']),
        'venue_id' => (int)$e['venue_id'], 'venue' => $e['mode'] === 'online' ? 'Online' : $e['venue_name'], 'seats' => (int)$e['seats'],
        'mode' => $e['mode'], 'online_provider' => $e['online_provider'], 'meeting_url' => $e['meeting_url'],
        'cert_rule' => $e['cert_rule'],
        'reg_limit' => (int)$e['reg_limit'], 'forecast_rate' => (float)$e['forecast_rate'], 'has_guest' => (bool)$e['has_guest'],
        'checkin_state' => $e['checkin_state'], 'counts' => event_counts((int)$e['event_id']), 'route' => $route->fetchAll(),
    ];
}

switch (api_method()) {
    case 'GET':
        if (!empty($_GET['mine'])) {
            api_require_role('organizer');
            $s = db()->prepare("SELECT e.*, v.name AS venue_name FROM events e LEFT JOIN venues v ON v.venue_id = e.venue_id
                                WHERE e.organizer_id = ? ORDER BY (e.status IN ('completed','cancelled')), e.event_date");
            $s->execute([$me['user_id']]);
            api_json(array_map('organizer_event_json', $s->fetchAll()));
        }
        if ($id) {
            $e = event_row($id);
            if (!$e || ($e['status'] !== 'approved' && (int)$e['organizer_id'] !== (int)$me['user_id'] && !has_role('admin', 'approver'))) {
                api_error('Event not found.', 404);
            }
            api_json(has_role('organizer') ? organizer_event_json($e) : event_card($e, event_counts($id), (int)$me['user_id']));
        }
        // Student list with filters.
        $sql = "SELECT e.*, v.name AS venue_name, u.club_name FROM events e JOIN users u ON u.user_id = e.organizer_id
                LEFT JOIN venues v ON v.venue_id = e.venue_id WHERE e.status = 'approved' AND e.event_date >= ?";
        $args = [date('Y-m-d')];
        if (in_array($_GET['category'] ?? '', CATEGORIES, true)) {
            $sql .= ' AND e.category = ?';
            $args[] = $_GET['category'];
        }
        if (($q = trim((string)($_GET['q'] ?? ''))) !== '') {
            $sql .= ' AND (e.title LIKE ? OR u.club_name LIKE ? OR v.name LIKE ?)';
            array_push($args, "%$q%", "%$q%", "%$q%");
        }
        $s = db()->prepare($sql . ' ORDER BY e.event_date, e.start_time');
        $s->execute($args);
        $byDay = has_role('student') ? student_sessions((int)$me['user_id']) : [];
        $list = [];
        foreach ($s->fetchAll() as $e) {
            $card = event_card($e, event_counts((int)$e['event_id']), (int)$me['user_id']);
            $card['fits'] = has_role('student') ? student_free_at($byDay, $e['event_date'], $e['start_time'], $e['end_time']) : null;
            if (!empty($_GET['free']) && !$card['fits']) {
                continue;
            }
            $list[] = $card;
        }
        api_json($list);

    case 'POST':
        api_require_role('organizer');
        [$f, $err] = validate_event(api_body(), 0);
        if ($err) {
            api_error('Please fix the highlighted fields.', 422, $err);
        }
        $r = save_event_locked($f, 0, (int)$me['user_id']);                // feature 2
        if ($r['ok'] && $f['mode'] === 'online') {
            // Online attendance is measured, so default to reviewing certificates (feature 10).
            db()->prepare("UPDATE events SET cert_rule = 'evaluated' WHERE event_id = ?")->execute([$r['event_id']]);
        }
        if (!$r['ok']) {
            api_json(['message' => 'That room is taken: "' . $r['clash']['title'] . '" from ' . fmt_time($r['clash']['start_time'])
                      . ' to ' . fmt_time($r['clash']['end_time']) . '.',
                      'rooms' => venue_suggest($f['event_date'], $f['start_time'], $f['end_time'], (int)$f['seats'])], 409);
        }
        api_json(organizer_event_json(event_row($r['event_id'])), 201);

    case 'PUT':
        api_require_role('organizer');
        $e = own_event($id, (int)$me['user_id']);
        if (!in_array($e['status'], ['draft', 'sent_back'], true)) {
            api_error('Only drafts and sent-back events can be edited. Cancel and create a new one instead.', 409);
        }
        [$f, $err] = validate_event(api_body(), $id);
        if ($err) {
            api_error('Please fix the highlighted fields.', 422, $err);
        }
        $r = save_event_locked($f, $id, (int)$me['user_id']);
        if (!$r['ok']) {
            api_json(['message' => 'That room is taken: "' . $r['clash']['title'] . '".',
                      'rooms' => venue_suggest($f['event_date'], $f['start_time'], $f['end_time'], (int)$f['seats'], $id)], 409);
        }
        api_json(organizer_event_json(event_row($id)));

    case 'DELETE':
        api_require_role('organizer');
        $e = own_event($id, (int)$me['user_id']);
        if (in_array($e['status'], ['cancelled', 'completed'], true)) {
            api_error('This event is already ' . $e['status'] . '.', 409);
        }
        db()->prepare("UPDATE events SET status = 'cancelled', checkin_state = 'closed' WHERE event_id = ?")->execute([$id]);
        db()->prepare("UPDATE approval_steps SET status = 'cancelled' WHERE event_id = ? AND status IN ('waiting','pending')")->execute([$id]);
        $r = db()->prepare("SELECT user_id FROM registrations WHERE event_id = ? AND status <> 'cancelled'");
        $r->execute([$id]);
        foreach ($r->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            notify((int)$uid, '"' . $e['title'] . '" has been cancelled by the organizer.');
        }
        api_json(['message' => 'Event cancelled. Its room is free again.', 'event_id' => $id]);
}
