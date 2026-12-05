<?php
/**
 * Browse events (owner: Maliha Rahman)
 * DOM manipulation + REST consumption: assets/js/student-events.js calls
 *   GET  api/events.php?category=&q=&free=1   list (free=1 uses the class routine, feature 3)
 *   POST api/registrations.php                register / waitlist (feature 5)
 *   GET  api/roster.php?event_id=             volunteer shifts (feature 4)
 *   POST api/roster.php {action:"offer"}      say you can do a shift
 * and redraws the cards without reloading.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('student');
page_header('Events', 'events', ['student-events.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark eh-stack">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
      <h1 class="eh-h1">What's on</h1>
      <label class="eh-check eh-chip" style="padding:10px 14px"><input type="checkbox" id="free-only"> Only when I'm free</label>
    </div>
    <div class="eh-row">
      <label for="q" class="visually-hidden">Search events</label>
      <input id="q" class="eh-input eh-input--dark" style="flex:1 1 280px;width:auto" placeholder="Search events, clubs, rooms">
      <div class="eh-row" id="cats"></div>
    </div>
  </section>
  <div class="eh-bento" id="list" aria-live="polite"></div>

  <dialog id="shift-dialog" class="eh-tile" style="border:0;max-width:440px;width:92%">
    <div class="eh-stack">
      <h2 class="eh-h3" id="shift-title">Volunteer shifts</h2>
      <p class="small eh-muted m-0">Tick every shift you could do. The organizer's fair roster gives shifts to people with the fewest hours first.</p>
      <div id="shift-list" class="eh-stack" style="gap:8px"></div>
      <button class="eh-btn eh-btn--dark" id="shift-close" type="button">Done</button>
    </div>
  </dialog>
</main>
<?php page_footer(); ?>
