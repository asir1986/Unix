document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('route-form');
    const select = document.getElementById('route-select');
    const start = document.getElementById('gps-start');
    const status = document.getElementById('route-status');
    if (!form || !select || !start || !status) return;

    const locationRefreshMs = 5 * 60 * 1000;
    const locationOptions = { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 };
    window.ECHO_GATE = window.ECHO_GATE || { deviceReady: false, routeReady: false };
    window.ECHO_GATE.routeReady = false;
    window.ECHO_LAST_GPS = null;
    let monitoring = false;
    let refreshTimer = null;
    let locationCheck = null;
    let monitoringGeneration = 0;

    const updateGate = (ready, message) => {
        window.ECHO_GATE.routeReady = ready;
        status.textContent = message;
        document.dispatchEvent(new Event('echo:gate-update'));
    };
    const stopMonitoring = () => {
        monitoring = false;
        monitoringGeneration += 1;
        if (refreshTimer !== null) window.clearTimeout(refreshTimer);
        refreshTimer = null;
        locationCheck = null;
    };
    const scheduleNextCheck = () => {
        if (!monitoring) return;
        if (refreshTimer !== null) window.clearTimeout(refreshTimer);
        refreshTimer = window.setTimeout(() => {
            refreshTimer = null;
            checkRouteLocation();
        }, locationRefreshMs);
    };
    const verifyPosition = async (position, generation) => {
        if (generation !== monitoringGeneration) return false;
        const gps = {
            route_id: Number(window.ECHO_ROUTE.id),
            latitude: position.coords.latitude,
            longitude: position.coords.longitude,
            accuracy: position.coords.accuracy,
            timestamp: position.timestamp
        };
        try {
            const response = await fetch(`${window.ECHO_BASE || ''}/api/verify_route.php`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.ECHO_CSRF || '' },
                body: JSON.stringify(gps)
            });
            const result = await response.json();
            if (generation !== monitoringGeneration) return false;
            if (!response.ok) throw new Error(result.message || result.error || 'Route verification failed.');
            if (result.valid) {
                window.ECHO_LAST_GPS = gps;
                updateGate(true, monitoring
                    ? 'Your route is ready. We will check it again in 5 minutes.'
                    : 'Your route is ready. You can play music now.');
                return true;
            } else {
                window.ECHO_LAST_GPS = null;
                const message = result.message || 'Move to your selected route and try again.';
                updateGate(false, monitoring ? `${message} We will check again in 5 minutes.` : message);
                return false;
            }
        } catch (error) {
            if (generation !== monitoringGeneration) return false;
            window.ECHO_LAST_GPS = null;
            const message = error.message || 'We could not check your location. Please try again.';
            updateGate(false, monitoring ? `${message} We will check again in 5 minutes.` : message);
            console.error('GPS route verification failed:', error);
            return false;
        }
    };
    const checkRouteLocation = () => {
        if (!window.ECHO_ROUTE || !window.ECHO_ROUTE.id) {
            updateGate(false, 'Choose your work route first.');
            return Promise.resolve(false);
        }
        if (!navigator.geolocation) {
            updateGate(false, 'This browser cannot share your location. Try Chrome and allow location access.');
            return Promise.resolve(false);
        }
        if (locationCheck) return locationCheck;

        const generation = monitoringGeneration;
        status.textContent = 'Checking your location…';
        let currentCheck;
        currentCheck = new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(resolve, reject, locationOptions);
        }).then((position) => verifyPosition(position, generation)).catch((error) => {
            if (generation !== monitoringGeneration) return false;
            window.ECHO_LAST_GPS = null;
            const message = error.code === error.PERMISSION_DENIED
                ? 'Location access is needed. Allow it in your browser when asked.'
                : error.code === error.POSITION_UNAVAILABLE
                    ? 'We cannot find your location. Turn on location services and try again.'
                    : error.code === error.TIMEOUT
                        ? 'Location took too long. Keep location services on and try again.'
                        : error.message || 'We could not check your location. Please try again.';
            updateGate(false, monitoring ? `${message} We will check again in 5 minutes.` : message);
            console.warn('Browser geolocation failed:', error.message);
            return false;
        }).finally(() => {
            if (locationCheck === currentCheck) locationCheck = null;
            if (generation === monitoringGeneration) scheduleNextCheck();
        });
        locationCheck = currentCheck;
        return locationCheck;
    };
    window.echoCheckRouteLocation = checkRouteLocation;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const routeId = Number(select.value);
        if (!routeId) return;
        stopMonitoring();
        start.textContent = 'Check my location';
        window.ECHO_LAST_GPS = null;
        updateGate(false, 'Saving your route…');
        try {
            const response = await fetch(`${window.ECHO_BASE || ''}/api/select_route.php`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.ECHO_CSRF || '' },
                body: JSON.stringify({ route_id: routeId })
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Could not select that route.');
            window.ECHO_ROUTE = { id: result.route_id, name: result.route_name };
            window.dispatchEvent(new Event('echo:route-changed'));
            updateGate(false, 'Route saved. Tap “Check my location” and allow access when asked.');
            start.disabled = false;
        } catch (error) {
            updateGate(false, error.message || 'Could not select that route.');
        }
    });

    start.addEventListener('click', () => {
        if (!window.ECHO_ROUTE || !window.ECHO_ROUTE.id) {
            updateGate(false, 'Choose your work route first.');
            return;
        }
        if (!navigator.geolocation) {
            updateGate(false, 'This browser cannot share your location. Try Chrome and allow location access.');
            return;
        }
        if (monitoring) {
            stopMonitoring();
            window.ECHO_LAST_GPS = null;
            start.textContent = 'Check my location';
            updateGate(false, 'Location check paused. Tap the button to try again.');
            return;
        }

        monitoring = true;
        start.textContent = 'Stop location check';
        checkRouteLocation();
    });

    if (!navigator.geolocation) {
        start.disabled = true;
        updateGate(false, 'This browser cannot share your location. Try Chrome and allow location access.');
    } else if (!window.ECHO_ROUTE || !window.ECHO_ROUTE.id) {
        updateGate(false, 'Choose your work route before starting music.');
    }

    window.addEventListener('beforeunload', stopMonitoring);
});
