/* ==========================================================================
   EventHub · DOM helpers shared by every page            owner: Maliha Rahman

   h('div', {class: 'eh-tile'}, 'text', child)  builds an element.
   Text is always added with createTextNode / textContent, never innerHTML,
   so a title like <script> shows as plain text instead of running.
   ========================================================================== */
function h(tag, attrs, ...children) {
    const el = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
        if (v === null || v === undefined || v === false) return;
        if (k === 'class') el.className = v;
        else if (k === 'style') el.style.cssText = v;
        else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
        else if (k === 'dataset') Object.assign(el.dataset, v);
        else el.setAttribute(k, v === true ? '' : v);
    });
    children.flat().forEach((c) => {
        if (c === null || c === undefined || c === false) return;
        el.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
    });
    return el;
}

function $(sel, root) { return (root || document).querySelector(sel); }
function $$(sel, root) { return Array.from((root || document).querySelectorAll(sel)); }

/** Small message in the corner. type: success | danger | info */
function toast(type, text) {
    const box = h('div', { class: 'eh-alert eh-alert--' + type, role: 'status' }, text);
    $('#flash').appendChild(box);
    setTimeout(() => box.remove(), type === 'danger' ? 7000 : 4000);
}

/** Put server messages under the matching fields: <div data-error-for="title"> */
function showErrors(form, errors) {
    $$('[data-error-for]', form).forEach((b) => { b.textContent = ''; });
    Object.entries(errors || {}).forEach(([field, msg]) => {
        const box = $('[data-error-for="' + field + '"]', form);
        if (box) box.textContent = msg;
    });
}

function formData(form) {
    const out = {};
    $$('input, select, textarea', form).forEach((el) => {
        if (!el.name) return;
        out[el.name] = el.type === 'checkbox' ? el.checked : el.value;
    });
    return out;
}

function icon(name) { return h('i', { class: 'bi bi-' + name, 'aria-hidden': 'true' }); }

function skeleton(n) {
    return Array.from({ length: n || 3 }, () => h('div', { class: 'eh-skeleton', style: 'height:22px;margin:6px 0' }));
}

/** Status of an event card as text + button style, shared by student pages. */
function seatText(ev) {
    if (ev.my_status === 'registered') return 'You are registered';
    if (ev.my_status === 'waitlisted') return 'You are #' + ev.position + ' on the waitlist';
    if (ev.full) return 'Full · you would be #' + ev.next_position + ' on the waitlist';
    return ev.left + ' of ' + ev.limit + ' places left';
}

/** Polls the notification count into the avatar's title (all pages). */
document.addEventListener('DOMContentLoaded', () => {
    const avatar = $('.eh-avatar');
    if (!avatar || !document.body.dataset.csrf) return;
    Api.get('api/notifications.php').then((n) => {
        if (n.unread > 0) {
            avatar.appendChild(h('span', { class: 'visually-hidden' }, n.unread + ' unread notifications'));
            avatar.style.boxShadow = '0 0 0 3px #FF6B1A';
            avatar.title = n.items.filter((i) => !Number(i.is_read)).map((i) => i.message).join('\n');
        }
    }).catch(() => {});
});

/** One workshop material as a row (feature 9), shared by the room and My workshops. */
function materialRow(m) {
    const base = document.body.dataset.baseUrl;
    if (m.locked) {
        return h('div', { class: 'eh-file is-locked' }, icon('lock'),
            h('span', {}, h('b', {}, m.title), h('br'), h('small', { class: 'eh-muted' }, m.lock_reason)));
    }
    const href = m.kind === 'link' ? m.url : base + '/api/materials.php?download=' + m.material_id;
    return h('a', { class: 'eh-file', href: href, target: m.kind === 'link' ? '_blank' : null, rel: 'noopener noreferrer', style: 'color:inherit' },
        icon(m.kind === 'link' ? 'link-45deg' : 'download'),
        h('span', { style: 'min-width:0' }, h('b', {}, m.title), h('br'),
            h('small', { class: 'eh-muted' }, m.kind === 'link' ? 'Opens a link' : m.file_name + ' · ' + m.size_label)));
}
