<template>
    <v-container class="settings-container">
        <v-card class="settings-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">{{ $t('reportSettings.title') }}</h1>
                <p class="page-subtitle">{{ $t('reportSettings.subtitle') }}</p>
            </div>

            <v-form ref="form" v-model="valid">
                <!-- בחירת בודק -->
                <div class="inspectors-section">
                    <p class="section-subtitle">{{ t('report.settings.pickInspectorHint') }}</p>

                    <div class="inspector-select-wrapper">
                        <v-select v-model="selectedInspectorUuid" :items="inspectorStore.inspectors" item-title="name"
                            item-value="uuid" :label="t('report.settings.pickInspector')" variant="outlined"
                            prepend-inner-icon="mdi-account-search" clearable @update:modelValue="onInspectorChange"
                            hide-details class="custom-field">
                            <template #append>
                                <v-btn icon size="small" variant="text" @click.stop="goToInspectors" :title="t('report.settings.manageInspectors')">
                                    <v-icon>mdi-cog</v-icon>
                                </v-btn>
                            </template>
                        </v-select>

                        <!-- הצגת שם הבודק הנבחר -->
                        <div v-if="selectedInspectorUuid" class="selected-inspector-display">
                            <v-icon size="small" color="success" class="me-2">mdi-check-circle</v-icon>
                            <span class="selected-text">{{ t('report.settings.selectedInspector') }}: <strong>{{inspectorStore.inspectors.find(i => i.uuid
                                ===
                                selectedInspectorUuid)?.name}}</strong></span>
                        </div>
                    </div>
                </div>

                <v-divider class="my-6" />

                <!-- פרטי השכלה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.education') }}</label>
                    <v-textarea v-model="formData.education" :placeholder="$t('reportSettings.educationPlaceholder')"
                        variant="outlined" class="custom-field resizable-field" rows="2" auto-grow hide-details />
                </div>

                <!-- ניסיון רלוונטי -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.experience') }}</label>
                    <v-textarea v-model="formData.experience" :placeholder="$t('reportSettings.experiencePlaceholder')"
                        variant="outlined" class="custom-field resizable-field" rows="2" auto-grow hide-details />
                </div>

                <!-- כלי מקצועיים -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.professionalTools') }}</label>
                    <v-textarea v-model="formData.professional_tools"
                        :placeholder="$t('reportSettings.professionalToolsPlaceholder')" variant="outlined"
                        class="custom-field resizable-field" rows="2" auto-grow hide-details />
                </div>

                <!-- עקרונות הבדיקה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.inspectionPrinciples') }}</label>
                    <v-textarea v-model="formData.inspection_principles"
                        :placeholder="$t('reportSettings.inspectionPrinciplesPlaceholder')" variant="outlined"
                        class="custom-field resizable-field" rows="2" auto-grow hide-details />
                </div>

                <!-- נקודות נוספות -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.additionalNotes') }}</label>
                    <v-textarea v-model="formData.additional_notes"
                        :placeholder="$t('reportSettings.additionalNotesPlaceholder')" variant="outlined"
                        class="custom-field resizable-field" rows="2" auto-grow hide-details />
                </div>

                <v-divider class="my-6" />

                <!-- חתימה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('reportSettings.signature') }}</label>
                    <p class="field-hint">{{ $t('reportSettings.signatureHint') }}</p>

                    <!-- בחירת שיטת חתימה -->
                    <div class="signature-method-selector">
                        <v-btn-toggle v-model="signatureMethod" mandatory color="primary" class="signature-toggle">
                            <v-btn value="draw" @click="handleSignatureMethodChange('draw')">
                                <v-icon start>mdi-draw</v-icon>
                                {{ $t('reportSettings.signatureMethodDraw') }}
                            </v-btn>
                            <v-btn value="upload" @click="handleSignatureMethodChange('upload')">
                                <v-icon start>mdi-upload</v-icon>
                                {{ $t('reportSettings.signatureMethodUpload') }}
                            </v-btn>
                        </v-btn-toggle>
                    </div>

                    <!-- חתימה ידנית -->
                    <div v-show="signatureMethod === 'draw'" class="signature-section">
                        <SignaturePad ref="signaturePadRef" v-model="formData.signature"
                            :placeholder="$t('reportSettings.signaturePlaceholder')"
                            :clear-text="$t('reportSettings.clearSignature')" />
                    </div>

                    <!-- העלאת תמונה -->
                    <div v-show="signatureMethod === 'upload'" class="signature-section">
                        <input ref="signatureFileInput" type="file" accept="image/*" @change="handleFileUpload"
                            style="display: none;" />

                        <div v-if="!formData.signature" class="upload-area" @click="triggerFileUpload">
                            <v-icon size="48" color="grey-lighten-1">mdi-upload</v-icon>
                            <p class="upload-text">{{ $t('reportSettings.uploadSignature') }}</p>
                            <p class="upload-hint">{{ $t('reportSettings.uploadHint') }}</p>
                        </div>

                        <div v-else class="uploaded-signature">
                            <img :src="getImgUrl(formData.signature)" alt="Signature" class="signature-preview" />
                            <div class="signature-actions-upload">
                                <v-btn variant="outlined" size="small" @click="triggerFileUpload"
                                    prepend-icon="mdi-swap-horizontal">
                                    {{ $t('reportSettings.changeSignature') }}
                                </v-btn>
                                <v-btn variant="outlined" size="small" color="error" @click="clearSignatureUpload"
                                    prepend-icon="mdi-delete">
                                    {{ $t('reportSettings.clearSignature') }}
                                </v-btn>
                            </div>
                        </div>
                    </div>
                </div>

                <v-divider class="my-4" />

                <!-- אחוזי חישוב -->
                <div class="calculation-section">
                    <h3 class="section-title">{{ $t('reportSettings.calculationSettings') }}</h3>
                    <p class="section-subtitle">{{ $t('reportSettings.calculationSettingsHint') }}</p>

                    <div class="percentage-fields">
                        <!-- אחוז מע"מ -->
                        <div class="form-group percentage-field">
                            <label class="field-label">{{ $t('reportSettings.vatPercent') }}</label>
                            <v-text-field v-model.number="formData.vat_percent" type="number" min="0" max="100"
                                step="0.1" suffix="%" variant="outlined" class="custom-field" hide-details />
                        </div>

                        <!-- אחוז פיקוח -->
                        <div class="form-group percentage-field">
                            <label class="field-label">{{ $t('reportSettings.supervisionPercent') }}</label>
                            <v-text-field v-model.number="formData.supervision_percent" type="number" min="0" max="100"
                                step="0.1" suffix="%" variant="outlined" class="custom-field" hide-details />
                        </div>

                        <!-- אחוז בצ"מ -->
                        <div class="form-group percentage-field">
                            <label class="field-label">{{ $t('reportSettings.batzamPercent') }}</label>
                            <v-text-field v-model.number="formData.batzam_percent" type="number" min="0" max="100"
                                step="0.1" suffix="%" variant="outlined" class="custom-field" hide-details />
                        </div>
                    </div>
                </div>

                <v-divider class="my-4" />

                <!-- הגדרות תצוגה -->
                <div class="display-settings-section">
                    <h3 class="section-title">{{ $t('reportSettings.displaySettings') }}</h3>
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <span class="toggle-label">{{ $t('reportSettings.hideToc') }}</span>
                            <span class="toggle-hint">{{ $t('reportSettings.hideTocHint') }}</span>
                        </div>
                        <v-switch v-model="formData.hide_toc" color="primary" hide-details inset />
                    </div>
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <span class="toggle-label">{{ $t('reportSettings.showHandledIssues') }}</span>
                            <span class="toggle-hint">{{ $t('reportSettings.showHandledIssuesHint') }}</span>
                        </div>
                        <v-switch v-model="formData.show_handled_issues" color="primary" hide-details inset />
                    </div>
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <span class="toggle-label">{{ $t('reportSettings.hideSummaryBoxes') }}</span>
                            <span class="toggle-hint">{{ $t('reportSettings.hideSummaryBoxesHint') }}</span>
                        </div>
                        <v-switch v-model="formData.hide_summary_boxes" color="primary" hide-details inset />
                    </div>
                </div>

                <!-- הגדרות הצעת מחיר — נספח השרטוט ב-PDF -->
                <div class="display-settings-section">
                    <h3 class="section-title">{{ $t('reportSettings.quoteSettings') }}</h3>
                    <p class="section-subtitle">{{ $t('reportSettings.quoteSettingsHint') }}</p>
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <span class="toggle-label">{{ $t('reportSettings.attachQuoteDrawing') }}</span>
                            <span class="toggle-hint">{{ $t('reportSettings.attachQuoteDrawingHint') }}</span>
                        </div>
                        <v-switch v-model="formData.attach_quote_drawing" color="primary" hide-details inset />
                    </div>
                </div>

                <div class="display-settings-section">
                    <h3 class="section-title">{{ $t('reportSettings.deliverySettings') }}</h3>
                    <div class="toggle-row">
                        <div class="toggle-info">
                            <span class="toggle-label">{{ $t('reportSettings.sendReportEmail') }}</span>
                            <span class="toggle-hint">{{ $t('reportSettings.sendReportEmailHint') }}</span>
                        </div>
                        <v-switch v-model="formData.send_report_email" color="primary" hide-details inset />
                    </div>
                </div>

                <!-- כפתורי פעולה -->
                <div class="action-buttons">
                    <v-btn variant="outlined" class="back-btn" size="large" elevation="0" @click="goBack">
                        <v-icon start>mdi-arrow-left</v-icon>
                        {{ $t('common.back') }}
                    </v-btn>
                    <v-btn color="primary" class="submit-btn" size="large" elevation="0" :loading="isLoading"
                        @click="submit">
                        <v-icon start>mdi-content-save</v-icon>
                        {{ $t('reportSettings.saveBtn') }}
                    </v-btn>
                </div>
            </v-form>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, onMounted, inject, onUnmounted } from "vue";
import { useRouter } from "vue-router";
import { useI18n } from "vue-i18n";
import { useSnackbar } from "@/composables/useSnackbar";
import { fetchApi } from "@/plugins/axios";
import { getImgUrl } from "@/utils/urlHelper";
import SignaturePad from "@/components/SignaturePad.vue";
import { useInspectorStore } from "@/stores/inspector";

// Props from App.vue
const props = defineProps({
    bottomInset: {
        type: Number,
        default: 0
    },
    onBack: {
        type: Function,
        default: null
    }
})

const router = useRouter();
const { t } = useI18n();
const { showSnackbar } = useSnackbar();
const setBackButton = inject('setBackButton');
const inspectorStore = useInspectorStore();

const form = ref(null);
const valid = ref(false);
const isLoading = ref(false);
const signatureMethod = ref('draw');
const selectedInspectorUuid = ref(null);

const goToInspectors = () => {
    router.push('/inspectors');
};

const onInspectorChange = (uuid) => {
    // עדכון selectedInspectorUuid
    selectedInspectorUuid.value = uuid;

    if (!uuid) {
        formData.value.inspector_uuid = null;
        return;
    }

    const inspector = inspectorStore.inspectors.find(i => i.uuid === uuid);
    if (inspector) {
        formData.value.inspector_uuid = uuid;
        formData.value.education = inspector.education || '';
        formData.value.experience = inspector.experience || '';
        formData.value.professional_tools = inspector.professional_tools || '';
        formData.value.inspection_principles = inspector.inspection_principles || '';
        formData.value.additional_notes = inspector.additional_notes || '';
        // לא ממלאים חתימה אוטומטית

        showSnackbar(t('report.settings.inspectorLoaded'), 'success');
    }
};
const signatureFileInput = ref(null);
const signaturePadRef = ref(null);

const formData = ref({
    inspector_uuid: null,
    education: "",
    experience: "",
    professional_tools: "",
    inspection_principles: "",
    additional_notes: "",
    signature: "",
    vat_percent: 18,
    supervision_percent: 10,
    batzam_percent: 0,
    hide_toc: false,
    show_handled_issues: true,
    hide_summary_boxes: false,
    send_report_email: true,
    attach_quote_drawing: true,
});

const handleSignatureMethodChange = (method) => {
    signatureMethod.value = method;
    // Don't clear signature when switching methods - keep the value
};

const handleFileUpload = (event) => {
    const file = event.target.files[0];
    if (file) {
        // Check if it's an image
        if (!file.type.startsWith('image/')) {
            showSnackbar(t('reportSettings.errors.invalidFileType'), 'error');
            return;
        }

        // Check file size (max 5MB)
        if (file.size > 5 * 1024 * 1024) {
            showSnackbar(t('reportSettings.errors.fileTooLarge'), 'error');
            return;
        }

        // Convert to base64
        const reader = new FileReader();
        reader.onload = (e) => {
            formData.value.signature = e.target.result;
        };
        reader.onerror = () => {
            showSnackbar(t('reportSettings.errors.fileReadError'), 'error');
        };
        reader.readAsDataURL(file);
    }
};

const triggerFileUpload = () => {
    signatureFileInput.value?.click();
};

const clearSignatureUpload = () => {
    formData.value.signature = "";
    if (signatureFileInput.value) {
        signatureFileInput.value.value = "";
    }
};

const loadSettings = async () => {
    isLoading.value = true;
    try {
        const response = await fetchApi('api/report-settings');

        if (response.status && response.data) {
            formData.value = {
                inspector_uuid: response.data.inspector_uuid || null,
                education: response.data.education || "",
                experience: response.data.experience || "",
                professional_tools: response.data.professional_tools || "",
                inspection_principles: response.data.inspection_principles || "",
                additional_notes: response.data.additional_notes || "",
                signature: response.data.signature || "",
                vat_percent: response.data.vat_percent ?? 18,
                supervision_percent: response.data.supervision_percent ?? 10,
                batzam_percent: response.data.batzam_percent ?? 0,
                hide_toc: response.data.hide_toc == 1 || response.data.hide_toc === true,
                show_handled_issues: response.data.show_handled_issues == 1 || response.data.show_handled_issues === true,
                hide_summary_boxes: response.data.hide_summary_boxes == 1 || response.data.hide_summary_boxes === true,
                send_report_email: response.data.send_report_email == null || response.data.send_report_email == 1 || response.data.send_report_email === true,
                // On unless it was explicitly turned off, like the email switch.
                attach_quote_drawing: response.data.attach_quote_drawing == null || response.data.attach_quote_drawing == 1 || response.data.attach_quote_drawing === true,
            };

            // סנכרון הבחירה בדרופדאון
            selectedInspectorUuid.value = response.data.inspector_uuid || null;

            // Set signature method based on existing signature
            if (formData.value.signature) {
                signatureMethod.value = formData.value.signature.startsWith('data:') ? 'draw' : 'upload';
            }
        }
    } catch (error) {
        console.error("Load settings error:", error);
        showSnackbar(t('reportSettings.errors.loadError'), 'error');
    } finally {
        isLoading.value = false;
    }
};

const submit = async () => {
    isLoading.value = true;

    try {
        const response = await fetchApi('api/report-settings', {
            method: 'POST',
            data: formData.value
        });

        if (response.status) {
            showSnackbar(t('reportSettings.success'), 'success');
        } else {
            showSnackbar(response.message || t('reportSettings.errors.saveError'), 'error');
        }
    } catch (error) {
        console.error("Save settings error:", error);
        showSnackbar(t('reportSettings.errors.saveError'), 'error');
    } finally {
        isLoading.value = false;
    }
};

const goBack = () => {
    if (props.onBack) {
        props.onBack();
        return;
    }

    const previousPath = window.history.state?.back;
    if (previousPath && previousPath !== router.currentRoute.value.fullPath) {
        router.back();
        return;
    }

    router.push('/');
};

onMounted(async () => {
    // Setup back button
    setBackButton(true, goBack);

    await Promise.all([
        inspectorStore.loadInspectors(),
        loadSettings(),
    ]);
});

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null);
});
</script>

<style scoped>
.settings-container {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.settings-card {
    max-width: 700px;
    width: 100%;
    padding: 48px 40px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* כותרת העמוד */
.page-header {
    text-align: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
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
    line-height: 1.6;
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

.field-hint {
    font-size: 12px;
    color: #666;
    margin-bottom: 12px;
    text-align: start;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
    border: 1px solid #e0e0e0;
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

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

.custom-field :deep(textarea.v-field__input) {
    padding: 12px 16px;
    min-height: auto;
}

/* Resizable textarea */
.resizable-field :deep(.v-field__input) {
    resize: vertical;
    min-height: 80px;
}

/* Section titles */
.section-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
}

.section-subtitle {
    font-size: 13px;
    color: #666;
    margin-bottom: 20px;
}

/* Calculation section */
.calculation-section {
    background-color: #f8f9fa;
    border-radius: 12px;
    padding: 20px;
}

.percentage-fields {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.percentage-field {
    margin-bottom: 0;
}

.custom-field :deep(textarea.v-field__input) {
    padding: 12px 16px;
    min-height: auto;
}

/* Inspectors Section */
.inspectors-section {
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 24px;
}

.inspector-select-wrapper {
    margin-top: 16px;
}

.selected-inspector-display {
    margin-top: 12px;
    padding: 10px 14px;
    background: linear-gradient(135deg, #e8f5e9 0%, #f1f8e9 100%);
    border-radius: 8px;
    display: flex;
    align-items: center;
    border: 1px solid #c8e6c9;
}

.selected-text {
    font-size: 13px;
    color: #2e7d32;
}

.section-subtitle {
    font-size: 13px;
    color: #666;
    margin: 0 0 16px 0;
}

/* Signature Section */
.signature-method-selector {
    margin-bottom: 20px;
}

.signature-toggle {
    width: 100%;
    border-radius: 10px;
    overflow: hidden;
}

.signature-toggle :deep(.v-btn) {
    flex: 1;
    text-transform: none;
    font-size: 14px;
    font-weight: 500;
    height: 48px;
}

.signature-section {
    margin-top: 16px;
}

.upload-area {
    min-height: 200px;
    border: 2px dashed #e0e0e0;
    border-radius: 10px;
    background-color: #f8f9fa;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s ease;
    padding: 20px;
}

.upload-area:hover {
    border-color: #b0b0b0;
    background-color: #fff;
}

.upload-text {
    margin-top: 12px;
    font-size: 16px;
    font-weight: 500;
    color: #333;
    margin-bottom: 4px;
}

.upload-hint {
    font-size: 13px;
    color: #666;
    margin: 0;
}

.uploaded-signature {
    border: 1px solid #84fab0;
    border-radius: 10px;
    padding: 16px;
    background-color: #fff;
}

.signature-preview {
    width: 100%;
    max-height: 200px;
    object-fit: contain;
    border-radius: 8px;
    margin-bottom: 12px;
    background-color: #f8f9fa;
    padding: 8px;
}

.signature-actions-upload {
    display: flex;
    gap: 12px;
    justify-content: center;
}

/* Display Settings Section */
.display-settings-section {
    background-color: #f8f9fa;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 24px;
}

.toggle-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-top: 12px;
}

.toggle-info {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.toggle-label {
    font-size: 14px;
    font-weight: 600;
    color: #333;
}

.toggle-hint {
    font-size: 12px;
    color: #666;
}

/* כפתור שמירה */
.action-buttons {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: row;
    gap: 12px;
    padding: 12px 16px;
    padding-bottom: calc(12px + var(--safe-area-bottom, 0px));
    margin: 0;
    z-index: 100;
    background: #fff;
    box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.08);
}

.back-btn {
    min-width: 100px;
    text-transform: none;
    font-size: 15px;
    font-weight: 500;
    border-radius: 12px;
    height: 54px;
    color: #555;
    border-color: #ccc;
}

.submit-btn {
    flex: 1;
    max-width: 300px;
    margin: 0 auto;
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
    white-space: normal;
    word-wrap: break-word;
    overflow-wrap: break-word;
    line-height: 1.3;
    padding: 8px 12px;
}

.submit-btn :deep(.v-btn__content) {
    white-space: normal;
    word-wrap: break-word;
    overflow-wrap: break-word;
    line-height: 1.3;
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
    .settings-container {
        padding: 20px 16px;
        padding-bottom: 100px;
    }

    .settings-card {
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
        margin-bottom: 15px;
    }

    .percentage-fields {
        grid-template-columns: 1fr;
        gap: 0px;
    }
}

@media (max-width: 480px) {
    .settings-card {
        padding: 24px 20px;
    }


    .page-title {
        font-size: 22px;
    }
}
</style>
