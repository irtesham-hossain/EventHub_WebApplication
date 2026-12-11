/* Public certificate check (owner: Md. Noman Paloan). GET api/records.php?code= without signing in. */
document.addEventListener('DOMContentLoaded', () => {
    const form = $('#verify-form');
    form.addEventListener('submit', (e) => { e.preventDefault(); check(); });
    if ($('#code').value) check();
});

async function check() {
    const out = $('#verify-result');
    const code = $('#code').value.trim();
    if (!code) return;
    out.replaceChildren(...skeleton(2));
    try {
        const r = await Api.get('api/records.php?code=' + encodeURIComponent(code));
        out.replaceChildren(h('div', { class: 'eh-alert eh-alert--success' },
            h('div', { class: 'eh-h3 mb-1' }, '✓ Valid certificate'),
            h('div', {}, r.name + ' · ' + r.role), h('div', {}, r.event + ' by ' + r.club),
            h('div', {}, r.date + ' · ' + r.hours + ' verified hours'),
            h('a', { class: 'eh-btn eh-btn--sm eh-btn--dark mt-2', href: document.body.dataset.baseUrl + '/certificate.php?code=' + encodeURIComponent(r.code) }, 'View certificate')));
    } catch (e) {
        out.replaceChildren(h('div', { class: 'eh-alert eh-alert--danger' }, e.status === 404 ? 'No certificate has this code.' : e.message));
    }
}
