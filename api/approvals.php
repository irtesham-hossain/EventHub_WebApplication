<?php
/**
 * Approvals REST API (owner: Irtesham Hossain) - feature 1
 *
 *   GET  api/approvals.php                                   requests waiting for me   (approver, admin)
 *   GET  api/approvals.php?preview=7                         the route event 7 would take (organizer)
 *   POST api/approvals.php {action:"submit", event_id}       send a draft for approval (organizer)
 *   POST api/approvals.php {action:"decide", step_id, decision:"approve"|"send_back", note}
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST'], ['organizer', 'approver', 'admin']);
$me = current_user();

if (api_method() === 'GET') {
    if (isset($_GET['preview'])) {
        api_require_role('organizer');
        $e = event_row((int)$_GET['preview']);
        if (!$e || (int)$e['organizer_id'] !== (int)$me['user_id']) api_error('Event not found.', 404);
        api_json(['route' => build_route($e), 'problems' => approval_prechecks($e)]);
    }
    api_require_role('approver', 'admin');
    api_json(approval_queue($me));
}

$body = api_body();
switch ($body['action'] ?? '') {
    case 'submit':
        api_require_role('organizer');
        $r = submit_for_approval((int)($body['event_id'] ?? 0), (int)$me['user_id']);
        $r['ok'] ? api_json($r) : api_json($r, $r['status']);
    case 'decide':
        api_require_role('approver', 'admin');
        $decision = $body['decision'] ?? '';
        if (!in_array($decision, ['approve', 'send_back'], true)) api_error('Decision must be approve or send_back.', 422);
        $r = decide_step((int)($body['step_id'] ?? 0), $me, $decision, (string)($body['note'] ?? ''));
        $r['ok'] ? api_json($r) : api_json($r, $r['status']);
    default:
        api_error('Unknown action.', 422);
}
