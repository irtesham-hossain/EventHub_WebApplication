<?php
/**
 * Organizer: workshop materials - feature 9
 * assets/js/org-materials.js calls
 *   GET    api/materials.php?event_id=      list with download counts
 *   POST   api/materials.php                upload a file or add a link (multipart form)
 *   PUT    api/materials.php?id=            change who can open it
 *   DELETE api/materials.php?id=            remove it
 */
require_once __DIR__ . '/../includes/init.php';
require_role('organizer');
$s = db()->prepare("SELECT event_id, title, event_date, mode FROM events WHERE organizer_id = ? AND status <> 'cancelled'
                    ORDER BY (event_date < ?), ABS(DATEDIFF(event_date, ?))");
$s->execute([user_id(), date('Y-m-d'), date('Y-m-d')]);
$events = $s->fetchAll();
$selected = (int)($_GET['event_id'] ?? ($events[0]['event_id'] ?? 0));
page_header('Materials', 'materials', ['org-materials.js']);
?>
<main class="eh-main eh-stack">
  <section class="eh-tile eh-tile--dark d-flex flex-wrap justify-content-between align-items-end gap-3">
    <div>
      <div class="eh-label">Slides, handouts, code, recordings</div>
      <h1 class="eh-h1 mt-1">Workshop materials</h1>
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
  <?php if (!$events): ?><p class="eh-empty">No events yet. Plan one first.</p><?php else: ?>
  <div class="eh-bento">
    <form id="add" class="eh-tile eh-stack" style="gap:12px" novalidate>
      <h2 class="eh-h3">Add material</h2>
      <div class="eh-seg" role="group" aria-label="File or link">
        <button type="button" class="is-on" data-kind="file" aria-pressed="true"><i class="bi bi-upload"></i> File</button>
        <button type="button" data-kind="link" aria-pressed="false"><i class="bi bi-link-45deg"></i> Link</button>
      </div>
      <input type="hidden" name="kind" id="kind" value="file">
      <div class="eh-field" id="file-field">
        <label for="file">File</label>
        <label class="eh-drop" id="drop" for="file"><i class="bi bi-cloud-arrow-up fs-3 d-block"></i><span id="drop-text">Choose a file or drop it here</span></label>
        <input id="file" name="file" type="file" class="visually-hidden">
        <div class="small eh-muted" id="limits"></div>
        <div class="eh-error" data-error-for="file"></div>
      </div>
      <div class="eh-field" id="url-field" hidden>
        <label for="url">Link</label>
        <input id="url" name="url" type="url" class="eh-input" placeholder="https://github.com/club/workshop-code">
        <div class="eh-error" data-error-for="url"></div>
      </div>
      <div class="eh-field">
        <label for="title">Title</label>
        <input id="title" name="title" class="eh-input" maxlength="150" placeholder="Day 1 slides">
        <div class="eh-error" data-error-for="title"></div>
      </div>
      <div class="eh-field">
        <label for="visibility">Who can open it</label>
        <select id="visibility" name="visibility" class="eh-input">
          <option value="registered">Everyone with a place (before and after)</option>
          <option value="attended">Only people who attended (solutions, recording)</option>
        </select>
      </div>
      <button class="eh-btn eh-btn--dark" type="submit" id="save"><i class="bi bi-plus-lg"></i> Add</button>
      <div class="small eh-muted">Students are notified when something new is added to an approved event.</div>
    </form>
    <section class="eh-tile eh-span-2 eh-stack" style="gap:10px">
      <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2">
        <h2 class="eh-h3" id="list-title">Materials</h2><span class="small eh-muted" id="list-note"></span>
      </div>
      <div id="list" class="eh-stack" style="gap:8px" aria-live="polite"></div>
    </section>
  </div>
  <?php endif; ?>
</main>
<?php page_footer(); ?>
