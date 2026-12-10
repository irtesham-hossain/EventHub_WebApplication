<?php
/**
 * Organizer: decide who gets a certificate - feature 10
 * assets/js/org-certificates.js calls
 *   GET  api/certificates.php?event_id=          candidates with attendance, score, verdict and reason
 *   PUT  api/certificates.php?event_id=          the rule (check-in only, or evaluated with minimums)
 *   POST api/certificates.php {action:"review" | "scores" | "issue" | "revoke"}
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
$s = db()->prepare("SELECT event_id, title, event_date, mode FROM events WHERE organizer_id = ? AND status IN ('approved','completed','pending','draft','sent_back')
                    ORDER BY (event_date > ?), ABS(DATEDIFF(event_date, ?))");
$s->execute([user_id(), date('Y-m-d'), date('Y-m-d')]);
$events = $s->fetchAll();
$selected = (int)($_GET['event_id'] ?? ($events[0]['event_id'] ?? 0));
page_header('Certificates', 'certificates', ['org-certificates.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark d-flex flex-wrap justify-content-between align-items-end gap-3">
    <div>
      <div class="eh-label">Who gets a certificate</div>
      <h1 class="eh-h1 mt-1">Certificates</h1>
    </div>
    <div class="eh-field" style="min-width:min(100%,380px)">
      <label for="event" style="color:#B8BCC8">Event</label>
      <select id="event" class="eh-input eh-input--dark">
        <?php foreach ($events as $ev): ?>
          <option value="<?= (int)$ev['event_id'] ?>" <?= $selected === (int)$ev['event_id'] ? 'selected' : '' ?>><?= e($ev['title']) ?> · <?= e(fmt_date($ev['event_date'])) ?><?= $ev['mode'] === 'online' ? ' · Online' : '' ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </section>
  <?php if (!$events): ?><p class="eh-empty">No events yet.</p><?php else: ?>
  <div class="eh-bento">
    <form id="rule" class="eh-tile eh-stack" style="gap:12px" novalidate>
      <h2 class="eh-h3">Rule</h2>
      <label class="eh-check"><input type="radio" name="rule" value="checkin"> Everyone who checked in, issued when check-in closes</label>
      <label class="eh-check"><input type="radio" name="rule" value="evaluated"> I review first, with these minimums</label>
      <div class="eh-grid-2">
        <div class="eh-field"><label for="min_attendance">Attendance at least (%)</label>
          <input id="min_attendance" name="min_attendance" type="number" min="0" max="100" class="eh-input"><div class="eh-error" data-error-for="min_attendance"></div></div>
        <div class="eh-field"><label for="min_score">Pass mark (empty = no test)</label>
          <input id="min_score" name="min_score" type="number" min="0" max="100" class="eh-input" placeholder="none"><div class="eh-error" data-error-for="min_score"></div></div>
      </div>
      <div class="small eh-muted" id="measure-note"></div>
      <button class="eh-btn eh-btn--dark" type="submit">Save rule</button>
    </form>

    <section class="eh-tile eh-tile--blue eh-stack" style="gap:10px">
      <div class="eh-label">Result</div>
      <div class="eh-display" style="font-size:64px"><span id="n-eligible">–</span><span class="fs-4"> / <span id="n-people">–</span></span></div>
      <div class="small" id="summary">qualify</div>
      <button class="eh-btn mt-auto" type="button" id="issue">Issue certificates</button>
    </section>

    <form id="scores" class="eh-tile eh-stack" style="gap:10px" novalidate>
      <h2 class="eh-h3">Paste quiz scores</h2>
      <label for="scores-text" class="small eh-muted">One per line: student id or email, then the score. Straight from a spreadsheet or Google Forms export.</label>
      <textarea id="scores-text" rows="5" class="eh-input" placeholder="2420913, 85&#10;2420891@iub.edu.bd 72"></textarea>
      <button class="eh-btn" type="submit">Save scores</button>
      <div id="scores-problems" class="small eh-error"></div>
    </form>

    <section class="eh-tile eh-span-all eh-stack" style="gap:10px">
      <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2">
        <h2 class="eh-h3">People</h2>
        <div class="eh-row" id="filters"></div>
      </div>
      <div class="eh-scroll-x">
        <table class="eh-table">
          <thead><tr><th>Student</th><th>Attended</th><th>Score</th><th>Verdict</th><th>Decision</th><th>Certificate</th></tr></thead>
          <tbody id="rows"></tbody>
        </table>
      </div>
    </section>
  </div>
  <?php endif; ?>
</main>
<?php page_footer(); ?>
