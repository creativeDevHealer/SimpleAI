<template>
    <div v-if="dialog" class="dialog-overlay" @click.self="closeDialog">
        <div class="dialog">
            <h2 class="dialog-title">
                <span class="dialog-title-icon">🤖</span>
                {{ $t("issue.add.aiTitle", "הזנת תקלה דרך AI") }}
            </h2>

            <!-- Disclaimer - prominent, above the textarea -->
            <div class="ai-disclaimer">
                <span class="disclaimer-icon">⚠️</span>
                <span>{{ $t("issue.add.aiDisclaimer", "באחריות המשתמש לוודא את תקינות תוצאות הבינה המלאכותית") }}</span>
            </div>

            <div class="ai-description">
                <label class="form-label">
                    {{ $t("issue.add.aiProblemDescription", "תיאור הבעיה") }}
                </label>
                <textarea v-model="description" class="description-textarea" rows="4"
                    :placeholder="$t('issue.add.aiProblemPlaceholder', 'כתוב בקצרה את תיאור הבעיה...')" />
                <div class="word-counter" :class="{ 'over-limit': isOverLimit }">
                    {{ wordCount }} / {{ maxWords }}
                    {{ $t("issue.add.aiWords", "מילים") }}
                </div>
            </div>

            <div class="dialog-actions">
                <button class="btn btn-secondary" @click="closeDialog">
                    {{ $t("common.cancel", "ביטול") }}
                </button>
                <button class="btn btn-primary" :disabled="isGenerateDisabled" @click="generateText">
                    <span v-if="isLoading" class="loading-spinner" />
                    <span v-else>{{ $t("issue.add.aiGenerate", "יצירת טקסט") }}</span>
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useSnackbar } from "@/composables/useSnackbar";
import { generateIssueFromAi } from "@/services/IssueAiService";

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:modelValue", "apply"]);

const { t } = useI18n();
const { showSnackbar } = useSnackbar();

const description = ref("");
const isLoading = ref(false);
const maxWords = 100;

const dialog = computed({
    get: () => props.modelValue,
    set: (value) => emit("update:modelValue", value),
});

const wordCount = computed(() => {
    const words = description.value.trim().split(/\s+/).filter(Boolean);
    return words.length;
});

const isOverLimit = computed(() => wordCount.value > maxWords);

const isGenerateDisabled = computed(() => {
    return isLoading.value || description.value.trim() === "" || isOverLimit.value;
});

const closeDialog = () => {
    dialog.value = false;
};

const generateText = async () => {
    if (isGenerateDisabled.value) return;

    isLoading.value = true;
    try {
        const response = await generateIssueFromAi(description.value.trim());
        if (!response.status) {
            showSnackbar(response.message || t("issue.add.aiError", "שגיאה ביצירת טקסט"), "error");
            return;
        }

        const result = response.data || {};
        emit("apply", {
            defect: result.defect || "",
            recommendation: result.recommendation || "",
            location: result.location || "",
            custom_standard: result.custom_standard || "",
        });

        showSnackbar(t("issue.add.aiSuccess", "הטקסט נוצר בהצלחה"), "success");
        dialog.value = false;
    } catch (error) {
        console.error("AI generate error:", error);
        showSnackbar(t("issue.add.aiError", "שגיאה ביצירת טקסט"), "error");
    } finally {
        isLoading.value = false;
    }
};

watch(
    () => props.modelValue,
    (newVal) => {
        if (newVal) {
            description.value = "";
        }
    }
);
</script>

<style scoped>
.dialog-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.dialog {
    background: white;
    border-radius: 16px;
    padding: 24px;
    width: calc(100% - 32px);
    max-width: 520px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
}

.dialog-title {
    font-size: 20px;
    font-weight: bold;
    margin-bottom: 16px;
    text-align: center;
    color: #333;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.dialog-title-icon {
    font-size: 22px;
}

/* Disclaimer - prominent box */
.ai-disclaimer {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #fff8e1;
    border: 1px solid #ffe082;
    border-inline-start: 4px solid #f9a825;
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 18px;
    font-size: 14px;
    font-weight: 600;
    color: #6d4c00;
    line-height: 1.4;
}

.disclaimer-icon {
    font-size: 18px;
    flex-shrink: 0;
}

.ai-description {
    margin-bottom: 20px;
}

.form-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #444;
    margin-bottom: 8px;
}

.description-textarea {
    width: 100%;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 12px;
    font-size: 15px;
    font-family: inherit;
    resize: vertical;
    transition: border-color 0.2s;
    box-sizing: border-box;
}

.description-textarea:focus {
    outline: none;
    border-color: #1976d2;
    box-shadow: 0 0 0 2px rgba(25, 118, 210, 0.1);
}

.word-counter {
    margin-top: 6px;
    font-size: 12px;
    color: #888;
    text-align: end;
}

.word-counter.over-limit {
    color: #d32f2f;
    font-weight: 600;
}

.dialog-actions {
    display: flex;
    gap: 12px;
    justify-content: center;
}

.btn {
    padding: 10px 28px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 100px;
}

.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.btn-primary {
    background: #1976d2;
    color: white;
}

.btn-primary:hover:not(:disabled) {
    background: #1565c0;
}

.btn-secondary {
    background: #e0e0e0;
    color: #333;
}

.btn-secondary:hover {
    background: #d0d0d0;
}

.loading-spinner {
    display: inline-block;
    width: 18px;
    height: 18px;
    border: 2px solid rgba(255, 255, 255, 0.4);
    border-top-color: white;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
