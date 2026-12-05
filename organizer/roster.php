<?php
/**
 * Organizer: volunteer roster (owner: Maliha Rahman) - feature 4
 * assets/js/roster.js: GET/POST/DELETE api/roster.php
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
$s = db()->prepare("SELECT event_id, title, event_date FROM events WHERE organizer_id = ? AND status = 'approved' AND event_date >= ? ORDER BY event_date");
$s->execute([user_id(), date('Y-m-d')]);
$events = $s->fetchAll();
$selected = (int)($_GET['event_id'] ?? ($events[0]['event_id'] ?? 0));
page_header('Volunteer roster', 'roster', ['roster.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark d-flex flex-wrap align-items-center gap-4">
    <div style="flex:1 1 340px">
      <div class="eh-label">Volunteer roster</div>
      <label for="event" class="visually-hidden">Event</label>
      <select id="event" class="eh-input eh-input--dark mt-2" style="font-family:var(--display);font-size:20px">
        <?php foreach ($events as $ev): ?>
          <option value="<?= (int)$ev['event_id'] ?>" <?= $selected === (int)$ev['event_id'] ? 'selected' : '' ?>><?= e($ev['title']) ?> · <?= e(fmt_date($ev['event_date'])) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="eh-muted small mt-2 mb-0">Hardest shifts are filled first. Each place goes to the available volunteer with the fewest hours so far.</p>
    </div>
    <div class="eh-row">
      <div style="padding:14px 18px;border-radius:18px;background:var(--ink-2)"><div class="small eh-muted">Filled</div><b class="eh-display" style="font-size:24px" id="filled">–</b></div>
      <div style="padding:14px 18px;border-radius:18px;background:var(--ink-2)"><div class="small eh-muted">Hours spread</div><b class="eh-display" style="font-size:24px" id="spread">–</b></div>
      <button class="eh-btn eh-btn--mint" id="auto" type="button">Auto-assign fairly</button>
    </div>
  </section>
  <?php if (!$events): ?><p class="eh-empty">No approved upcoming events. Volunteers can be planned once an event is approved.</p><?php endif; ?>
  <div id="shifts" class="eh-bento"></div>
  <div class="eh-bento">
    <form class="eh-tile eh-stack" id="shift-form" novalidate style="gap:12px">
      <h2 class="eh-h3">Add a shift</h2>
      <div class="eh-field"><label for="task">Task</label><input id="task" name="task" class="eh-input" placeholder="Help desk"><div class="eh-error" data-error-for="task"></div></div>
      <div class="eh-grid-2" style="grid-template-columns:repeat(3,minmax(0,1fr))">
        <div class="eh-field"><label for="start">From</label><input id="start" name="start" type="time" class="eh-input"><div class="eh-error" data-error-for="start"></div></div>
        <div class="eh-field"><label for="end">To</label><input id="end" name="end" type="time" class="eh-input"><div class="eh-error" data-error-for="end"></div></div>
        <div class="eh-field"><label for="needed">People</label><input id="needed" name="needed" type="number" min="1" value="2" class="eh-input"><div class="eh-error" data-error-for="needed"></div></div>
      </div>
      <button class="eh-btn eh-btn--dark" type="submit">Add shift</button>
    </form>
    <section class="eh-tile eh-span-2 eh-stack" style="gap:12px">
      <h2 class="eh-h3">Hours per volunteer this semester</h2>
      <div id="load" class="eh-bento" style="gap:10px 28px"></div>
    </section>
  </div>
</main>
<?php page_footer(); ?>
