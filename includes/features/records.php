<?php
/**
 * FEATURE 7 · Verified participation record and checkable certificates  (owner: Md. Noman Paloan)
 *
 * Input      check-ins (feature 6) when an event's check-in is closed
 * Processing 1. Only people who checked in get anything. Signing up is not enough.
 *            2. Hours: participants get the event's length; volunteers get
 *               the length of the shifts they were given.
 *            3. Each certificate gets a unique random code (EVH-YYYY-XXXXXXXX).
 *            4. The record adds hours per category and counts each category
 *               only up to its cap (CATEGORY_CAPS), so one kind of event
 *               cannot fill the whole record.
 * Storage    certificates
 * Output     verified hours (counted and raw), per-category bars, timeline,
 *            certificate codes, and a public page that checks any code
 */

function new_certificate_code(): string
{
    do {
        $code = 'EVH-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $s = db()->prepare('SELECT COUNT(*) FROM certificates WHERE code = ?');
        $s->execute([$code]);
    } while ($s->fetchColumn());
    return $code;
}

/** Create a certificate for everyone who checked in and has none yet. */
function issue_certificates(int $eventId): int
{
    $e = event_row($eventId);
    $s = db()->prepare('SELECT c.user_id, c.role FROM checkins c
                        WHERE c.event_id = ? AND c.user_id NOT IN (SELECT user_id FROM certificates WHERE event_id = ?)');
    $s->execute([$eventId, $eventId]);
    $made = 0;
    foreach ($s->fetchAll() as $c) {
        if ($c['role'] === 'volunteer') {
            $h = db()->prepare('SELECT s.start_time, s.end_time FROM shift_assignments a JOIN shifts s ON s.shift_id = a.shift_id
                                WHERE s.event_id = ? AND a.user_id = ?');
            $h->execute([$eventId, $c['user_id']]);
            $hours = array_sum(array_map(fn($r) => hours_between($r['start_time'], $r['end_time']), $h->fetchAll()));
            $category = 'Volunteering';
        } else {
            $hours = hours_between($e['start_time'], $e['end_time']);
            $category = $e['category'];
        }
        if ($hours <= 0) {
            $hours = hours_between($e['start_time'], $e['end_time']);
        }
        db()->prepare('INSERT INTO certificates (event_id, user_id, role, category, hours, code, issued_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$eventId, $c['user_id'], $c['role'], $category, $hours, new_certificate_code(), now()]);
        notify((int)$c['user_id'], 'Your certificate for "' . $e['title'] . '" is ready.');
        $made++;
    }
    return $made;
}

function participation_record(int $userId): array
{
    $s = db()->prepare('SELECT c.*, e.title, e.event_date, e.category AS event_category FROM certificates c
                        JOIN events e ON e.event_id = c.event_id
                        WHERE c.user_id = ? AND e.event_date >= ? ORDER BY e.event_date DESC');
    $s->execute([$userId, date('Y-m-d', strtotime('-6 months'))]);
    $rows = $s->fetchAll();

    $raw = array_fill_keys(array_keys(CATEGORY_CAPS), 0.0);
    foreach ($rows as $r) {
        $raw[$r['category']] = ($raw[$r['category']] ?? 0) + (float)$r['hours'];
    }
    $categories = [];
    $counted = 0;
    foreach (CATEGORY_CAPS as $name => $cap) {
        $c = min($raw[$name], $cap);
        $counted += $c;
        $categories[] = ['name' => $name, 'hours' => $raw[$name], 'cap' => $cap, 'counted' => $c,
                         'percent' => (int)round($c / $cap * 100)];
    }
    return [
        'counted_hours' => round($counted, 1), 'raw_hours' => round(array_sum($raw), 1), 'events' => count($rows),
        'categories' => $categories,
        'timeline' => array_map(fn($r) => [
            'date' => date('j M', strtotime($r['event_date'])), 'title' => $r['title'], 'role' => ucfirst($r['role']),
            'category' => $r['category'], 'hours' => (float)$r['hours'],
        ], $rows),
        'certificates' => array_map(fn($r) => ['title' => $r['title'], 'code' => $r['code'],
                                               'date' => fmt_date($r['event_date']), 'hours' => (float)$r['hours']], $rows),
    ];
}

/** Public check of a certificate code. No sign-in needed. */
function verify_certificate(string $code): ?array
{
    $s = db()->prepare('SELECT c.*, u.name, e.title, e.event_date, o.club_name FROM certificates c
                        JOIN users u ON u.user_id = c.user_id JOIN events e ON e.event_id = c.event_id
                        JOIN users o ON o.user_id = e.organizer_id WHERE c.code = ?');
    $s->execute([strtoupper(trim($code))]);
    $r = $s->fetch();
    return $r ? ['name' => $r['name'], 'event' => $r['title'], 'club' => $r['club_name'], 'date' => fmt_date($r['event_date']),
                 'role' => ucfirst($r['role']), 'hours' => (float)$r['hours'], 'code' => $r['code']] : null;
}
