// ══════════════════════════════════════════════════════════════════
//  A page that a colleague changed in the meantime. The save carries the version the page was opened with. The refusal
//  brings the newer version along, and pressing Save again may not slip through with that one.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest';
import { openRealPage, closePage, serverSays, samePage, pageData, requests, settle } from './_app.js';

afterEach(() => { closePage(); serverSays(() => new Promise(() => {})); vi.restoreAllMocks(); });

const REASON = { en: 'This page was changed after you opened it.', ar: 'تم تعديل هذه الصفحة بعد أن فتحتها.' };
const PAGES = ['projects.setup-expenses.edit', 'projects.soft-costs.edit', 'projects.construction.edit', 'projects.sales-plan.edit', 'projects.land-use.edit', 'projects.land-cost.edit'].flatMap((p) => [`${p}-buildings`, `${p}-compound`])
    .concat('projects.buildings.edit', 'projects.compound-lands.buildings.edit', 'property-bank.edit', 'quick-studies.edit');
const withVersion = (page, version) => (page.includes('sales-plan')
    ? { phases: pageData(page).props.phases.map((p) => ({ ...p, version })) } : { version });
const sentVersion = (r) => (r.data.phases ? r.data.phases[0].version : r.data.version);
const save = async () => { document.querySelector('[data-test="save"], [data-test="calculate"]').click(); await settle(30); return requests.filter((r) => r.method === 'PUT').at(-1); };

function answers(page, version, errors) {
    serverSays((r) => {
        if (r.method !== 'PUT') return new Promise(() => {});
        const answer = samePage(page, { errors });
        Object.assign(answer.data.props, withVersion(page, version));
        return answer;
    });
}

describe.each(PAGES)('%s', (page) => {
    it.each(['en', 'ar'])('%s', async (locale) => {
        await openRealPage(page, { locale, props: withVersion(page, 'when-opened') });
        answers(page, 'of-the-colleague', { version: REASON[locale] });
        expect(sentVersion(await save())).toBe('when-opened');
        await vi.waitFor(() => expect(document.body.textContent).toContain(REASON[locale]));
        expect(sentVersion(await save())).toBe('when-opened');
        expect(requests.filter((r) => r.method === 'PUT')).toHaveLength(2);
    });
});

it('Construction stays open after a save, and the next save goes with the new version', async () => {
    const page = 'projects.construction.edit-buildings';
    await openRealPage(page, { props: withVersion(page, 'when-opened') });
    answers(page, 'after-my-save', {});
    expect(sentVersion(await save())).toBe('when-opened');
    expect(sentVersion(await save())).toBe('after-my-save');
});

it('Land Use goes on to the next phase with the rows of that phase, not of the one just saved', async () => {
    const page = 'projects.land-use.edit-compound';
    const [one, two] = pageData(page).props.phases;
    const row = (share) => ({ category: 'residential', land_share_percent: share, construction_percent: 50, max_floors: 5, count_basements: false, count_roofs: false, planned_bua: null, planned_sellable: null });
    await openRealPage(page, { props: { phaseId: one.id, rows: [row(80)], version: 'one' } });
    serverSays((r) => {
        if (r.method !== 'PUT') return new Promise(() => {});
        const answer = samePage(page);
        Object.assign(answer.data.props, { phaseId: two.id, rows: [row(35)], version: 'two' });
        return answer;
    });
    const first = await save();
    expect([first.url, first.data.version, first.data.rows[0].land_share_percent]).toEqual([expect.stringContaining(`phase=${one.id}`), 'one', 80]);
    await vi.waitFor(() => expect([...document.querySelectorAll('main input')].map((e) => e.value)).toContain('35'));
    const second = await save();
    expect([second.url, second.data.version, second.data.rows[0].land_share_percent]).toEqual([expect.stringContaining(`phase=${two.id}`), 'two', 35]);
});

it('Quick Study sends the name it was opened with, and after the name is saved the new one', async () => {
    const page = 'quick-studies.edit';
    const was = pageData(page).props.project.name;
    await openRealPage(page);
    serverSays(() => samePage(page));
    expect((await save()).data.opened_name).toBe(was);
    const name = document.querySelector('[data-test="name"]');
    name.value = 'Nile Tower';
    name.dispatchEvent(new Event('input', { bubbles: true }));
    serverSays(() => { const answer = samePage(page); answer.data.props.project = { ...answer.data.props.project, name: 'Nile Tower' }; return answer; });
    name.dispatchEvent(new Event('change', { bubbles: true }));      // leaving the box saves the name
    await settle(30);
    expect(requests.at(-1)).toMatchObject({ method: 'PATCH', data: { name: 'Nile Tower' } });
    expect((await save()).data).toMatchObject({ opened_name: 'Nile Tower', inputs: { name: 'Nile Tower' } });
});

it('a target price is applied to the inputs it was worked out on, and a refusal says why', async () => {
    await openRealPage('quick-studies.results');
    serverSays((r) => (r.url.includes('/target') && !r.inertia ? { status: 200, data: { ok: true, shift: 12.5, version: 'of-the-answer', margin_now: 0.1, margin_target: 20, basis: 'margin', pct: 20 } }
        : samePage('quick-studies.results', { errors: { version: REASON.en } })));
    document.querySelector('[data-test="target-go"]').click();
    await vi.waitFor(() => expect(document.querySelector('[data-test="target-apply"]')).toBeTruthy());
    document.querySelector('[data-test="target-apply"]').click();
    await settle(30);
    expect(requests.at(-1)).toMatchObject({ method: 'POST', data: { shift: 12.5, version: 'of-the-answer' } });
    expect(document.querySelector('[data-test="target-error"]').textContent).toBe(REASON.en);
});
