'use strict';

// Saves a rating without leaving the page. Without this script the same forms work, and reload the page.
// A rating is only shown as current once the server has sent back a page that shows it.
for (const form of document.querySelectorAll('form.rating')) {
    const message = form.querySelector('.rating-message');
    let queue = Promise.resolve();
    let waiting = 0;

    const report = (text, isProblem = false) => {
        message.textContent = text;
        message.classList.toggle('problem', isProblem);
    };

    // The form as the server now has it.
    const save = async (choice) => {
        const body = new URLSearchParams(new FormData(form));
        body.set('rating', choice);
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST',
            body,
            signal: AbortSignal.timeout(15000),
        });
        if (!response.ok) {
            throw new Error('Not saved.');
        }
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        // Being signed out ends on a page without the form.
        const saved = page.getElementById(form.id);
        const pressed = saved?.querySelector('[aria-pressed="true"]')?.value ?? 'none';
        if (!saved || pressed !== choice) {
            throw new Error('Not saved.');
        }
        return saved;
    };

    const show = (saved) => {
        const clear = form.querySelector('.rating-clear');
        const hadFocus = document.activeElement === clear;
        form.className = saved.className;
        form.querySelector('.rating-state').textContent = saved.querySelector('.rating-state').textContent;
        for (const button of form.querySelectorAll('[aria-pressed]')) {
            button.setAttribute('aria-pressed', saved.querySelector(`[value="${button.value}"]`).getAttribute('aria-pressed'));
        }
        clear.hidden = saved.querySelector('.rating-clear').hidden;
        if (hadFocus && clear.hidden) {
            form.querySelector('[aria-pressed]').focus();
        }
    };

    form.addEventListener('submit', (event) => {
        const button = event.submitter;
        if (!button) {
            return;
        }
        event.preventDefault();
        const choice = button.value;
        const what = choice === 'none' ? 'clear the rating' : `save “${button.querySelector('.choice').textContent}”`;
        waiting += 1;
        report('Saving…');

        // One at a time, so that the last tap is the one that counts.
        queue = queue.then(async () => {
            try {
                show(await save(choice));
                waiting -= 1;
                report(waiting ? 'Saving…' : 'Saved.');
            } catch {
                waiting -= 1;
                report(`Couldn't ${what}. Try again, or reload the page to see what's saved.`, true);
            }
        });
    });
}
