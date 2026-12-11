document.addEventListener('DOMContentLoaded', () => {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    window.ECHO_CSRF = csrfMeta ? csrfMeta.content : '';
    window.ECHO_GATE = window.ECHO_GATE || { deviceReady: false, routeReady: false };

    const audio = document.getElementById('audio-element');
    const connect = document.getElementById('speaker-connect');
    const useDefault = document.getElementById('speaker-default');
    const deviceName = document.getElementById('device-name');
    const deviceDetail = document.getElementById('device-detail');
    const speakerName = document.getElementById('speaker-name');
    const speakerLocation = document.getElementById('speaker-location');
    const binding = window.ECHO_DEVICE || { id: null, name: null };
    const secureContext = window.isSecureContext === true;
    const outputPicker = navigator.mediaDevices && typeof navigator.mediaDevices.selectAudioOutput === 'function';
    const canRouteAudio = Boolean(audio && typeof audio.setSinkId === 'function');
    const canChooseOutput = secureContext && Boolean(outputPicker && canRouteAudio);

    if (audio && connect) {
    let outputReady = false;
    const status = (name, detail) => {
        if (deviceName) deviceName.textContent = name;
        if (deviceDetail) deviceDetail.textContent = detail;
        if (speakerName) speakerName.textContent = name;
        if (speakerLocation) speakerLocation.textContent = detail;
    };
    const setDeviceReady = (ready, detail, name = '') => {
        window.ECHO_GATE.deviceReady = ready;
        status(name || (ready ? (binding.name || 'Speaker ready') : (binding.id ? 'Saved speaker not found' : 'Speaker not set up')), detail);
        document.dispatchEvent(new Event('echo:gate-update'));
    };
    const outputSupportMessage = () => {
        if (!canChooseOutput) return 'Use this device’s speaker or headphones. Music will play through your normal sound settings.';
        if (binding.id) return 'The registered output is unavailable. Reconnect it, then verify the locked output.';
        return 'Choose your speaker below, or use this device’s speaker.';
    };
    const saveOutputBinding = async (deviceId, deviceName) => {
        const response = await fetch(`${window.ECHO_BASE || ''}/api/register_audio_output.php`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.ECHO_CSRF },
            body: JSON.stringify({ device_id: deviceId, device_name: deviceName })
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || 'We could not save your speaker setup. Please try again.');
        binding.id = deviceId;
        binding.name = deviceName;
    };
    const registerDefaultOutput = async () => {
        if (canRouteAudio) await audio.setSinkId('default');
        if (!binding.defaultId) throw new Error('Refresh the page and try setting up your speaker again.');
        if (binding.id !== binding.defaultId) {
            await saveOutputBinding(binding.defaultId, 'This device’s speaker');
        }
        outputReady = true;
        setDeviceReady(true, 'Music will play through the speaker or headphones selected on your device.', 'Using this device');
        refreshOutputButtons();
    };
    const refreshOutputButtons = () => {
        if (connect) connect.textContent = canChooseOutput
            ? (binding.id && !binding.id.startsWith('default:') ? 'Check my saved speaker' : 'Choose a speaker')
            : 'Use this device’s speaker';
        if (useDefault) useDefault.hidden = !canChooseOutput || Boolean(binding.id && binding.id.startsWith('default:'));
    };
    const refreshDeviceGate = (detail) => {
        setDeviceReady(outputReady, detail || (outputReady
            ? 'Selected output is available. The browser cannot confirm that it is Bluetooth.'
            : outputSupportMessage()));
    };

    refreshOutputButtons();
    if (binding.id && binding.id.startsWith('default:')) {
        outputReady = true;
        setDeviceReady(true, 'Music will play through the speaker or headphones selected on your device.', 'Using this device');
    } else if (audio && binding.id && canRouteAudio) {
        audio.setSinkId(binding.id).then(() => {
            outputReady = true;
            setDeviceReady(true, 'Your saved speaker is ready.', binding.name);
        }).catch(() => {
            outputReady = false;
            setDeviceReady(false, 'We could not find your saved speaker. Try choosing it again or use this device’s speaker.');
        });
    } else {
        refreshDeviceGate();
    }

    const chooseOutput = async () => {
        const output = await navigator.mediaDevices.selectAudioOutput();
        if (output.deviceId === 'default') {
            await registerDefaultOutput();
            return;
        }
        const isDefaultBinding = Boolean(binding.id && binding.id.startsWith('default:'));
        if (binding.id && !isDefaultBinding && output.deviceId !== binding.id) {
            audio.pause();
            outputReady = false;
            setDeviceReady(false, 'This account is saved to a different speaker. Use this device’s speaker, or ask your manager to reset it.');
            return;
        }

        await audio.setSinkId(output.deviceId);
        if (!binding.id || isDefaultBinding) {
            await saveOutputBinding(output.deviceId, output.label || 'Selected speaker');
        }
        outputReady = true;
        setDeviceReady(true, 'Your speaker is ready. You can start playing music.', binding.name);
        refreshOutputButtons();
    };
    const runOutputAction = async (action) => {
        if (connect) connect.disabled = true;
        if (useDefault) useDefault.disabled = true;
        try {
            await action();
        } catch (error) {
            outputReady = false;
            const message = error.name === 'NotFoundError' || error.name === 'AbortError'
                ? 'No speaker was chosen. Try again or use this device’s speaker.'
                : (error.message || 'Speaker setup did not finish. Check your sound settings and try again.');
            setDeviceReady(false, message);
            console.error('Audio output setup failed:', error);
        } finally {
            if (connect) connect.disabled = false;
            if (useDefault) useDefault.disabled = false;
            refreshOutputButtons();
        }
    };

    connect.addEventListener('click', () => runOutputAction(canChooseOutput ? chooseOutput : registerDefaultOutput));
    if (useDefault) useDefault.addEventListener('click', () => runOutputAction(registerDefaultOutput));

    if (canChooseOutput && navigator.mediaDevices && typeof navigator.mediaDevices.addEventListener === 'function' && binding.id && !binding.id.startsWith('default:') && audio) {
        navigator.mediaDevices.addEventListener('devicechange', async () => {
            try {
                const outputs = await navigator.mediaDevices.enumerateDevices();
                const present = outputs.some((item) => item.kind === 'audiooutput' && item.deviceId === binding.id);
                if (!present) {
                    outputReady = false;
                    audio.pause();
                    setDeviceReady(false, 'Your saved speaker is not available. Choose it again or use this device’s speaker.');
                    return;
                }
                await audio.setSinkId(binding.id);
                outputReady = true;
                setDeviceReady(true, 'Your saved speaker is ready.', binding.name);
            } catch (error) {
                outputReady = false;
                audio.pause();
                setDeviceReady(false, 'Your saved speaker is not available. Choose it again or use this device’s speaker.');
                console.warn('Audio output changed:', error.message);
            }
        });
    }
    }

    document.querySelectorAll('form[method="post"]').forEach((form) => {
        const fileInput = form.querySelector('input[type="file"]');
        if (fileInput) {
            fileInput.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                fileInput.setCustomValidity(file && file.size > 30 * 1024 * 1024 ? 'Choose a file up to 30 MB.' : '');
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
            row.hidden = !matches || (playingOnly && !row.classList.contains('is-playing'));
        });
    };
    if (search) search.addEventListener('input', updateRows);
    if (filter) filter.addEventListener('change', updateRows);
    window.echoUpdateTrackFilter = updateRows;
});
