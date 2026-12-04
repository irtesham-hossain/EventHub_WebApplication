<?php
/**
 * Check-in API (owner: Md. Noman Paloan) - feature 6
 *
 *   GET  api/checkin.php?event_id=11                    live screen: code, countdown, counts (organizer, owner)
 *   POST api/checkin.php {action:"open"|"close", event_id}   start or end check-in (organizer, owner)
 *   POST api/checkin.php {action:"code", code}          a student checks in with the screen code
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST'], ['organizer', 'student']);
$uid = user_id();

if (api_method() === 'GET') {
    api_require_role('organizer');
    $state = screen_state((int)($_GET['event_id'] ?? 0), $uid);
    $state ? api_json($state) : api_error('Event not found.', 404);
}

$b = api_body();
switch ($b['action'] ?? '') {
    case 'open':
    case 'close':
        api_require_role('organizer');
        $r = set_checkin_state((int)($b['event_id'] ?? 0), $uid, $b['action']);
        $r['ok'] ? api_json($r) : api_json($r, $r['status']);
    case 'code':
        api_require_role('student');
        $r = check_in_with_code($uid, (string)($b['code'] ?? ''));
        $r['ok'] ? api_json($r, 201) : api_json($r, $r['status']);
    default:
        api_error('Unknown action.', 422);
}
