/* My record (owner: Md. Noman Paloan). One GET, then the page is drawn with DOM methods. */
const COLORS = { Workshop: '#0D0D0D', Seminar: '#2541F4', Volunteering: '#8FA0FF', Competition: '#4B5563', Cultural: '#FF9A5C' };

document.addEventListener('DOMContentLoaded', async () => {
    $('#verify-url').textContent = document.body.dataset.baseUrl + '/verify.php';
    try {
        const r = await Api.get('api/records.php');
        $('#total').textContent = r.counted_hours;
        if (r.raw_hours > r.counted_hours) {
            $('#total-note').textContent = r.raw_hours + ' hours in total; ' + r.counted_hours + ' count after category caps.';
        }
        $('#cats').replaceChildren(...r.categories.map((c) => h('div', { style: 'display:grid;grid-template-columns:120px 1fr 90px;gap:14px;align-items:center;font-size:14px' },
            h('b', {}, c.name),
            h('div', { class: 'eh-bar', style: 'height:16px' }, h('span', { style: 'width:' + c.percent + '%;background:' + COLORS[c.name] })),
            h('span', { class: 'text-end fw-semibold' }, c.counted + ' / ' + c.cap + ' h'))));
        $('#timeline').replaceChildren(...(r.timeline.length ? r.timeline.map((t) => h('div', { class: 'eh-list-row' },
            h('span', { class: 'fw-bold eh-muted' }, t.date), h('span', { class: 'eh-dot', style: 'background:' + COLORS[t.category] }),
            h('span', {}, h('b', {}, t.title), ' · ' + t.role), h('b', {}, '+' + t.hours + ' h')))
            : [h('p', { class: 'eh-empty' }, 'No verified events yet. Check in at an event to start your record.')]));
        $('#certs').replaceChildren(...(r.certificates.length ? r.certificates.map((c) => h('a', {
            href: document.body.dataset.baseUrl + '/certificate.php?code=' + encodeURIComponent(c.code),
            style: 'display:block;padding:14px;border-radius:16px;background:#1F1F24;color:#fff'
        }, h('b', { class: 'd-block small' }, c.title), h('span', { style: 'font-family:var(--display);font-size:12px;color:#B6F0CF;letter-spacing:.05em' }, c.code)))
            : [h('p', { class: 'eh-empty', style: 'color:#B8BCC8' }, 'None yet.')]));
    } catch (e) { toast('danger', e.message); }
});
