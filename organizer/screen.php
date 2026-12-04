<?php
/**
 * Organizer: live check-in screen for the projector (owner: Md. Noman Paloan) - feature 6
 * assets/js/screen.js polls GET api/checkin.php every 2 s and counts down locally.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
$s = db()->prepare("SELECT event_id, title, event_date FROM events WHERE organizer_id = ? AND status IN ('approved','completed') AND event_date >= ? ORDER BY event_date");
$s->execute([user_id(), date('Y-m-d', strtotime('-1 day'))]);
$events = $s->fetchAll();
$selected = (int)($_GET['event_id'] ?? ($events[0]['event_id'] ?? 0));
page_header('Check-in screen', 'screen', ['screen.js'], 'eh-body--screen');
?>
<main class="eh-main eh-stack" style="max-width:1300px">
  <div class="d-flex flex-wrap align-items-center gap-3">
    <label for="event" class="visually-hidden">Event</label>
    <select id="event" class="eh-input" style="max-width:420px;font-weight:600">
      <?php foreach ($events as $ev): ?>
        <option value="<?= (int)$ev['event_id'] ?>" <?= $selected === (int)$ev['event_id'] ? 'selected' : '' ?>><?= e($ev['title']) ?> · <?= e(fmt_date($ev['event_date'])) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="eh-btn eh-btn--dark" id="open" type="button">Open check-in</button>
    <button class="eh-btn" id="close" type="button">Close and issue certificates</button>
    <span class="eh-chip" id="state" style="background:#fff">–</span>
  </div>
  <?php if (!$events): ?><p class="eh-empty">No approved events to run check-in for.</p><?php endif; ?>

  <div class="d-flex flex-wrap align-items-center justify-content-center gap-5 py-4">
    <div class="d-flex flex-column align-items-center gap-4 text-center">
      <div class="fs-4 fw-semibold eh-muted" id="prompt">Open check-in to show the code</div>
      <div class="eh-code" id="code" aria-live="polite"></div>
      <div class="d-flex align-items-center gap-3 fw-semibold" id="timer" hidden>
        <span class="eh-ring" id="ring" role="img"><span id="left">30</span></span> New code in <span id="left2">30</span> seconds
      </div>
    </div>
    <div class="eh-stack" style="flex:0 1 340px">
      <div class="eh-tile">
        <div class="eh-label">In the room</div>
        <div class="eh-display" style="font-size:72px"><span id="count">0</span><span class="fs-4 eh-muted"> / <span id="seats">0</span></span></div>
        <div class="eh-bar mt-3" style="height:12px"><span id="count-bar" style="width:0%"></span></div>
        <div class="d-flex justify-content-between mt-2 small fw-semibold"><span id="expected"></span><span id="registered"></span></div>
      </div>
      <div class="eh-tile eh-tile--dark eh-stack" style="gap:10px">
        <div class="eh-label">Just arrived</div>
        <div id="recent" class="small eh-stack" style="gap:8px"></div>
      </div>
    </div>
  </div>
</main>
<?php page_footer(); ?>
