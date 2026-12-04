<?php
/**
 * Participation record API (owner: Md. Noman Paloan) - feature 7
 *
 *   GET api/records.php                 my verified hours, categories, timeline, certificates (student)
 *   GET api/records.php?code=EVH-...    check a certificate code (public, no sign-in)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_allow('GET');
if (isset($_GET['code'])) {
    $r = verify_certificate((string)$_GET['code']);
    $r ? api_json(['valid' => true] + $r) : api_json(['valid' => false, 'message' => 'No certificate has this code.'], 404);
}
api_require_role('student');
api_json(participation_record(user_id()));
