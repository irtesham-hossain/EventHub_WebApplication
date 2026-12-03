<?php
/**
 * Admin setup page.
 *   Venues and approval rules  (owner: Irtesham Hossain)  assets/js/admin.js    -> api/venues.php, api/rules.php
 *   Class routines and exams   (owner: Maliha Rahman)     assets/js/routines.js -> api/routines.php
 */
require_once __DIR__ . '/../includes/init.php';
require_role('admin');
page_header('Setup', 'setup', ['admin.js', 'routines.js']);
?>
<main class="eh-main eh-bento">
  <section class="eh-tile eh-span-2 eh-stack">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h1 class="eh-h2">Venues</h1>
    </div>
    <div class="eh-scroll-x">
      <table class="eh-table" style="min-width:560px">
        <thead><tr><th>Name</th><th>Seats</th><th>Setup</th><th>Booked next 7 days</th><th>Status</th><th></th></tr></thead>
        <tbody id="venues"></tbody>
      </table>
    </div>
  </section>

  <form class="eh-tile eh-stack" id="venue-form" novalidate style="gap:12px">
    <h2 class="eh-h3" id="venue-form-title">Add a venue</h2>
    <input type="hidden" id="venue-id">
    <div class="eh-field"><label for="v-name">Name</label><input id="v-name" name="name" class="eh-input"><div class="eh-error" data-error-for="name"></div></div>
    <div class="eh-grid-2">
      <div class="eh-field"><label for="v-cap">Seats</label><input id="v-cap" name="capacity" type="number" class="eh-input"><div class="eh-error" data-error-for="capacity"></div></div>
      <div class="eh-field"><label for="v-buf">Setup minutes</label><input id="v-buf" name="buffer_min" type="number" value="15" class="eh-input"><div class="eh-error" data-error-for="buffer_min"></div></div>
    </div>
    <div class="eh-field"><label for="v-feat">Features</label><input id="v-feat" name="features" class="eh-input" placeholder="Projector, sound"></div>
    <label class="eh-check" id="v-active-row" hidden><input type="checkbox" id="v-active" name="is_active"> Active</label>
    <div class="eh-row"><button class="eh-btn eh-btn--dark" type="submit" id="venue-save">Add venue</button><button class="eh-btn" type="button" id="venue-cancel" hidden>Cancel</button></div>
  </form>

  <section class="eh-tile eh-tile--blue eh-stack" id="routines">
    <h2 class="eh-h3">Class routines and exams</h2>
    <div class="eh-display" style="font-size:48px" id="r-sessions">–</div>
    <div class="eh-muted" id="r-note"></div>
    <div id="r-exams" class="eh-stack" style="gap:8px"></div>
    <form id="exam-form" class="eh-stack" novalidate style="gap:8px">
      <div class="eh-field"><label for="ex-title">New exam period</label><input id="ex-title" name="title" class="eh-input" placeholder="Final exams"><div class="eh-error" data-error-for="title"></div></div>
      <div class="eh-grid-2">
        <div class="eh-field"><label for="ex-from">From</label><input id="ex-from" name="start_date" type="date" class="eh-input"><div class="eh-error" data-error-for="start_date"></div></div>
        <div class="eh-field"><label for="ex-to">To</label><input id="ex-to" name="end_date" type="date" class="eh-input"><div class="eh-error" data-error-for="end_date"></div></div>
      </div>
      <button class="eh-btn" type="submit">Add exam period</button>
    </form>
  </section>

  <form class="eh-tile eh-span-2 eh-stack" id="csv-form" novalidate style="gap:10px">
    <h2 class="eh-h3">Import class routines (CSV)</h2>
    <p class="small eh-muted m-0">Columns: section, department, semester, enrolled, day, start, end. Sections in the file are replaced; others are kept.</p>
    <label for="csv" class="visually-hidden">CSV</label>
    <textarea id="csv" name="csv" rows="4" class="eh-input" style="font-family:monospace;font-size:13px" placeholder="section,department,semester,enrolled,day,start,end&#10;CSE-3A,CSE,3,40,Sun,08:00,09:30"></textarea>
    <input type="file" id="csv-file" accept=".csv,text/csv" class="form-control">
    <div class="eh-error" data-error-for="csv"></div>
    <button class="eh-btn eh-btn--dark align-self-start" type="submit">Import</button>
  </form>

  <section class="eh-tile eh-tile--dark eh-span-all eh-stack">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <h2 class="eh-h3">Approval rules</h2><span class="small eh-muted">Change who approves without touching code</span>
    </div>
    <div id="rules" class="eh-bento" style="grid-template-columns:repeat(auto-fit,minmax(min(250px,100%),1fr));gap:10px"></div>
    <form id="rule-form" class="eh-row" novalidate>
      <input name="name" class="eh-input eh-input--dark" style="flex:2 1 200px;width:auto" placeholder="Rule name" aria-label="Rule name">
      <select name="field" class="eh-input eh-input--dark" style="flex:1 1 120px;width:auto" aria-label="Field"><option value="always">always</option><option value="has_guest">guest speaker</option><option value="seats">seats</option><option value="end_time">end time</option><option value="category">type</option></select>
      <select name="operator" class="eh-input eh-input--dark" style="flex:0 1 90px;width:auto" aria-label="Operator"><option value="always">–</option><option value="eq">=</option><option value="gte">≥</option><option value="gt">&gt;</option><option value="lte">≤</option><option value="lt">&lt;</option></select>
      <input name="value" class="eh-input eh-input--dark" style="flex:1 1 100px;width:auto" placeholder="Value" aria-label="Value">
      <select name="approver_type" class="eh-input eh-input--dark" style="flex:1 1 140px;width:auto" aria-label="Approver"><option value="advisor">Faculty advisor</option><option value="dosa">DoSA</option><option value="security">Security</option><option value="facilities">Facilities</option></select>
      <input name="step_order" type="number" value="3" class="eh-input eh-input--dark" style="flex:0 1 80px;width:auto" aria-label="Order">
      <input name="sla_hours" type="number" value="24" class="eh-input eh-input--dark" style="flex:0 1 90px;width:auto" aria-label="Deadline hours">
      <button class="eh-btn eh-btn--mint" type="submit">Add rule</button>
    </form>
    <div class="eh-error" id="rule-error"></div>
  </section>
</main>
<?php page_footer(); ?>
