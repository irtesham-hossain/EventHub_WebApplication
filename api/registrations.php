<?php
/**
 * Registrations REST API (owner: Irtesham Hossain) - feature 5
 *
 *   GET    api/registrations.php?mine=1                       my upcoming registrations     (student)
 *   GET    api/registrations.php?forecast=1&category=&seats=  turnout forecast and limit    (organizer)
 *   GET    api/registrations.php?event_id=7                   who registered                (organizer, owner)
 *   POST   api/registrations.php {event_id}                   register or join the waitlist (student)
 *   POST   api/registrations.php {action:"refresh", event_id} recalculate forecast, promote  (organizer, owner)
 *   DELETE api/registrations.php?event_id=7                   cancel; promotes the waitlist (student)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'DELETE'], ['student', 'organizer']);
$me = current_user();
$uid = (int)$me['user_id'];

switch (api_method()) {
    case 'GET':
        if (!empty($_GET['forecast'])) {
            api_require_role('organizer');
            $cat = (string)($_GET['category'] ?? 'Workshop');
            api_json(forecast($cat, max(1, (int)($_GET['seats'] ?? 30))));
        }
        if (!empty($_GET['event_id'])) {
            api_require_role('organizer');
            $e = event_row((int)$_GET['event_id']);
            if (!$e || (int)$e['organizer_id'] !== $uid) api_error('Event not found.', 404);
            $s = db()->prepare("SELECT u.name, u.email, u.department, r.status, r.created_at,
                                  (SELECT COUNT(*) FROM checkins c WHERE c.event_id = r.event_id AND c.user_id = r.user_id) AS checked_in
                                FROM registrations r JOIN users u ON u.user_id = r.user_id
                                WHERE r.event_id = ? AND r.status <> 'cancelled' ORDER BY r.status, r.created_at, r.reg_id");
            $s->execute([$e['event_id']]);
            api_json(['counts' => event_counts((int)$e['event_id']), 'people' => $s->fetchAll()]);
        }
        api_require_role('student');
        $s = db()->prepare("SELECT e.*, v.name AS venue_name, u.club_name FROM registrations r
                            JOIN events e ON e.event_id = r.event_id JOIN users u ON u.user_id = e.organizer_id
                            LEFT JOIN venues v ON v.venue_id = e.venue_id
                            WHERE r.user_id = ? AND r.status <> 'cancelled' AND e.event_date >= ? AND e.status = 'approved'
                            ORDER BY e.event_date, e.start_time");
        $s->execute([$uid, date('Y-m-d')]);
        api_json(array_map(fn($e) => event_card($e, event_counts((int)$e['event_id']), $uid)
                           + ['checkin_open' => $e['checkin_state'] === 'open'], $s->fetchAll()));

    case 'POST':
        $body = api_body();
        if (($body['action'] ?? '') === 'refresh') {
            api_require_role('organizer');
            $e = event_row((int)($body['event_id'] ?? 0));
            if (!$e || (int)$e['organizer_id'] !== $uid) api_error('Event not found.', 404);
            api_json(refresh_forecast((int)$e['event_id']));
        }
        api_require_role('student');
        $r = register_for_event((int)($body['event_id'] ?? 0), $uid);
        $r['ok'] ? api_json($r, 201) : api_json($r, $r['status']);

    case 'DELETE':
        api_require_role('student');
        $r = cancel_registration((int)($_GET['event_id'] ?? 0), $uid);
        $r['ok'] ? api_json($r) : api_json($r, $r['status']);
}
