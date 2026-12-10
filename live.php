<?php
/**
 * Online workshop room - feature 11 (students with a place, and the organizer as host)
 * assets/js/live.js:
 *   GET  api/live.php?event_id=&after=        room state every 5 s (stream, window, chat, host: who is here)
 *   POST api/live.php {action:"beat"}         attendance while the stream plays / the call is joined
 *   POST api/live.php {action:"say"}          chat and questions
 *   POST api/live.php {action:"setup"}        host changes the stream
 *   GET  api/materials.php?event_id=          materials beside the stream (feature 9)
 */
require_once __DIR__ . '/includes/init.php';
require_role('student', 'organizer', 'admin');
$e = event_row((int)($_GET['event_id'] ?? 0));
if ($why = live_refusal($e, current_user())) {
    flash('danger', $why);
    redirect(home_for_role(user_role()));
}
$host = (int)$e['organizer_id'] === user_id();
page_header($e['title'] . ' · Live', '', ['live.js']);
?>
<main class="eh-main eh-bento" id="room" data-event-id="<?= (int)$e['event_id'] ?>" data-host="<?= $host ? '1' : '0' ?>">
  <section class="eh-tile eh-tile--dark eh-span-all d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="eh-label" id="phase">Online workshop</div>
      <h1 class="eh-h2 mt-1"><?= e($e['title']) ?></h1>
      <div class="small" style="color:#B8BCC8"><?= e($e['club_name']) ?> · <?= e(fmt_date($e['event_date'])) ?> · <?= e(fmt_time($e['start_time'])) ?>–<?= e(fmt_time($e['end_time'])) ?></div>
    </div>
    <div class="eh-row">
      <span class="eh-chip" id="watching" style="background:var(--ink-2)">–</span>
      <?php if (!$host): ?><span class="eh-chip" id="mine" style="background:var(--mint);color:var(--ink)">You: 0 min</span><?php endif; ?>
    </div>
  </section>

  <section class="eh-span-2 eh-stack" style="gap:12px">
    <div class="eh-stage" id="stage"><div class="eh-stage__msg"><div class="eh-skeleton" style="width:60%;opacity:.3"></div></div></div>
    <div class="small eh-muted" id="stage-note"></div>
  </section>

  <section class="eh-tile eh-stack" style="gap:10px">
    <h2 class="eh-h3">Chat and questions</h2>
    <div class="eh-chat" id="chat" aria-live="polite"></div>
    <form id="say" class="eh-stack" style="gap:8px" novalidate>
      <label for="body" class="visually-hidden">Message</label>
      <textarea id="body" rows="2" maxlength="500" class="eh-input" placeholder="Say something or ask the host"></textarea>
      <div class="d-flex justify-content-between align-items-center gap-2">
        <label class="eh-check small"><input type="checkbox" id="question"> It's a question</label>
        <button class="eh-btn eh-btn--sm eh-btn--dark" type="submit">Send</button>
      </div>
    </form>
  </section>

  <?php if ($host): ?>
  <form class="eh-tile eh-stack" id="setup" style="gap:10px" novalidate>
    <h2 class="eh-h3">Stream (host)</h2>
    <div class="eh-field"><label for="provider">How it is streamed</label>
      <select id="provider" class="eh-input"></select><div class="eh-error" data-error-for="online_provider"></div></div>
    <div class="eh-field" id="url-field"><label for="meeting_url" id="url-label">Link</label>
      <input id="meeting_url" class="eh-input" type="url"><div class="eh-error" data-error-for="meeting_url"></div></div>
    <div class="small eh-muted" id="provider-help"></div>
    <button class="eh-btn eh-btn--dark" type="submit">Save stream</button>
  </form>
  <section class="eh-tile eh-stack" style="gap:8px">
    <h2 class="eh-h3">Who is here</h2>
    <div id="people" class="small eh-stack" style="gap:6px"></div>
    <a class="small fw-semibold" href="<?= url('organizer/certificates.php?event_id=' . (int)$e['event_id']) ?>">Review certificates →</a>
  </section>
  <?php endif; ?>

  <section class="eh-tile eh-stack" style="gap:8px">
    <h2 class="eh-h3">Materials</h2>
    <div id="materials" class="eh-stack" style="gap:8px"></div>
    <?php if ($host): ?><a class="small fw-semibold" href="<?= url('organizer/materials.php?event_id=' . (int)$e['event_id']) ?>">Add materials →</a><?php endif; ?>
  </section>
</main>
<?php page_footer(); ?>
