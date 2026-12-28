export function setupTrim(dialog, save, resume) {
    const find = selector => dialog.querySelector(selector);
    const player = find('video');
    const start = find('#trim-start');
    const end = find('#trim-end');
    const preview = find('#trim-play');
    const status = find('#trim-status');
    const time = seconds => Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
    let card, length, saving = false;

    function adjust(point) {
        player.pause();
        start.max = end.valueAsNumber - 1;
        end.min = start.valueAsNumber + 1;
        find('#start-time').textContent = time(start.valueAsNumber);
        find('#end-time').textContent = time(end.valueAsNumber);
        find('#trim-length').textContent = (end.valueAsNumber - start.valueAsNumber) + 's';
        player.currentTime = point === end ? end.valueAsNumber - 0.1 : start.valueAsNumber;
        for (const button of dialog.querySelectorAll('[data-step]')) {
            const field = find('#trim-' + button.dataset.point);
            button.disabled = saving || field.value === (button.dataset.step === '1' ? field.max : field.min);
        }
    }

    function range(from, to) {
        start.min = 0;
        start.max = length - 1;
        end.min = 1;
        end.max = length;
        start.value = from;
        end.value = to;
        adjust(start);
    }

    for (const field of [start, end]) field.oninput = () => adjust(field);
    for (const button of dialog.querySelectorAll('[data-step]')) {
        button.onclick = () => {
            const field = find('#trim-' + button.dataset.point);
            field.stepUp(Number(button.dataset.step));
            adjust(field);
        };
    }

    preview.onclick = async () => {
        if (!player.paused) return player.pause();
        player.currentTime = start.valueAsNumber;
        try { await player.play(); } catch { status.textContent = 'Could not play preview.'; }
    };
    player.onplay = () => preview.textContent = 'Ⅱ Pause';
    player.onpause = () => preview.textContent = '▶ Preview';
    player.ontimeupdate = () => {
        if (!player.paused && player.currentTime >= end.valueAsNumber) player.pause();
    };
    find('#trim-reset').onclick = () => range(0, length);
    find('#trim-cancel').onclick = () => dialog.close();
    dialog.oncancel = event => { if (saving) event.preventDefault(); };
    dialog.onclose = () => {
        player.pause();
        player.removeAttribute('src');
        player.load();
        resume();
    };

    find('form').onsubmit = async event => {
        event.preventDefault();
        if (saving) return;
        const from = start.valueAsNumber;
        const to = end.valueAsNumber;
        if (from === Number(card.dataset.start) && to === Number(card.dataset.end)) return dialog.close();
        saving = true;
        player.pause();
        status.textContent = 'Saving clip…';
        for (const field of find('form').elements) field.disabled = true;
        try {
            await save(card, 'trim', { start: from, end: to });
            card.dataset.start = from;
            card.dataset.end = to;
            card.querySelector('.length').textContent = (to - from) + 's';
            card.querySelector('.trim').textContent = to - from < length ? '✂ Trimmed' : '✂ Trim';
            card.querySelector('video').load();
            dialog.close();
        } catch {
            status.textContent = 'Save not confirmed. Refresh before approving.';
        } finally {
            saving = false;
            for (const field of find('form').elements) field.disabled = false;
            if (dialog.open) adjust(start);
        }
    };

    return (selected, muted) => {
        card = selected;
        length = Number(card.dataset.duration);
        status.textContent = '';
        player.muted = muted;
        player.preload = 'auto';
        player.src = '/clips/' + card.dataset.id + '?uncut=1';
        range(card.dataset.start, card.dataset.end);
        dialog.showModal();
    };
}
