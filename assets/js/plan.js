/* ==========================================================================
   Organizer: plan an event (owner: Maliha Rahman)
   DOM manipulation + REST consumption. Each step asks a different API and
   redraws only its own tile; nothing reloads until the organizer leaves.
   ========================================================================== */
const WHO = { advisor: 'Faculty advisor', dosa: 'Student Activities (DoSA)', security: 'Security office', facilities: 'Facilities office' };
let eventId = 0;
let roomTimer = null;
let forecastTimer = null;

document.addEventListener('DOMContentLoaded', async () => {
    const form = $('#plan');
    eventId = Number(form.dataset.eventId) || 0;
    $('#find').addEventListener('click', findTimes);
    ['event_date', 'start_time', 'end_time', 'seats'].forEach((id) => $('#' + id).addEventListener('input', () => { clearTimeout(roomTimer); roomTimer = setTimeout(loadRooms, 350); }));
    ['category', 'seats'].forEach((id) => $('#' + id).addEventListener('input', () => { clearTimeout(forecastTimer); forecastTimer = setTimeout(loadForecast, 300); }));
    $('#length').addEventListener('change', () => {
        if ($('#start_time').value) { $('#end_time').value = addMinutes($('#start_time').value, Number($('#length').value)); loadRooms(); }
    });
    form.addEventListener('submit', save);
    $$('[data-mode]').forEach((b) => b.addEventListener('click', () => { setMode(b.dataset.mode); findTimes(); }));
    $('#online_provider').addEventListener('change', providerChanged);
    $('#send').addEventListener('click', send);
    if (eventId) await loadExisting();
    loadForecast();
    findTimes();
});

// ---- in person or online (feature 11) ----
const isOnline = () => $('#mode').value === 'online';

function setMode(mode) {
    $('#mode').value = mode;
    $$('[data-mode]').forEach((b) => { const on = b.dataset.mode === mode; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on); });
    $('#room-tile').hidden = mode === 'online';
    $('#online-tile').hidden = mode !== 'online';
    $('#seats-label').textContent = mode === 'online' ? 'Places' : 'Seats';
    $('#save').textContent = mode === 'online' ? 'Save draft' : 'Save draft and hold the room';
    if (mode === 'in_person') loadRooms();
}

function providerChanged() {
    const p = $('#online_provider').value;
    $('#meeting-field').hidden = p === 'jitsi';
    $('#meeting_url').placeholder = p === 'youtube' ? 'https://www.youtube.com/live/…' : 'https://meet.google.com/…';
}

function addMinutes(t, m) {
    const [hh, mm] = t.split(':').map(Number);
    const total = Math.min(23 * 60 + 59, hh * 60 + mm + m);
    return String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
}

// ---- edit mode ----
async function loadExisting() {
    try {
        const ev = await Api.get('api/events.php?id=' + eventId);
        $('#plan-title').textContent = 'Edit: ' + ev.title;
        ['title', 'category', 'description', 'seats', 'event_date', 'start_time', 'end_time', 'target_sem_min', 'target_sem_max'].forEach((k) => { $('#' + k).value = ev[k] ?? ''; });
        $('#target_department').value = ev.target_department || '';
        $('#has_guest').checked = ev.has_guest;
        $('#venue_id').value = ev.venue_id || '';
        $('#online_provider').value = ev.online_provider || 'youtube';
        $('#meeting_url').value = ev.meeting_url || '';
        providerChanged();
        setMode(ev.mode || 'in_person');
        await loadRooms();
        await loadRoute();
    } catch (e) { toast('danger', e.message); }
}

// ---- step 2: best time (feature 3) ----
async function findTimes() {
    const p = new URLSearchParams({
        dept: $('#target_department').value, sem_min: $('#target_sem_min').value, sem_max: $('#target_sem_max').value,
        length_min: $('#length').value, seats: $('#seats').value || 1, exclude: eventId
    });
    if (isOnline()) p.set('online', '1');
    $('#slots').replaceChildren(h('span', { class: 'small' }, 'Searching class routines…'));
    try {
        const r = await Api.get('api/timefinder.php?' + p);
        $('#heat-title').textContent = 'When are ' + r.total + ' target students free?';
        $('#heat-note').textContent = r.sections + ' sections checked · searched ' + r.searched.from + ' to ' + r.searched.to
            + (r.exams.length ? ' · left out: ' + r.exams.join(', ') : '') + ' · weekends skipped';
        drawHeat(r);
        $('#slots').replaceChildren(...r.suggestions.map((s, i) => h('button', {
            type: 'button', class: 'eh-btn eh-btn--sm', style: i === 0 ? 'background:#fff' : 'background:rgba(255,255,255,.14);color:#fff;border-color:transparent',
            onclick: (e) => pickSlot(s, e.currentTarget)
        }, h('span', { class: 'text-start' }, h('b', {}, s.label), h('br'), h('small', {}, s.pct + '% free · ' + s.free + ' students · ' + s.room.name)))));
        if (!r.suggestions.length) $('#slots').replaceChildren(h('span', { class: 'small' }, 'No free slot with a room in the next two weeks. Try a shorter event or fewer seats.'));
    } catch (e) { $('#slots').replaceChildren(h('span', { class: 'small' }, e.message)); }
}

function drawHeat(r) {
    const grid = $('#heat');
    grid.style.gridTemplateColumns = '40px repeat(' + r.hours.length + ', minmax(30px, 1fr))';
    grid.replaceChildren(h('span'), ...r.hours.map((x) => h('span', { class: 'text-center', style: 'color:#DCE2FF' }, x)),
        ...r.heat.flatMap((row) => [h('b', {}, row.day), ...row.cells.map((pct) => h('span', {
            class: 'eh-heat__cell', title: row.day + ': ' + pct + '% free',
            style: 'background:rgba(255,255,255,' + (0.08 + pct / 100 * 0.85).toFixed(2) + ')'
        }))]));
}

function pickSlot(s, btn) {
    $$('#slots button').forEach((b) => { b.style.background = 'rgba(255,255,255,.14)'; b.style.color = '#fff'; b.style.borderColor = 'transparent'; });
    btn.style.background = '#fff'; btn.style.color = '#0D0D0D';
    $('#event_date').value = s.date;
    $('#start_time').value = s.start;
    $('#end_time').value = s.end;
    if (!isOnline()) $('#venue_id').value = s.room.venue_id;
    loadRooms();
}

// ---- step 3: rooms (feature 2) ----
async function loadRooms() {
    const d = $('#event_date').value, s = $('#start_time').value, e = $('#end_time').value;
    const box = $('#rooms');
    if (!d || !s || !e || isOnline()) return;
    try {
        const rooms = await Api.get('api/venues.php?suggest=1&' + new URLSearchParams({ date: d, start: s, end: e, seats: $('#seats').value || 1, exclude: eventId }));
        const chosen = Number($('#venue_id').value);
        const usable = rooms.filter((r) => r.status === 'best' || r.status === 'free');
        if (!usable.some((r) => r.venue_id === chosen)) $('#venue_id').value = usable.length ? usable[0].venue_id : '';
        box.replaceChildren(...rooms.slice(0, 6).map((r) => roomButton(r)));
    } catch (err) { box.replaceChildren(h('p', { class: 'eh-error' }, err.message)); }
}

function roomButton(r) {
    const usable = r.status === 'best' || r.status === 'free';
    const selected = usable && Number($('#venue_id').value) === r.venue_id;
    const note = { best: 'Best fit', free: 'Free', too_small: 'Too small', clash: 'Taken: ' + r.clash }[r.status];
    return h('button', {
        type: 'button', disabled: !usable, 'aria-pressed': selected ? 'true' : 'false',
        class: 'eh-btn text-start justify-content-between', style: selected ? 'background:#B6F0CF;border-color:#0D0D0D' : 'border-color:#E5E7EB',
        onclick: () => { $('#venue_id').value = r.venue_id; loadRooms(); }
    }, h('span', {}, h('b', {}, r.name), h('br'), h('small', { class: 'fw-normal' }, r.capacity + ' seats · ' + r.buffer_min + ' min setup kept clear')),
        h('span', { class: 'eh-tag ' + (r.status === 'best' ? 'eh-tag--dark' : '') }, note));
}

// ---- turnout forecast (feature 5) ----
async function loadForecast() {
    try {
        const f = await Api.get('api/registrations.php?forecast=1&' + new URLSearchParams({ category: $('#category').value, seats: $('#seats').value || 1 }));
        $('#rate').textContent = Math.round(f.rate * 100) + '%';
        $('#rate-note').textContent = f.events ? 'of registered students came, from ' + f.events + ' past events (' + f.source + ')' : 'no history yet, using the default rate';
        $('#limit').textContent = f.limit;
        $('#expected').textContent = '~' + f.expected + ' / ' + f.seats;
    } catch (e) { $('#rate-note').textContent = e.message; }
}

// ---- step 4: save and send (features 2 and 1) ----
async function save(event) {
    event.preventDefault();
    const form = $('#plan');
    const body = formData(form);
    showErrors(form, {});
    $('#save').disabled = true;
    try {
        const ev = eventId ? await Api.put('api/events.php?id=' + eventId, body) : await Api.post('api/events.php', body);
        eventId = ev.event_id;
        form.dataset.eventId = eventId;
        history.replaceState(null, '', '?id=' + eventId);
        toast('success', ev.mode === 'online' ? 'Draft saved. Online events need no room.' : 'Draft saved. ' + ev.venue + ' is held for you.');
        await loadRoute();
    } catch (e) {
        showErrors(form, e.errors);
        toast('danger', e.message);
        if (e.status === 409 && e.data && e.data.rooms) $('#rooms').replaceChildren(...e.data.rooms.slice(0, 6).map(roomButton));
    } finally { $('#save').disabled = false; }
}

async function loadRoute() {
    if (!eventId) return;
    const r = await Api.get('api/approvals.php?preview=' + eventId);
    $('#route').replaceChildren(...r.route.map((s, i) => h('div', { class: 'eh-step' },
        h('span', { class: 'eh-step__n is-now' }, String(i + 1)),
        h('span', {}, h('b', {}, WHO[s.approver_type]), h('br'), h('small', { class: 'eh-muted' }, s.reason + ' · ' + s.sla_hours + ' h')))),
        ...r.problems.map((p) => h('div', { class: 'eh-alert eh-alert--danger' }, p)));
    $('#send').hidden = false;
    $('#send').disabled = r.problems.length > 0;
}

async function send() {
    $('#send').disabled = true;
    try {
        await Api.post('api/approvals.php', { action: 'submit', event_id: eventId });
        toast('success', 'Sent for approval.');
        setTimeout(() => { location.href = document.body.dataset.baseUrl + '/organizer/events.php'; }, 700);
    } catch (e) { toast('danger', e.message); $('#send').disabled = false; }
}
