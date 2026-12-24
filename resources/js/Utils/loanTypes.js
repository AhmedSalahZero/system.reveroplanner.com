/**
 * resources/js/Utils/loanTypes.js
 *
 * The loan types of the Loan Calculator, offered to a land bought by loan.
 * `grace` / `steps` say which extra boxes a type needs — the same rule the
 * server uses (App\Support\LandLoanTerms), so the screen and the save agree.
 */
export const LOAN_TYPES = [
    { value: 'normal',                 label: 'Annuity',                          desc: 'The same installment every period.',                                         grace: false, steps: false },
    { value: 'variable',               label: 'Variable',                         desc: 'The same principal every period plus the interest, so installments fall over time.', grace: false, steps: false },
    { value: 'step_up',                label: 'Step-Up',                          desc: 'The installment grows by a percentage every step.',                          grace: false, steps: true },
    { value: 'step_down',              label: 'Step-Down',                        desc: 'The installment shrinks by a percentage every step.',                        grace: false, steps: true },
    { value: 'grace_no_cap',           label: 'Grace (interest paid)',            desc: 'During the grace period only the interest is paid; the principal waits.',    grace: true,  steps: false },
    { value: 'grace_cap',              label: 'Grace (interest added to loan)',   desc: 'During the grace period nothing is paid; the interest is added to the loan.', grace: true,  steps: false },
    { value: 'step_up_grace',          label: 'Step-Up + Grace (interest added)', desc: 'A grace period with the interest added, then installments that grow.',        grace: true,  steps: true },
    { value: 'step_down_grace',        label: 'Step-Down + Grace (interest added)', desc: 'A grace period with the interest added, then installments that shrink.',    grace: true,  steps: true },
    { value: 'step_up_grace_no_cap',   label: 'Step-Up + Grace (interest paid)',  desc: 'A grace period paying the interest, then installments that grow.',            grace: true,  steps: true },
    { value: 'step_down_grace_no_cap', label: 'Step-Down + Grace (interest paid)', desc: 'A grace period paying the interest, then installments that shrink.',         grace: true,  steps: true },
];

export const loanType = (value) => LOAN_TYPES.find((x) => x.value === value) || LOAN_TYPES[0];

/** The loan fields a land needs from the first moment, whatever it was saved with before. */
export function ensureLoanDefaults(terms) {
    if (!terms) return;
    if (!terms.loan_schedule_type) terms.loan_schedule_type = 'normal';
    if (terms.loan_grace_months === undefined || terms.loan_grace_months === null) terms.loan_grace_months = 0;
    if (terms.loan_step_pct === undefined) terms.loan_step_pct = null;
    if (!terms.loan_step_interval) terms.loan_step_interval = 'annual';
    if (!terms.loan_payment_timing) terms.loan_payment_timing = 'end';
    if (!Array.isArray(terms.loan_rate_changes)) terms.loan_rate_changes = [];
}

/** "YYYY-MM" -> "MM/YYYY" (dates are shown month first everywhere in the app). */
export function monthText(ym) {
    if (!ym || !/^\d{4}-\d{2}$/.test(ym)) return '—';
    return `${ym.slice(5)}/${ym.slice(0, 4)}`;
}

/**
 * The rate story in one line: the first rate, then each change in date order.
 * Rows with no month or no rate are left out.
 */
export function rateStory(startRate, changes) {
    const rows = (changes || [])
        .filter((c) => c && c.month && c.rate !== null && c.rate !== '' && c.rate !== undefined)
        .slice()
        .sort((a, b) => (a.month < b.month ? -1 : a.month > b.month ? 1 : 0));
    return { start: startRate, steps: rows.map((c) => ({ month: monthText(c.month), rate: Number(c.rate) })) };
}

/** The note of a loan row as the page writes it; the amount of an adjusted last row stays next to the words. */
export function loanNote(note, t) {
    const adjusted = String(note ?? '').match(/^Last — adjusted \((.*)\)$/);
    return adjusted ? `${t('Last — adjusted')} (${adjusted[1]})` : note && t(note);
}
