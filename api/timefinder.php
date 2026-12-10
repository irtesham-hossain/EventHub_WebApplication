<?php
/**
 * Best-time finder API (owner: Maliha Rahman) - feature 3
 *
 *   GET api/timefinder.php?dept=CSE&sem_min=2&sem_max=4&length_min=120&seats=70&exclude=0
 *                                       (&online=1: no room needed, feature 11)
 *   GET api/timefinder.php?week=1        the signed-in student's own week (class / free / event)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET'], ['organizer', 'student', 'admin']);

if (!empty($_GET['week'])) {
    api_require_role('student');
    api_json(student_week(user_id()));
}

api_require_role('organizer', 'admin');
$dept = in_array($_GET['dept'] ?? '', ['CSE', 'EEE', 'BBA'], true) ? $_GET['dept'] : null;
$r = best_times([
    'dept' => $dept,
    'sem_min' => (int)($_GET['sem_min'] ?? 1), 'sem_max' => (int)($_GET['sem_max'] ?? 12),
    'length_min' => (int)($_GET['length_min'] ?? 120), 'seats' => (int)($_GET['seats'] ?? 30),
    'exclude' => (int)($_GET['exclude'] ?? 0),
    'online' => !empty($_GET['online']),
]);
$r['ok'] ? api_json($r) : api_error($r['message'], 422);
