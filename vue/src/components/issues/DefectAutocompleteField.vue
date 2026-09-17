<template>
    <!--
        DefectAutocompleteField
        ========================
        Textarea לשדה תקלה עם הצעות השלמה אוטומטיות.

        כיצד עובד:
        - בכל הקלדה מופעל חיפוש עם debounce (ראה useDefectAutocomplete)
        - עד 3 הצעות מוצגות מתחת ל-textarea
        - לחיצה על הצעה ממלאת את ה-textarea ומנקה את הרשימה
        - Escape / blur / טקסט קצר מדי = סגירת ההצעות
    -->
    <div class="defect-autocomplete-wrapper" ref="wrapperRef">

        <!-- Textarea ראשי -->
        <v-textarea :model-value="modelValue" @update:model-value="onInput" @focus="onFocus" @blur="onBlurDelayed"
            @keydown.esc="clear" variant="outlined" density="comfortable" :rows="rows" :placeholder="placeholder"
            hide-details class="defect-textarea">
            <template v-slot:append-inner v-if="showRemove">
                <v-btn icon variant="text" size="small" color="error" @click="$emit('remove')">
                    <v-icon>mdi-close</v-icon>
                </v-btn>
            </template>
        </v-textarea>

        <!-- רשימת הצעות -->
        <transition name="suggestions-fade">
            <div v-if="showSuggestions" class="defect-suggestions-list" role="listbox"
                :aria-label="$t('issue.autocomplete.suggestions', 'הצעות השלמה')">
                <!-- כותרת קטנה -->
                <div class="suggestions-header">
                    <v-icon size="14" class="me-1" color="primary">mdi-lightbulb-on-outline</v-icon>
                    <span>{{ $t('issue.autocomplete.basedOnOthers', 'מה משתמשים אחרים כתבו') }}</span>
                </div>

                <!-- ליקוי loader -->
                <div v-if="isLoading" class="suggestions-loading">
                    <v-progress-linear indeterminate color="primary" height="2" />
                </div>

                <!-- הצעות -->
                <div v-for="(suggestion, i) in suggestions" :key="i" class="suggestion-item" role="option"
                    :aria-selected="false" @mousedown.prevent="applySuggestion(suggestion)">
                    <v-icon size="15" class="suggestion-icon me-2" color="primary">mdi-text-search</v-icon>
                    <span class="suggestion-text">{{ suggestion }}</span>
                </div>
            </div>
        </transition>

    </div>
</template>

<script setup>
import { ref, computed, onUnmounted } from 'vue'
import { useDefectAutocomplete } from '@/composables/useDefectAutocomplete'

// ===== Props =====
const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    placeholder: {
        type: String,
        default: 'Defect description...',
    },
    showRemove: {
        type: Boolean,
        default: false,
    },
    autocompleteField: {
        type: String,
        default: 'defect',
        validator: value => ['defect', 'recommendation', 'location'].includes(value),
    },
    rows: {
        type: Number,
        default: 2,
    },
})

const emit = defineEmits(['update:modelValue', 'remove'])

// ===== State =====
const wrapperRef = ref(null)
const isFocused = ref(false)
let blurTimer = null

const { suggestions, isLoading, search, clear } = useDefectAutocomplete(props.autocompleteField)

// מציגים את מצב הטעינה מיד, ולא רק לאחר שהגיעה הצעה ראשונה
const showSuggestions = computed(
    () => isFocused.value && (isLoading.value || suggestions.value.length > 0)
)

// ===== Handlers =====
const onInput = (val) => {
    emit('update:modelValue', val)
    search(val)
}

const onFocus = () => {
    isFocused.value = true
    clearTimeout(blurTimer)
}

/**
 * onBlurDelayed — מחכה קצת לפני שמסתיר הצעות,
 * כדי לאפשר ל-mousedown על הצעה לירות לפני.
 */
const onBlurDelayed = () => {
    blurTimer = setTimeout(() => {
        isFocused.value = false
    }, 150)
}

const applySuggestion = (text) => {
    emit('update:modelValue', text)
    clear()
    isFocused.value = false
}

onUnmounted(() => {
    clearTimeout(blurTimer)
    clear()
})
</script>

<style scoped>
.defect-autocomplete-wrapper {
    position: relative;
    width: 100%;
}

/* ===== רשימת הצעות ===== */
.defect-suggestions-list {
    position: absolute;
    top: calc(100% + 2px);
    right: 0;
    left: 0;
    z-index: 300;
    background: #fff;
    border: 1px solid rgba(var(--v-theme-primary), 0.35);
    border-radius: 10px;
    box-shadow: 0 6px 24px rgba(0, 0, 0, 0.12);
    overflow: hidden;

    /* RTL support */
    text-align: start;
}

.suggestions-header {
    display: flex;
    align-items: center;
    padding: 7px 12px 5px;
    font-size: 11px;
    color: rgb(var(--v-theme-primary));
    font-weight: 600;
    border-bottom: 1px solid rgba(var(--v-theme-primary), 0.12);
    background: rgba(var(--v-theme-primary), 0.04);
}

.suggestions-loading {
    padding: 6px 0;
}

.suggestion-item {
    display: flex;
    align-items: flex-start;
    padding: 10px 12px;
    cursor: pointer;
    font-size: 13px;
    color: rgba(0, 0, 0, 0.82);
    line-height: 1.45;
    border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    transition: background 0.15s ease;
}

.suggestion-item:last-child {
    border-bottom: none;
}

.suggestion-item:active,
.suggestion-item:hover {
    background: rgba(var(--v-theme-primary), 0.07);
}

.suggestion-icon {
    flex-shrink: 0;
    margin-top: 2px;
}

.suggestion-text {
    flex: 1;
    word-break: break-word;
}

/* ===== Transition ===== */
.suggestions-fade-enter-active,
.suggestions-fade-leave-active {
    transition: opacity 0.18s ease, transform 0.18s ease;
}

.suggestions-fade-enter-from,
.suggestions-fade-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
</style>
