'use strict';

// Ticks without leaving the page, and copies the list with one tap. Without this script the same forms work, and
// reload the page, and the text box is there to copy from by hand.
{
    const list = document.getElementById('list');
    const button = document.getElementById('copy');
    const box = document.getElementById('copy-box');
    const text = document.getElementById('copy-text');
    const message = document.getElementById('copy-message');
    let queue = Promise.resolve();
    let waiting = 0;

    const report = (words, isProblem = false) => {
        message.textContent = words;
        message.classList.toggle('problem', isProblem);
    };

    const byHand = () => {
        box.open = true;
        text.focus();
        text.select();
    };

    // What is shown is always what the server sent back, so it includes what others have changed.
    const save = async (action, body) => {
        const response = await fetch(action, { method: 'POST', body, signal: AbortSignal.timeout(15000) });
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        // Being signed out ends on a page without the list.
        const saved = page.getElementById('list');
        if (!response.ok || !saved) {
            throw new Error('Not saved.');
        }
        const focused = document.activeElement?.id;
        list.replaceChildren(...saved.childNodes);
        text.value = page.getElementById('copy-text').value;
        if (focused) {
            document.getElementById(focused)?.focus({ preventScroll: true });
        }
    };

    list?.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form.classList.contains('tick-form')) {
            return;
        }
        event.preventDefault();
        // Read now: by the time its turn comes, the list may have been drawn again.
        const action = form.getAttribute('action');
        const body = new URLSearchParams(new FormData(form));
        const id = form.closest('li').id;
        waiting += 1;
        report('Saving…');

        // One at a time, so that an older answer can't undo a newer one.
        queue = queue.then(async () => {
            try {
                await save(action, body);
                waiting -= 1;
                report(waiting ? 'Saving…' : '');
            } catch {
                waiting -= 1;
                const problem = document.createElement('p');
                problem.className = 'problem';
                problem.setAttribute('role', 'alert');
                problem.textContent = "Couldn't save that. Reload the page to see what's saved.";
                document.getElementById(id)?.append(problem);
                report(waiting ? 'Saving…' : '');
            }
        });
    });

    if (button && navigator.clipboard?.writeText) {
        button.hidden = false;
        box.open = false;
        button.addEventListener('click', async () => {
            if (waiting) {
                report('Still saving. Try again in a moment.', true);
                return;
            }
            const lines = text.value;
            if (lines === '') {
                report('There is nothing to copy.');
                return;
            }
            const count = lines.split('\n').length;
            try {
                await navigator.clipboard.writeText(lines);
                report(`Copied ${count} ${count === 1 ? 'item' : 'items'}.`);
            } catch {
                report("Couldn't copy. The text is selected below, so copy it from there.", true);
                byHand();
            }
        });
    }
}
