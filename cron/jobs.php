<?php
/**
 * Background jobs.
 *   - remind and escalate overdue approval steps (feature 1)
 *   - close check-in of past events and issue their certificates (features 6, 7)
 *
 * Runs on its own from the command line (php cron/jobs.php, e.g. with
 * Windows Task Scheduler), and also quietly on page loads at most every
 * 5 minutes, because XAMPP has no scheduler of its own.
 */
if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require_once __DIR__ . '/../includes/init.php';
    print_r(run_jobs());
    exit;
}

function run_jobs(): array
{
    $result = function_exists('run_escalations') ? run_escalations() : [];
    $past = db()->prepare("SELECT event_id FROM events WHERE status = 'approved' AND event_date < ?");
    $past->execute([date('Y-m-d')]);
    $result['completed'] = 0;
    foreach ($past->fetchAll(PDO::FETCH_COLUMN) as $id) {
        db()->prepare("UPDATE events SET status = 'completed', checkin_state = 'closed' WHERE event_id = ?")->execute([$id]);
        if (function_exists('issue_certificates')) {
            issue_certificates((int)$id);
        }
        $result['completed']++;
    }
    return $result;
}

function maybe_run_jobs(): void
{
    $stamp = sys_get_temp_dir() . '/eventhub_jobs_' . md5(DB_NAME . BASE_URL);
    if (is_file($stamp) && filemtime($stamp) > time() - 300) {
        return;
    }
    @touch($stamp);
    try {
        run_jobs();
    } catch (Throwable $e) {
        // A failed background run must never break the page being loaded.
    }
}
