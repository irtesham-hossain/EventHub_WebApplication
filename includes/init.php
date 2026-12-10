<?php
/** Loaded first by every page and every API endpoint. */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/layout.php';

// The features, one file each, so pages and APIs only call functions:
//   approvals.php F1, venues.php F2, turnout.php F5      (Irtesham)
//   timefinder.php F3, roster.php F4, recommend.php F8   (Maliha)
//   checkin.php F6, records.php F7                       (Noman)
//   materials.php F9, cert_review.php F10, live.php F11  (online workshops)
// Every file that exists is loaded, so each member can push their own
// feature without breaking the others.
foreach (glob(__DIR__ . '/features/*.php') as $featureFile) {
    require_once $featureFile;
}

require_once __DIR__ . '/../cron/jobs.php';
maybe_run_jobs();   // escalations and closing past events, at most every 5 minutes
