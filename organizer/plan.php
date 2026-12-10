<?php
/**
 * Organizer: plan or edit an event (owner: Maliha Rahman)
 * DOM manipulation + REST consumption. assets/js/plan.js calls:
 *   GET  api/timefinder.php                 best time heatmap and top slots (feature 3)
 *   GET  api/venues.php?suggest=1           ranked rooms, best fit first   (feature 2)
 *   GET  api/registrations.php?forecast=1   turnout forecast and limit     (feature 5)
 *   POST/PUT api/events.php                 save the draft and hold the room
 *   GET  api/approvals.php?preview=         who will approve               (feature 1)
 *   POST api/approvals.php {action:"submit"}
 * Online events (feature 11) skip the room step and pick a stream instead.
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
page_header('Plan an event', 'plan', ['plan.js']);
?>
<main class="eh-main">
<form id="plan" class="eh-bento" novalidate data-event-id="<?= (int)($_GET['id'] ?? 0) ?>">

  <section class="eh-tile eh-stack" style="gap:12px">
    <div class="eh-label">Step 1 · The event</div>
    <h1 class="eh-h2" id="plan-title">Plan an event</h1>
    <div class="eh-seg align-self-start" role="group" aria-label="Where">
      <button type="button" class="is-on" data-mode="in_person" aria-pressed="true"><i class="bi bi-geo-alt"></i> In person</button>
      <button type="button" data-mode="online" aria-pressed="false"><i class="bi bi-broadcast"></i> Online</button>
    </div>
    <input type="hidden" id="mode" name="mode" value="in_person">
    <div class="eh-field"><label for="title">Title</label><input id="title" name="title" class="eh-input" required><div class="eh-error" data-error-for="title"></div></div>
    <div class="eh-grid-2">
      <div class="eh-field"><label for="category">Type</label>
        <select id="category" name="category" class="eh-input"><option>Workshop</option><option>Seminar</option><option>Competition</option><option>Cultural</option><option>Volunteering</option></select></div>
      <div class="eh-field"><label for="length">Length</label>
        <select id="length" class="eh-input"><option value="60">1 hour</option><option value="90">1.5 hours</option><option value="120" selected>2 hours</option><option value="180">3 hours</option><option value="240">4 hours</option></select></div>
      <div class="eh-field"><label for="target_department">For</label>
        <select id="target_department" name="target_department" class="eh-input"><option value="">All departments</option><option>CSE</option><option>EEE</option><option>BBA</option></select></div>
      <div class="eh-field"><label for="seats" id="seats-label">Seats</label><input id="seats" name="seats" type="number" min="1" value="60" class="eh-input"><div class="eh-error" data-error-for="seats"></div></div>
      <div class="eh-field"><label for="target_sem_min">From semester</label><input id="target_sem_min" name="target_sem_min" type="number" min="1" max="12" value="1" class="eh-input"></div>
      <div class="eh-field"><label for="target_sem_max">To semester</label><input id="target_sem_max" name="target_sem_max" type="number" min="1" max="12" value="12" class="eh-input"><div class="eh-error" data-error-for="target_sem_max"></div></div>
    </div>
    <div class="eh-field"><label for="description">Description</label><textarea id="description" name="description" rows="2" class="eh-input"></textarea></div>
    <label class="eh-check"><input type="checkbox" id="has_guest" name="has_guest"> Outside guest speaker</label>
  </section>

  <section class="eh-tile eh-tile--blue eh-span-2 eh-stack" style="gap:14px">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <div><div class="eh-label">Step 2 · Best time</div><h2 class="eh-h3 mt-1" id="heat-title">When is your audience free?</h2></div>
      <button type="button" class="eh-btn eh-btn--sm" id="find">Find the best time</button>
    </div>
    <div class="eh-scroll-x"><div id="heat" class="eh-heat"></div></div>
    <div id="heat-note" class="small eh-muted">Uses every class routine of the chosen audience, skips weekends and exam days.</div>
    <div class="eh-row" id="slots"></div>
    <div class="eh-grid-2" style="grid-template-columns:repeat(3,minmax(0,1fr))">
      <div class="eh-field"><label for="event_date">Date</label><input id="event_date" name="event_date" type="date" class="eh-input"><div class="eh-error" data-error-for="event_date"></div></div>
      <div class="eh-field"><label for="start_time">Starts</label><input id="start_time" name="start_time" type="time" class="eh-input"><div class="eh-error" data-error-for="start_time"></div></div>
      <div class="eh-field"><label for="end_time">Ends</label><input id="end_time" name="end_time" type="time" class="eh-input"><div class="eh-error" data-error-for="end_time"></div></div>
    </div>
  </section>

  <section class="eh-tile eh-stack" style="gap:10px" id="online-tile" hidden>
    <div class="eh-label">Step 3 · Stream</div>
    <div class="eh-field"><label for="online_provider">How it is streamed</label>
      <select id="online_provider" name="online_provider" class="eh-input">
        <option value="youtube">YouTube live stream (free, any audience size)</option>
        <?php if (in_array('jitsi', online_providers_available(), true)): ?><option value="jitsi">Video call in EventHub (Jitsi)</option><?php endif; ?>
        <option value="link">Zoom / Google Meet / Teams link</option>
      </select><div class="eh-error" data-error-for="online_provider"></div></div>
    <div class="eh-field" id="meeting-field"><label for="meeting_url">Link (you can add it later)</label>
      <input id="meeting_url" name="meeting_url" type="url" class="eh-input" placeholder="https://www.youtube.com/live/…"><div class="eh-error" data-error-for="meeting_url"></div></div>
    <p class="small eh-muted m-0">Students with a place join from the online room in EventHub. Time spent watching counts towards their certificate.</p>
  </section>

  <section class="eh-tile eh-stack" style="gap:10px" id="room-tile">
    <div class="eh-label">Step 3 · Room</div>
    <div id="rooms" class="eh-stack" style="gap:8px"><p class="eh-empty">Pick a time to see free rooms.</p></div>
    <input type="hidden" id="venue_id" name="venue_id">
    <div class="eh-error" data-error-for="venue_id"></div>
  </section>

  <section class="eh-tile eh-tile--dark eh-stack" style="gap:10px">
    <div class="eh-label">Turnout forecast</div>
    <div class="eh-display" style="font-size:56px" id="rate">–</div>
    <div class="small eh-muted" id="rate-note"></div>
    <div class="eh-grid-2 mt-auto">
      <div style="padding:12px;border-radius:14px;background:var(--ink-2)"><div class="small eh-muted">Registration limit</div><b class="fs-4" id="limit">–</b></div>
      <div style="padding:12px;border-radius:14px;background:var(--ink-2)"><div class="small eh-muted">Expected in room</div><b class="fs-4" id="expected">–</b></div>
    </div>
  </section>

  <section class="eh-tile eh-stack" style="gap:12px">
    <div class="eh-label">Step 4 · Save and send</div>
    <div id="route" class="eh-stack" style="gap:10px"><p class="eh-empty">Save the draft to see who approves it.</p></div>
    <button type="submit" class="eh-btn eh-btn--dark" id="save">Save draft and hold the room</button>
    <button type="button" class="eh-btn eh-btn--blue" id="send" hidden>Send for approval</button>
  </section>
</form>
</main>
<?php page_footer(); ?>
