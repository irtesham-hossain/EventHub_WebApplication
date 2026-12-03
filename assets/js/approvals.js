/* Approval queue (owner: Irtesham Hossain). */
const WHO = { advisor: 'Faculty advisor', dosa: 'Student Activities (DoSA)', security: 'Security office', facilities: 'Facilities office' };
let items = [];
let picked = 0;

document.addEventListener('DOMContentLoaded', load);

async function load() {
    try {
        items = await Api.get('api/approvals.php');
        $('#count').textContent = items.length ? items.length + ' waiting for you' : 'Nothing waiting for you';
        picked = Math.min(picked, Math.max(0, items.length - 1));
        drawList();
        drawDetail();
    } catch (e) { toast('danger', e.message); }
}

function due(it) {
    if (it.overdue) return [it.escalated ? 'Overdue · escalated' : 'Overdue · reminder sent', 'background:#FFE7D6;color:#9A3412'];
    return ['Due in ' + it.hours_left + ' h', ''];
}

function drawList() {
    $('#list').replaceChildren(...items.map((it, i) => {
        const [text, style] = due(it);
        return h('button', {
            type: 'button', class: 'eh-tile text-start', 'aria-pressed': i === picked ? 'true' : 'false',
            style: 'padding:18px;border:2px solid ' + (i === picked ? '#2541F4' : '#fff') + ';cursor:pointer',
            onclick: () => { picked = i; drawList(); drawDetail(); }
        }, h('div', { class: 'd-flex justify-content-between gap-2' }, h('b', {}, it.title), h('span', { class: 'eh-tag', style: style }, text)),
            h('div', { class: 'small eh-muted mt-1' }, it.club + ' · ' + it.date_label));
    }));
}

function drawDetail() {
    const box = $('#detail');
    const it = items[picked];
    if (!it) { box.replaceChildren(h('p', { class: 'eh-empty' }, 'All caught up.')); return; }
    const [text, style] = due(it);
    const note = h('textarea', { id: 'note', rows: '2', class: 'eh-input' });
    const err = h('div', { class: 'eh-error' });
    const act = async (decision, btn) => {
        btn.disabled = true;
        err.textContent = '';
        try {
            const r = await Api.post('api/approvals.php', { action: 'decide', step_id: it.step_id, decision: decision, note: note.value });
            toast('success', { approved: 'Approved. The event is now open for registration.', next: 'Approved. Passed to the next approver.', sent_back: 'Sent back to the club.' }[r.result]);
            load();
        } catch (e) { err.textContent = (e.errors && e.errors.note) || e.message; btn.disabled = false; }
    };
    box.replaceChildren(
        h('div', { class: 'd-flex flex-wrap justify-content-between gap-2' },
            h('div', {}, h('div', { class: 'eh-label' }, it.club + ' · ' + it.category), h('h2', { class: 'eh-h2 mt-1' }, it.title)),
            h('span', { class: 'eh-tag align-self-start', style: style }, text)),
        it.description ? h('p', { class: 'm-0' }, it.description) : null,
        h('div', { class: 'eh-bento', style: 'grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px' },
            ...[['When', it.date_label + ', ' + it.time], ['Room', it.venue || 'None'], ['Seats / limit', it.seats + ' / ' + it.reg_limit],
                ['Why you', it.reason]].map(([k, v]) => h('div', { style: 'padding:12px;border-radius:14px;background:#EEF0F5' }, h('div', { class: 'small eh-muted' }, k), h('b', {}, v)))),
        h('div', { class: 'eh-stack', style: 'gap:8px' }, h('b', { class: 'small' }, 'Checked automatically'),
            ...it.checks.map((c) => h('div', { class: 'eh-step' }, h('span', { class: 'eh-step__n ' + (c.ok ? 'is-done' : 'is-back') }, c.ok ? '✓' : '!'), c.text))),
        h('div', { class: 'eh-stack', style: 'gap:8px' }, h('b', { class: 'small' }, 'Route'),
            h('div', { class: 'eh-row' }, ...it.route.map((s) => h('span', { class: 'eh-chip', style: s.status === 'pending' ? 'background:#2541F4;color:#fff' : s.status === 'approved' ? 'background:#B6F0CF' : '' },
                (s.status === 'approved' ? '✓ ' : '') + WHO[s.approver_type])))),
        h('div', { class: 'eh-field' }, h('label', { for: 'note' }, 'Note to the club (needed to send back)'), note, err),
        h('div', { class: 'eh-row' },
            h('button', { class: 'eh-btn eh-btn--dark', style: 'flex:1 1 160px', onclick: (e) => act('approve', e.target) }, 'Approve'),
            h('button', { class: 'eh-btn', style: 'flex:1 1 160px', onclick: (e) => act('send_back', e.target) }, 'Send back with note')));
}
