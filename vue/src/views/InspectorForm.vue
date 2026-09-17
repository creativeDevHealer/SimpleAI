<template>
    <v-container class="inspector-form-container">
        <v-card class="form-card" elevation="0">
            <!-- כותרת -->
            <div class="page-header">
                <h1 class="page-title">{{ isEditMode ? $t('inspectors.form.titleEdit') : $t('inspectors.form.titleAdd')
                    }}</h1>
                <p class="page-subtitle">{{ isEditMode ? $t('inspectors.form.subtitleEdit') :
                    $t('inspectors.form.subtitleAdd') }}</p>
            </div>

            <v-form ref="form" v-model="valid">
                <!-- שם הבודק -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.name') }} <span class="required">*</span></label>
                    <v-text-field v-model="formData.name" variant="outlined" density="comfortable"
                        :placeholder="$t('inspectors.form.namePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- פרטי השכלה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.education') }}</label>
                    <v-textarea v-model="formData.education" rows="4" variant="outlined"
                        :placeholder="$t('inspectors.form.educationPlaceholder')" persistent-placeholder
                        class="custom-field" />
                </div>

                <!-- ניסיון רלוונטי -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.experience') }}</label>
                    <v-textarea v-model="formData.experience" rows="4" variant="outlined"
                        :placeholder="$t('inspectors.form.experiencePlaceholder')" persistent-placeholder
                        class="custom-field" />
                </div>

                <!-- כלי מקצועיים -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.professionalTools') }}</label>
                    <v-textarea v-model="formData.professional_tools" rows="4" variant="outlined"
                        :placeholder="$t('inspectors.form.professionalToolsPlaceholder')" persistent-placeholder
                        class="custom-field" />
                </div>

                <!-- עקרונות הבדיקה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.inspectionPrinciples') }}</label>
                    <v-textarea v-model="formData.inspection_principles" rows="4" variant="outlined"
                        :placeholder="$t('inspectors.form.inspectionPrinciplesPlaceholder')" persistent-placeholder
                        class="custom-field" />
                </div>

                <!-- נקודות נוספות -->
                <div class="form-group">
                    <label class="field-label">{{ $t('inspectors.form.additionalNotes') }}</label>
                    <v-textarea v-model="formData.additional_notes" rows="4" variant="outlined"
                        :placeholder="$t('inspectors.form.additionalNotesPlaceholder')" persistent-placeholder
                        class="custom-field" />
                </div>

                <!-- כפתורים -->
                <div class="action-buttons">
                    <v-btn color="primary" class="submit-btn" size="large" elevation="0"
                        :disabled="!isFormValid || isLoading" :loading="isLoading" @click="submit">
                        <v-icon start>mdi-content-save</v-icon>
                        {{ isEditMode ? $t('inspectors.form.updateBtn') : $t('inspectors.form.saveBtn') }}
                    </v-btn>
                </div>
            </v-form>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useInspectorStore } from '@/stores/inspector'
import { useSnackbar } from '@/composables/useSnackbar'

const router = useRouter()
const route = useRoute()
const { t } = useI18n()
const inspectorStore = useInspectorStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton')

const form = ref(null)
const valid = ref(false)
const isLoading = ref(false)
const nameTouched = ref(false)

const inspectorUuid = computed(() => route.params.uuid)
const isEditMode = computed(() => !!inspectorUuid.value)

const formData = ref({
    name: '',
    education: '',
    experience: '',
    professional_tools: '',
    inspection_principles: '',
    additional_notes: '',
})

const rules = {
    required: (v) => !!v || true,
}

const isFormValid = computed(() => {
    return formData.value.name
})

const loadInspector = async () => {
    if (!inspectorUuid.value) return

    isLoading.value = true
    const result = await inspectorStore.loadInspector(inspectorUuid.value)
    isLoading.value = false

    if (result.status && result.data) {
        formData.value = {
            name: result.data.name || '',
            education: result.data.education || '',
            experience: result.data.experience || '',
            professional_tools: result.data.professional_tools || '',
            inspection_principles: result.data.inspection_principles || '',
            additional_notes: result.data.additional_notes || '',
        }
    } else {
        showSnackbar(t('inspectors.form.error'), 'error')
        goBack()
    }
}

const submit = async () => {
    const { valid: isValid } = await form.value.validate()
    if (!isValid || !isFormValid.value) {
        showSnackbar(t('inspectors.form.fillRequired'), 'error')
        return
    }

    isLoading.value = true

    try {
        const data = {
            name: formData.value.name,
            education: formData.value.education || null,
            experience: formData.value.experience || null,
            professional_tools: formData.value.professional_tools || null,
            inspection_principles: formData.value.inspection_principles || null,
            additional_notes: formData.value.additional_notes || null,
        }

        let result
        if (isEditMode.value) {
            result = await inspectorStore.updateInspector(inspectorUuid.value, data)
        } else {
            result = await inspectorStore.createInspector(data)
        }

        if (result.status) {
            showSnackbar(
                isEditMode.value ? t('inspectors.form.successUpdate') : t('inspectors.form.success'),
                'success'
            )
            goBack()
        } else {
            showSnackbar(result.message || t('inspectors.form.error'), 'error')
        }
    } catch (error) {
        console.error('Save error:', error)
        showSnackbar(t('inspectors.form.error'), 'error')
    } finally {
        isLoading.value = false
    }
}

const goBack = () => {
    router.push('/inspectors')
}

onMounted(() => {
    setBackButton(true, goBack)

    if (isEditMode.value) {
        loadInspector()
    }
})

onUnmounted(() => {
    setBackButton(false, null)
})
</script>

<style scoped>
.inspector-form-container {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.form-card {
    max-width: 700px;
    width: 100%;
    padding: 48px 40px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* כותרת */
.page-header {
    text-align: center;
    margin-bottom: 40px;
    padding-bottom: 24px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    margin: 0;
}

/* שדות טופס */
.form-group {
    margin-bottom: 24px;
}

.field-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    text-align: start;
}

.required {
    color: #dc3545;
    margin-inline-start: 2px;
}

.error-message {
    color: #dc3545;
    font-size: 12px;
    margin-top: 4px;
    padding-inline-start: 4px;
    text-align: start;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
    transition: all 0.3s ease;
}

.custom-field :deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

.custom-field :deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.custom-field :deep(.v-field--error) {
    border-color: #dc3545;
}

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

.custom-field :deep(textarea.v-field__input) {
    padding: 12px 16px;
    min-height: auto;
}

/* Checkbox */
.checkbox-section {
    margin: 28px 0;
    padding: 16px;
    background-color: #f8f9fa;
    border-radius: 10px;
    border: 1px solid #e0e0e0;
}

.default-checkbox :deep(.v-label) {
    opacity: 1;
    font-size: 14px;
    font-weight: 500;
    color: #333;
}

.checkbox-text {
    color: #333;
    font-size: 14px;
    font-weight: 500;
}

/* כפתורים */
.action-buttons {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    justify-content: center;
    padding: 12px 16px;
    padding-bottom: calc(12px + var(--safe-area-bottom, 0px));
    z-index: 100;
}

.submit-btn {
    flex: 1;
    max-width: 300px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 12px;
    height: 54px;
    background: var(--main-gradient);
    color: #fff;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.submit-btn:not(:disabled):active {
    opacity: 0.85;
}

.submit-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* Responsive */
@media (max-width: 768px) {
    .inspector-form-container {
        padding: 20px 16px;
    }

    .form-card {
        padding: 32px 24px;
    }

    .page-title {
        font-size: 24px;
    }

    .page-subtitle {
        font-size: 13px;
    }

    .field-label {
        font-size: 13px;
    }

    .form-group {
        margin-bottom: 20px;
    }
}

@media (max-width: 480px) {
    .form-card {
        padding: 24px 20px;
    }

    .page-header {
        margin-bottom: 32px;
        padding-bottom: 20px;
    }

    .page-title {
        font-size: 22px;
    }
}
</style>
