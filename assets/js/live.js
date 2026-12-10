/* ==========================================================================
   Online workshop room (feature 11)
   Polls the room every 5 s. Attendance beats are sent only while the
   YouTube player is playing or the Jitsi call is joined, so a tab left
   open on a paused video earns nothing.
   ========================================================================== */
const HELP = {
    youtube: 'Free, any number of viewers. Start a live stream on YouTube (Unlisted), paste its link here. A normal video works too.',
    jitsi: 'A video call inside EventHub. Everyone can talk and share screens. Best for small hands-on groups.',
    link: 'Zoom, Google Meet or Teams. Students open it from here; attendance cannot be measured, so show the check-in code in the call.'
};
const NAMES = { youtube: 'YouTube live stream', jitsi: 'Video call (Jitsi)', link: 'Outside meeting link' };
let room = { id: 0, host: false };
let state = null;
let lastMessage = 0;
let embedKey = '';
let active = false;          // stream playing / call joined
let beatTimer = null;

document.addEventListener('DOMContentLoaded', () => {
    const el = $('#room');
    room = { id: Number(el.dataset.eventId), host: el.dataset.host === '1' };
    $('#say').addEventListener('submit', say);
    if (room.host) {
        $('#setup').addEventListener('submit', setup);
        $('#provider').addEventListener('change', providerHelp);
    }
    poll();
    setInterval(poll, 5000);
    loadMaterials();
});

async function poll() {
    try {
        const s = await Api.get('api/live.php?event_id=' + room.id + '&after=' + lastMessage);
        state = s;
        drawHeader(s);
        drawChat(s.messages);
        if (room.host) drawHost(s);
        const key = JSON.stringify([s.window.open || s.host, s.embed]);
        if (key !== embedKey) { embedKey = key; drawStage(s); }
    } catch (e) { $('#stage-note').textContent = e.message; }
}

function minutes(sec) { return Math.round(sec / 60) + ' min'; }

function drawHeader(s) {
    const live = s.window.open && s.window.phase === 'open';
    $('#phase').textContent = s.window.phase === 'before' ? 'Opens ' + s.window.opens_label
        : s.window.phase === 'after' ? 'This workshop has ended' : '● Live room open';
    $('#phase').style.color = live ? '#FF9A5C' : '';
    $('#watching').textContent = s.watching_now + ' here now';
    if ($('#mine')) $('#mine').textContent = 'You: ' + minutes(s.my_seconds) + ' of ' + minutes(s.length_seconds);
}

// ---- the stage: YouTube, Jitsi or a link ----
function drawStage(s) {
    const stage = $('#stage');
    stopBeats();
    if (!s.embed) {
        const msg = s.window.phase === 'before' ? 'The room opens ' + s.window.opens_label + '. Keep this page open; it starts by itself.'
            : s.window.phase === 'after' ? 'The live session is over. Materials stay available below.'
            : s.host ? 'Add the stream on the right to open the room.' : 'The host has not added the stream yet. This page updates by itself.';
        stage.replaceChildren(h('div', { class: 'eh-stage__msg' }, icon('broadcast fs-1'), h('p', { class: 'm-0 fw-semibold' }, msg)));
        $('#stage-note').textContent = '';
        return;
    }
    if (s.embed.type === 'youtube') youtube(stage, s.embed.video_id);
    else if (s.embed.type === 'jitsi') jitsi(stage, s.embed);
    else {
        stage.replaceChildren(h('div', { class: 'eh-stage__msg' }, icon('camera-video fs-1'),
            h('p', { class: 'm-0 fw-semibold' }, 'This workshop runs in an outside meeting.'),
            h('a', { class: 'eh-btn eh-btn--mint', href: s.embed.url, target: '_blank', rel: 'noopener noreferrer' }, 'Open the meeting')));
        $('#stage-note').textContent = room.host ? 'Show the check-in screen in the call so students can check in with the code.'
            : 'When the host shows a check-in code, type it on your Home page.';
    }
}

function loadScript(src) {
    return new Promise((resolve, reject) => {
        if ($('script[src="' + src + '"]')) return resolve();
        const s = h('script', { src: src });
        s.onload = resolve; s.onerror = () => reject(new Error('Could not load ' + src));
        document.head.appendChild(s);
    });
}

function youtube(stage, videoId) {
    stage.replaceChildren(h('div', { id: 'yt' }));
    $('#stage-note').textContent = room.host ? 'Students see this player. Their minutes count while it plays.' : 'Your attendance counts while the video is playing.';
    const make = () => new YT.Player('yt', {
        videoId: videoId, host: 'https://www.youtube-nocookie.com',
        playerVars: { rel: 0, modestbranding: 1, playsinline: 1 },
        events: { onStateChange: (e) => setActive(e.data === YT.PlayerState.PLAYING || e.data === YT.PlayerState.BUFFERING) }
    });
    if (window.YT && window.YT.Player) return make();
    window.onYouTubeIframeAPIReady = make;
    loadScript('https://www.youtube.com/iframe_api').catch((e) => { $('#stage-note').textContent = e.message; });
}

async function jitsi(stage, cfg) {
    stage.replaceChildren(h('div', { id: 'jitsi' }));
    $('#stage-note').textContent = 'Allow the camera and microphone when asked. Your attendance counts while you are in the call.';
    const tenant = cfg.room.includes('/') ? cfg.room.split('/')[0] + '/' : '';
    try {
        await loadScript('https://' + cfg.domain + '/' + tenant + 'external_api.js');
        const api = new JitsiMeetExternalAPI(cfg.domain, {
            roomName: cfg.room, jwt: cfg.jwt || undefined, parentNode: $('#jitsi'), width: '100%', height: '100%',
            userInfo: { displayName: cfg.name },
            configOverwrite: { prejoinConfig: { enabled: true }, startWithAudioMuted: !cfg.host, startWithVideoMuted: !cfg.host }
        });
        api.addListener('videoConferenceJoined', () => setActive(true));
        api.addListener('videoConferenceLeft', () => setActive(false));
    } catch (e) { $('#stage-note').textContent = e.message; }
}

// ---- attendance beats ----
function setActive(on) {
    if (room.host || on === active) return;
    active = on;
    if (on) { beat(); beatTimer = setInterval(beat, (state ? state.beat_seconds : 30) * 1000); }
    else stopBeats();
}

function stopBeats() { active = false; clearInterval(beatTimer); beatTimer = null; }

async function beat() {
    try {
        const r = await Api.post('api/live.php', { action: 'beat', event_id: room.id });
        if ($('#mine') && state) $('#mine').textContent = 'You: ' + minutes(r.seconds) + ' of ' + minutes(state.length_seconds);
    } catch (e) { if (e.status === 409) stopBeats(); }
}

// ---- chat ----
function drawChat(messages) {
    if (!messages.length) {
        if (!lastMessage) $('#chat').replaceChildren(h('p', { class: 'eh-empty m-0' }, 'No messages yet.'));
        return;
    }
    const box = $('#chat');
    if (!lastMessage) box.replaceChildren();
    const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 40;
    messages.forEach((m) => box.appendChild(h('div', { class: 'eh-chat__msg' + (m.host ? ' is-host' : '') + (m.question ? ' is-question' : '') },
        h('b', {}, m.name), h('small', {}, m.time + (m.question ? ' · question' : '')), h('div', {}, m.body))));
    lastMessage = messages[messages.length - 1].id;
    if (atBottom) box.scrollTop = box.scrollHeight;
}

async function say(event) {
    event.preventDefault();
    const body = $('#body').value.trim();
    if (!body) return;
    try {
        await Api.post('api/live.php', { action: 'say', event_id: room.id, body: body, question: $('#question').checked });
        $('#body').value = ''; $('#question').checked = false;
        poll();
    } catch (e) { toast('danger', e.message); }
}

// ---- host ----
function drawHost(s) {
    const sel = $('#provider');
    if (!sel.options.length) {
        sel.replaceChildren(...s.providers.map((p) => h('option', { value: p, selected: p === s.provider }, NAMES[p])));
        $('#meeting_url').value = s.meeting_url || '';
        providerHelp();
    }
    $('#people').replaceChildren(...(s.people.length ? s.people.map((p) => h('div', { class: 'd-flex justify-content-between gap-2' },
        h('span', {}, (p.here ? '● ' : '○ ') + p.name), h('span', { class: 'eh-muted' }, p.minutes + ' min · ' + p.percent + '%')))
        : [h('span', { class: 'eh-muted' }, 'Nobody has joined yet.')]));
}

function providerHelp() {
    const p = $('#provider').value;
    $('#url-field').hidden = p === 'jitsi';
    $('#url-label').textContent = p === 'youtube' ? 'YouTube link' : 'Meeting link';
    $('#meeting_url').placeholder = p === 'youtube' ? 'https://www.youtube.com/live/…' : 'https://meet.google.com/…';
    $('#provider-help').textContent = HELP[p];
}

async function setup(event) {
    event.preventDefault();
    showErrors($('#setup'), {});
    try {
        const s = await Api.post('api/live.php', { action: 'setup', event_id: room.id, provider: $('#provider').value, meeting_url: $('#meeting_url').value });
        toast('success', 'Stream saved. Students see it when the room opens.');
        state = s; embedKey = ''; poll();
    } catch (e) { showErrors($('#setup'), e.errors); toast('danger', e.message); }
}

// ---- materials (feature 9) ----
async function loadMaterials() {
    try {
        const r = await Api.get('api/materials.php?event_id=' + room.id);
        $('#materials').replaceChildren(...(r.materials.length ? r.materials.map(materialRow) : [h('p', { class: 'eh-empty m-0' }, 'None yet.')]));
    } catch (e) { $('#materials').replaceChildren(h('p', { class: 'eh-empty m-0' }, e.message)); }
}
