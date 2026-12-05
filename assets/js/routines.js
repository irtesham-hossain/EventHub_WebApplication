/* Admin: class routines and exam periods (owner: Maliha Rahman). Data for the best-time finder. */
document.addEventListener('DOMContentLoaded', () => {
    $('#exam-form').addEventListener('submit', addExam);
    $('#csv-form').addEventListener('submit', importCsv);
    $('#csv-file').addEventListener('change', async (e) => { if (e.target.files[0]) $('#csv').value = await e.target.files[0].text(); });
    load();
});

async function load() {
    try { draw(await Api.get('api/routines.php')); } catch (e) { toast('danger', e.message); }
}

function draw(r) {
    $('#r-sessions').textContent = r.sessions.toLocaleString();
    $('#r-note').textContent = 'class sessions in ' + r.sections + ' sections, ' + r.students.toLocaleString() + ' enrolled students';
    $('#r-exams').replaceChildren(...r.exams.map((x) => h('div', { class: 'd-flex justify-content-between align-items-center gap-2', style: 'padding:10px 12px;border-radius:14px;background:rgba(255,255,255,.14)' },
        h('span', {}, h('b', {}, x.title), h('br'), h('small', {}, x.label)),
        h('button', { class: 'eh-btn eh-btn--sm eh-btn--ghost', onclick: () => removeExam(x) }, 'Remove'))));
}

async function addExam(e) {
    e.preventDefault();
    const form = $('#exam-form');
    showErrors(form, {});
    try { draw(await Api.post('api/routines.php', Object.assign({ action: 'exam' }, formData(form)))); form.reset(); toast('success', 'Exam period added. Those days are skipped when finding times.'); }
    catch (err) { showErrors(form, err.errors); }
}

async function removeExam(x) {
    if (!confirm('Remove "' + x.title + '"?')) return;
    try { draw(await Api.del('api/routines.php?block_id=' + x.block_id)); } catch (e) { toast('danger', e.message); }
}

async function importCsv(e) {
    e.preventDefault();
    const form = $('#csv-form');
    showErrors(form, {});
    try {
        const r = await Api.post('api/routines.php', { action: 'import', csv: $('#csv').value });
        draw(r);
        toast('success', 'Imported ' + r.imported + ' class sessions for ' + r.sections_changed + ' sections.');
        $('#csv').value = '';
    } catch (err) { showErrors(form, err.errors); toast('danger', err.message); }
}
