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

config_default('SHOW_ERRORS', true);          // set false on a live server
config_default('DEMO_LOGINS', true);          // shows demo accounts on the login page

date_default_timezone_set('Asia/Dhaka');
ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
error_reporting(SHOW_ERRORS ? E_ALL : 0);
