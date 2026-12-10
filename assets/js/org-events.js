/* Organizer: my events (owner: Irtesham Hossain). */
const STATUS = {
    draft: ['Draft', ''], pending: ['Waiting for approval', 'eh-tag--blue'], approved: ['Approved', 'eh-tag--ok'],
    sent_back: ['Sent back', 'eh-tag--bad'], cancelled: ['Cancelled', 'eh-tag--dark'], completed: ['Completed', 'eh-tag--dark']
};
const WHO = { advisor: 'Faculty advisor', dosa: 'Student Activities', security: 'Security office', facilities: 'Facilities' };

document.addEventListener('DOMContentLoaded', () => {
    $('#people-close').addEventListener('click', () => $('#people').close());
    load();
});

async function load() {
    const box = $('#events');
    box.replaceChildren(...skeleton(3));
    try {
        const list = await Api.get('api/events.php?mine=1');
        box.replaceChildren(...(list.length ? list.map(card) : [h('p', { class: 'eh-empty' }, 'No events yet. Plan your first one.')]));
    } catch (e) { box.replaceChildren(h('p', {}, e.message)); }
}

function card(ev) {
    const [label, cls] = STATUS[ev.status];
    const base = document.body.dataset.baseUrl;
    const actions = [];
    if (['draft', 'sent_back'].includes(ev.status)) {
        actions.push(h('a', { class: 'eh-btn eh-btn--sm', href: base + '/organizer/plan.php?id=' + ev.event_id }, 'Edit'));
        actions.push(h('button', { class: 'eh-btn eh-btn--sm eh-btn--dark', onclick: (e) => submit(ev, e.target) }, 'Send for approval'));
    }
    if (['approved', 'completed'].includes(ev.status)) {
        actions.push(h('button', { class: 'eh-btn eh-btn--sm', onclick: () => people(ev) }, 'Registrations'));
        actions.push(h('a', { class: 'eh-btn eh-btn--sm', href: base + '/organizer/certificates.php?event_id=' + ev.event_id }, 'Certificates'));
    }
    if (ev.status !== 'cancelled') {
        actions.push(h('a', { class: 'eh-btn eh-btn--sm', href: base + '/organizer/materials.php?event_id=' + ev.event_id }, 'Materials'));
    }
    if (ev.mode === 'online' && ['approved', 'completed'].includes(ev.status)) {
        actions.push(h('a', { class: 'eh-btn eh-btn--sm eh-btn--mint', href: base + '/live.php?event_id=' + ev.event_id }, 'Online room'));
    }
    if (ev.status === 'approved') {
        actions.push(h('button', { class: 'eh-btn eh-btn--sm', onclick: (e) => refresh(ev, e.target) }, 'Recalculate forecast'));
        actions.push(h('a', { class: 'eh-btn eh-btn--sm', href: base + '/organizer/roster.php?event_id=' + ev.event_id }, 'Volunteers'));
        actions.push(h('a', { class: 'eh-btn eh-btn--sm eh-btn--blue', href: base + '/organizer/screen.php?event_id=' + ev.event_id }, 'Check-in screen'));
    }
    if (!['cancelled', 'completed'].includes(ev.status)) {
        actions.push(h('button', { class: 'eh-btn eh-btn--sm', onclick: () => cancel(ev) }, 'Cancel event'));
    }
    const back = ev.route.find((s) => s.status === 'sent_back');
    return h('article', { class: 'eh-tile eh-card' + (ev.status === 'approved' ? ' eh-tile--outline' : '') },
        h('div', { class: 'd-flex justify-content-between gap-2' }, h('span', { class: 'eh-tag ' + cls }, label),
            h('span', { class: 'd-flex gap-1' }, ev.mode === 'online' ? h('span', { class: 'eh-tag eh-tag--blue' }, 'Online') : null, h('span', { class: 'eh-tag' }, ev.category))),
        h('h2', { class: 'h5 fw-bold m-0' }, ev.title),
        h('div', { class: 'small eh-muted' }, ev.date_label + ' · ' + ev.time + ' · ' + (ev.venue || 'No room')),
        h('div', { class: 'eh-row small' },
            h('span', { class: 'eh-chip' }, ev.counts.registered + ' / ' + ev.reg_limit + ' registered'),
            ev.counts.waitlisted ? h('span', { class: 'eh-chip' }, ev.counts.waitlisted + ' waiting') : null,
            h('span', { class: 'eh-chip' }, Math.round(ev.forecast_rate * 100) + '% expected to come')),
        ev.route.length ? h('div', { class: 'eh-stack', style: 'gap:6px' }, ...ev.route.map((s, i) => h('div', { class: 'eh-step' },
            h('span', { class: 'eh-step__n ' + ({ approved: 'is-done', pending: 'is-now', sent_back: 'is-back' }[s.status] || '') }, s.status === 'approved' ? '✓' : String(i + 1)),
            h('span', {}, h('b', {}, WHO[s.approver_type]), h('br'), h('span', { class: 'small eh-muted' },
                s.status === 'pending' ? 'Deciding now' : s.status.replace('_', ' '))))))
            : null,
        back && back.note ? h('div', { class: 'eh-alert eh-alert--danger' }, 'Note: ' + back.note) : null,
        h('div', { class: 'eh-row mt-auto' }, ...actions));
}

async function submit(ev, btn) {
    btn.disabled = true;
    try {
        const r = await Api.post('api/approvals.php', { action: 'submit', event_id: ev.event_id });
        toast('success', 'Sent. Route: ' + r.route.map((s) => WHO[s.approver_type]).join(' → '));
        load();
    } catch (e) { toast('danger', e.message); btn.disabled = false; }
}

async function cancel(ev) {
    if (!confirm('Cancel "' + ev.title + '"? Registered students are told, and the room is freed.')) return;
    try { toast('success', (await Api.del('api/events.php?id=' + ev.event_id)).message); load(); }
    catch (e) { toast('danger', e.message); }
}

async function refresh(ev, btn) {
    btn.disabled = true;
    try {
        const f = await Api.post('api/registrations.php', { action: 'refresh', event_id: ev.event_id });
        toast('info', 'Show-up rate ' + Math.round(f.rate * 100) + '% (' + f.source + '). Limit ' + f.limit + '. Promoted ' + f.promoted + ' from the waitlist.');
        load();
    } catch (e) { toast('danger', e.message); btn.disabled = false; }
}

async function people(ev) {
    $('#people-title').textContent = ev.title;
    $('#people-rows').replaceChildren();
    $('#people').showModal();
    try {
        const r = await Api.get('api/registrations.php?event_id=' + ev.event_id);
        $('#people-counts').replaceChildren(h('span', { class: 'eh-chip' }, r.counts.registered + ' registered'),
            h('span', { class: 'eh-chip' }, r.counts.waitlisted + ' waitlisted'), h('span', { class: 'eh-chip' }, r.counts.checked_in + ' checked in'));
        $('#people-rows').replaceChildren(...r.people.map((p) => h('tr', {}, h('td', {}, p.name), h('td', {}, p.department || ''),
            h('td', {}, p.status), h('td', {}, Number(p.checked_in) ? '✓' : ''))));
    } catch (e) { toast('danger', e.message); }
}
