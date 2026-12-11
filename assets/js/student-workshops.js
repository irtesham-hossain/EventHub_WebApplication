/* My workshops (features 9-11). One GET, then one card per event. */
document.addEventListener('DOMContentLoaded', async () => {
    const list = $('#list');
    list.replaceChildren(...skeleton(3));
    try {
        const items = await Api.get('api/materials.php?mine=1');
        list.replaceChildren(...(items.length ? items.map(card)
            : [h('p', { class: 'eh-empty' }, 'Register for an event and its materials will appear here.')]));
        const want = new URLSearchParams(location.search).get('event_id');
        const el = want && $('#event-' + Number(want));
        if (el) { el.scrollIntoView({ block: 'center' }); el.classList.add('eh-tile--outline'); }
    } catch (e) { list.replaceChildren(h('p', { class: 'eh-empty' }, e.message)); }
});

function certLine(c) {
    if (!c) return null;
    if (c.state === 'issued') {
        return h('a', { class: 'eh-tag eh-tag--ok align-self-start', href: document.body.dataset.baseUrl + '/certificate.php?code=' + encodeURIComponent(c.code) },
            'Certificate ' + c.code);
    }
    if (c.state === 'review') return h('div', { class: 'small fw-semibold' }, 'Certificate: waiting for the organizer\'s review');
    return h('div', { class: 'small eh-muted' }, 'No certificate: ' + c.reason);
}

function card(w) {
    const base = document.body.dataset.baseUrl;
    return h('article', { class: 'eh-tile eh-card', id: 'event-' + w.event_id },
        h('div', { class: 'd-flex justify-content-between gap-2' },
            h('span', { class: 'eh-tag ' + (w.past ? 'eh-tag--dark' : w.today ? 'eh-tag--suggest' : 'eh-tag--blue') }, w.past ? 'Finished' : w.today ? 'Today' : 'Upcoming'),
            w.online ? h('span', { class: 'eh-tag' }, icon('broadcast'), ' Online') : null),
        h('h2', { class: 'h5 fw-bold m-0' }, w.title),
        h('div', { class: 'small eh-muted' }, w.date + ' · ' + w.time + ' · ' + (w.venue || '') + ' · ' + w.club),
        w.online && !w.past ? h('a', { class: 'eh-btn eh-btn--sm eh-btn--blue align-self-start', href: base + '/live.php?event_id=' + w.event_id },
            icon('play-circle'), ' Online room') : null,
        certLine(w.certificate),
        h('div', { class: 'eh-stack mt-auto', style: 'gap:8px' },
            ...(w.materials.length ? w.materials.map(materialRow) : [h('p', { class: 'eh-empty m-0' }, 'No materials yet.')])));
}
