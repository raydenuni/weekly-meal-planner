'use strict';

// Copies the list with one tap. Without this script, or where the browser won't allow it, the text box is there to
// copy from by hand.
{
    const button = document.getElementById('copy');
    const box = document.getElementById('copy-box');
    const text = document.getElementById('copy-text');
    const message = document.getElementById('copy-message');

    const report = (words, isProblem = false) => {
        message.textContent = words;
        message.classList.toggle('problem', isProblem);
    };

    const byHand = () => {
        box.open = true;
        text.focus();
        text.select();
    };

    if (button && navigator.clipboard?.writeText) {
        button.hidden = false;
        box.open = false;
        button.addEventListener('click', async () => {
            const list = text.value;
            if (list === '') {
                report('There is nothing to copy.');
                return;
            }
            const count = list.split('\n').length;
            try {
                await navigator.clipboard.writeText(list);
                report(`Copied ${count} ${count === 1 ? 'item' : 'items'}.`);
            } catch {
                report("Couldn't copy. The text is selected below, so copy it from there.", true);
                byHand();
            }
        });
    }
}
