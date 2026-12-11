(() => {
    'use strict';
    const audio = document.getElementById('audio-element');
    const button = document.getElementById('play-toggle');
    if (!audio || !button) return;

    const tracks = Array.isArray(window.ECHO_TRACKS) ? window.ECHO_TRACKS : [];
    const interval = Math.max(1, Number(window.ECHO_SETTINGS && window.ECHO_SETTINGS.adInterval) || 120);
    const title = document.getElementById('player-title');
    const artist = document.getElementById('player-artist');
    const state = document.getElementById('player-state');
    const elapsedLabel = document.getElementById('elapsed-time');
    const durationLabel = document.getElementById('duration-time');
    const progress = document.getElementById('progress-fill');
    const volume = document.getElementById('volume-control');
    const rows = [...document.querySelectorAll('[data-track]')];
    let activeIndex = -1;
    let activeTrackSeconds = 0;
    let isAd = false;
    let busy = false;
    let recoveringAd = false;
    let expectedTime = 0;
    let lastMediaTime = 0;

    const hasPlaybackAccess = () => Boolean(window.ECHO_GATE && window.ECHO_GATE.deviceReady && window.ECHO_GATE.routeReady);
    const gateStatus = () => {
        if (!window.ECHO_GATE || !window.ECHO_GATE.deviceReady) return 'SET UP YOUR SPEAKER';
        if (!window.ECHO_GATE.routeReady) return 'CHECK YOUR LOCATION';
        return 'READY';
    };
    const formatTime = (seconds) => {
        const whole = Math.max(0, Math.floor(seconds || 0));
        return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`;
    };
    const markPlaying = () => {
        rows.forEach((row, index) => {
            const active = index === activeIndex;
            row.classList.toggle('is-playing', active && !isAd && !audio.paused);
            const control = row.querySelector('[data-play-track]');
            if (control) {
                control.disabled = isAd || busy || !hasPlaybackAccess() || (activeIndex >= 0 && !active);
                control.textContent = active && !audio.paused && !isAd ? 'Ⅱ' : '▶';
                control.setAttribute('aria-label', active && !audio.paused ? 'Pause current track' : `Play ${tracks[index].title}`);
            }
        });
        if (window.echoUpdateTrackFilter) window.echoUpdateTrackFilter();
    };
    const setState = (label) => {
        state.textContent = label;
        button.disabled = isAd || busy || !hasPlaybackAccess() || activeIndex < 0;
        button.textContent = audio.paused ? '▶' : 'Ⅱ';
        button.setAttribute('aria-label', audio.paused ? 'Play' : 'Pause');
    };
    const setTrack = (index) => {
        if (!tracks.length) return;
        activeIndex = (index + tracks.length) % tracks.length;
        activeTrackSeconds = 0;
        isAd = false;
        expectedTime = 0;
        lastMediaTime = 0;
        const track = tracks[activeIndex];
        title.textContent = track.title;
        artist.textContent = track.artist;
        state.textContent = 'NOW PLAYING';
        audio.src = track.src;
        elapsedLabel.textContent = '0:00';
        durationLabel.textContent = formatTime(track.duration);
        progress.style.width = '0%';
        markPlaying();
    };
    const playCurrent = async () => {
        if (!hasPlaybackAccess()) {
            state.textContent = gateStatus();
            button.disabled = true;
            return;
        }
        if (activeIndex < 0 && tracks.length) setTrack(0);
        if (activeIndex < 0 || isAd || busy) return;
        try {
            await audio.play();
            state.textContent = 'NOW PLAYING';
            setState(state.textContent);
            markPlaying();
        } catch (error) {
            state.textContent = 'TAP TO PLAY';
            button.disabled = false;
            console.error('Audio playback could not start:', error);
        }
    };
    const recoverAd = async () => {
        if (recoveringAd || !isAd) return;
        recoveringAd = true;
        busy = true;
        state.textContent = 'AD UNAVAILABLE';
        const token = audio.dataset.completionToken;
        if (token) {
            try {
                const response = await fetch(`${window.ECHO_BASE || ''}/api/log_ad_completion.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.ECHO_CSRF || '' },
                    body: new URLSearchParams({ token, action: 'cancel' }),
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'Could not release the ad slot.');
            } catch (error) {
                console.error('Ad slot could not be released:', error);
            }
        }
        audio.dataset.completionToken = '';
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
        isAd = false;
        busy = false;
        activeIndex = -1;
        activeTrackSeconds = 0;
        title.textContent = 'Choose a station';
        artist.textContent = 'Your music starts here';
        elapsedLabel.textContent = '0:00';
        durationLabel.textContent = '0:00';
        progress.style.width = '0%';
        state.textContent = 'AD UNAVAILABLE';
        button.disabled = tracks.length === 0;
        markPlaying();
        recoveringAd = false;
    };
    const requestAd = async () => {
        if (busy || activeIndex < 0) return;
        if (!hasPlaybackAccess()) {
            audio.pause();
            state.textContent = gateStatus();
            return;
        }
        if (typeof window.echoCheckRouteLocation !== 'function') {
            audio.pause();
            state.textContent = 'CHECK YOUR LOCATION';
            button.disabled = true;
            console.error('The route location checker is unavailable.');
            return;
        }
        busy = true;
        state.textContent = 'CHECKING LOCATION';
        button.disabled = true;
        markPlaying();
        try {
            const routeReady = await window.echoCheckRouteLocation();
            const gps = window.ECHO_LAST_GPS;
            if (!routeReady || !gps || !hasPlaybackAccess()) {
                busy = false;
                state.textContent = gateStatus();
                setState(state.textContent);
                markPlaying();
                return;
            }
            isAd = true;
            audio.pause();
            audio.removeAttribute('src');
            audio.load();
            expectedTime = 0;
            lastMediaTime = 0;
            state.textContent = 'LOADING AD';
            const response = await fetch(`${window.ECHO_BASE || ''}/api/ad_engine.php`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.ECHO_CSRF || '' },
                body: new URLSearchParams({
                    track_id: String(tracks[activeIndex].id),
                    route_id: String(gps.route_id),
                    latitude: String(gps.latitude),
                    longitude: String(gps.longitude),
                    accuracy: String(gps.accuracy),
                    timestamp: String(gps.timestamp)
                }),
                credentials: 'same-origin'
            });
            const ad = await response.json();
            if (!response.ok) throw new Error(ad.error || 'Unable to load an ad.');
            audio.dataset.completionToken = ad.token;
            audio.src = ad.src;
            title.textContent = ad.title;
            artist.textContent = ad.type === 'default_uniks' ? 'Uniks platform promo' : 'Paid campaign';
            durationLabel.textContent = formatTime(ad.duration);
            elapsedLabel.textContent = '0:00';
            progress.style.width = '0%';
            state.textContent = 'AD · PAUSE DISABLED';
            await audio.play();
            busy = false;
            setState(state.textContent);
            markPlaying();
        } catch (error) {
            if (isAd) {
                await recoverAd();
            } else {
                busy = false;
                audio.pause();
                if (window.ECHO_GATE) window.ECHO_GATE.routeReady = false;
                window.ECHO_LAST_GPS = null;
                state.textContent = 'CHECK YOUR LOCATION';
                button.disabled = true;
                document.dispatchEvent(new Event('echo:gate-update'));
            }
            console.error('Ad break failed:', error);
        }
    };
    const advanceAfterAd = async () => {
        busy = true;
        state.textContent = 'NEXT TRACK';
        setTrack((activeIndex + 1) % tracks.length);
        busy = false;
        await playCurrent();
    };

    audio.addEventListener('timeupdate', () => {
        expectedTime = audio.currentTime;
        if (isAd) {
            const duration = Number.isFinite(audio.duration) ? audio.duration : 0;
            elapsedLabel.textContent = formatTime(audio.currentTime);
            durationLabel.textContent = formatTime(duration);
            progress.style.width = duration ? `${Math.min(100, audio.currentTime / duration * 100)}%` : '0%';
            return;
        }
        if (!audio.paused && !busy) {
            activeTrackSeconds += Math.max(0, audio.currentTime - lastMediaTime);
        }
        lastMediaTime = audio.currentTime;
        const duration = Number.isFinite(audio.duration) ? audio.duration : tracks[activeIndex]?.duration || 0;
        elapsedLabel.textContent = formatTime(audio.currentTime);
        durationLabel.textContent = formatTime(duration);
        progress.style.width = duration ? `${Math.min(100, audio.currentTime / duration * 100)}%` : '0%';
        if (activeTrackSeconds >= interval) requestAd();
    });
    const blockSeeking = () => {
        if (Math.abs(audio.currentTime - expectedTime) > 0.75) {
            audio.currentTime = expectedTime;
        }
    };
    audio.addEventListener('seeking', blockSeeking);
    audio.addEventListener('seeked', blockSeeking);
    audio.addEventListener('ended', async () => {
        if (isAd) {
            const token = audio.dataset.completionToken;
            busy = true;
            try {
                const routeReady = typeof window.echoCheckRouteLocation === 'function'
                    && await window.echoCheckRouteLocation();
                const gps = window.ECHO_LAST_GPS;
                if (!routeReady || !gps || !hasPlaybackAccess()) {
                    await recoverAd();
                    state.textContent = gateStatus();
                    button.disabled = !hasPlaybackAccess() || tracks.length === 0;
                    return;
                }
                const response = await fetch(`${window.ECHO_BASE || ''}/api/log_ad_completion.php`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': window.ECHO_CSRF || '' },
                    body: new URLSearchParams({
                        token: token || '',
                        latitude: String(gps.latitude),
                        longitude: String(gps.longitude),
                        accuracy: String(gps.accuracy),
                        timestamp: String(gps.timestamp)
                    }),
                    credentials: 'same-origin'
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.error || 'Could not record ad completion.');
                audio.dataset.completionToken = '';
                isAd = false;
                busy = false;
                await advanceAfterAd();
            } catch (error) {
                busy = false;
                state.textContent = 'COMPLETION ERROR';
                button.disabled = true;
                console.error('Ad completion could not be recorded:', error);
            }
            return;
        }
        if (activeIndex >= 0) {
            activeTrackSeconds = interval;
            requestAd();
        }
    });
    audio.addEventListener('play', () => {
        lastMediaTime = audio.currentTime;
        if (!isAd) state.textContent = 'NOW PLAYING';
        setState(state.textContent);
        markPlaying();
    });
    audio.addEventListener('pause', () => {
        if (isAd && !busy && !audio.ended) {
            if (!hasPlaybackAccess()) {
                state.textContent = gateStatus();
                markPlaying();
                return;
            }
            audio.play().catch((error) => console.error('Ad playback could not resume:', error));
            return;
        }
        lastMediaTime = audio.currentTime;
        setState(isAd ? 'AD · PAUSE DISABLED' : 'PAUSED');
        markPlaying();
    });
    audio.addEventListener('error', () => {
        if (isAd) {
            recoverAd();
            return;
        }
        state.textContent = 'TRACK UNAVAILABLE';
        activeIndex = -1;
        button.disabled = tracks.length === 0;
        markPlaying();
        console.error('The selected track audio could not be loaded.');
    });
    button.addEventListener('click', () => {
        if (isAd || busy || !hasPlaybackAccess()) return;
        if (audio.paused) playCurrent();
        else audio.pause();
    });
    rows.forEach((row) => {
        const control = row.querySelector('[data-play-track]');
        if (!control) return;
        control.addEventListener('click', () => {
            if (!hasPlaybackAccess() || isAd || busy) {
                state.textContent = gateStatus();
                return;
            }
            const index = Number(control.dataset.playTrack);
            if (index === activeIndex && !audio.paused && !isAd) {
                audio.pause();
                return;
            }
            if (index !== activeIndex) setTrack(index);
            playCurrent();
        });
    });
    document.addEventListener('echo:gate-update', () => {
        if (!hasPlaybackAccess() && !audio.paused) audio.pause();
        if (hasPlaybackAccess() && isAd && audio.paused && !busy) {
            audio.play().catch((error) => console.error('Ad playback could not resume:', error));
        }
        if (!hasPlaybackAccess() && audio.paused) state.textContent = gateStatus();
        button.disabled = isAd || busy || !hasPlaybackAccess() || activeIndex < 0;
        markPlaying();
    });
    window.addEventListener('echo:route-changed', async () => {
        if (isAd) {
            await recoverAd();
        } else {
            audio.pause();
            activeIndex = -1;
            activeTrackSeconds = 0;
            title.textContent = 'Choose a station';
            artist.textContent = 'Your music starts here';
            state.textContent = 'CHECK YOUR LOCATION';
            elapsedLabel.textContent = '0:00';
            progress.style.width = '0%';
            button.disabled = true;
            markPlaying();
        }
    });
    if (volume) volume.addEventListener('input', () => { audio.volume = Number(volume.value); });
    audio.volume = volume ? Number(volume.value) : 0.8;
    document.addEventListener('keydown', (event) => {
        if (event.code === 'MediaTrackNext' || event.code === 'MediaTrackPrevious') {
            event.preventDefault();
            return;
        }
        if (event.code === 'MediaPlayPause') {
            event.preventDefault();
            if (!isAd && !busy) button.click();
        }
    });
    if (navigator.mediaSession) {
        navigator.mediaSession.setActionHandler('nexttrack', () => {});
        navigator.mediaSession.setActionHandler('previoustrack', () => {});
        navigator.mediaSession.setActionHandler('seekto', () => {});
    }
    button.disabled = tracks.length === 0 || !hasPlaybackAccess();
    markPlaying();
})();
