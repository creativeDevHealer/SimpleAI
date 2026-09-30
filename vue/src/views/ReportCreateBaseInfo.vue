<template>
    <v-container class="report-container">
        <v-card class="report-card" elevation="0">
            <!-- כותרת העמוד -->
            <div class="page-header">
                <h1 class="page-title">{{ isEditMode ? $t('report.edit.title') : $t('report.create.title') }}</h1>
                <p class="page-subtitle">{{ isEditMode ? $t('report.edit.subtitle') : $t('report.create.subtitle') }}</p>
            </div>

            <v-form ref="form" v-model="valid">
                <!-- כותרת הדוח -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.reportTitle') }} <span class="required">{{
                        $t('report.create.required') }}</span></label>
                    <v-text-field v-model="formData.title" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.reportTitlePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- שם הקובץ -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.filename') }} <span class="required">{{
                        $t('report.create.required')
                            }}</span></label>
                    <v-text-field v-model="formData.file_name" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.filenamePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- שם הלקוח -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.clientName') }}</label>
                    <v-text-field v-model="formData.client_name" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.clientNamePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- Claim number -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.claimNumber') }}</label>
                    <v-text-field v-model="formData.claim_number" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.claimNumberPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- מספר טלפון -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.phone') }}</label>
                    <v-text-field v-model="formData.phone" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.phonePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" type="tel" />
                </div>

                <!-- מטרת הדוח -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.purpose') }}</label>
                    <v-textarea v-model="formData.purpose" rows="2" variant="outlined"
                        :placeholder="$t('report.create.purposePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- כתובת בדיקה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.address') }}</label>
                    <v-text-field v-model="formData.address" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.addressPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- תאריך ביקור -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.visitDate') }}</label>
                    <v-text-field v-model="formData.visit_date" type="date" variant="outlined" density="comfortable"
                        persistent-placeholder hide-details class="custom-field" />
                </div>

                <!-- תאריך ביקור חוזר -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.revisitDate') }}</label>
                    <v-text-field v-model="formData.revisit_date" type="date" variant="outlined" density="comfortable"
                        persistent-placeholder hide-details class="custom-field" />
                </div>

                <!-- שם העורך -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.editorName') }}</label>
                    <v-text-field v-model="formData.editor_name" variant="outlined" density="comfortable"
                        :placeholder="$t('report.create.editorNamePlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- שם הבודק -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.inspectorName') }}</label>

                    <!-- Checkbox להצגת פרטי זהות הבודק -->
                    <div class="inspector-options">
                        <v-checkbox v-model="formData.show_inspector_details" hide-details density="compact"
                            class="show-inspector-checkbox">
                            <template #label>
                                <span class="checkbox-text">{{ t('report.showInspectorInPdf') }}</span>
                            </template>
                        </v-checkbox>
                    </div>

                    <!-- כשהצ'קבוקס מסומן: הצגת שם הבודק מההגדרות (readonly) -->
                    <div v-if="formData.show_inspector_details">
                        <v-text-field :model-value="settingsInspectorName" variant="outlined" density="comfortable"
                            readonly persistent-placeholder hide-details class="custom-field inspector-field-readonly"
                            :placeholder="t('report.noInspectorSelected')">
                            <template #append>
                                <v-btn icon size="x-small" variant="text" @click.stop="goToSettings"
                                    :title="t('report.goToSettingsForInspector')">
                                    <v-icon size="small">mdi-cog</v-icon>
                                </v-btn>
                            </template>
                        </v-text-field>

                        <!-- הצגת שם הבודק מההגדרות -->
                        <div v-if="settingsInspectorName" class="selected-inspector-display">
                            <v-icon size="small" color="success" class="me-2">mdi-check-circle</v-icon>
                            <span class="selected-text">{{ t('report.willShowInPdf') }}: <strong>{{ settingsInspectorName }}</strong></span>
                        </div>
                        <p v-else class="no-inspectors-text">
                            {{ t('report.noInspectorSelected') }}. <a @click="goToSettings" class="link">{{ t('report.goToSettings') }}</a>
                        </p>
                    </div>

                    <!-- כשהצ'קבוקס לא מסומן: שדה טקסט חופשי -->
                    <div v-else>
                        <v-text-field v-model="formData.inspector_name" variant="outlined" density="comfortable"
                            :placeholder="$t('report.create.inspectorNamePlaceholder')" persistent-placeholder
                            hide-details class="custom-field" />
                    </div>
                </div>

                <!-- פסקת עדות בבית משפט -->
                <div class="checkbox-section">
                    <v-checkbox v-model="formData.include_testimony" hide-details density="compact"
                        class="testimony-checkbox">
                        <template #label>
                            <span class="checkbox-text">{{ $t('report.create.includeTestimony') }}</span>
                        </template>
                    </v-checkbox>
                </div>

                <!-- פסקת עדות (רק אם מסומן) -->
                <div v-if="formData.include_testimony" class="form-group">
                    <label class="field-label">{{ $t('report.create.testimonyText') }}</label>
                    <v-textarea v-model="formData.testimony_text" rows="5" variant="outlined"
                        :placeholder="$t('report.create.testimonyPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- תיאור המבנה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.structureDesc') }}</label>
                    <v-textarea v-model="formData.structure_description" rows="4" variant="outlined"
                        :placeholder="$t('report.create.structureDescPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- תמונת המבנה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.structureImage') }}</label>

                    <!-- תצוגה מקדימה -->
                    <div v-if="formData.structure_image" class="structure-image-preview">
                        <img :src="formData.structure_image" :alt="t('report.structureImage')" class="structure-image-img" />
                        <div class="structure-image-actions">
                            <v-btn variant="outlined" size="small" color="error" @click="removeStructureImage"
                                prepend-icon="mdi-delete">
                                {{ $t('report.create.structureImageRemove') }}
                            </v-btn>
                        </div>
                    </div>

                    <!-- כפתורי בחירה -->
                    <div v-else class="structure-image-picker">
                        <div class="struct-img-btn" @click="openStructureCamera">
                            <div class="struct-img-icon">
                                <v-icon size="28" color="primary">mdi-camera</v-icon>
                            </div>
                            <span class="struct-img-label">{{ $t('report.create.structureImageTakePhoto') }}</span>
                        </div>
                        <div class="struct-img-btn" @click="openStructureGallery">
                            <div class="struct-img-icon">
                                <v-icon size="28" color="primary">mdi-image-multiple</v-icon>
                            </div>
                            <span class="struct-img-label">{{ $t('report.create.structureImageFromGallery') }}</span>
                        </div>
                    </div>

                    <input ref="structureImageInput" type="file" accept="image/*" @change="handleStructureImageUpload"
                        style="display:none;" />
                </div>

                <!-- מסמכים בהם עיינתי -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.documentsReviewed') }}</label>
                    <v-textarea v-model="formData.documents_reviewed" rows="4" variant="outlined"
                        :placeholder="$t('report.create.documentsReviewedPlaceholder')" persistent-placeholder
                        hide-details class="custom-field" />
                </div>

                <!-- הערות -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.notes') }}</label>
                    <v-textarea v-model="formData.notes" rows="4" variant="outlined"
                        :placeholder="$t('report.create.notesPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- Conclusions -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.conclusions') }}</label>
                    <v-textarea v-model="formData.conclusions" rows="4" variant="outlined"
                        :placeholder="$t('report.create.conclusionsPlaceholder')" persistent-placeholder hide-details
                        class="custom-field" />
                </div>

                <!-- חתימה -->
                <div class="form-group">
                    <label class="field-label">{{ $t('report.create.signature') }}</label>

                    <!-- בחירת שיטת חתימה -->
                    <div class="signature-method-selector">
                        <v-btn-toggle v-model="formData.signature_method" mandatory color="primary"
                            class="signature-toggle">
                            <v-btn value="draw" @click="handleSignatureMethodChange('draw')">
                                <v-icon start>mdi-draw</v-icon>
                                {{ $t('report.create.signatureMethodDraw') }}
                            </v-btn>
                            <v-btn value="upload" @click="handleSignatureMethodChange('upload')">
                                <v-icon start>mdi-upload</v-icon>
                                {{ $t('report.create.signatureMethodUpload') }}
                            </v-btn>
                        </v-btn-toggle>
                    </div>

                    <!-- חתימה ידנית -->
                    <div v-show="formData.signature_method === 'draw'" class="signature-section">
                        <SignaturePad v-model="formData.client_signature"
                            :placeholder="$t('report.create.signaturePlaceholder')"
                            :clear-text="$t('report.create.clearSignature')" />
                    </div>

                    <!-- העלאת תמונה -->
                    <div v-show="formData.signature_method === 'upload'" class="signature-section">
                        <input ref="signatureFileInput" type="file" accept="image/*" @change="handleFileUpload"
                            style="display: none;" />

                        <div v-if="!formData.client_signature" class="upload-area" @click="triggerFileUpload">
                            <v-icon size="48" color="grey-lighten-1">mdi-upload</v-icon>
                            <p class="upload-text">{{ $t('report.create.uploadSignature') }}</p>
                            <p class="upload-hint">{{ $t('reportSettings.uploadHint') }}</p>
                        </div>

                        <div v-else class="uploaded-signature">
                            <img :src="getImgUrl(formData.client_signature)" alt="Signature"
                                class="signature-preview" />
                            <div class="signature-actions-upload">
                                <v-btn variant="outlined" size="small" @click="triggerFileUpload"
                                    prepend-icon="mdi-swap-horizontal">
                                    {{ $t('report.create.changeSignature') }}
                                </v-btn>
                                <v-btn variant="outlined" size="small" color="error" @click="clearSignatureUpload"
                                    prepend-icon="mdi-delete">
                                    {{ $t('report.create.clearSignature') }}
                                </v-btn>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- כפתור שמירה -->
                <div class="action-buttons">
                    <v-btn color="primary" class="submit-btn" size="large" elevation="0"
                        :disabled="!isFormValid || isLoading" :loading="isLoading" @click="submit">
                        <v-icon start>mdi-content-save</v-icon>
                        {{ isEditMode ? $t('report.create.updateBtn') : $t('report.create.submitBtn') }}
                    </v-btn>
                </div>
            </v-form>
        </v-card>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted, watch } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import { useSnackbar } from "@/composables/useSnackbar";
import { useReportStore } from "@/stores/report";
import { useResponseReportStore } from "@/stores/responseReport";
import { useInspectorStore } from "@/stores/inspector";
import { getImgUrl } from "@/utils/urlHelper";
import { fetchApi } from "@/plugins/axios";
import SignaturePad from "@/components/SignaturePad.vue";
import { Capacitor } from "@capacitor/core";
import { Camera, CameraDirection, CameraResultType, CameraSource } from "@capacitor/camera";
import { compressImage } from "@/utils/imageCompression";
import networkService from "@/services/NetworkService";

const props = defineProps({
    bottomInset: {
        type: Number,
        default: 0
    },
    reportType: {
        type: String,
        default: 'regular', // 'regular' | 'response'
    },
    reportId: {
        type: String,
        default: null,
    },
});

const isResponseReport = computed(() => props.reportType === 'response');

const router = useRouter();
const route = useRoute();
const { t } = useI18n();
const { showSnackbar } = useSnackbar();
const reportStore = useReportStore();
const responseReportStore = useResponseReportStore();
const inspectorStore = useInspectorStore();
const setBackButton = inject('setBackButton');

const form = ref(null);
const valid = ref(false);
const isLoading = ref(false);
// reportId can come from props (response report) or route params (regular report)
const reportId = computed(() => props.reportId || route.params.reportId);
const isEditMode = computed(() => !!reportId.value);
const currentReportUuid = ref(null);

const titleTouched = ref(false);
const filenameTouched = ref(false);

const reportSettings = ref(null);

const settingsInspectorName = computed(() => {
    if (!reportSettings.value?.inspector_uuid) return '';
    const inspector = inspectorStore.inspectors.find(i => i.uuid === reportSettings.value.inspector_uuid);
    return inspector?.name || '';
});

// קבלת תאריך היום בפורמט YYYY-MM-DD
const getTodayDate = () => {
    const today = new Date();
    const year = today.getFullYear();
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const formData = ref({
    title: "",
    file_name: "",
    client_name: "",
    claim_number: "",
    phone: "",
    purpose: "",
    address: "",
    visit_date: getTodayDate(), // תאריך היום כברירת מחדל
    revisit_date: "",
    editor_name: "",
    inspector_name: "",
    show_inspector_details: false,
    include_testimony: false,
    testimony_text: t("report.create.defaultTestimony"),
    structure_description: "",
    structure_image: "",
    documents_reviewed: "",
    notes: "",
    conclusions: "",
    client_signature: "",
    signature_method: "draw", // 'draw' or 'upload'
});

const rules = {
    required: (v) => !!v || true,
};

const isFormValid = computed(() => {
    return formData.value.title && formData.value.file_name;
});

const signatureFileInput = ref(null);
const structureImageInput = ref(null);

const openStructureCamera = async () => {
    if (Capacitor.isNativePlatform()) {
        try {
            const photo = await Camera.getPhoto({
                quality: 70,
                width: 1200,
                height: 1200,
                preserveAspectRatio: true,
                allowEditing: false,
                resultType: CameraResultType.Base64,
                source: CameraSource.Camera,
                direction: CameraDirection.Rear,
                saveToGallery: true,
            });
            formData.value.structure_image = `data:image/jpeg;base64,${photo.base64String}`;
        } catch (error) {
            if (error?.message !== 'User cancelled photos app') {
                showSnackbar(t('common.cameraError'), 'error');
            }
        }
    } else {
        // web fallback — use a file input with capture
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.capture = 'environment';
        input.onchange = (e) => handleStructureFileSelected(e.target.files[0]);
        input.click();
    }
};

const openStructureGallery = () => {
    structureImageInput.value?.click();
};

const handleStructureImageUpload = (event) => {
    const file = event.target.files[0];
    if (file) handleStructureFileSelected(file);
    // reset so same file can be re-selected
    event.target.value = '';
};

const handleStructureFileSelected = async (file) => {
    if (!file) return;
    if (!file.type.startsWith('image/')) {
        showSnackbar(t('common.imageOnly'), 'error');
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        showSnackbar('גודל הקובץ חייב להיות עד 10MB', 'error');
        return;
    }
    try {
        const compressed = await compressImage(file, {
            maxWidth: 1200,
            maxHeight: 1200,
            quality: 0.70,
            mimeType: 'image/jpeg',
        });
        formData.value.structure_image = compressed;
    } catch {
        showSnackbar('שגיאה בעיבוד התמונה', 'error');
    }
};

const removeStructureImage = () => {
    formData.value.structure_image = '';
};

const goToInspectors = () => {
    router.push('/inspectors');
};

const goToSettings = () => {
    router.push('/report-settings');
};

// עדכון הטופס כשהדוח משתנה ב-Store (אחרי סנכרון)
const watchedReport = computed(() => isResponseReport.value ? responseReportStore.currentReport : reportStore.currentReport);
watch(
    watchedReport,
    (newReport) => {
        // רק במצב עריכה, ורק אם זה אותו דוח
        if (isEditMode.value && newReport && newReport.uuid === currentReportUuid.value) {
            console.log('[ReportCreateBaseInfo] Store updated, refreshing form data');
            formData.value = {
                title: newReport.title || "",
                file_name: newReport.file_name || "",
                client_name: newReport.client_name || "",
                claim_number: newReport.claim_number || "",
                phone: newReport.phone || "",
                purpose: newReport.purpose || "",
                address: newReport.address || "",
                visit_date: newReport.visit_date || "",
                revisit_date: newReport.revisit_date || "",
                editor_name: newReport.editor_name || "",
                inspector_name: newReport.inspector_name || "",
                show_inspector_details: newReport.show_inspector_details == 1 || newReport.show_inspector_details === true,
                include_testimony: newReport.include_testimony == 1 || newReport.include_testimony === true,
                testimony_text: newReport.testimony_text || t("report.create.defaultTestimony"),
                structure_description: newReport.structure_description || "",
                structure_image: newReport.structure_image || "",
                documents_reviewed: newReport.documents_reviewed || "",
                notes: newReport.notes || "",
                conclusions: newReport.conclusions || "",
                client_signature: newReport.client_signature || "",
                signature_method: "draw",
            };
        }
    },
    { deep: true }
);

const handleSignatureMethodChange = (method) => {
    formData.value.signature_method = method;
    // Don't clear signature when switching methods - keep the value
};

const handleFileUpload = (event) => {
    const file = event.target.files[0];
    if (file) {
        // Check if it's an image
        if (!file.type.startsWith('image/')) {
            showSnackbar(t('common.imageOnly'), 'error');
            return;
        }

        // Check file size (max 5MB)
        if (file.size > 5 * 1024 * 1024) {
            showSnackbar('גודל הקובץ חייב להיות עד 5MB', 'error');
            return;
        }

        // Convert to base64
        const reader = new FileReader();
        reader.onload = (e) => {
            formData.value.client_signature = e.target.result;
        };
        reader.onerror = () => {
            showSnackbar('שגיאה בקריאת הקובץ', 'error');
        };
        reader.readAsDataURL(file);
    }
};

const triggerFileUpload = () => {
    signatureFileInput.value?.click();
};

const clearSignatureUpload = () => {
    formData.value.client_signature = "";
    if (signatureFileInput.value) {
        signatureFileInput.value.value = "";
    }
};

const loadReport = async () => {
    if (!reportId.value) return;

    isLoading.value = true;
    try {
        const report = isResponseReport.value
            ? await responseReportStore.loadReportForEdit(reportId.value)
            : await reportStore.loadReport(reportId.value);

        if (report) {
            currentReportUuid.value = report.uuid;
            formData.value = {
                title: report.title || "",
                file_name: report.file_name || "",
                client_name: report.client_name || "",
                claim_number: report.claim_number || "",
                phone: report.phone || "",
                purpose: report.purpose || "",
                address: report.address || "",
                visit_date: report.visit_date || "",
                revisit_date: report.revisit_date || "",
                editor_name: report.editor_name || "",
                inspector_name: report.inspector_name || "",
                show_inspector_details: report.show_inspector_details == 1 || report.show_inspector_details === true,
                include_testimony: report.include_testimony == 1 || report.include_testimony === true,
                testimony_text: report.testimony_text || t("report.create.defaultTestimony"),
                structure_description: report.structure_description || "",
                structure_image: report.structure_image || "",
                documents_reviewed: report.documents_reviewed || "",
                notes: report.notes || "",
                conclusions: report.conclusions || "",
                client_signature: report.client_signature || "",
                signature_method: "draw",
            };
        } else {
            showSnackbar(t('report.loadError'), "error");
        }
    } catch (error) {
        console.error("Load error:", error);
        showSnackbar(t('report.loadError'), "error");
    } finally {
        isLoading.value = false;
    }
};

const submit = async () => {
    const { valid: isValid } = await form.value.validate();
    if (!isValid || !isFormValid.value) {
        showSnackbar(t("report.create.validation.fillRequired"), "error");
        return;
    }

    isLoading.value = true;

    try {
        // הכנת הנתונים לשליחה
        const reportData = {
            uuid: currentReportUuid.value,
            title: formData.value.title,
            file_name: formData.value.file_name,
            client_name: formData.value.client_name || null,
            claim_number: formData.value.claim_number || null,
            phone: formData.value.phone || null,
            purpose: formData.value.purpose || null,
            address: formData.value.address || null,
            visit_date: formData.value.visit_date || null,
            revisit_date: formData.value.revisit_date || null,
            editor_name: formData.value.editor_name || null,
            inspector_name: formData.value.show_inspector_details ? settingsInspectorName.value : formData.value.inspector_name,
            show_inspector_details: formData.value.show_inspector_details ? 1 : 0,
            include_testimony: formData.value.include_testimony ? 1 : 0,
            testimony_text: formData.value.include_testimony ? formData.value.testimony_text : null,
            structure_description: formData.value.structure_description || null,
            structure_image: formData.value.structure_image || null,
            documents_reviewed: formData.value.documents_reviewed || null,
            notes: formData.value.notes || null,
            conclusions: formData.value.conclusions || null,
            client_signature: formData.value.client_signature || null,
        };

        // שמירה דרך Store מתאים
        let response;
        if (isResponseReport.value) {
            if (isEditMode.value) {
                response = await responseReportStore.updateReportBaseInfo(reportId.value, reportData);
            } else {
                response = await responseReportStore.createReportWithBaseInfo(reportData);
            }
        } else {
            if (isEditMode.value) {
                response = await reportStore.updateReport(reportId.value, reportData);
            } else {
                response = await reportStore.createReport(reportData);
            }
        }

        if (response.status) {
            // הצגת הודעה מתאימה
            let message;
            if (isEditMode.value) {
                message = "הדוח עודכן בהצלחה";
            } else {
                message = response.synced === false
                    ? "הדוח נשמר במכשיר - ממתין לסנכרון"
                    : t("report.create.success");
            }

            showSnackbar(message, "success");

            if (isResponseReport.value) {
                // דוח תגובה - ניווט לעמוד טענות
                const uuid = isEditMode.value
                    ? (currentReportUuid.value || reportId.value)
                    : (response.data?.uuid || response.data?.report_uuid);
                if (uuid) {
                    router.push(`/response-report/${uuid}/claims`);
                } else {
                    router.push('/');
                }
            } else {
                // דוח רגיל - ניווט לעמוד ניהול
                if (isEditMode.value) {
                    const uuid = currentReportUuid.value || reportId.value;
                    router.push(`/report/management/${uuid}`);
                    return;
                }
                const reportUuid = response.data?.uuid || response.data?.report_uuid;
                if (reportUuid) {
                    router.push(`/report/management/${reportUuid}`);
                } else {
                    console.error('No report UUID found in response:', response.data);
                    showSnackbar("הדוח נשמר אך לא ניתן לעבור לניהול הדוח", "warning");
                    router.push('/');
                }
            }
        } else {
            showSnackbar(response.message || t("report.create.error"), "error");
        }
    } catch (error) {
        console.error("Save error:", error);
        showSnackbar(error.message || t("report.create.error"), "error");
    } finally {
        isLoading.value = false;
    }
};

const goBackToReportManagement = () => {
    if (isResponseReport.value) {
        if (isEditMode.value && reportId.value) {
            router.push(`/response-report/${reportId.value}/claims`);
        } else {
            router.push('/');
        }
    } else {
        if (isEditMode.value && reportId.value) {
            router.push({ name: 'ReportManagement', params: { reportId: reportId.value } });
        } else {
            router.push('/');
        }
    }
}

onMounted(async () => {
    // Setup back button
    setBackButton(true, goBackToReportManagement)

    // טעינת בודקים
    await inspectorStore.loadInspectors()

    // טעינת הגדרות דוח (רק כאשר מחובר לרשת)
    if (!Capacitor.isNativePlatform() || networkService.isConnected()) {
        try {
            const response = await fetchApi('api/report-settings');
            if (response.status && response.data) {
                reportSettings.value = response.data;
            }
        } catch (error) {
            console.error('Error loading report settings:', error);
        }
    } else {
        console.log('[ReportCreateBaseInfo] Offline - skipping report-settings fetch');
    }

    if (isEditMode.value) {
        loadReport();
    }
});

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null)
})
</script>

<style scoped>
.report-container {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.report-card {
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
    min-height: 18px;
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

.custom-field :deep(.v-field--error:focus-within) {
    box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1);
}

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

.custom-field :deep(textarea.v-field__input) {
    padding: 12px 16px;
    min-height: auto;
}

/* Checkbox Section */
.checkbox-section {
    margin: 28px 0;
    padding: 16px;
    background-color: #f8f9fa;
    border-radius: 10px;
    border: 1px solid #e0e0e0;
}

.testimony-checkbox :deep(.v-label) {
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

/* Inspector Options */
.inspector-options {
    margin-bottom: 12px;
    padding: 12px;
    background-color: #f0f4ff;
    border-radius: 8px;
    border: 1px solid #d0dff5;
}

.show-inspector-checkbox :deep(.v-label) {
    opacity: 1;
    font-size: 13px;
    font-weight: 500;
    color: #333;
}

.inspector-field-readonly :deep(.v-field) {
    background-color: #f5f5f5;
    cursor: not-allowed;
}

.inspector-field-readonly :deep(.v-field__input) {
    color: #666;
    font-weight: 500;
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

.no-inspectors-text {
    font-size: 13px;
    color: #ff9800;
    margin-top: 8px;
    text-align: center;
}

.link {
    color: #1976d2;
    text-decoration: underline;
    cursor: pointer;
}

.link:hover {
    color: #1565c0;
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
    .report-container {
        padding: 20px 16px;
        padding-bottom: 40px;
    }

    .report-card {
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
}

/* Structure Image */
.structure-image-picker {
    display: flex;
    gap: 16px;
}

.struct-img-btn {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 20px 12px;
    border: 2px dashed #d0d7e2;
    border-radius: 12px;
    background: #f8f9fa;
    cursor: pointer;
    transition: all 0.2s ease;
    user-select: none;
}

.struct-img-btn:hover {
    border-color: #667eea;
    background: #f0f4ff;
}

.struct-img-btn:active {
    opacity: 0.8;
}

.struct-img-icon {
    width: 52px;
    height: 52px;
    border-radius: 50%;
    background: #e8edff;
    display: flex;
    align-items: center;
    justify-content: center;
}

.struct-img-label {
    font-size: 13px;
    font-weight: 500;
    color: #555;
    text-align: center;
}

.structure-image-preview {
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
}

.structure-image-img {
    width: 100%;
    max-height: 280px;
    object-fit: cover;
    display: block;
}

.structure-image-actions {
    display: flex;
    justify-content: center;
    padding: 10px;
    background: #fafafa;
    border-top: 1px solid #f0f0f0;
}

@media (max-width: 480px) {
    .structure-image-picker {
        gap: 10px;
    }

    .struct-img-btn {
        padding: 16px 8px;
    }
}
</style>
