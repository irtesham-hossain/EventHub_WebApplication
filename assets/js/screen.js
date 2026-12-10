/* Live check-in screen (owner: Md. Noman Paloan).
   Polls the API every 2 seconds; the countdown ring ticks locally every second. */
let data = null;
let left = 30;

document.addEventListener('DOMContentLoaded', () => {
    if (!$('#event').value) return;
    $('#event').addEventListener('change', poll);
    $('#open').addEventListener('click', () => setState('open'));
    $('#close').addEventListener('click', () => setState('close'));
    poll();
    setInterval(poll, 2000);
    setInterval(tick, 1000);
});

async function poll() {
    try { data = await Api.get('api/checkin.php?event_id=' + $('#event').value); left = data.seconds_left; draw(); }
    catch (e) { $('#prompt').textContent = e.message; }
}

function tick() {
    if (!data || data.state !== 'open') return;
    left = left <= 1 ? data.window_seconds : left - 1;
    drawTimer();
}

function draw() {
    const open = data.state === 'open';
    $('#state').textContent = { not_started: 'Not started', open: '● Check-in open', closed: 'Closed' }[data.state];
    $('#state').style.color = open ? '#C2410C' : '';
    $('#open').disabled = open;
    $('#close').disabled = !open;
    $('#prompt').textContent = open ? 'Open EventHub and type this code' : (data.state === 'closed' ? 'Check-in is closed. Certificates were issued.' : 'Open check-in to show the code');
    $('#code').replaceChildren(...(open ? data.code.split('').map((c) => h('span', {}, c)) : []));
    $('#timer').hidden = !open;
    $('#count').textContent = data.checked_in;
    $('#seats').textContent = data.seats;
    $('#count-bar').style.width = Math.min(100, Math.round(data.checked_in / Math.max(1, data.seats) * 100)) + '%';
    $('#expected').textContent = 'Forecast ~' + data.expected;
    $('#registered').textContent = data.registered + ' registered' + (data.volunteers ? ' · ' + data.volunteers + ' volunteers' : '');
    $('#recent').replaceChildren(...(data.recent.length ? data.recent.map((r) => h('div', { class: 'd-flex justify-content-between' },
        h('span', {}, r.name + (r.role === 'volunteer' ? ' (volunteer)' : '')), h('span', { class: 'eh-muted' }, r.ago < 10 ? 'just now' : r.ago < 60 ? r.ago + ' s ago' : Math.round(r.ago / 60) + ' min ago')))
        : [h('span', { class: 'eh-muted' }, 'Nobody yet')]));
    drawTimer();
}

function drawTimer() {
    const deg = Math.round(left / (data ? data.window_seconds : 30) * 360);
    $('#ring').style.background = 'conic-gradient(#2541F4 ' + deg + 'deg, #C9D1F5 ' + deg + 'deg)';
    $('#ring').setAttribute('aria-label', left + ' seconds until the code changes');
    $('#left').textContent = left;
    $('#left2').textContent = left;
}

async function setState(action) {
    if (action === 'close' && !confirm('Close check-in? Everyone who checked in gets a certificate.')) return;
    try {
        const r = await Api.post('api/checkin.php', { action: action, event_id: Number($('#event').value) });
        toast('success', action === 'open' ? 'Check-in is open.'
            : r.review ? 'Closed. This event reviews certificates first: open Certificates to issue them.'
            : 'Closed. ' + r.certificates + ' certificates issued.');
        poll();
    } catch (e) { toast('danger', e.message); }
}
