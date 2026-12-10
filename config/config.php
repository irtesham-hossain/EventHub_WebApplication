<?php
/**
 * EventHub settings.
 *
 * To change a value on your own machine without touching this file,
 * create config/config.local.php and define() it there first.
 */
if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

function config_default(string $key, $value): void
{
    if (!defined($key)) {
        define($key, $value);
    }
}

config_default('APP_NAME', 'EventHub');

// If the folder is not htdocs/eventhub, change only this line.
config_default('BASE_URL', 'http://localhost/eventhub');

config_default('DB_HOST', 'localhost');
config_default('DB_PORT', 3306);
config_default('DB_NAME', 'eventhub');
config_default('DB_USER', 'root');
config_default('DB_PASS', '');            // XAMPP ships with a blank root password
config_default('DB_CHARSET', 'utf8mb4');

// ---- Feature settings -------------------------------------------------
config_default('MIN_LEAD_DAYS', 5);           // F1: submit at least this many days ahead
config_default('ESCALATE_AFTER_HOURS', 24);   // F1: escalate to admin this long after a step is overdue
config_default('DEFAULT_SHOW_RATE', 0.70);    // F5: used when there is not enough history
config_default('MIN_HISTORY_EVENTS', 3);      // F5: past events needed for a category rate
config_default('MAX_OVERBOOK', 1.40);         // F5: never allow more than seats x this
config_default('CODE_WINDOW_SECONDS', 30);    // F6: how often the check-in code changes
config_default('DAY_START', '08:00');         // F3: earliest slot considered
config_default('DAY_END', '18:00');           // F3: latest end considered
config_default('SEARCH_DAYS', 14);            // F3: how far ahead to search
config_default('WEEKEND_DAYS', [5, 6]);       // F3: Friday and Saturday (0 = Sunday)

// F7: most hours that count per category in one semester
config_default('CATEGORY_CAPS', [
    'Workshop' => 10, 'Seminar' => 10, 'Competition' => 8, 'Cultural' => 8, 'Volunteering' => 8,
]);

// F9: workshop materials. Files are kept outside the public folders' reach
// (uploads/.htaccess denies direct access) and served by api/materials.php.
config_default('UPLOAD_DIR', __DIR__ . '/../uploads/materials');
config_default('MAX_UPLOAD_MB', 10);          // keep at or below PHP's upload_max_filesize
config_default('MATERIAL_TYPES', [            // allowed extension => type sent to the browser
    'pdf' => 'application/pdf', 'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'csv' => 'text/csv', 'txt' => 'text/plain', 'md' => 'text/plain', 'zip' => 'application/zip',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'ipynb' => 'application/json', 'py' => 'text/plain', 'java' => 'text/plain', 'c' => 'text/plain',
    'cpp' => 'text/plain', 'sql' => 'text/plain',
]);

// F11: online live room
config_default('LIVE_OPEN_EARLY_MIN', 15);    // students may enter this long before the start
config_default('LIVE_CLOSE_LATE_MIN', 30);    // and stay this long after the end
config_default('LIVE_BEAT_SECONDS', 30);      // the room page reports attendance this often
// Jitsi video calls are optional. Leave JITSI_DOMAIN empty to offer only YouTube and meeting links.
// meet.jit.si no longer allows embedding; use JaaS (8x8.vc, free up to 25 users a month) or your own Jitsi server.
config_default('JITSI_DOMAIN', '');           // e.g. '8x8.vc' for JaaS, or 'meet.yourclub.org'
config_default('JAAS_APP_ID', '');            // JaaS only: vpaas-magic-cookie-...
config_default('JAAS_KEY_ID', '');            // JaaS only: the API key id (kid), vpaas-magic-cookie-.../abc123
config_default('JAAS_PRIVATE_KEY_FILE', '');  // JaaS only: path to the downloaded private key (.pk), outside the web root

config_default('SHOW_ERRORS', true);         // set false on a live server
config_default('DEMO_LOGINS', true);          // shows demo accounts on the login page

date_default_timezone_set('Asia/Dhaka');
ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
error_reporting(SHOW_ERRORS ? E_ALL : 0);
