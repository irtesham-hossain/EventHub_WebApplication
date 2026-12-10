/* Organizer: workshop materials (feature 9). Upload with FormData, then redraw the list from the answer. */
const VIS = { registered: 'Everyone with a place', attended: 'Attended only' };
const ICONS = { pdf: 'file-earmark-pdf', ppt: 'file-earmark-slides', pptx: 'file-earmark-slides', doc: 'file-earmark-word', docx: 'file-earmark-word',
    xls: 'file-earmark-spreadsheet', xlsx: 'file-earmark-spreadsheet', csv: 'file-earmark-spreadsheet', zip: 'file-earmark-zip',
    png: 'file-earmark-image', jpg: 'file-earmark-image', jpeg: 'file-earmark-image' };
let maxMb = 10;

document.addEventListener('DOMContentLoaded', () => {
    if (!$('#event')) return;
    $('#event').addEventListener('change', () => { history.replaceState(null, '', '?event_id=' + $('#event').value); load(); });
    $$('.eh-seg button').forEach((b) => b.addEventListener('click', () => setKind(b.dataset.kind)));
    $('#file').addEventListener('change', showFile);
    const drop = $('#drop');
    drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('is-over'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
    drop.addEventListener('drop', (e) => {
        e.preventDefault(); drop.classList.remove('is-over');
        if (e.dataTransfer.files.length) { $('#file').files = e.dataTransfer.files; showFile(); }
    });
    $('#add').addEventListener('submit', add);
    load();
});

function setKind(kind) {
    $('#kind').value = kind;
    $$('.eh-seg button').forEach((b) => { const on = b.dataset.kind === kind; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', on); });
    $('#file-field').hidden = kind !== 'file';
    $('#url-field').hidden = kind !== 'link';
}

function showFile() {
    const f = $('#file').files[0];
    $('#drop-text').textContent = f ? f.name + ' · ' + sizeLabel(f.size) : 'Choose a file or drop it here';
    if (f && !$('#title').value) $('#title').value = f.name.replace(/\.[^.]+$/, '');
    if (f && f.size > maxMb * 1048576) toast('danger', f.name + ' is bigger than ' + maxMb + ' MB.');
}

function sizeLabel(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

async function load() {
    const box = $('#list');
    box.replaceChildren(...skeleton(3));
    try {
        const r = await Api.get('api/materials.php?event_id=' + $('#event').value);
        maxMb = r.max_mb;
        $('#limits').textContent = 'Up to ' + r.max_mb + ' MB · ' + r.types.join(', ');
        $('#list-title').textContent = r.title;
        draw(r.materials);
    } catch (e) { box.replaceChildren(h('p', { class: 'eh-empty' }, e.message)); }
}

function draw(list) {
    const downloads = list.reduce((n, m) => n + m.downloads, 0);
    $('#list-note').textContent = list.length ? list.length + ' items · ' + downloads + ' downloads' : '';
    $('#list').replaceChildren(...(list.length ? list.map(row) : [h('p', { class: 'eh-empty' }, 'Nothing added yet.')]));
}

function row(m) {
    const ext = (m.file_name || '').split('.').pop().toLowerCase();
    const base = document.body.dataset.baseUrl;
    const vis = h('select', { class: 'eh-input', style: 'width:auto;padding:6px 8px;font-size:13px', 'aria-label': 'Who can open ' + m.title,
        onchange: (e) => change(m, e.target.value) },
        ...Object.entries(VIS).map(([k, v]) => h('option', { value: k, selected: m.visibility === k }, v)));
    return h('div', { class: 'eh-file' },
        icon(m.kind === 'link' ? 'link-45deg' : (ICONS[ext] || 'file-earmark')),
        h('span', { style: 'flex:1;min-width:0' },
            h('a', { class: 'fw-bold', href: m.kind === 'link' ? m.url : base + '/api/materials.php?download=' + m.material_id,
                target: m.kind === 'link' ? '_blank' : null, rel: 'noopener noreferrer' }, m.title),
            h('br'), h('small', { class: 'eh-muted' }, m.kind === 'link' ? m.url : m.file_name + ' · ' + m.size_label,
                ' · added ' + m.added + (m.kind === 'file' ? ' · ' + m.downloads + ' downloads' : ''))),
        vis,
        h('button', { class: 'eh-btn eh-btn--sm', type: 'button', 'aria-label': 'Remove ' + m.title, onclick: () => remove(m) }, icon('trash')));
}

async function add(event) {
    event.preventDefault();
    const form = $('#add');
    showErrors(form, {});
    const kind = $('#kind').value;
    const f = $('#file').files[0];
    if (kind === 'file' && f && f.size > maxMb * 1048576) { showErrors(form, { file: 'Files must be under ' + maxMb + ' MB.' }); return; }
    const fd = new FormData();
    fd.append('event_id', $('#event').value);
    fd.append('kind', kind);
    fd.append('title', $('#title').value);
    fd.append('visibility', $('#visibility').value);
    if (kind === 'file' && f) fd.append('file', f);
    if (kind === 'link') fd.append('url', $('#url').value);
    $('#save').disabled = true;
    try {
        const r = await Api.upload('api/materials.php', fd);
        toast('success', 'Added.');
        form.reset(); setKind(kind); showFile();
        draw(r.materials);
    } catch (e) { showErrors(form, e.errors); toast('danger', e.message); }
    finally { $('#save').disabled = false; }
}

async function change(m, visibility) {
    try { draw((await Api.put('api/materials.php?id=' + m.material_id, { visibility: visibility })).materials); toast('success', 'Saved.'); }
    catch (e) { toast('danger', e.message); load(); }
}

async function remove(m) {
    if (!confirm('Remove "' + m.title + '"? Students will no longer see it.')) return;
    try { draw((await Api.del('api/materials.php?id=' + m.material_id)).materials); }
    catch (e) { toast('danger', e.message); }
}
