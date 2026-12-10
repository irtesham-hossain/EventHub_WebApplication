<?php
// For a live host such as InfinityFree: upload this file as config/config.local.php
// and fill in the values from your hosting control panel (MySQL Databases page).
define('BASE_URL', 'https://YOUR-SITE.infinityfreeapp.com');   // no slash at the end
define('DB_HOST', 'sqlXXX.infinityfree.com');                   // "MySQL Hostname"
define('DB_NAME', 'if0_XXXXXXXX_eventhub');                     // "MySQL DB Name"
define('DB_USER', 'if0_XXXXXXXX');                              // "MySQL Username"
define('DB_PASS', 'your-vPanel-password');                      // "MySQL Password"
define('SHOW_ERRORS', false);                                   // never show errors to visitors
define('DEMO_LOGINS', true);                                    // set false after the viva
define('MAX_UPLOAD_MB', 10);                                    // InfinityFree allows uploads up to 10 MB
// Optional video calls in the online room (feature 11). Leave out to offer YouTube and meeting links only.
// define('JITSI_DOMAIN', '8x8.vc');                            // JaaS, free up to 25 users a month
// define('JAAS_APP_ID', 'vpaas-magic-cookie-...');
// define('JAAS_KEY_ID', 'vpaas-magic-cookie-.../abc123');
// define('JAAS_PRIVATE_KEY_FILE', '/home/vol1_1/.../jaas.pk');  // keep it outside htdocs
