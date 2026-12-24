// Customized payments: they follow a change of the price and show whether they add up to it.
import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import PaymentTermsPicker from '@/Components/PaymentTermsPicker.vue';

const terms = () => reactive({
    payment_mode: 'customized', installment_plan_id: null,
    customized_rows: [{ month_offset: 1, percent: 40, amount: 400 }, { month_offset: 6, percent: 60, amount: 600 }],
});
const make = (t, total) => mount(PaymentTermsPicker, {
    props: { terms: t, anchorMonth: '2026-01-01', totalAmount: total, installmentPlans: [] },
    global: { mocks: { $page: { props: { locale: 'en' } } } },
});

describe('customized payments', () => {
    it('follow the price when it changes, also while it is typed again', async () => {
        const t = terms();
        const w = make(t, 1000);
        await w.setProps({ totalAmount: 2 });
        await w.setProps({ totalAmount: 0 });
        await w.setProps({ totalAmount: 2000 });
        expect(t.customized_rows.map((r) => r.amount)).toEqual([800, 1200]);
    });

    it('warn when they do not add up and can be fitted to the full amount', async () => {
        const t = terms();
        const w = make(t, 5000);
        expect(w.find('[data-test="custom-total"]').classes()).toContain('mrp-form-error');
        await w.find('[data-test="custom-fit"]').trigger('click');
        await nextTick();
        expect(t.customized_rows.map((r) => r.amount)).toEqual([2000, 3000]);
        expect(w.find('[data-test="custom-fit"]').exists()).toBe(false);
    });
});
