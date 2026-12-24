<script setup>
/**
 * Companies/Index.vue
 *
 * Super Admin only. Redesigned pass — the previous version was a
 * bare unstyled table (inline font-size/padding on every cell, no
 * avatar, flat badges). Now uses the same card-row pattern as the
 * rest of the design system: avatar initials, real badge classes,
 * a proper hover state, and the Number Color Rule applied to the
 * user-count column.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ConfirmDelete from '@/Components/ConfirmDelete.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';

defineProps({
    companies: { type: Array, required: true },
});

const { t, locale } = useTranslate();

// "42 days left" / "Ends today" / "Expired 3 days ago" — same wording as the header counter
function subLabel(sub) {
    const d = sub.remaining_days;
    const ar = locale.value === 'ar';
    if (d == null) return '';
    if (d < 0)  return ar ? `انتهى منذ ${Math.abs(d)} يوم` : `Expired ${Math.abs(d)} day${Math.abs(d) === 1 ? '' : 's'} ago`;
    if (d === 0) return ar ? 'ينتهي اليوم' : 'Ends today';
    return ar ? `باقي ${d} يوم` : `${d} day${d === 1 ? '' : 's'} left`;
}

// ── Deactivate / activate, and delete ──
const switching = ref(null);
const deleting = ref(null);
const typedName = ref('');
const busy = ref(false);
const nameMatches = computed(() => !!deleting.value && typedName.value.trim() === deleting.value.name.trim());
const done = () => ({ preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; switching.value = null; deleting.value = null; } });

function askDelete(company) { typedName.value = ''; deleting.value = company; }
function switchStatus() {
    router.post(route('companies.status', switching.value.id), { status: switching.value.status === 'active' ? 'suspended' : 'active' }, done());
}
function remove() {
    if (nameMatches.value) router.delete(route('companies.destroy', deleting.value.id), { data: { confirm_name: typedName.value }, ...done() });
}

function initials(name) {
    const parts = (name ?? '').trim().split(' ').filter(Boolean);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return '—';
}
</script>

<template>
    <Head title="Companies" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Platform') }}</p>
                    <h1 class="mrp-header-title">{{ t('Companies') }}</h1>
                    <p class="mrp-header-sub">{{ t('Every company on the platform.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('companies.create')" class="mrp-btn mrp-btn--primary">
                        + {{ t('New Company') }}
                    </Link>
                </div>
            </div>
        </template>

        <div class="mrp-kpi-row" style="margin-bottom: 24px;">
            <div class="mrp-card">
                <p class="mrp-body-sm mrp-muted">{{ t('Total Companies') }}</p>
                <p class="mrp-num-blue" style="font-size: 28px; font-weight: 700;">{{ companies.length }}</p>
            </div>
        </div>

        <div v-if="companies.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-building-skyscraper mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No companies yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Create the first one to get started.') }}</p>
        </div>

        <div v-else class="mrp-card" style="padding: var(--space-2);">
            <div
                v-for="company in companies"
                :key="company.id"
                class="mrp-company-row"
            >
                <span class="mrp-avatar">{{ initials(company.name) }}</span>

                <span class="mrp-company-row__main">
                    <Link :href="route('companies.edit', company.id)" class="mrp-company-row__name mrp-company-row__link"><bdi>{{ company.name }}</bdi></Link>
                    <span class="mrp-badge" :class="company.status === 'active' ? 'mrp-badge--success' : 'mrp-badge--danger'">
                        {{ company.status === 'active' ? t('Active') : t('Deactivated') }}
                    </span>
                </span>

                <span class="mrp-company-row__sub" :class="company.subscription ? 'mrp-company-row__sub--' + company.subscription.state : ''">
                    <template v-if="company.subscription">
                        <span class="mrp-company-row__sub-days">
                            <i class="ti ti-calendar-time" aria-hidden="true"></i>
                            {{ subLabel(company.subscription) }}
                        </span>
                        <span class="mrp-company-row__sub-dates">
                            {{ company.subscription.start_date }} → {{ company.subscription.end_date }}
                        </span>
                    </template>
                    <span v-else class="mrp-muted" style="font-size: 12px;">{{ t('No subscription set') }}</span>
                </span>

                <span class="mrp-company-row__stat">
                    <span class="mrp-num" style="font-weight: 700;">{{ company.user_count }}</span>
                    <span class="mrp-muted" style="font-size: 11px;">{{ t('Users') }}</span>
                </span>

                <Link :href="company.open_url" method="post" as="button" type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm mrp-company-row__open" data-test="open">
                    {{ t('Open') }} →
                </Link>

                <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm mrp-company-row__act" data-test="switch" @click="switching = company">
                    {{ company.status === 'active' ? t('Deactivate') : t('Activate') }}
                </button>
                <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm mrp-company-row__act mrp-company-row__delete" data-test="delete"
                    :title="t('Delete company')" :aria-label="t('Delete company')" @click="askDelete(company)">
                    <i class="ti ti-trash" aria-hidden="true"></i>
                </button>

                <i class="ti ti-chevron-right mrp-company-row__chevron" aria-hidden="true"></i>
            </div>
        </div>

        <ConfirmDelete v-if="switching" harmless :busy="busy"
            :title="switching.status === 'active' ? t('Deactivate this company?') : t('Activate this company?')"
            :message="(switching.status === 'active' ? t('“:name” will be deactivated.') : t('“:name” will be active again.')).replace(':name', switching.name)"
            :note="switching.status === 'active' ? t('Its users cannot log in until you activate it. Nothing is deleted.') : t('Its users can log in again.')"
            :confirm-label="switching.status === 'active' ? t('Yes, deactivate') : t('Yes, activate')"
            @confirm="switchStatus" @cancel="switching = null" />

        <ConfirmDelete v-if="deleting" :busy="busy" :blocked="!nameMatches"
            :title="t('Delete this company?')"
            :message="t('Company “:name” will be deleted.').replace(':name', deleting.name)"
            :note="t('Its users, studies and settings are removed permanently. This cannot be undone.')"
            @confirm="remove" @cancel="deleting = null">
            <label class="mrp-form-label" for="confirm-name">{{ t('Type the company name to confirm') }}</label>
            <input id="confirm-name" v-model="typedName" type="text" class="mrp-input mrp-company-confirm" data-test="confirm-name" autocomplete="off" @keyup.enter="remove" />
        </ConfirmDelete>
    </AppLayout>
</template>

<style scoped>
.mrp-company-row {
    position: relative;
    display: flex;
    align-items: center;
    gap: var(--space-4);
    padding: var(--space-3) var(--space-3);
    border-radius: var(--radius-md);
    text-decoration: none;
    transition: background var(--transition-fast);
}
/* The company name is the real link; its ::after stretches over the whole row so the row stays clickable
   without nesting one link inside another. The Open button sits above it. */
.mrp-company-row__link { color: inherit; text-decoration: none; }
.mrp-company-row__link::after { content: ''; position: absolute; inset: 0; border-radius: var(--radius-md); }
.mrp-company-row__open,
.mrp-company-row__act { position: relative; z-index: 1; }
.mrp-company-row__delete { color: var(--mrp-danger); }
.mrp-company-confirm { width: 100%; margin-bottom: var(--space-4); }
.mrp-company-row:hover { background: var(--mrp-surface-alt); }
.mrp-company-row + .mrp-company-row { border-top: 1px solid var(--mrp-border-light); }

.mrp-company-row__main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: var(--space-3);
}
.mrp-company-row__name {
    font-weight: 600;
    color: var(--mrp-text-primary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.mrp-company-row__sub {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 2px;
    line-height: 1.2;
    margin-inline-end: var(--space-3);
}
.mrp-company-row__sub-days {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 999px;
    background: var(--mrp-success-soft);
    color: var(--mrp-success);
}
.mrp-company-row__sub--warning .mrp-company-row__sub-days { background: #FFF1CC; color: #8A5A0F; }
.mrp-company-row__sub--expired .mrp-company-row__sub-days { background: var(--mrp-danger-soft); color: var(--mrp-danger); }
.mrp-company-row__sub-dates { font-size: 11px; color: var(--mrp-text-muted); }
@media (max-width: 767px) { .mrp-company-row__sub-dates { display: none; } }

.mrp-company-row__stat {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    line-height: 1.2;
    min-width: 44px;
}
.mrp-company-row__chevron {
    color: var(--mrp-text-muted);
    font-size: 16px;
    flex-shrink: 0;
}
/* Not enough width for one line: the name takes the first one, the rest goes under it. */
@media (max-width: 1023px) {
    .mrp-company-row { flex-wrap: wrap; row-gap: var(--space-2); }
    .mrp-company-row__main { flex: 1 0 calc(100% - 80px); max-width: calc(100% - 80px); flex-wrap: wrap; gap: 4px var(--space-3); }
    .mrp-company-row__name { white-space: normal; overflow-wrap: anywhere; }
    .mrp-company-row__sub { align-items: flex-start; margin-inline-end: auto; }
    .mrp-company-row__chevron { display: none; }
}
/* On a phone the subscription and the users share a line, and the buttons get their own. */
@media (max-width: 639px) { .mrp-company-row__sub { flex: 1 0 calc(100% - 80px); margin-inline-end: 0; } }
[dir="rtl"] .mrp-company-row__chevron { transform: scaleX(-1); }
</style>
