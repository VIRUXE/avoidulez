// "Do you need to avoid ULEZ?" checker. Without this script the page still
// shows the table of dates and the links to TfL; the form stays hidden.

import { check, fromText } from './check.js';

const root = document.querySelector('[data-eligibility]');
if (root) {
    root.hidden = false;
    const form = root.querySelector('#eligibility-form');
    const result = root.querySelector('#eligibility-result');
    const tflChecker = 'https://tfl.gov.uk/modes/driving/check-your-vehicle/';
    const thisYear = new Date().getFullYear();

    const fuelSet = () => form.elements.fuel.value;
    const yearGroup = form.querySelector('[data-group="year"]');
    const syncYear = () => { yearGroup.hidden = fuelSet() === 'electric'; };
    form.addEventListener('change', syncYear);
    syncYear();

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        clearErrors();
        const answer = check({
            vehicle: form.elements.vehicle.value,
            fuel: form.elements.fuel.value,
            year: form.elements.year.value,
        }, thisYear);

        if (!answer.ok) {
            showError(answer.field, answer.error);
            result.replaceChildren();
            return;
        }
        render(answer, Number(form.elements.year.value));
    });

    function clearErrors() {
        for (const group of form.querySelectorAll('[data-group]')) {
            group.classList.remove('govuk-form-group--error');
            group.querySelector('.govuk-error-message').hidden = true;
        }
        form.elements.year.classList.remove('govuk-input--error');
    }

    function showError(field, message) {
        const group = form.querySelector(`[data-group="${field}"]`);
        const error = group.querySelector('.govuk-error-message');
        group.classList.add('govuk-form-group--error');
        error.innerHTML = '<span class="govuk-visually-hidden">Error:</span> ';
        error.append(message);
        error.hidden = false;
        if (field === 'year') form.elements.year.classList.add('govuk-input--error');
        (field === 'year' ? form.elements.year : group.querySelector('input')).focus();
    }

    function render({ verdict, rule, historic }, year) {
        const { heading, body } = wording(verdict, rule);
        const panel = el('div', `app-result-panel app-result-panel--${verdict}`);
        panel.tabIndex = -1;
        panel.append(el('h2', 'govuk-heading-m', heading), el('p', 'govuk-body', body));

        const parts = [panel];
        if (rule) parts.push(timeline(rule, year));
        if (historic && verdict !== 'clear') {
            parts.push(el('p', 'govuk-body', 'At 40 years old or more, your vehicle can probably join the historic tax class. Vehicles in that class do not pay.'));
        }

        const sure = el('p', 'govuk-body');
        const link = el('a', 'govuk-link', 'Check your registration on the TfL website');
        link.href = tflChecker;
        link.rel = 'noopener';
        sure.append(link, rule ? ' to be certain.' : ' if you are not sure what it runs on.');
        parts.push(sure);

        result.replaceChildren(...parts);
        panel.focus();
    }

    function wording(verdict, rule) {
        if (!rule) {
            return { heading: 'You do not need to avoid ULEZ', body: 'Fully electric and hydrogen vehicles meet the ULEZ standard, so they drive in the zone without paying.' };
        }
        const from = fromText(rule);
        if (verdict === 'clear') {
            return { heading: 'You probably do not need to avoid ULEZ', body: `${rule.noun} first registered from ${from} meet the ULEZ standard, so they drive in the zone without paying.` };
        }
        if (verdict === 'unsure') {
            return { heading: 'Your vehicle may meet the standard', body: `Every ${rule.noun.toLowerCase().replace(/s$/, '')} first registered from ${from} meets it, and some from ${rule.unsureFrom} onwards do too, because makers fitted cleaner engines early. Only the registration check can tell.` };
        }
        return { heading: 'You probably need to pay to drive in ULEZ', body: `${rule.noun} first registered before ${rule.unsureFrom} rarely meet the standard. The charge is £12.50 a day unless you qualify for a discount or exemption.` };
    }

    // A strip of years, red until the first clean vehicles, then amber while
    // only some were, then green, with this vehicle's year marked on it.
    function timeline(rule, year) {
        const [fromYear, fromMonth] = rule.from;
        const cleanFrom = fromMonth === 1 ? fromYear : fromYear + 1;
        const start = Math.min(year, rule.unsureFrom - 6);
        const end = thisYear + 1;
        const at = (y) => `${((y - start) / (end - start)) * 100}%`;

        const figure = el('figure', 'app-years');
        figure.setAttribute('aria-hidden', 'true');
        const bar = el('div', 'app-years__bar');
        bar.append(
            seg('liable', start, rule.unsureFrom),
            seg('unsure', rule.unsureFrom, cleanFrom),
            seg('clear', cleanFrom, end),
        );
        const mark = el('span', 'app-years__mark');
        mark.style.left = at(year + 0.5);
        const label = el('span', 'app-years__mark-label', `Yours, ${year}`);
        const share = (year + 0.5 - start) / (end - start);
        if (share < 0.2) label.classList.add('app-years__mark-label--start');
        if (share > 0.8) label.classList.add('app-years__mark-label--end');
        mark.append(label);
        bar.append(mark);

        // The two dates where the colour changes sit either side of the change,
        // so they cannot run into each other on a narrow screen.
        const ticks = el('div', 'app-years__ticks');
        const tickAt = (y, kind, position = y) => {
            const tick = el('span', `app-years__tick app-years__tick--${kind}`, String(y));
            tick.style.left = at(position);
            ticks.append(tick);
        };
        if (start < rule.unsureFrom - 2) tickAt(start, 'start');
        tickAt(rule.unsureFrom, 'before');
        tickAt(cleanFrom, 'after');
        if (cleanFrom < thisYear - 2) tickAt(thisYear, 'end', end);
        figure.append(bar, ticks);
        return figure;

        function seg(kind, from, to) {
            const s = el('span', `app-years__seg app-years__seg--${kind}`);
            s.style.width = at(start + (to - from));
            return s;
        }
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }
}
