'use strict';

// Pins and rerolls without leaving the page. Without this script the same forms work, and reload the page.
// What is shown is always what the server sent back.
const plan = document.getElementById('plan');
const announcement = document.getElementById('plan-status');
let busy = false;

// What to read out: why nothing happened, or else what the day now holds.
const summary = (day) => {
    const note = plan.querySelector('.note');
    if (note) {
        return note.textContent;
    }
    if (!day) {
        return 'The week was rerolled.';
    }
    const meal = day.querySelector('.dinner')?.textContent.trim() ?? 'No dinner';
    return `${day.querySelector('h2').textContent.trim()}: ${meal}${day.querySelector('.pinned') ? ', pinned' : ''}.`;
};

plan.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.classList.contains('plan-action')) {
        return;
    }
    event.preventDefault();
    // What another form holds is out of date until this one is done.
    if (busy) {
        return;
    }
    busy = true;
    announcement.textContent = 'Saving…';
    plan.querySelector('.save-problem')?.remove();
    const dayId = form.closest('li')?.id;
    const buttonId = event.submitter?.id;

    try {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST',
            body: new URLSearchParams(new FormData(form)),
            signal: AbortSignal.timeout(15000),
        });
        // Being signed out ends on a page without the plan.
        const saved = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('plan');
        if (!response.ok || !saved) {
            throw new Error('Not saved.');
        }
        plan.dataset.state = saved.dataset.state;
        plan.replaceChildren(...saved.childNodes);
        const day = dayId ? document.getElementById(dayId) : null;
        // Keep the keyboard where it was, or as near as there is still a button.
        (document.getElementById(buttonId) ?? day?.querySelector('button'))?.focus();
        announcement.textContent = summary(day);
    } catch {
        const problem = document.createElement('p');
        problem.className = 'problem save-problem';
        problem.textContent = "Couldn't do that. Reload the page to see what's saved.";
        form.after(problem);
        announcement.textContent = problem.textContent;
    }
    busy = false;
});
