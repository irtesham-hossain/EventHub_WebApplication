/* Student home (owner: Md. Noman Paloan). Loads five independent tiles from the API. */
document.addEventListener('DOMContentLoaded', () => {
    loadNext();
    loadRecord();
    loadWeek();
    loadRecs();
    loadNotes();
    $('#checkin-form').addEventListener('submit', checkIn);
});

const CAT_COLORS = { Workshop: '#0D0D0D', Seminar: '#2541F4', Volunteering: '#8FA0FF', Competition: '#4B5563', Cultural: '#FF9A5C' };

// ---- next event (feature 5) ----
async function loadNext() {
    const box = $('#next-event');
    try {
        const mine = await Api.get('api/registrations.php?mine=1');
        const next = mine.find((e) => e.my_status === 'registered') || mine[0];
        if (!next) {
            box.replaceChildren(h('div', { class: 'eh-label' }, 'Nothing booked yet'),
                h('h1', { class: 'eh-h1 my-3' }, 'Find something to join'),
                h('a', { class: 'eh-btn eh-btn--mint', href: document.body.dataset.baseUrl + '/student/events.php' }, 'Browse events'));
            return;
        }
        box.replaceChildren(
            h('div', { class: 'eh-watermark', 'aria-hidden': 'true' }, next.day),
            h('div', { class: 'eh-label' }, next.my_status === 'registered' ? 'Next up · you are registered' : 'Next up · ' + seatText(next)),
            h('h1', { class: 'eh-h1 my-3', style: 'max-width:560px;position:relative' }, next.title),
            h('div', { class: 'eh-row', style: 'position:relative' },
                h('span', { class: 'eh-chip' }, next.month), h('span', { class: 'eh-chip' }, next.time),
                h('span', { class: 'eh-chip' }, next.venue),
                next.online && next.my_status === 'registered' ? h('a', { class: 'eh-btn eh-btn--mint eh-btn--sm', href: document.body.dataset.baseUrl + '/live.php?event_id=' + next.event_id }, 'Join online room') : null,
                next.checkin_open ? h('span', { class: 'eh-chip', style: 'background:#FF6B1A;color:#0D0D0D' }, 'Check-in is open') : null,
                h('button', { class: 'eh-btn eh-btn--ghost eh-btn--sm', onclick: () => cancel(next) }, 'Cancel my place'))
        );
    } catch (e) { box.replaceChildren(h('p', {}, e.message)); }
}

async function cancel(ev) {
    if (!confirm('Give up your place at "' + ev.title + '"?')) return;
    try {
        const r = await Api.del('api/registrations.php?event_id=' + ev.event_id);
        toast('success', r.promoted ? 'Cancelled. Your place went to the next person on the waitlist.' : 'Cancelled.');
        loadNext(); loadWeek(); loadRecs();
    } catch (e) { toast('danger', e.message); }
}

// ---- check in (feature 6) ----
async function checkIn(event) {
    event.preventDefault();
    const out = $('#checkin-result');
    const input = $('#code');
    out.textContent = 'Checking…';
    try {
        const r = await Api.post('api/checkin.php', { action: 'code', code: input.value });
        out.textContent = '✓ Checked in to ' + r.title + '. Your certificate comes when the event ends.';
        out.style.color = '#B6F0CF';
        input.value = '';
        loadNext();
    } catch (e) {
        out.textContent = e.message;
        out.style.color = '#FECACA';
    }
}

// ---- verified hours (feature 7) ----
async function loadRecord() {
    try {
        const r = await Api.get('api/records.php');
        $('#hours').textContent = r.counted_hours;
        const used = r.categories.filter((c) => c.counted > 0);
        $('#hours-bar').replaceChildren(...(used.length ? used.map((c) => h('span', { style: 'flex:' + c.counted + ';background:' + CAT_COLORS[c.name] }))
            : [h('span', { style: 'flex:1;background:rgba(13,13,13,.1)' })]));
        $('#hours-legend').replaceChildren(...used.map((c) => h('span', {}, h('i', { style: 'background:' + CAT_COLORS[c.name] }), c.name + ' ' + c.counted)));
    } catch (e) { $('#hours').textContent = '–'; }
}

// ---- your week (feature 3) ----
async function loadWeek() {
    const grid = $('#week');
    try {
        const w = await Api.get('api/timefinder.php?week=1');
        grid.style.gridTemplateColumns = '44px repeat(' + w.hours.length + ', minmax(26px, 1fr))';
        const colors = { class: '#D9DCE3', free: '#B6F0CF', event: '#2541F4' };
        grid.replaceChildren(h('span'), ...w.hours.map((x) => h('span', { class: 'text-center eh-muted' }, x)),
            ...w.rows.flatMap((row) => [h('b', {}, row.day),
                ...row.cells.map((c) => h('span', { class: 'eh-heat__cell', title: c, style: 'background:' + colors[c] }))]));
    } catch (e) { grid.replaceChildren(h('p', { class: 'eh-empty' }, e.message)); }
}

// ---- picked for you (feature 8) ----
async function loadRecs() {
    const box = $('#recs');
    box.replaceChildren(...skeleton(2));
    try {
        const list = await Api.get('api/recommend.php?limit=3');
        if (!list.length) { box.replaceChildren(h('p', { class: 'eh-empty' }, 'No new events for you right now.')); return; }
        box.replaceChildren(...list.map((ev, i) => recCard(ev, i === 0)));
    } catch (e) { box.replaceChildren(h('p', { class: 'eh-empty' }, e.message)); }
}

function recCard(ev, top) {
    const btn = h('button', { class: 'eh-btn ' + (ev.full ? '' : 'eh-btn--dark') }, ev.full ? 'Join waitlist' : 'Register');
    btn.addEventListener('click', async () => {
        btn.disabled = true;
        try {
            const r = await Api.post('api/registrations.php', { event_id: ev.event_id });
            toast('success', r.status === 'registered' ? 'You are registered for ' + ev.title + '.' : 'You are #' + r.position + ' on the waitlist.');
            loadRecs(); loadNext(); loadWeek();
        } catch (e) { toast('danger', e.message); btn.disabled = false; }
    });
    return h('article', { class: 'eh-tile eh-card' + (top ? ' eh-tile--outline' : '') },
        h('div', { class: 'd-flex justify-content-between align-items-start' },
            h('div', { class: 'eh-date' }, ev.day, h('small', {}, ' ' + ev.month)),
            top ? h('span', { class: 'eh-tag eh-tag--suggest' }, 'Top pick') : h('span', { class: 'eh-tag' }, ev.category)),
        h('h3', { class: 'h5 fw-bold m-0' }, ev.title),
        h('div', { class: 'small eh-muted' }, ev.time + ' · ' + ev.venue + ' · ' + ev.club),
        h('div', { class: 'small fw-semibold', style: 'color:' + (ev.fits ? '#15803D' : '#4B5563') }, ev.reason),
        h('div', { class: 'small eh-muted' }, seatText(ev)),
        btn);
}

// ---- notifications ----
async function loadNotes() {
    const box = $('#notes');
    try {
        const n = await Api.get('api/notifications.php');
        if (!n.items.length) { box.replaceChildren(h('p', { class: 'eh-empty' }, 'Nothing new.')); return; }
        box.replaceChildren(...n.items.slice(0, 4).map((i) => h('p', { class: 'mb-2', style: Number(i.is_read) ? 'color:#4B5563' : 'font-weight:600' }, i.message)),
            h('button', { class: 'eh-btn eh-btn--sm', onclick: async () => { await Api.post('api/notifications.php', { action: 'read' }); loadNotes(); } }, 'Mark all read'));
    } catch (e) { box.textContent = e.message; }
}
