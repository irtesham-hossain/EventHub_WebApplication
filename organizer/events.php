<?php
/**
 * Organizer: my events (owner: Irtesham Hossain)
 * assets/js/org-events.js:
 *   GET    api/events.php?mine=1                    list with counts and approval route
 *   POST   api/approvals.php {action:"submit"}      send for approval (feature 1)
 *   DELETE api/events.php?id=                       cancel (frees the room)
 *   GET    api/registrations.php?event_id=          who registered (feature 5)
 *   POST   api/registrations.php {action:"refresh"} recalculate forecast and promote waitlist
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
page_header('My events', 'events', ['org-events.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="eh-label">IUB club organizer</div>
      <h1 class="eh-h1 mt-1">My events</h1>
    </div>
    <a class="eh-btn eh-btn--mint" href="<?= url('organizer/plan.php') ?>"><i class="bi bi-plus-lg"></i> Plan an event</a>
  </section>
  <div id="events" class="eh-bento" aria-live="polite"></div>

  <dialog id="people" class="eh-tile" style="border:0;max-width:620px;width:94%">
    <div class="eh-stack">
      <div class="d-flex justify-content-between align-items-center"><h2 class="eh-h3" id="people-title">Registrations</h2>
        <button class="eh-btn eh-btn--sm" type="button" id="people-close">Close</button></div>
      <div id="people-counts" class="eh-row"></div>
      <div class="eh-scroll-x" style="max-height:420px;overflow-y:auto"><table class="eh-table"><thead><tr><th>Name</th><th>Dept</th><th>Status</th><th>Checked in</th></tr></thead><tbody id="people-rows"></tbody></table></div>
    </div>
  </dialog>
</main>
<?php page_footer(); ?>
