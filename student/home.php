<?php
/**
 * Student home (owner: Md. Noman Paloan)
 * Everything on this page is loaded by assets/js/student-home.js through the REST API:
 *   next event       GET  api/registrations.php?mine=1     (feature 5)
 *   check in         POST api/checkin.php {action:"code"}   (feature 6)
 *   verified hours   GET  api/records.php                   (feature 7)
 *   your week        GET  api/timefinder.php?week=1         (feature 3)
 *   picked for you   GET  api/recommend.php                 (feature 8)
 */
require_once __DIR__ . '/../includes/init.php';
require_role('student');
page_header('Home', 'home', ['student-home.js']);
?>
<main class="eh-main eh-bento">
  <section class="eh-tile eh-tile--blue eh-tile--relative eh-span-2" id="next-event" aria-live="polite">
    <div class="eh-skeleton" style="height:120px;opacity:.3"></div>
  </section>

  <form class="eh-tile eh-tile--dark eh-stack" id="checkin-form" novalidate>
    <label class="eh-h3" for="code">Check in</label>
    <div class="eh-muted small">Type the code on the room screen. It changes every 30 seconds.</div>
    <input id="code" name="code" class="eh-input eh-input--dark eh-input--code" maxlength="6" placeholder="K7Q2XM" autocomplete="off" required>
    <button class="eh-btn eh-btn--mint" type="submit">I'm here</button>
    <div id="checkin-result" class="small fw-semibold" aria-live="polite"></div>
  </form>

  <section class="eh-tile eh-tile--mint eh-stack" style="gap:6px">
    <div class="eh-label" style="color:var(--ink)">Verified hours</div>
    <div class="eh-display" style="font-size:64px" id="hours">–</div>
    <div class="d-flex" style="height:14px;border-radius:7px;overflow:hidden;margin-top:8px" id="hours-bar" role="img" aria-label="Hours by category"></div>
    <div class="eh-legend mt-1" id="hours-legend"></div>
    <a class="fw-bold small mt-auto" href="<?= url('student/record.php') ?>">My record and certificates →</a>
  </section>

  <section class="eh-tile eh-span-2 eh-stack" style="gap:12px">
    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2">
      <h2 class="eh-h3">Your week</h2><span class="small eh-muted">From your class routine</span>
    </div>
    <div class="eh-scroll-x"><div id="week" class="eh-heat"></div></div>
    <div class="eh-legend">
      <span><i style="background:#D9DCE3"></i>Class</span><span><i style="background:var(--mint)"></i>Free</span>
      <span><i style="background:var(--cobalt)"></i>Your event</span>
    </div>
  </section>

  <section class="eh-tile eh-stack" style="gap:10px">
    <h2 class="eh-h3">Notifications</h2>
    <div id="notes" class="small"></div>
  </section>

  <div class="eh-span-all d-flex justify-content-between align-items-baseline mt-2">
    <h2 class="eh-h2">Picked for you</h2><a class="fw-semibold small" href="<?= url('student/events.php') ?>">All events →</a>
  </div>
  <div class="eh-span-all eh-bento" id="recs"></div>
</main>
<?php page_footer(); ?>
