<?php
/**
 * Venues REST API (owner: Irtesham Hossain) - API-based CRUD + feature 2
 *
 *   GET    api/venues.php                                         list (organizers see active rooms only)
 *   GET    api/venues.php?suggest=1&date=&start=&end=&seats=&exclude=   ranked rooms for a booking
 *   POST   api/venues.php        {name, capacity, buffer_min, features}  (admin)
 *   PUT    api/venues.php?id=3   same body plus is_active                (admin)
 *   DELETE api/venues.php?id=3   deletes, or deactivates if events used it (admin)
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/api.php';

api_start(['GET', 'POST', 'PUT', 'DELETE'], ['organizer', 'admin', 'approver']);
$id = (int)($_GET['id'] ?? 0);

function venue_with_count(int $id): ?array
{
    $s = db()->prepare('SELECT v.*, (SELECT COUNT(*) FROM events e WHERE e.venue_id = v.venue_id) AS event_count FROM venues v WHERE v.venue_id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function validate_venue(array $in, int $ignoreId): array
{
    $err = [];
    $name = trim((string)($in['name'] ?? ''));
    $cap = filter_var($in['capacity'] ?? null, FILTER_VALIDATE_INT);
    $buf = filter_var($in['buffer_min'] ?? 15, FILTER_VALIDATE_INT);
    if ($name === '' || mb_strlen($name) > 100) {
        $err['name'] = 'Enter a name (up to 100 characters).';
    } else {
        $s = db()->prepare('SELECT COUNT(*) FROM venues WHERE LOWER(name) = LOWER(?) AND venue_id <> ?');
        $s->execute([$name, $ignoreId]);
        if ($s->fetchColumn()) $err['name'] = 'A venue with this name already exists.';
    }
    if ($cap === false || $cap < 1 || $cap > 5000) $err['capacity'] = 'Capacity must be a whole number from 1 to 5000.';
    if ($buf === false || $buf < 0 || $buf > 120) $err['buffer_min'] = 'Setup time must be 0 to 120 minutes.';
    return [['name' => $name, 'capacity' => (int)$cap, 'buffer_min' => (int)$buf,
             'features' => trim((string)($in['features'] ?? '')) ?: null], $err];
}

switch (api_method()) {
    case 'GET':
        if (!empty($_GET['suggest'])) {
            $date = clean_date($_GET['date'] ?? '');
            $start = clean_time($_GET['start'] ?? '');
            $end = clean_time($_GET['end'] ?? '');
            if (!$date || !$start || !$end || $end <= $start) {
                api_error('Pick a date, a start time and a later end time.', 422);
            }
            api_json(venue_suggest($date, $start, $end, max(1, (int)($_GET['seats'] ?? 1)), (int)($_GET['exclude'] ?? 0)));
        }
        $where = has_role('admin') ? '' : ' WHERE v.is_active = 1';
        $rows = db()->query('SELECT v.*, (SELECT COUNT(*) FROM events e WHERE e.venue_id = v.venue_id) AS event_count
                             FROM venues v' . $where . ' ORDER BY v.capacity DESC, v.name')->fetchAll();
        // Share of the next 7 days' working hours each room is booked (admin overview).
        $out = [];
        $u = db()->prepare("SELECT start_time, end_time FROM events WHERE venue_id = ? AND event_date BETWEEN ? AND ? AND status IN ('draft','pending','approved')");
        foreach ($rows as $v) {
            $u->execute([$v['venue_id'], date('Y-m-d'), date('Y-m-d', strtotime('+6 days'))]);
            $mins = array_sum(array_map(fn($r) => to_minutes($r['end_time']) - to_minutes($r['start_time']), $u->fetchAll()));
            $out[] = venue_to_json($v) + ['use_week' => min(100, (int)round($mins / (5 * 600) * 100))];
        }
        api_json($out);

    case 'POST':
        api_require_role('admin');
        [$v, $err] = validate_venue(api_body(), 0);
        if ($err) api_error('Please fix the highlighted fields.', 422, $err);
        db()->prepare('INSERT INTO venues (name, capacity, buffer_min, features) VALUES (?, ?, ?, ?)')
            ->execute([$v['name'], $v['capacity'], $v['buffer_min'], $v['features']]);
        api_json(venue_to_json(venue_with_count((int)db()->lastInsertId())), 201);

    case 'PUT':
        api_require_role('admin');
        $old = venue_with_count($id) ?? api_error('Venue not found.', 404);
        $body = api_body();
        [$v, $err] = validate_venue($body, $id);
        if (!isset($err['capacity'])) {
            $s = db()->prepare("SELECT title, seats FROM events WHERE venue_id = ? AND event_date >= ?
                                AND status IN ('draft','pending','approved') AND seats > ? ORDER BY seats DESC LIMIT 1");
            $s->execute([$id, date('Y-m-d'), $v['capacity']]);
            if ($big = $s->fetch()) $err['capacity'] = '"' . $big['title'] . '" already booked it for ' . $big['seats'] . ' people.';
        }
        if ($err) api_error('Please fix the highlighted fields.', 422, $err);
        $active = array_key_exists('is_active', $body) ? (int)(bool)$body['is_active'] : (int)$old['is_active'];
        db()->prepare('UPDATE venues SET name = ?, capacity = ?, buffer_min = ?, features = ?, is_active = ? WHERE venue_id = ?')
            ->execute([$v['name'], $v['capacity'], $v['buffer_min'], $v['features'], $active, $id]);
        api_json(venue_to_json(venue_with_count($id)));

    case 'DELETE':
        api_require_role('admin');
        $v = venue_with_count($id) ?? api_error('Venue not found.', 404);
        if ((int)$v['event_count'] > 0) {
            db()->prepare('UPDATE venues SET is_active = 0 WHERE venue_id = ?')->execute([$id]);
            api_json(['deleted' => false, 'venue' => venue_to_json(venue_with_count($id)),
                      'message' => 'Events used this room, so it was deactivated instead of deleted.']);
        }
        db()->prepare('DELETE FROM venues WHERE venue_id = ?')->execute([$id]);
        api_json(['deleted' => true, 'venue_id' => $id, 'message' => 'Venue deleted.']);
}
