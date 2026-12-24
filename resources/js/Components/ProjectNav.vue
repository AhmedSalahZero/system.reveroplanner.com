<script setup>
/**
 * Components/ProjectNav.vue
 *
 * The project-scoped tab strip (Study Info / Sales Projections /
 * ... / Financial Results), adapted from the
 * reference screenshot. Sits below the main app header, sticky.
 *
 * Deliberately data-driven: SECTIONS/OUTPUTS below list every
 * section we know the feasibility flow will eventually need, each
 * flagged `built: true/false`. Only built sections are clickable —
 * the rest render as disabled placeholders with a title tooltip.
 * This means finishing a new page later is a one-line flag flip
 * here, never a rebuild of the strip itself, per the "build as we
 * go, don't rework" agreement.
 *
 * The green dot means "this section has a saved, validated record"
 * — for Study Info that's simply "the project exists" (it can't
 * exist without passing its own required-field validation). Future
 * sections follow the same idea: dot lights up once that section's
 * own row has been saved.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useTranslate } from '@/composables/useTranslate';
import { getStudySteps } from '@/Utils/studySteps';

const props = defineProps({
    project: { type: Object, required: true }, // { id, setup_type, ... }
    active: { type: String, required: true },   // section key, e.g. 'study_info'
    sectionStatus: { type: Object, default: () => ({}) }, // { study_info: true, ... }
});

const { t } = useTranslate();

// The step list lives in Utils/studySteps.js (shared with the sidebar).
// On desktop the steps are shown in the left sidebar and this strip is
// hidden by CSS; on phones (no sidebar) this strip is the way to move
// between steps.
const SECTIONS = computed(() => getStudySteps(props.project).filter(s => s.group !== 'results'));
const OUTPUTS  = computed(() => getStudySteps(props.project).filter(s => s.group === 'results'));
</script>

<template>
    <div class="mrp-project-nav">
        <div class="mrp-project-nav__scroll">
            <template v-for="s in SECTIONS" :key="s.key">
                <Link
                    v-if="s.built"
                    :href="route(s.routeName, project.id)"
                    class="mrp-project-nav__tab"
                    :class="{ 'mrp-project-nav__tab--active': active === s.key }"
                >
                    <span
                        class="mrp-project-nav__dot"
                        :class="{ 'mrp-project-nav__dot--on': sectionStatus[s.key] }"
                    ></span>
                    {{ t(s.label) }}
                </Link>
                <span v-else class="mrp-project-nav__tab mrp-project-nav__tab--disabled" :title="t(s.label) + ' — ' + t('coming soon')">
                    <span class="mrp-project-nav__dot"></span>
                    {{ t(s.label) }}
                </span>
            </template>

            <span class="mrp-project-nav__spacer"></span>

            <template v-for="o in OUTPUTS" :key="o.key">
                <span class="mrp-project-nav__tab mrp-project-nav__tab--output" :title="t(o.label) + ' — ' + t('coming soon')">
                    {{ t(o.label) }}
                </span>
            </template>
        </div>
    </div>
</template>
