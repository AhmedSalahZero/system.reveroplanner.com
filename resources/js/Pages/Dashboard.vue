<script setup>
// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Dashboard.vue (Phase 2 placeholder)
//  Location: resources/js/Pages/Dashboard.vue
//
//  Temporary landing page, now company-aware. Replaced in Phase 3
//  with the real project list / aggregated cash-flow dashboard.
// ══════════════════════════════════════════════════════════════════

import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    company: { type: Object, required: true },
});
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout>
        <template #header>
            <p class="mrp-header-eyebrow"><bdi>{{ company.name }}</bdi></p>
            <h1 class="mrp-header-title">Dashboard</h1>
            <p class="mrp-header-sub">Portfolio analytics & financial performance</p>
        </template>

        <div class="mrp-card">
            <p style="color: var(--mrp-text-muted); margin-bottom: 16px;">
                Projects, saleable areas, construction plans, expenses,
                sensitivity, and the aggregated cash-flow dashboard will
                replace this page starting in Phase 3.
            </p>
            <Link :href="route('company-users.index')" class="mrp-btn mrp-btn--outline">
                Manage company users
            </Link>
        </div>
    </AppLayout>
</template>
