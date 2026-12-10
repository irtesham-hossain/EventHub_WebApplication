<?php
/**
 * Certificate evaluation API - feature 10
 *
 *   GET  api/certificates.php?event_id=19                       rule, candidates with verdict and reason   (organizer, owner)
 *   GET  api/certificates.php?mine=19                           my own verdict for one event               (student)
 *   PUT  api/certificates.php?event_id=19 {rule, min_attendance, min_score}   the rule
 *   POST api/certificates.php {action:"review", event_id, user_id, score?, decision?, note?}
 *   POST api/certificates.php {action:"scores", event_id, text}  paste "student id, score" lines
 *   POST api/certificates.php {action:"issue", event_id}         issue to everyone eligible
 *   POST api/certificates.php {action:"revoke", event_id, user_id}
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'PUT', 'POST'], ['organizer', 'student']);
$me = current_user();
$uid = (int)$me['user_id'];

if (api_method() === 'GET' && isset($_GET['mine'])) {
    api_require_role('student');
    $e = event_row((int)$_GET['mine']);
    $mine = $e && in_array($e['status'], ['approved', 'completed'], true) ? my_cert_status($e, $uid) : null;
    $mine ? api_json($mine) : api_error('No record for this event.', 404);
}

api_require_role('organizer');
$b = api_method() === 'GET' ? [] : api_body();
$e = event_row((int)($b['event_id'] ?? $_GET['event_id'] ?? 0));
if (!$e || (int)$e['organizer_id'] !== $uid) {
    api_error('Event not found.', 404);
}
if (api_method() !== 'GET' && $e['status'] === 'cancelled') {
    api_error('This event is ' . $e['status'] . '.', 409);
}

switch (api_method()) {
    case 'GET':
        api_json(cert_review_state($e));
    case 'PUT':
        $r = save_cert_rule($e, $b);
        $r['ok'] ? api_json(cert_review_state(event_row((int)$e['event_id']))) : api_json($r, $r['status']);
    case 'POST':
        $r = match ($b['action'] ?? '') {
            'review' => save_cert_review($e, (int)($b['user_id'] ?? 0), array_intersect_key($b, array_flip(['score', 'decision', 'note'])), $uid),
            'scores' => import_cert_scores($e, (string)($b['text'] ?? ''), $uid),
            'issue'  => issue_reviewed_certificates($e),
            'revoke' => revoke_certificate($e, (int)($b['user_id'] ?? 0)),
            default  => ['ok' => false, 'status' => 422, 'message' => 'Unknown action.'],
        };
        $r['ok'] ? api_json($r + ['state' => cert_review_state(event_row((int)$e['event_id']))]) : api_json($r, $r['status']);
}
