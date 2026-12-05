<?php
/**
 * Class routines and exam calendar API (owner: Maliha Rahman) - data for feature 3
 *
 *   GET    api/routines.php                         summary: sections, sessions, exam blocks
 *   POST   api/routines.php {action:"import", csv}  replace routines from CSV text
 *          columns: section,department,semester,enrolled,day,start,end   (day: Sun..Sat)
 *   POST   api/routines.php {action:"exam", title, start_date, end_date}
 *   DELETE api/routines.php?block_id=2
 * Admin only.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'DELETE'], ['admin']);

function routine_summary(): array
{
    return [
        'sections' => (int)db()->query('SELECT COUNT(*) FROM sections')->fetchColumn(),
        'sessions' => (int)db()->query('SELECT COUNT(*) FROM class_sessions')->fetchColumn(),
        'students' => (int)db()->query('SELECT COALESCE(SUM(enrolled), 0) FROM sections')->fetchColumn(),
        'exams' => array_map(fn($b) => $b + ['label' => fmt_date($b['start_date']) . ' – ' . fmt_date($b['end_date'])],
                             db()->query('SELECT * FROM exam_blocks ORDER BY start_date')->fetchAll()),
    ];
}

switch (api_method()) {
    case 'GET':
        api_json(routine_summary());

    case 'POST':
        $b = api_body();
        if (($b['action'] ?? '') === 'exam') {
            $title = trim((string)($b['title'] ?? ''));
            $from = clean_date($b['start_date'] ?? '');
            $to = clean_date($b['end_date'] ?? '');
            $err = [];
            if ($title === '') $err['title'] = 'Name the exam period.';
            if (!$from) $err['start_date'] = 'Pick a start date.';
            if (!$to || ($from && $to < $from)) $err['end_date'] = 'Pick an end date on or after the start.';
            if ($err) api_error('Please fix the highlighted fields.', 422, $err);
            db()->prepare('INSERT INTO exam_blocks (title, start_date, end_date) VALUES (?, ?, ?)')->execute([$title, $from, $to]);
            api_json(routine_summary(), 201);
        }
        if (($b['action'] ?? '') !== 'import') api_error('Unknown action.', 422);

        // Parse and check every line before changing anything.
        $days = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];
        $rows = [];
        $errors = [];
        foreach (preg_split('/\r?\n/', trim((string)($b['csv'] ?? ''))) as $n => $line) {
            $c = array_map('trim', str_getcsv($line));
            if ($n === 0 && strtolower($c[0] ?? '') === 'section') continue;      // header
            if (count($c) < 7) { $errors[] = 'Line ' . ($n + 1) . ': needs 7 columns.'; continue; }
            [$code, $dept, $sem, $enrolled, $day, $start, $end] = $c;
            $dow = $days[strtolower(substr($day, 0, 3))] ?? null;
            $start = clean_time($start);
            $end = clean_time($end);
            if ($code === '' || $dow === null || !$start || !$end || $end <= $start || (int)$sem < 1 || (int)$enrolled < 1) {
                $errors[] = 'Line ' . ($n + 1) . ': check the section, day and times.';
                continue;
            }
            $rows[] = [$code, strtoupper($dept), (int)$sem, (int)$enrolled, $dow, $start, $end];
        }
        if ($errors) api_error('Nothing was imported. Fix these lines first.', 422, ['csv' => implode(' ', array_slice($errors, 0, 5))]);
        if (!$rows) api_error('The file has no routine lines.', 422, ['csv' => 'Paste at least one line.']);

        $pdo = db();
        $pdo->beginTransaction();
        $seen = [];
        foreach ($rows as [$code, $dept, $sem, $enrolled, $dow, $start, $end]) {
            if (!isset($seen[$code])) {
                $s = $pdo->prepare('SELECT section_id FROM sections WHERE code = ?');
                $s->execute([$code]);
                $sid = $s->fetchColumn();
                if ($sid) {
                    $pdo->prepare('UPDATE sections SET department = ?, semester = ?, enrolled = ? WHERE section_id = ?')->execute([$dept, $sem, $enrolled, $sid]);
                    $pdo->prepare('DELETE FROM class_sessions WHERE section_id = ?')->execute([$sid]);
                } else {
                    $pdo->prepare('INSERT INTO sections (code, department, semester, enrolled) VALUES (?, ?, ?, ?)')->execute([$code, $dept, $sem, $enrolled]);
                    $sid = $pdo->lastInsertId();
                }
                $seen[$code] = (int)$sid;
            }
            $pdo->prepare('INSERT INTO class_sessions (section_id, day_of_week, start_time, end_time) VALUES (?, ?, ?, ?)')
                ->execute([$seen[$code], $dow, $start, $end]);
        }
        $pdo->commit();
        api_json(routine_summary() + ['imported' => count($rows), 'sections_changed' => count($seen)]);

    case 'DELETE':
        db()->prepare('DELETE FROM exam_blocks WHERE block_id = ?')->execute([(int)($_GET['block_id'] ?? 0)]);
        api_json(routine_summary());
}
