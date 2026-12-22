// Re-check page: "near me", and sending a report without leaving the list.
// Without this script the buttons still work as ordinary forms.

const nearForm = document.querySelector('[data-recheck-near]');
if (nearForm && 'geolocation' in navigator) {
    nearForm.hidden = false;
    const problem = nearForm.querySelector('[data-recheck-near-error]');

    nearForm.addEventListener('submit', (event) => {
        if (nearForm.elements.lat.value) return; // located: let it go
        event.preventDefault();
        problem.hidden = true;
        navigator.geolocation.getCurrentPosition(
            (position) => {
                nearForm.elements.lat.value = position.coords.latitude.toFixed(5);
                nearForm.elements.lng.value = position.coords.longitude.toFixed(5);
                nearForm.submit();
            },
            () => {
                problem.textContent = 'We could not find where you are. Your browser may ask to share your location: choose “Allow”, then try again.';
                problem.hidden = false;
            },
            { enableHighAccuracy: true, timeout: 15000 },
        );
    });
}

for (const form of document.querySelectorAll('[data-recheck-form]')) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const card = form.closest('[data-recheck-card]');
        const error = form.querySelector('[data-recheck-error]');
        const buttons = [...form.querySelectorAll('button')];
        const body = new FormData(form, event.submitter);

        buttons.forEach((button) => { button.disabled = true; });
        error.hidden = true;

        let message = 'The report could not be sent. Check you are connected to the internet, then try again.';
        try {
            const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
            const answer = await response.json().catch(() => ({}));
            if (response.ok) {
                form.hidden = true;
                const done = card.querySelector('[data-recheck-done]');
                done.textContent = `Sent: ${event.submitter.textContent.trim().toLowerCase()}. It will show on the map once it has been checked.`;
                done.hidden = false;
                return;
            }
            // Laravel answers a refused form with the first problem in `message`.
            if (answer.message) message = answer.message;
        } catch {
            // keep the connection message
        }

        form.querySelector('[data-recheck-error-text]').textContent = message;
        error.hidden = false;
        buttons.forEach((button) => { button.disabled = false; });
    });
}
