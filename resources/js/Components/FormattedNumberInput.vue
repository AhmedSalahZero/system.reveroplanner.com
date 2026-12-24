<script setup>
/**
 * Components/FormattedNumberInput.vue
 *
 * Non-negotiable rule from the workflow discussion: every amount
 * field shows thousands separators (1,000,000), whether the user
 * types it that way or just types 1000000 and leaves the field.
 * Plain <input type="number"> can't display a comma-formatted value
 * at all (the browser strips anything that isn't a valid number
 * literal), so this is a text input underneath: shows the raw digits
 * while focused (so typing isn't fighting the cursor position as
 * commas get inserted mid-edit), reformats on blur.
 *
 * v-model binds to a plain Number (or null), same as a native
 * number input — the formatting is purely a display concern.
 */
import { ref, computed, nextTick } from 'vue';
import { latinDigits } from '@/Utils/arabicDigits';

const props = defineProps({
    modelValue: { type: [Number, String, null], default: null },
    placeholder: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);

const focused = ref(false);

function format(value) {
    if (value === null || value === '' || value === undefined || isNaN(value)) return '';
    return Number(value).toLocaleString('en-US', { maximumFractionDigits: 2 });
}

const displayValue = computed(() => {
    if (focused.value) {
        return props.modelValue === null || props.modelValue === undefined ? '' : String(props.modelValue);
    }
    return format(props.modelValue);
});

// The commas go away on focus, and the browser drops the selection with them:
// typing after the Tab key would then add to the old amount instead of replacing it.
let here = false;
async function onFocus(e) {
    const box = e.target;
    here = true;
    await null;         // focus() and select() called together: the selection comes right after
    if (!here) return;
    const all = box.value !== '' && box.selectionStart === 0 && box.selectionEnd === box.value.length;
    focused.value = true;
    await nextTick();
    if (all && here) box.select();
}

function onBlur(e) {
    here = false;
    focused.value = false;
    const parsed = parseFloat(latinDigits(e.target.value).replace(/,/g, ''));
    emit('update:modelValue', isNaN(parsed) ? null : parsed);
}

function onInput(e) {
    // While typing, only strip anything that isn't a digit/dot/minus
    // so the raw number keeps flowing to the parent as the user types
    // (not just on blur) — needed for live totals elsewhere on the page.
    const cleaned = latinDigits(e.target.value).replace(/[^0-9.\-]/g, '');
    const parsed = parseFloat(cleaned);
    emit('update:modelValue', cleaned === '' ? null : (isNaN(parsed) ? null : parsed));
}
</script>

<template>
    <input
        type="text"
        inputmode="decimal"
        class="mrp-input"
        :placeholder="placeholder"
        :value="displayValue"
        @focus="onFocus"
        @blur="onBlur"
        @input="onInput"
    />
</template>
