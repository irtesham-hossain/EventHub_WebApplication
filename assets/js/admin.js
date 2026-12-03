/* Admin: venues and approval rules (owner: Irtesham Hossain). Full CRUD over the REST API without reloading. */
const WHO = { advisor: 'Faculty advisor', dosa: 'DoSA', security: 'Security office', facilities: 'Facilities office' };
const FIELD = { always: 'Every event', has_guest: 'Guest speaker', seats: 'Seats', end_time: 'Ends', category: 'Type' };
const OP = { always: '', eq: '=', gte: '≥', gt: '>', lte: '≤', lt: '<' };
let venues = [];

document.addEventListener('DOMContentLoaded', () => {
    $('#venue-form').addEventListener('submit', saveVenue);
    $('#venue-cancel').addEventListener('click', resetVenue);
    $('#rule-form').addEventListener('submit', addRule);
    loadVenues();
    loadRules();
});

// ---------- venues ----------
async function loadVenues() {
    try { venues = await Api.get('api/venues.php'); drawVenues(); } catch (e) { toast('danger', e.message); }
}

function drawVenues() {
    $('#venues').replaceChildren(...venues.map((v) => h('tr', {},
        h('td', { class: 'fw-semibold' }, v.name), h('td', {}, v.capacity), h('td', {}, v.buffer_min + ' min'),
        h('td', {}, h('span', { class: 'eh-bar d-inline-block align-middle', style: 'width:110px' }, h('span', { style: 'width:' + v.use_week + '%' })), ' ', h('small', { class: 'eh-muted' }, v.use_week + '%')),
        h('td', {}, h('span', { class: 'eh-tag ' + (v.is_active ? 'eh-tag--ok' : '') }, v.is_active ? 'Active' : 'Inactive')),
        h('td', { class: 'text-end' }, h('div', { class: 'eh-row justify-content-end', style: 'gap:6px' },
            h('button', { class: 'eh-btn eh-btn--sm', onclick: () => editVenue(v) }, 'Edit'),
            v.is_active ? h('button', { class: 'eh-btn eh-btn--sm', onclick: () => deleteVenue(v) }, 'Delete') : null)))));
}

function editVenue(v) {
    $('#venue-id').value = v.venue_id;
    $('#v-name').value = v.name; $('#v-cap').value = v.capacity; $('#v-buf').value = v.buffer_min; $('#v-feat').value = v.features || '';
    $('#v-active').checked = v.is_active; $('#v-active-row').hidden = false;
    $('#venue-form-title').textContent = 'Edit venue'; $('#venue-save').textContent = 'Save changes'; $('#venue-cancel').hidden = false;
    $('#v-name').focus();
}

function resetVenue() {
    $('#venue-form').reset(); $('#venue-id').value = '';
    $('#v-active-row').hidden = true; $('#venue-cancel').hidden = true;
    $('#venue-form-title').textContent = 'Add a venue'; $('#venue-save').textContent = 'Add venue';
    showErrors($('#venue-form'), {});
}

async function saveVenue(e) {
    e.preventDefault();
    const form = $('#venue-form');
    const body = formData(form);
    const id = $('#venue-id').value;
    showErrors(form, {});
    try {
        if (id) { await Api.put('api/venues.php?id=' + id, body); toast('success', 'Saved.'); }
        else { await Api.post('api/venues.php', body); toast('success', 'Venue added.'); }
        resetVenue();
        loadVenues();
    } catch (err) { showErrors(form, err.errors); toast('danger', err.message); }
}

async function deleteVenue(v) {
    if (!confirm('Delete "' + v.name + '"?')) return;
    try { const r = await Api.del('api/venues.php?id=' + v.venue_id); toast(r.deleted ? 'success' : 'info', r.message); loadVenues(); }
    catch (e) { toast('danger', e.message); }
}

// ---------- approval rules ----------
async function loadRules() {
    try {
        const rules = await Api.get('api/rules.php');
        $('#rules').replaceChildren(...rules.map((r) => h('div', { style: 'padding:16px;border-radius:18px;background:#1F1F24;opacity:' + (r.is_active ? 1 : .5) },
            h('div', { class: 'small eh-muted' }, 'IF'), h('b', {}, FIELD[r.field] + (r.field === 'always' ? '' : ' ' + OP[r.operator] + ' ' + r.value)),
            h('div', { class: 'small eh-muted mt-1' }, 'THEN ADD (step ' + r.step_order + ')'), h('b', { style: 'color:#B6F0CF' }, WHO[r.approver_type]),
            h('div', { class: 'small eh-muted mt-1' }, r.name + ' · ' + r.sla_hours + ' h to decide'),
            h('div', { class: 'eh-row mt-2', style: 'gap:6px' },
                h('button', { class: 'eh-btn eh-btn--sm eh-btn--ghost', onclick: () => toggleRule(r) }, r.is_active ? 'Turn off' : 'Turn on'),
                h('button', { class: 'eh-btn eh-btn--sm eh-btn--ghost', onclick: () => deleteRule(r) }, 'Delete')))));
    } catch (e) { toast('danger', e.message); }
}

async function addRule(e) {
    e.preventDefault();
    $('#rule-error').textContent = '';
    try { await Api.post('api/rules.php', formData($('#rule-form'))); $('#rule-form').reset(); toast('success', 'Rule added.'); loadRules(); }
    catch (err) { $('#rule-error').textContent = Object.values(err.errors || {}).join(' ') || err.message; }
}

async function toggleRule(r) {
    try { await Api.put('api/rules.php?id=' + r.rule_id, Object.assign({}, r, { is_active: !r.is_active })); loadRules(); }
    catch (e) { toast('danger', e.message); }
}

async function deleteRule(r) {
    if (!confirm('Delete the rule "' + r.name + '"?')) return;
    try { await Api.del('api/rules.php?id=' + r.rule_id); loadRules(); } catch (e) { toast('danger', e.message); }
}
