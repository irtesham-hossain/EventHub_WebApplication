/* Browse events (owner: Maliha Rahman). Filters re-query the API and redraw the list. */
const CATS = ['All', 'Workshop', 'Seminar', 'Competition', 'Cultural', 'Volunteering'];
let state = { cat: 'All', q: '', free: false };
let timer = null;

document.addEventListener('DOMContentLoaded', () => {
    drawCats();
    $('#free-only').addEventListener('change', (e) => { state.free = e.target.checked; load(); });
    $('#q').addEventListener('input', (e) => { state.q = e.target.value; clearTimeout(timer); timer = setTimeout(load, 300); });
    $('#shift-close').addEventListener('click', () => $('#shift-dialog').close());
    load();
});

function drawCats() {
    $('#cats').replaceChildren(...CATS.map((c) => h('button', {
        type: 'button', class: 'eh-filter' + (state.cat === c ? ' is-on' : ''), 'aria-pressed': state.cat === c ? 'true' : 'false',
        onclick: () => { state.cat = c; drawCats(); load(); }
    }, c)));
}

async function load() {
    const list = $('#list');
    list.replaceChildren(...skeleton(3));
    const params = new URLSearchParams();
    if (state.cat !== 'All') params.set('category', state.cat);
    if (state.q) params.set('q', state.q);
    if (state.free) params.set('free', '1');
    try {
        const events = await Api.get('api/events.php?' + params);
        list.replaceChildren(...(events.length ? events.map(card) : [h('p', { class: 'eh-empty' }, 'No events match.')]));
    } catch (e) { list.replaceChildren(h('p', { class: 'eh-empty' }, e.message)); }
}

function card(ev) {
    const pct = Math.min(100, Math.round(ev.registered / ev.limit * 100));
    const barColor = ev.full ? '#0D0D0D' : (ev.left <= 10 ? '#FF6B1A' : '#2541F4');
    let action;
    if (ev.my_status) {
        action = h('button', { class: 'eh-btn', onclick: () => cancel(ev) }, ev.my_status === 'registered' ? 'Cancel my place' : 'Leave waitlist');
    } else {
        action = h('button', { class: 'eh-btn ' + (ev.full ? '' : 'eh-btn--dark'), onclick: (e) => register(ev, e.target) }, ev.full ? 'Join waitlist' : 'Register');
    }
    return h('article', { class: 'eh-tile eh-card' },
        h('div', { class: 'd-flex justify-content-between align-items-start gap-2' },
            h('div', { class: 'eh-date' }, ev.day, h('small', {}, ' ' + ev.month)),
            h('span', { class: 'd-flex gap-1' }, ev.online ? h('span', { class: 'eh-tag eh-tag--blue' }, 'Online') : null, h('span', { class: 'eh-tag' }, ev.category))),
        h('h3', { class: 'h5 fw-bold m-0' }, ev.title),
        h('div', { class: 'small eh-muted' }, ev.time + ' · ' + ev.venue + ' · ' + ev.club),
        ev.fits ? h('div', { class: 'small fw-semibold', style: 'color:#15803D' }, '✓ You have no class at this time')
                : h('div', { class: 'small eh-muted' }, 'Clashes with one of your classes'),
        h('div', { class: 'eh-bar', role: 'img', 'aria-label': pct + '% of places taken' }, h('span', { style: 'width:' + pct + '%;background:' + barColor })),
        h('div', { class: 'small fw-semibold eh-muted' }, seatText(ev)),
        ev.has_shifts ? h('button', { class: 'eh-btn eh-btn--sm eh-btn--mint', onclick: () => openShifts(ev) }, 'Volunteer for a shift') : null,
        ev.my_status === 'registered' && (ev.online || ev.materials)
            ? h('div', { class: 'eh-row' },
                ev.online ? h('a', { class: 'eh-btn eh-btn--sm eh-btn--blue', href: document.body.dataset.baseUrl + '/live.php?event_id=' + ev.event_id }, icon('play-circle'), ' Online room') : null,
                ev.materials ? h('a', { class: 'eh-btn eh-btn--sm', href: document.body.dataset.baseUrl + '/student/workshops.php?event_id=' + ev.event_id }, icon('folder2-open'), ' Materials (' + ev.materials + ')') : null)
            : null,
        action);
}

async function register(ev, btn) {
    btn.disabled = true;
    try {
        const r = await Api.post('api/registrations.php', { event_id: ev.event_id });
        toast('success', r.status === 'registered' ? 'Registered for ' + ev.title + '.' : 'Full: you are #' + r.position + ' on the waitlist.');
        load();
    } catch (e) { toast('danger', e.message); btn.disabled = false; }
}

async function cancel(ev) {
    if (!confirm('Give up your place at "' + ev.title + '"?')) return;
    try { await Api.del('api/registrations.php?event_id=' + ev.event_id); toast('success', 'Done.'); load(); }
    catch (e) { toast('danger', e.message); }
}

// ---- volunteer shifts (feature 4) ----
async function openShifts(ev) {
    $('#shift-title').textContent = 'Shifts: ' + ev.title;
    const box = $('#shift-list');
    box.replaceChildren(...skeleton(3));
    $('#shift-dialog').showModal();
    try { drawShifts((await Api.get('api/roster.php?event_id=' + ev.event_id)).shifts); }
    catch (e) { box.replaceChildren(h('p', {}, e.message)); }
}

function drawShifts(shifts) {
    $('#shift-list').replaceChildren(...shifts.map((s) => {
        const cb = h('input', { type: 'checkbox', checked: s.offered });
        cb.addEventListener('change', async () => {
            try { drawShifts((await Api.post('api/roster.php', { action: 'offer', shift_id: s.shift_id, available: cb.checked })).shifts); }
            catch (e) { toast('danger', e.message); cb.checked = !cb.checked; }
        });
        return h('label', { class: 'eh-check eh-tile', style: 'padding:12px 14px;background:#EEF0F5' }, cb,
            h('span', {}, h('b', {}, s.time), ' · ' + s.task + ' (' + s.needed + ' needed)'),
            s.assigned ? h('span', { class: 'eh-tag eh-tag--ok ms-auto' }, 'Assigned') : null);
    }));
}
