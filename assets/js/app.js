document.addEventListener('DOMContentLoaded', () => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    const csrf = meta ? meta.content : '';
    const name = document.getElementById('device-name');
    const detail = document.getElementById('device-detail');
    const speakerName = document.getElementById('speaker-name');
    const speakerLocation = document.getElementById('speaker-location');
    const action = document.getElementById('device-action');
    const connect = document.getElementById('speaker-connect');
    const audio = document.getElementById('audio-element');
    const outputPicker = navigator.mediaDevices && typeof navigator.mediaDevices.selectAudioOutput === 'function';
    const canRouteAudio = audio && typeof audio.setSinkId === 'function';

    const setDevice = (label, sublabel) => {
        if (name) name.textContent = label;
        if (detail) detail.textContent = sublabel;
        if (speakerName) speakerName.textContent = label;
        if (speakerLocation) speakerLocation.textContent = sublabel;
    };

    if (canRouteAudio && sessionStorage.getItem('echoAudioOutputId')) {
        audio.setSinkId(sessionStorage.getItem('echoAudioOutputId')).then(() => {
            setDevice(sessionStorage.getItem('echoAudioOutputLabel') || 'Selected audio output', 'Browser audio routing active');
        }).catch((error) => console.error('Saved audio output could not be restored:', error));
    }

    if (!outputPicker && !('bluetooth' in navigator)) {
        setDevice('Browser audio output', 'Bluetooth discovery is not supported');
        if (action) action.disabled = true;
        if (connect) {
            connect.disabled = true;
            connect.textContent = 'Audio device selection unavailable';
        }
    } else {
        setDevice('No speaker selected', outputPicker ? 'Choose an available audio output' : 'Audio plays through your current output');
    }

    const pair = async () => {
        if (outputPicker) {
            try {
                const device = await navigator.mediaDevices.selectAudioOutput();
                if (canRouteAudio) await audio.setSinkId(device.deviceId);
                sessionStorage.setItem('echoAudioOutputId', device.deviceId);
                sessionStorage.setItem('echoAudioOutputLabel', device.label || 'Selected audio output');
                setDevice(device.label || 'Selected audio output', canRouteAudio ? 'Browser audio routing active' : 'Selected · applies when the player is available');
                return;
            } catch (error) {
                if (error.name === 'NotFoundError' || error.name === 'AbortError') return;
                console.error('Audio output selection failed:', error);
            }
        }
        if (!navigator.bluetooth || typeof navigator.bluetooth.requestDevice !== 'function') return;
        try {
            const device = await navigator.bluetooth.requestDevice({ acceptAllDevices: true });
            setDevice(device.name || 'Bluetooth device selected', 'Bluetooth device discovered · output routing is managed by your system');
        } catch (error) {
            if (error.name !== 'NotFoundError') {
                setDevice('Bluetooth selection unavailable', 'Use your operating system audio settings');
            }
        }
    };
    if (action) action.addEventListener('click', pair);
    if (connect) connect.addEventListener('click', pair);

    document.querySelectorAll('form[method="post"]').forEach((form) => {
        const fileInput = form.querySelector('input[type="file"]');
        if (fileInput) {
            fileInput.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                if (file && file.size > 5 * 1024 * 1024) {
                    fileInput.setCustomValidity('Choose a file smaller than 5 MB.');
                } else {
                    fileInput.setCustomValidity('');
                }
            });
        }
    });

    const search = document.getElementById('track-search');
    const filter = document.getElementById('track-filter');
    const rows = [...document.querySelectorAll('[data-track]')];
    const updateRows = () => {
        const term = search ? search.value.trim().toLowerCase() : '';
        rows.forEach((row) => {
            const matches = (row.dataset.title || '').includes(term);
            const playingOnly = filter && filter.value === 'playing';
            const isPlaying = row.classList.contains('is-playing');
            row.hidden = !matches || (playingOnly && !isPlaying);
        });
    };
    if (search) search.addEventListener('input', updateRows);
    if (filter) filter.addEventListener('change', updateRows);
    window.echoUpdateTrackFilter = updateRows;

    if (csrf) {
        window.ECHO_CSRF = csrf;
    }
});
