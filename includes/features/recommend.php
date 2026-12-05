<?php
/**
 * FEATURE 8 · Explained event recommendations  (owner: Maliha Rahman)
 *
 * Input      the student (department, semester, class routine, past check-ins)
 *            and every upcoming approved event they have not joined
 * Processing Each event gets a score from simple, visible rules:
 *              +3 made for your department        (+1 if open to everyone)
 *              +2 per past check-in in the same category (at most +4)
 *              +3 you have no class at that time   (-2 if you do)
 *              +1 within the next 7 days
 *              -1 already full (waitlist only)
 *            Events for another department or semester are skipped.
 *            The highest positive rule becomes the reason shown.
 * Storage    nothing new: reads events, checkins, class_sessions
 * Output     top events with score and a one-line reason
 */

function recommend_for(int $userId, int $limit = 3): array
{
    $me = current_user()['user_id'] == $userId ? current_user() : null;
    if (!$me) {
        $s = db()->prepare('SELECT * FROM users WHERE user_id = ?');
        $s->execute([$userId]);
        $me = $s->fetch();
    }
    $byDay = student_sessions($userId);

    $h = db()->prepare("SELECT e.category, COUNT(*) AS n FROM checkins c JOIN events e ON e.event_id = c.event_id
                        WHERE c.user_id = ? GROUP BY e.category");
    $h->execute([$userId]);
    $history = array_column($h->fetchAll(), 'n', 'category');

    $s = db()->prepare("SELECT e.*, v.name AS venue_name, u.club_name FROM events e
                        JOIN users u ON u.user_id = e.organizer_id LEFT JOIN venues v ON v.venue_id = e.venue_id
                        WHERE e.status = 'approved' AND e.event_date >= ?
                          AND e.event_id NOT IN (SELECT event_id FROM registrations WHERE user_id = ? AND status <> 'cancelled')
                        ORDER BY e.event_date, e.start_time");
    $s->execute([date('Y-m-d'), $userId]);

    $out = [];
    foreach ($s->fetchAll() as $e) {
        if ($e['target_department'] && $e['target_department'] !== $me['department']) {
            continue;
        }
        if ($me['semester'] && ($me['semester'] < $e['target_sem_min'] || $me['semester'] > $e['target_sem_max'])) {
            continue;
        }
        $rules = [];
        $rules[] = $e['target_department'] ? [3, 'Made for ' . $e['target_department'] . ' students'] : [1, 'Open to every department'];
        $past = (int)($history[$e['category']] ?? 0);
        if ($past > 0) {
            $rules[] = [min(4, 2 * $past), 'You went to ' . $past . ' ' . strtolower($e['category']) . ($past > 1 ? ' events' : ' event') . ' before'];
        }
        $free = student_free_at($byDay, $e['event_date'], $e['start_time'], $e['end_time']);
        $rules[] = $free ? [3, 'Fits your free time on ' . date('l', strtotime($e['event_date']))] : [-2, 'Clashes with one of your classes'];
        if (strtotime($e['event_date']) <= strtotime('+7 days')) {
            $rules[] = [1, 'Coming up this week'];
        }
        $counts = event_counts((int)$e['event_id']);
        $full = $counts['registered'] >= (int)$e['reg_limit'];
        if ($full) {
            $rules[] = [-1, 'Full, waitlist only'];
        }
        $score = array_sum(array_column($rules, 0));
        usort($rules, fn($a, $b) => $b[0] <=> $a[0]);
        $out[] = event_card($e, $counts, $userId) + [
            'score' => $score, 'reason' => $rules[0][1], 'fits' => $free,
            'rules' => array_map(fn($r) => ['points' => $r[0], 'text' => $r[1]], $rules),
        ];
    }
    usort($out, fn($a, $b) => [$b['score'], $a['date']] <=> [$a['score'], $b['date']]);
    return array_slice($out, 0, $limit);
}

