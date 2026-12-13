(() => {
    if (!window.nagConfig?.host || location.hash.startsWith('#player/')) return;
    const root = document.querySelector('#nag');
    if (!root) return;

    const controls = document.createElement('div');
    controls.className = 'nag-sound';
    controls.setAttribute('role', 'group');
    controls.setAttribute('aria-label', 'Música de la partida');
    controls.innerHTML = `
        <button type="button" class="link" data-mute>Silenciar</button>
        <input type="range" aria-label="Volumen" min="0" max="100" value="35">
        <button type="button" class="link" data-next aria-label="Siguiente canción">Cambiar ♫</button>
        <small role="status"></small>`;
    const mute = controls.querySelector('[data-mute]');
    const volume = controls.querySelector('input');
    const next = controls.querySelector('[data-next]');
    const message = controls.querySelector('small');
    const library = window.nagTracks;
    const bags = {lobby: [], general: [], victory: []};
    const preferenceKey = 'nag:projection:audio';
    const fadeMs = 250; // Fade out and back in over half a second.
    let muted = false;
    try {
        const saved = JSON.parse(localStorage.getItem(preferenceKey));
        if (Number.isInteger(saved?.volume) && saved.volume >= 0 && saved.volume <= 100) {
            volume.value = String(saved.volume);
        }
        muted = saved?.muted === true;
    } catch {
        // Private browsing can disable storage. Use the controls in memory.
    }

    const failed = new Set();
    let category, cue, audio, last, timer, generation = 0, gain = 0;
    let blocked = false, ready = false;

    function pick() {
        const bag = bags[category];
        if (!bag.length) {
            bag.push(...library[category].filter(url => !failed.has(url)));
        }
        const choices = bag.length > 1 ? bag.filter(url => url !== last) : bag;
        if (!choices.length) return null;
        const url = choices[Math.floor(Math.random() * choices.length)];
        bag.splice(bag.indexOf(url), 1);
        return url;
    }

    function applyVolume() {
        audio.volume = gain * Number(volume.value) / 100;
    }

    function updatePreferences(save) {
        audio.muted = muted;
        mute.textContent = muted ? 'Activar sonido' : 'Silenciar';
        if (!save) return;
        try {
            localStorage.setItem(preferenceKey, JSON.stringify({volume: Number(volume.value), muted}));
        } catch {
            // Playback remains available when storage is blocked.
        }
    }

    function fade(target, done) {
        clearInterval(timer);
        const start = gain;
        const began = performance.now();
        timer = setInterval(() => {
            const fraction = Math.min(1, (performance.now() - began) / fadeMs);
            gain = start + (target - start) * fraction;
            applyVolume();
            if (fraction === 1) {
                clearInterval(timer);
                done?.();
            }
        }, 25);
    }

    function init() {
        if (audio) return;
        audio = new Audio();
        audio.preload = 'none';
        audio.loop = true;
        updatePreferences(false);
    }

    async function play(id) {
        blocked = false;
        ready = false;
        message.textContent = '';
        try {
            await audio.play();
            if (id !== generation) return;
            ready = true;
            if (cue) fade(1);
        } catch (error) {
            if (id !== generation) return;
            if (error.name === 'NotSupportedError') {
                failed.add(last);
                change();
            } else {
                blocked = true;
                message.textContent = 'Audio en pausa hasta la siguiente interacción.';
            }
        }
    }

    function change() {
        const id = ++generation;
        clearInterval(timer);
        const switchTrack = () => {
            audio.pause();
            blocked = ready = false;
            next.disabled = library[category].filter(url => !failed.has(url)).length < 2;
            last = pick();
            if (!last) {
                message.textContent = 'Sin pistas disponibles';
                return;
            }
            audio.src = last;
            gain = 0;
            applyVolume();
            play(id);
        };
        if (audio.paused || !audio.volume || audio.muted) switchTrack();
        else fade(0, switchTrack);
    }

    // Use the original gesture, before awaiting the REST response. Fade in only
    // after authorization, reusing the same element for subsequent tracks.
    window.addEventListener('nag:host-entry', () => {
        init();
        category = 'lobby';
        change();
    });
    function retry() {
        if (audio && cue && blocked) play(++generation);
    }
    window.addEventListener('click', retry);
    window.addEventListener('keydown', retry);

    next.onclick = change;
    mute.onclick = () => {
        muted = !muted;
        updatePreferences(true);
    };
    volume.oninput = () => {
        applyVolume();
        if (Number(volume.value) > 0) muted = false;
        updatePreferences(true);
    };

    function stop() {
        generation++;
        clearInterval(timer);
        audio?.pause();
        audio = null;
        controls.remove();
        cue = null;
    }

    window.addEventListener('nag:state', ({detail: s}) => {
        if (s.role !== 'host') return stop();
        const phase = ['lobby', 'finished'].includes(s.state) ? s.state : s.round_id;
        const key = [s.code, s.run_no, phase].join('/');
        if (key === cue) return;
        const prepared = !cue && audio && s.state === 'lobby';
        cue = key;
        category = s.state === 'lobby' ? 'lobby' : s.state === 'finished' ? 'victory' : 'general';
        init();
        if (!controls.isConnected) root.querySelector('.mast').append(controls);
        if (!prepared) change();
        else if (ready) fade(1);
    });
    window.addEventListener('nag:entry-failed', stop);
    window.addEventListener('nag:lost', stop);
    window.addEventListener('pagehide', event => {
        if (!event.persisted || !audio) return stop();
        generation++;
        clearInterval(timer);
        audio.pause();
        blocked = Boolean(last);
    });
    window.addEventListener('pageshow', retry);
})();
