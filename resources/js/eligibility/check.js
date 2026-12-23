// Does a vehicle probably meet the ULEZ emission standard? Worked out from the
// date it was first registered, which is only a guide: TfL's vehicle checker,
// by registration number, is the real answer.

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
    'August', 'September', 'October', 'November', 'December'];

// from: first registration date from which every new vehicle met the standard.
// unsureFrom: the first year in which some did, because makers fitted cleaner
// engines before they had to.
export const RULES = {
    'car:petrol': { from: [2006, 1], unsureFrom: 2001, noun: 'Petrol cars' },
    'car:diesel': { from: [2015, 9], unsureFrom: 2014, noun: 'Diesel cars' },
    'van:petrol': { from: [2006, 1], unsureFrom: 2001, noun: 'Petrol vans' },
    'van:diesel': { from: [2016, 9], unsureFrom: 2015, noun: 'Diesel vans' },
    'motorbike:petrol': { from: [2007, 7], unsureFrom: 2006, noun: 'Motorbikes' },
};

export const HISTORIC_AGE = 40;

export function ruleFor(vehicle, fuel) {
    if (fuel === 'electric') return null;
    // Nobody makes diesel motorbikes in numbers; treat one like any motorbike.
    if (vehicle === 'motorbike') return RULES['motorbike:petrol'];
    return RULES[`${vehicle}:${fuel}`] ?? null;
}

export function fromText(rule) {
    const [year, month] = rule.from;
    return month === 1 ? String(year) : `${MONTHS[month - 1]} ${year}`;
}

/**
 * @returns {{ok: false, error: string}
 *   | {ok: true, verdict: 'clear'|'unsure'|'liable', rule: object|null, historic: boolean}}
 */
export function check({ vehicle, fuel, year }, thisYear = new Date().getFullYear()) {
    if (!vehicle) return { ok: false, field: 'vehicle', error: 'Select the type of vehicle' };
    if (!fuel) return { ok: false, field: 'fuel', error: 'Select what the vehicle runs on' };

    if (fuel === 'electric') return { ok: true, verdict: 'clear', rule: null, historic: false };

    const text = String(year ?? '').trim();
    if (text === '') return { ok: false, field: 'year', error: 'Enter the year the vehicle was first registered' };
    if (!/^\d{4}$/.test(text)) return { ok: false, field: 'year', error: 'Year must be 4 numbers, like 2009' };
    const y = Number(text);
    if (y < 1900 || y > thisYear) return { ok: false, field: 'year', error: `Year must be between 1900 and ${thisYear}` };

    const rule = ruleFor(vehicle, fuel);
    const [fromYear, fromMonth] = rule.from;
    const historic = thisYear - y >= HISTORIC_AGE;

    let verdict = 'liable';
    if (y > fromYear || (y === fromYear && fromMonth === 1)) verdict = 'clear';
    else if (y >= rule.unsureFrom) verdict = 'unsure';

    return { ok: true, verdict, rule, historic };
}
