/* Every form of the site is sent once: after the first press its buttons show that the request is on its way
   and further presses do nothing, so a slow answer is not answered with a second, identical request.
   The buttons are marked, not disabled, so the pressed one still travels with the form. */

const BUSY = 'submitting';
/** A request that never comes back (no network) must not lock the form for good. */
const GIVE_UP_AFTER = 15000;

const buttons = (form) => form.querySelectorAll('button:not([type]), button[type="submit"], input[type="submit"]');

function release(form) {
    clearTimeout(form.submitOnceTimer);
    delete form.dataset[BUSY];
    form.removeAttribute('aria-busy');
    buttons(form).forEach((button) => {
        button.classList.remove('is-busy');
        button.removeAttribute('aria-disabled');
    });
}

// in the capturing phase: before Turbo and anything else gets to send the form again
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    if (BUSY in form.dataset) {
        event.preventDefault();
        event.stopImmediatePropagation();

        return;
    }

    form.dataset[BUSY] = '';
    form.setAttribute('aria-busy', 'true');
    buttons(form).forEach((button) => {
        button.setAttribute('aria-disabled', 'true');
        // the spinner goes on the pressed button; a form sent with Enter has no submitter, so on its first one
        button.classList.toggle('is-busy', event.submitter ? button === event.submitter : button === buttons(form)[0]);
    });
    form.submitOnceTimer = setTimeout(() => release(form), GIVE_UP_AFTER);
}, true);

// Turbo is done with the form (the answer may be the same page with errors, kept in place)
document.addEventListener('turbo:submit-end', (event) => release(event.target));

// the page came back from the browser's back/forward cache with its forms as they were left
window.addEventListener('pageshow', () => {
    document.querySelectorAll(`form[data-${BUSY}]`).forEach(release);
});
