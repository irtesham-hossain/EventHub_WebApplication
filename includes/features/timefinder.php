<?php
/**
 * FEATURE 3 · Best-time finder using class routines and the exam calendar  (owner: Maliha Rahman)
 *
 * Input      target department, semester range, event length, seats
 * Processing 1. Target sections = sections of that department within the
 *               semester range. Total students = sum of their enrolment.
 *            2. For every working day in the next SEARCH_DAYS days (skipping
 *               the weekend and exam blocks, starting MIN_LEAD_DAYS ahead),
 *               slide a window of the event's length across the day in
 *               30-minute steps.
 *            3. A section is busy in a window if any of its classes that
 *               weekday overlaps it. Free students = total - enrolment of
 *               busy sections.
 *            4. Rank windows by free students, then check a room is free
 *               (feature 2) and return the best three with their room.
 * Storage    sections, class_sessions, exam_blocks (read only)
 * Output     heatmap of free share by weekday and hour, top three slots
 */

const DAY_NAMES = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

function target_sections(?string $dept, int $semMin, int $semMax): array
{
    $sql = 'SELECT section_id, code, enrolled FROM sections WHERE semester BETWEEN ? AND ?';
    $args = [$semMin, $semMax];
    if ($dept) {
        $sql .= ' AND department = ?';
        $args[] = $dept;
    }
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s->fetchAll();
}

/** [section_id => [day_of_week => [[startMin, endMin], ...]]] */
function load_sessions(array $sectionIds): array
{
    if (!$sectionIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($sectionIds), '?'));
    $s = db()->prepare("SELECT section_id, day_of_week, start_time, end_time FROM class_sessions WHERE section_id IN ($in)");
    $s->execute(array_values($sectionIds));
    $map = [];
    foreach ($s->fetchAll() as $r) {
        $map[(int)$r['section_id']][(int)$r['day_of_week']][] = [to_minutes($r['start_time']), to_minutes($r['end_time'])];
    }
    return $map;
}

/** Students of the target sections who have no class in [from, to) on this weekday. */
function free_students(array $sections, array $sessions, int $dow, int $from, int $to): int
{
    $free = 0;
    foreach ($sections as $sec) {
        $busy = false;
        foreach ($sessions[(int)$sec['section_id']][$dow] ?? [] as [$s, $e]) {
            if ($s < $to && $e > $from) {
                $busy = true;
                break;
            }
        }
        if (!$busy) {
            $free += (int)$sec['enrolled'];
        }
    }
    return $free;
}

function exam_dates(string $from, string $to): array
{
    $s = db()->prepare('SELECT title, start_date, end_date FROM exam_blocks WHERE end_date >= ? AND start_date <= ?');
    $s->execute([$from, $to]);
    $dates = [];
    foreach ($s->fetchAll() as $b) {
        for ($d = max($b['start_date'], $from); $d <= min($b['end_date'], $to); $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            $dates[$d] = $b['title'];
        }
    }
    return $dates;
}

function best_times(array $p): array
{
    $length = max(30, min(480, (int)($p['length_min'] ?? 120)));
    $seats = max(1, (int)($p['seats'] ?? 30));
    $sections = target_sections($p['dept'] ?: null, (int)($p['sem_min'] ?? 1), (int)($p['sem_max'] ?? 12));
    $total = array_sum(array_map(fn($s) => (int)$s['enrolled'], $sections));
    if ($total === 0) {
        return ['ok' => false, 'message' => 'No class sections match this audience.'];
    }
    $sessions = load_sessions(array_map(fn($s) => (int)$s['section_id'], $sections));
    $dayStart = to_minutes(DAY_START);
    $dayEnd = to_minutes(DAY_END);

    // Heatmap: share free for each weekday and each one-hour block.
    $heat = [];
    foreach ([0, 1, 2, 3, 4] as $dow) {
        $cells = [];
        for ($h = $dayStart; $h + 60 <= $dayEnd; $h += 60) {
            $cells[] = (int)round(free_students($sections, $sessions, $dow, $h, $h + 60) / $total * 100);
        }
        $heat[] = ['day' => DAY_NAMES[$dow], 'cells' => $cells];
    }

    // Candidate windows on real dates.
    $from = date('Y-m-d', strtotime('+' . MIN_LEAD_DAYS . ' days'));
    $to = date('Y-m-d', strtotime($from . ' +' . (SEARCH_DAYS - 1) . ' days'));
    $exams = exam_dates($from, $to);
    $candidates = [];
    $skipped = ['weekend' => 0, 'exam' => 0];
    for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $dow = (int)date('w', strtotime($d));
        if (in_array($dow, WEEKEND_DAYS, true)) { $skipped['weekend']++; continue; }
        if (isset($exams[$d])) { $skipped['exam']++; continue; }
        for ($s = $dayStart; $s + $length <= $dayEnd; $s += 30) {
            $candidates[] = ['date' => $d, 'dow' => $dow, 'start' => $s, 'end' => $s + $length,
                             'free' => free_students($sections, $sessions, $dow, $s, $s + $length)];
        }
    }
    usort($candidates, fn($a, $b) => [$b['free'], $a['date'], $a['start']] <=> [$a['free'], $b['date'], $b['start']]);

    // Take the best three that have a room and do not overlap each other.
    $picked = [];
    foreach ($candidates as $c) {
        if (count($picked) === 3) {
            break;
        }
        foreach ($picked as $p2) {
            if ($p2['date'] === $c['date'] && $p2['start_min'] < $c['end'] && $p2['end_min'] > $c['start']) {
                continue 2;
            }
        }
        $start = from_minutes($c['start']);
        $end = from_minutes($c['end']);
        // Online events (feature 11) need no room; in person, the slot needs a free one.
        $rooms = !empty($p['online']) ? [['venue_id' => 0, 'name' => 'Online', 'status' => 'best']]
               : venue_suggest($c['date'], $start, $end, $seats, (int)($p['exclude'] ?? 0));
        if (!$rooms || $rooms[0]['status'] !== 'best') {
            continue;
        }
        $picked[] = [
            'date' => $c['date'], 'day' => DAY_NAMES[$c['dow']], 'date_label' => fmt_date($c['date']),
            'start' => substr($start, 0, 5), 'end' => substr($end, 0, 5),
            'label' => fmt_date($c['date']) . ', ' . fmt_time($start) . '–' . fmt_time($end),
            'free' => $c['free'], 'pct' => (int)round($c['free'] / $total * 100),
            'room' => $rooms[0], 'start_min' => $c['start'], 'end_min' => $c['end'],
        ];
    }

    $hours = [];
    for ($h = $dayStart; $h + 60 <= $dayEnd; $h += 60) {
        $hours[] = date('g', mktime(intdiv($h, 60), 0));
    }
    return ['ok' => true, 'total' => $total, 'sections' => count($sections), 'hours' => $hours, 'heat' => $heat,
            'suggestions' => $picked, 'skipped' => $skipped, 'exams' => array_values(array_unique($exams)),
            'searched' => ['from' => $from, 'to' => $to]];
}

/** The signed-in student's own class sessions. */
function student_sessions(int $userId): array
{
    $s = db()->prepare('SELECT section_id FROM student_sections WHERE user_id = ?');
    $s->execute([$userId]);
    $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    $map = load_sessions($ids);
    $byDay = [];
    foreach ($map as $days) {
        foreach ($days as $dow => $list) {
            foreach ($list as $slot) {
                $byDay[$dow][] = $slot;
            }
        }
    }
    return $byDay;
}

/** True when the student has no class at that time. */
function student_free_at(array $byDay, string $date, string $start, string $end): bool
{
    $dow = (int)date('w', strtotime($date));
    $from = to_minutes($start);
    $to = to_minutes($end);
    foreach ($byDay[$dow] ?? [] as [$s, $e]) {
        if ($s < $to && $e > $from) {
            return false;
        }
    }
    return true;
}

/** Hour-by-hour grid of the student's next 5 working days: class, free or registered. */
function student_week(int $userId): array
{
    $byDay = student_sessions($userId);
    $r = db()->prepare("SELECT e.title, e.event_date, e.start_time, e.end_time FROM registrations r
                        JOIN events e ON e.event_id = r.event_id
                        WHERE r.user_id = ? AND r.status = 'registered' AND e.event_date >= ?");
    $r->execute([$userId, date('Y-m-d')]);
    $events = $r->fetchAll();

    $rows = [];
    for ($d = date('Y-m-d'); count($rows) < 5; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
        $dow = (int)date('w', strtotime($d));
        if (in_array($dow, WEEKEND_DAYS, true)) {
            continue;
        }
        $cells = [];
        for ($h = to_minutes(DAY_START); $h + 60 <= to_minutes(DAY_END); $h += 60) {
            $state = 'free';
            foreach ($events as $ev) {
                if ($ev['event_date'] === $d && to_minutes($ev['start_time']) < $h + 60 && to_minutes($ev['end_time']) > $h) {
                    $state = 'event';
                }
            }
            if ($state === 'free' && !student_free_at($byDay, $d, from_minutes($h), from_minutes($h + 60))) {
                $state = 'class';
            }
            $cells[] = $state;
        }
        $rows[] = ['day' => DAY_NAMES[$dow], 'date' => $d, 'cells' => $cells];
    }
    $hours = [];
    for ($h = to_minutes(DAY_START); $h + 60 <= to_minutes(DAY_END); $h += 60) {
        $hours[] = date('g', mktime(intdiv($h, 60), 0));
    }
    return ['hours' => $hours, 'rows' => $rows];
}
