/* Organizer: volunteer roster (owner: Maliha Rahman). */
document.addEventListener('DOMContentLoaded', () => {
    if (!$('#event').value) return;
    $('#event').addEventListener('change', load);
    $('#auto').addEventListener('click', auto);
    $('#shift-form').addEventListener('submit', addShift);
    load();
});

const eventId = () => Number($('#event').value);

async function load() {
    try { draw(await Api.get('api/roster.php?event_id=' + eventId())); }
    catch (e) { toast('danger', e.message); }
}

function draw(r) {
    $('#filled').textContent = r.filled + ' / ' + r.needed;
    $('#spread').textContent = r.spread ? r.spread[0] + '–' + r.spread[1] + ' h' : '–';
    $('#shifts').replaceChildren(...(r.shifts.length ? r.shifts.map((s) => {
        const open = s.needed - s.assigned.length;
        return h('article', { class: 'eh-tile eh-card' },
            h('div', { class: 'd-flex justify-content-between align-items-center' }, h('b', { class: 'eh-h3', style: 'font-size:16px' }, s.time),
                h('span', { class: 'eh-tag ' + (s.hard ? 'eh-tag--dark' : 'eh-tag--ok') }, s.hard ? 'Hard to fill' : 'Easy')),
            h('div', { class: 'fw-semibold' }, s.task),
            h('div', { class: 'small eh-muted' }, 'Needs ' + s.needed + ' · ' + s.available + ' available'),
            h('div', { class: 'eh-row', style: 'gap:6px' }, ...s.assigned.map((p) => h('span', { class: 'eh-chip' }, p.name)),
                open > 0 ? h('span', { class: 'eh-chip', style: 'background:#FFE7D6;color:#9A3412' }, open + ' open') : null),
            h('button', { class: 'eh-btn eh-btn--sm', onclick: () => removeShift(s) }, 'Remove shift'));
    }) : [h('p', { class: 'eh-empty' }, 'No shifts yet. Add one below.')]));
    const max = Math.max(1, ...r.volunteers.map((v) => v.hours));
    $('#load').replaceChildren(...(r.volunteers.length ? r.volunteers.map((v) => h('div', { style: 'display:grid;grid-template-columns:130px 1fr 44px;gap:10px;align-items:center;font-size:14px' },
        h('span', {}, v.name), h('span', { class: 'eh-bar', style: 'height:10px' }, h('span', { style: 'width:' + Math.round(v.hours / max * 100) + '%' })), h('b', {}, v.hours + 'h')))
        : [h('p', { class: 'eh-empty' }, 'Nobody assigned yet.')]));
}

async function auto() {
    $('#auto').disabled = true;
    try {
        const r = await Api.post('api/roster.php', { action: 'auto', event_id: eventId() });
        draw(r);
        toast('success', 'Assigned ' + r.filled + ' of ' + r.needed + ' places fairly.');
    } catch (e) { toast('danger', e.message); }
    $('#auto').disabled = false;
}

async function addShift(e) {
    e.preventDefault();
    const form = $('#shift-form');
    showErrors(form, {});
    try {
        draw(await Api.post('api/roster.php', Object.assign({ action: 'shift', event_id: eventId() }, formData(form))));
        form.reset();
        toast('success', 'Shift added. Students can now offer to take it.');
    } catch (err) { showErrors(form, err.errors); toast('danger', err.message); }
}

async function removeShift(s) {
    if (!confirm('Remove the "' + s.task + '" shift?')) return;
    try { draw(await Api.del('api/roster.php?shift_id=' + s.shift_id)); } catch (e) { toast('danger', e.message); }
}
