/* Organizer: certificate review (feature 10). Every change is saved at once and the table is redrawn from the answer. */
const FILTERS = { all: 'Everyone', yes: 'Qualify', no: 'Do not qualify', issued: 'Issued' };
let state = null;
let filter = 'all';

document.addEventListener('DOMContentLoaded', () => {
    if (!$('#event')) return;
    $('#event').addEventListener('change', () => { history.replaceState(null, '', '?event_id=' + $('#event').value); load(); });
    $('#rule').addEventListener('submit', saveRule);
    $$('#rule input[name=rule]').forEach((r) => r.addEventListener('change', toggleMinimums));
    $('#scores').addEventListener('submit', saveScores);
    $('#issue').addEventListener('click', issue);
    load();
});

const eventId = () => Number($('#event').value);

async function load() {
    $('#rows').replaceChildren(h('tr', {}, h('td', { colspan: 6 }, ...skeleton(3))));
    try { draw(await Api.get('api/certificates.php?event_id=' + eventId())); }
    catch (e) { $('#rows').replaceChildren(h('tr', {}, h('td', { colspan: 6 }, e.message))); }
}

function draw(s) {
    state = s;
    $$('#rule input[name=rule]').forEach((r) => { r.checked = r.value === s.rule; });
    $('#min_attendance').value = s.min_attendance;
    $('#min_score').value = s.min_score ?? '';
    $('#measure-note').textContent = s.measured
        ? 'Attendance is the time each student spent in the online room while the stream was playing.'
        : 'Attendance is 100% with a check-in and 0% without' + (s.mode === 'online' ? ' (a meeting link cannot be measured; use the check-in code during the call).' : '.');
    toggleMinimums();
    $('#n-eligible').textContent = s.counts.eligible;
    $('#n-people').textContent = s.counts.people;
    $('#summary').textContent = 'qualify · ' + s.counts.issued + ' issued' + (s.counts.issued_not_eligible ? ' · ' + s.counts.issued_not_eligible + ' issued but no longer qualify' : '');
    $('#issue').disabled = !s.can_issue || s.counts.to_issue === 0;
    $('#issue').textContent = !s.can_issue ? 'Issue from the event day' : s.counts.to_issue ? 'Issue ' + s.counts.to_issue + (s.counts.to_issue === 1 ? ' certificate' : ' certificates') : 'All issued';
    $('#filters').replaceChildren(...Object.entries(FILTERS).map(([k, v]) => h('button', {
        type: 'button', class: 'eh-filter' + (filter === k ? ' is-on' : ''), 'aria-pressed': filter === k ? 'true' : 'false',
        onclick: () => { filter = k; draw(state); }
    }, v)));
    const shown = s.people.filter((p) => filter === 'all' || (filter === 'yes' && p.eligible) || (filter === 'no' && !p.eligible) || (filter === 'issued' && p.code));
    $('#rows').replaceChildren(...(shown.length ? shown.map(row) : [h('tr', {}, h('td', { colspan: 6, class: 'eh-empty' }, 'Nobody here.'))]));
}

function toggleMinimums() {
    const evaluated = $('#rule input[value=evaluated]').checked;
    $('#min_attendance').disabled = !evaluated;
    $('#min_score').disabled = !evaluated;
}

function row(p) {
    const score = h('input', { type: 'number', min: 0, max: 100, class: 'eh-input', value: p.score ?? '', 'aria-label': 'Score for ' + p.name, style: 'width:80px' });
    score.addEventListener('change', () => review(p, { score: score.value }));
    const decision = h('select', { class: 'eh-input', style: 'width:auto;padding:6px 8px', 'aria-label': 'Decision for ' + p.name },
        h('option', { value: 'auto', selected: p.decision === 'auto' }, 'Follow the rule'),
        h('option', { value: 'approve', selected: p.decision === 'approve' }, 'Approve anyway'),
        h('option', { value: 'deny', selected: p.decision === 'deny' }, 'Hold back'));
    decision.addEventListener('change', () => {
        let note;
        if (decision.value !== 'auto') {
            note = prompt(decision.value === 'deny' ? 'Why is the certificate held back? The student sees this.' : 'Note (optional), e.g. "watched the recording":', p.note || '');
            if (note === null) { decision.value = p.decision; return; }
        }
        review(p, { decision: decision.value, note: note ?? '' });
    });
    const attended = state.measured
        ? h('span', {}, h('b', {}, p.percent + '%'), h('br'), h('small', { class: 'eh-muted' }, p.minutes + ' min'))
        : h('span', {}, p.checked_in ? '✓ Checked in' : '–');
    return h('tr', {},
        h('td', {}, h('b', {}, p.name), h('br'), h('small', { class: 'eh-muted' }, p.student_id + (p.role === 'volunteer' ? ' · volunteer' : ''))),
        h('td', {}, attended),
        h('td', {}, score),
        h('td', {}, h('span', { class: 'eh-tag ' + (p.eligible ? 'eh-tag--ok' : 'eh-tag--bad') }, p.eligible ? 'Qualifies' : 'No'), h('br'),
            h('small', { class: 'eh-muted' }, p.reason)),
        h('td', {}, decision),
        h('td', {}, p.code
            ? h('span', {}, h('a', { href: document.body.dataset.baseUrl + '/certificate.php?code=' + encodeURIComponent(p.code), target: '_blank', class: 'small fw-semibold' }, p.code),
                ' ', h('button', { type: 'button', class: 'eh-btn eh-btn--sm', onclick: () => revoke(p) }, 'Revoke'))
            : h('span', { class: 'small eh-muted' }, p.eligible ? 'Not issued yet' : '–')));
}

async function post(body, okText) {
    try {
        const r = await Api.post('api/certificates.php', Object.assign({ event_id: eventId() }, body));
        if (okText) toast('success', typeof okText === 'function' ? okText(r) : okText);
        draw(r.state);
        return r;
    } catch (e) { toast('danger', e.message); draw(state); }
}

const review = (p, change) => post(Object.assign({ action: 'review', user_id: p.user_id }, change));

async function saveScores(event) {
    event.preventDefault();
    const r = await post({ action: 'scores', text: $('#scores-text').value }, (r) => r.saved + ' scores saved.');
    if (r) {
        $('#scores-problems').replaceChildren(...r.problems.map((p) => h('div', {}, p)));
        if (!r.problems.length) $('#scores-text').value = '';
    }
}

async function issue() {
    if (!confirm('Issue ' + $('#issue').textContent.replace('Issue ', '') + ' now? Each student is notified.')) return;
    $('#issue').disabled = true;
    post({ action: 'issue' }, (r) => r.issued + ' certificates issued.');
}

function revoke(p) {
    if (!confirm('Withdraw ' + p.name + "'s certificate (" + p.code + ')? The code will stop verifying.')) return;
    post({ action: 'revoke', user_id: p.user_id }, 'Certificate withdrawn.');
}

async function saveRule(event) {
    event.preventDefault();
    const form = $('#rule');
    showErrors(form, {});
    try {
        draw(await Api.put('api/certificates.php?event_id=' + eventId(), {
            rule: $('#rule input[name=rule]:checked').value, min_attendance: $('#min_attendance').value, min_score: $('#min_score').value
        }));
        toast('success', 'Rule saved. Verdicts updated.');
    } catch (e) { showErrors(form, e.errors); toast('danger', e.message); }
}
