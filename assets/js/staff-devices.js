document.addEventListener('DOMContentLoaded', () => {
    const message = document.getElementById('device-message');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    document.querySelectorAll('.js-reset-device').forEach((button) => {
        button.addEventListener('click', async () => {
            if (!window.confirm(`Reset the locked audio output for ${button.dataset.partnerName}?`)) return;
            button.disabled = true;
            message.textContent = 'Resetting the partner device lock…';
            try {
                const response = await fetch(`${window.ECHO_BASE || ''}/api/reset_audio_output.php`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ partner_id: Number(button.dataset.partnerId) })
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Device reset failed.');
                message.textContent = result.message;
                window.location.reload();
            } catch (error) {
                message.textContent = error.message || 'Could not reset the device lock.';
                button.disabled = false;
            }
        });
    });
});
