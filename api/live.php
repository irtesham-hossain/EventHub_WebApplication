<?php
/**
 * Online live room API - feature 11
 *
 *   GET  api/live.php?event_id=18&after=0               room state: stream, window, my minutes, new chat messages
 *   POST api/live.php {action:"beat", event_id}         attendance beat while the stream plays     (student with a place)
 *   POST api/live.php {action:"say", event_id, body, question}   chat or a question to the host
 *   POST api/live.php {action:"setup", event_id, provider, meeting_url}   change the stream          (organizer, owner)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST'], ['student', 'organizer', 'admin']);
$me = current_user();

$b = api_method() === 'POST' ? api_body() : [];
$e = event_row((int)($b['event_id'] ?? $_GET['event_id'] ?? 0));
if ($why = live_refusal($e, $me)) {
    api_error($why, $e && $e['mode'] === 'online' ? 403 : 404);
}

if (api_method() === 'GET') {
    api_json(live_state($e, $me, max(0, (int)($_GET['after'] ?? 0))));
}

switch ($b['action'] ?? '') {
    case 'beat':
        if ($me['role'] !== 'student') {
            api_json(['ok' => true, 'seconds' => 0, 'percent' => 0]);   // the host is not counted
        }
        $r = live_beat($e, (int)$me['user_id']);
        $r['ok'] ? api_json($r) : api_json($r, $r['status']);
    case 'say':
        if (!live_window($e)['open'] && (int)$e['organizer_id'] !== (int)$me['user_id']) {
            api_error('The room is closed.', 409);
        }
        $r = live_say($e, (int)$me['user_id'], (string)($b['body'] ?? ''), !empty($b['question']));
        $r['ok'] ? api_json($r, 201) : api_json($r, $r['status']);
    case 'setup':
        if ((int)$e['organizer_id'] !== (int)$me['user_id']) {
            api_error('Only the organizer can change the stream.', 403);
        }
        $r = live_setup($e, (string)($b['provider'] ?? ''), trim((string)($b['meeting_url'] ?? '')));
        $r['ok'] ? api_json(live_state(event_row((int)$e['event_id']), $me, 0)) : api_json($r, $r['status']);
    default:
        api_error('Unknown action.', 422);
}
