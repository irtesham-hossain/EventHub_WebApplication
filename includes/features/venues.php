<?php
/**
 * FEATURE 2 · Venue clash guard with best-fit room  (owner: Irtesham Hossain)
 *
 * Input      venue, date, start time, end time, seats
 * Processing 1. Widen the requested time by the venue's setup buffer.
 *            2. Two bookings overlap when one starts before the other ends
 *               AND ends after the other starts (same venue, same date):
 *                   existing.start < new.end + buffer
 *                   AND existing.end > new.start - buffer
 *            3. Best fit = the SMALLEST active room that holds the seats and
 *               has no clash, so small events do not take big halls.
 *            4. Saving locks the venue row (SELECT ... FOR UPDATE) inside a
 *               transaction and checks again, so two organizers clicking at
 *               the same moment cannot both get the room.
 *            5. Online events (feature 11) have no room, so nothing is locked.
 * Storage    venues, events.venue_id
 * Output     "free" / clash with the booked event, a ranked room list
 */

/** Statuses that hold a room. Cancelled and completed events free it. */
const HOLDING_STATUSES = "('draft','pending','approved','sent_back')";

function venue_find(int $venueId): ?array
{
    $stmt = db()->prepare('SELECT * FROM venues WHERE venue_id = ?');
    $stmt->execute([$venueId]);
    return $stmt->fetch() ?: null;
}

/**
 * The first event already holding this venue at an overlapping time, or null.
 * $excludeEventId is the event being edited, so it never clashes with itself.
 */
function venue_clash(int $venueId, string $date, string $start, string $end, int $excludeEventId = 0): ?array
{
    $venue = venue_find($venueId);
    $buffer = (int)($venue['buffer_min'] ?? 0);
    $from = from_minutes(to_minutes($start) - $buffer);
    $to   = from_minutes(to_minutes($end) + $buffer);

    $stmt = db()->prepare('SELECT e.event_id, e.title, e.start_time, e.end_time, u.club_name
                           FROM events e JOIN users u ON u.user_id = e.organizer_id
                           WHERE e.venue_id = ? AND e.event_date = ? AND e.event_id <> ?
                             AND e.status IN ' . HOLDING_STATUSES . '
                             AND e.start_time < ? AND e.end_time > ?
                           ORDER BY e.start_time LIMIT 1');
    $stmt->execute([$venueId, $date, $excludeEventId, $to, $from]);
    return $stmt->fetch() ?: null;
}

/**
 * Every active venue ranked for this booking:
 * free rooms that fit (smallest first, the first one marked best),
 * then rooms that are too small, then rooms with a clash.
 */
function venue_suggest(string $date, string $start, string $end, int $seats, int $excludeEventId = 0): array
{
    $venues = db()->query('SELECT * FROM venues WHERE is_active = 1 ORDER BY capacity, name')->fetchAll();
    $free = $small = $busy = [];

    foreach ($venues as $v) {
        $row = [
            'venue_id' => (int)$v['venue_id'], 'name' => $v['name'], 'capacity' => (int)$v['capacity'],
            'buffer_min' => (int)$v['buffer_min'], 'features' => $v['features'],
        ];
        $clash = venue_clash((int)$v['venue_id'], $date, $start, $end, $excludeEventId);
        if ($clash) {
            $row['status'] = 'clash';
            $row['clash'] = $clash['title'] . ' (' . fmt_time($clash['start_time']) . '–' . fmt_time($clash['end_time']) . ')';
            $busy[] = $row;
        } elseif ($v['capacity'] < $seats) {
            $row['status'] = 'too_small';
            $small[] = $row;
        } else {
            $row['status'] = 'free';
            $free[] = $row;
        }
    }
    if ($free) {
        $free[0]['status'] = 'best';      // smallest room that fits
    }
    return array_merge($free, $small, $busy);
}

/**
 * Save an event (insert when $eventId = 0) while holding a lock on its venue.
 * Returns ['ok' => true, 'event_id' => n] or ['ok' => false, 'clash' => row].
 */
function save_event_locked(array $f, int $eventId, int $organizerId): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // 1. Lock the venue row. A second booking for this venue waits here.
        //    Online events have no venue and skip steps 1 and 2.
        $clash = null;
        if (!empty($f['venue_id'])) {
            $pdo->prepare('SELECT venue_id FROM venues WHERE venue_id = ? FOR UPDATE')->execute([$f['venue_id']]);

            // 2. Check again inside the lock.
            $clash = venue_clash((int)$f['venue_id'], $f['event_date'], $f['start_time'], $f['end_time'], $eventId);
        }
        if ($clash) {
            $pdo->rollBack();
            return ['ok' => false, 'clash' => $clash];
        }

        // 3. Save.
        $cols = ['title', 'description', 'category', 'target_department', 'target_sem_min', 'target_sem_max',
                 'event_date', 'start_time', 'end_time', 'venue_id', 'seats', 'reg_limit', 'forecast_rate', 'has_guest',
                 'mode', 'online_provider', 'meeting_url'];
        $values = array_map(fn($c) => $f[$c], $cols);
        if ($eventId > 0) {
            $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
            $pdo->prepare("UPDATE events SET $set WHERE event_id = ? AND organizer_id = ?")
                ->execute(array_merge($values, [$eventId, $organizerId]));
        } else {
            $pdo->prepare('INSERT INTO events (' . implode(', ', $cols) . ', organizer_id, status, checkin_secret)
                           VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', ?, ?, ?)')
                ->execute(array_merge($values, [$organizerId, 'draft', bin2hex(random_bytes(16))]));
            $eventId = (int)$pdo->lastInsertId();
        }

        // 4. Commit releases the lock.
        $pdo->commit();
        return ['ok' => true, 'event_id' => $eventId];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function venue_to_json(array $v): array
{
    return [
        'venue_id' => (int)$v['venue_id'], 'name' => $v['name'], 'capacity' => (int)$v['capacity'],
        'buffer_min' => (int)$v['buffer_min'], 'features' => $v['features'], 'is_active' => (bool)$v['is_active'],
        'event_count' => isset($v['event_count']) ? (int)$v['event_count'] : null,
    ];
}
