import { setupTrim } from './trim';

const find = selector => document.querySelector(selector);
const feed = find('#feed');
const editor = find('#editor');
const trimmer = find('#trimmer');
const editing = () => editor.open || trimmer.open;
const openTrim = setupTrim(trimmer, save, () => play(active));
const notice = find('#notice');
const undo = find('#undo');
const sound = find('#sound');
const video = card => card.querySelector('video');
const cards = () => [...feed.children];
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
let active, gesture, last, busy = false, muted = true;

// Keep the element the viewer unmuted. Mobile browsers can grant playback per element.
const playback = video(feed.firstElementChild);
let playAttempt = 0;
let total = Number(feed.dataset.total);
let loading = false;

async function loadMore() {
    if (loading || !feed.dataset.next || (active && feed.childElementCount - cards().indexOf(active) > 8)) return;
    loading = true;
    const url = new URL(location.href);
    url.searchParams.set('after', feed.dataset.next);
    if (url.searchParams.get('order') === 'ai') url.searchParams.set('score', feed.dataset.score);
    try {
        const response = await fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(15000) });
        if (!response.ok) throw new Error();
        const template = document.createElement('template');
        template.innerHTML = await response.text();
        const batch = template.content.querySelector('#feed');
        if (!batch) throw new Error();
        feed.dataset.next = batch.dataset.next;
        feed.dataset.score = batch.dataset.score;
        const incoming = [...batch.children];
        incoming.forEach(bindCard);
        feed.append(...incoming);
        if (!feed.dataset.next) total = feed.childElementCount;
        if (!active || active === incoming[0]?.previousElementSibling) {
            if (!active) show(feed.firstElementChild);
            else preparePlayers(active);
        }
        update();
    } catch {
        notice.textContent = 'Could not load clips. Retrying…';
        setTimeout(loadMore, 3000);
    } finally {
        loading = false;
    }
}

let coverageRequest = 0;
async function refreshCoverage() {
    const request = ++coverageRequest;
    try {
        const response = await fetch('/coverage', { cache: 'no-store' });
        if (!response.ok || response.redirected) throw new Error();
        const text = await response.text();
        if (request === coverageRequest) find('#coverage').textContent = text;
    } catch {
        if (request === coverageRequest) find('#coverage').textContent = 'View schedule →';
    }
}

function update() {
    find('#done').hidden = !!active || !!feed.dataset.next;
    find('#counter').textContent = active ? (cards().indexOf(active) + 1) + ' / ' + total : (feed.dataset.next ? 'Loading…' : '');
    undo.disabled = busy || !last;
    for (const button of [sound, find('#approve'), find('#reject')]) button.disabled = busy || !active;
    sound.textContent = muted ? 'Unmute' : 'Mute';
}

function play(card) {
    if (!card || document.hidden || editing()) return;
    const player = video(card);
    player.muted = muted;
    const attempt = ++playAttempt;
    player.play().catch(error => {
        if (attempt !== playAttempt || card !== active || document.hidden || editing() || error.name === 'AbortError') return;
        notice.textContent = 'Tap to play';
    });
}

function activate(card) {
    if (active && active !== card) video(active).pause();
    if (card && video(card) !== playback) {
        const preview = video(card);
        const previous = playback.parentElement;
        const previousSource = playback.dataset.src;
        playback.dataset.src = preview.dataset.src;
        playback.src = playback.dataset.src;
        preview.dataset.src = previousSource;
        preview.removeAttribute('src');
        preview.muted = true;
        preview.load();
        preview.replaceWith(playback);
        previous.prepend(preview);
    }
    active = card;
    preparePlayers(card);
    update();
    play(card);
    loadMore();
}

function preparePlayers(card) {
    for (const item of cards()) {
        const player = video(item);
        if (item === card || item === card?.nextElementSibling || item === card?.previousElementSibling) {
            if (!player.src) {
                player.preload = item === card?.previousElementSibling ? 'metadata' : 'auto';
                player.src = player.dataset.src;
            }
        } else if (player.src) {
            player.removeAttribute('src');
            player.load();
        }
    }
}

function show(card) {
    feed.scrollTop = card?.offsetTop || 0;
    activate(card);
}

feed.addEventListener('scroll', () => {
    if (busy || editing() || !feed.clientHeight) return;
    const current = feed.children[Math.round(feed.scrollTop / feed.clientHeight)];
    if (current && current !== active) activate(current);
}, { passive: true });

async function save(card, field, data) {
    const response = await fetch('/clips/' + card.dataset.id + '/' + field, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': feed.dataset.token },
        body: JSON.stringify(data),
    });
    if (response.status !== 204) throw new Error('Refresh to check your changes');
}

function reset(card) {
    card.classList.remove('drag');
    card.style.transform = '';
    card.style.opacity = '';
    card.querySelector('.stamp').textContent = '';
}

async function decide(decision) {
    if (busy || !active || editing()) return;
    const card = active;

    busy = true;
    update();
    feed.style.overflowY = 'hidden';
    card.classList.remove('drag');
    card.style.transform = 'translateX(' + (decision === 'approved' ? 100 : -100) + '%)';
    card.style.opacity = '0';
    video(card).pause();
    try {
        await Promise.all([save(card, 'decision', { from: 'pending', decision }), new Promise(resolve => setTimeout(resolve, reduced ? 0 : 180))]);
        last = { card, decision, index: cards().indexOf(card) };
        const next = card.nextElementSibling || card.previousElementSibling;
        if (decision === 'approved') refreshCoverage();
        total--;
        card.remove();
        reset(card);
        show(next);
        notice.textContent = decision === 'approved' ? 'Approved · Added to queue' : 'Rejected';
    } catch {
        reset(card);
        show(card);
        notice.textContent = 'Could not confirm. Refresh to check.';
    } finally {
        feed.style.overflowY = '';
        busy = false;
        update();
    }
}

undo.onclick = async () => {
    if (busy || !last) return;
    busy = true;
    update();
    const { card, decision, index } = last;
    try {
        await save(card, 'decision', { from: decision, decision: 'pending' });
        if (decision === 'approved') refreshCoverage();
        total++;
        feed.insertBefore(card, feed.children[index] || null);
        last = null;
        show(card);
        notice.textContent = 'Back in review';
    } catch {
        notice.textContent = 'Undo failed. Check the queue.';
    } finally {
        busy = false;
        update();
    }
};

find('#approve').onclick = () => decide('approved');
find('#reject').onclick = () => decide('rejected');
sound.onclick = () => {
    video(active).muted = muted = !muted;
    play(active);
    update();
};

function toggle() {
    if (video(active).paused) play(active);
    else video(active).pause();
    notice.textContent = video(active).paused ? 'Paused · Tap to play' : 'Swipe up to skip';
}

function bindCard(card) {
    const player = video(card);
    player.ontimeupdate = () => player.parentElement.querySelector('progress').value = player.currentTime / player.duration || 0;
    card.querySelector('.trim')?.addEventListener('click', () => {
        if (busy || card !== active) return;
        video(card).pause();
        openTrim(card, muted);
    });
    card.querySelector('.edit').onclick = () => {
        if (busy || card !== active) return;
        video(card).pause();
        editor.querySelector('input').value = card.querySelector('.edit span').textContent;
        editor.showModal();
    };
    card.onpointerdown = event => {
        if (busy || !event.isPrimary || event.button || card !== active || event.target.closest('button,a')) return;
        gesture = { id: event.pointerId, x: event.clientX, y: event.clientY };
        card.setPointerCapture(event.pointerId);
    };
    card.onpointermove = event => {
        if (gesture?.id !== event.pointerId) return;
        const dx = event.clientX - gesture.x;
        const dy = event.clientY - gesture.y;
        if (!gesture.axis && Math.hypot(dx, dy) > 9) gesture.axis = Math.abs(dx) > Math.abs(dy) * 1.25 ? 'x' : 'y';
        if (gesture.axis !== 'x') return;
        card.classList.add('drag');
        card.style.transform = 'translateX(' + dx + 'px)';
        const stamp = card.querySelector('.stamp');
        stamp.textContent = dx > 0 ? 'APPROVE' : 'REJECT';
        stamp.style.color = dx > 0 ? '#bef872' : '#ff9a98';
    };
    card.onpointerup = event => {
        if (gesture?.id !== event.pointerId) return;
        const dx = event.clientX - gesture.x;
        const axis = gesture.axis;
        gesture = null;
        if (card === active && axis === 'x' && Math.abs(dx) >= Math.max(108, card.clientWidth * .25)) {
            decide(dx > 0 ? 'approved' : 'rejected');
        } else {
            reset(card);
            if (!axis && card === active && Math.abs(dx) < 9) toggle();
        }
    };
    card.onpointercancel = card.onlostpointercapture = event => {
        if (gesture?.id !== event.pointerId) return;
        gesture = null;
        reset(card);
    };
}

editor.querySelector('.quiet').onclick = () => editor.close();
editor.onclose = () => play(active);
editor.querySelector('form').onsubmit = async event => {
    event.preventDefault();
    const title = editor.querySelector('input').value.trim();
    if (!title || busy) return;
    busy = true;
    const card = active;
    try {
        await save(card, 'title', { title });
        card.querySelector('.edit span').textContent = title;
        editor.close();
        notice.textContent = 'Title saved';
    } catch {
        notice.textContent = 'Could not save title';
    } finally {
        busy = false;
        update();
    }
};

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) refreshCoverage();
    if (!active) return;
    if (document.hidden) video(active).pause();
    else play(active);
});
document.addEventListener('keydown', event => {
    if (editing() || busy || !active || event.repeat) return;
    if (event.key === 'ArrowRight') decide('approved');
    if (event.key === 'ArrowLeft') decide('rejected');
    if (event.code === 'Space' && !event.target.closest('button,a')) {
        event.preventDefault();
        toggle();
    }
});
cards().forEach(bindCard);
activate(feed.firstElementChild);
