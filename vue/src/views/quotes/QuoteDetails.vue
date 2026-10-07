<template>
    <v-container class="qdet">
        <v-card class="qdet-card" elevation="0">
            <div class="qdet-head">
                <span class="qdet-type"><v-icon size="16">{{ typeIcon }}</v-icon>{{ $t(`quotes.types.${quoteType}.title`) }}</span>
                <h1 class="qdet-title">{{ isEdit ? $t('quotes.details.editTitle') : $t('quotes.details.createTitle') }}</h1>
                <p class="qdet-sub">{{ $t('quotes.details.subtitle') }}</p>
                <SaveStatus v-if="isEdit" :state="store.saveState" />
            </div>

            <!-- Screen 0: property / project details (same fields as the report details) -->
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.projectName') }} <span class="required">*</span></label>
                <v-text-field v-model="form.title" v-bind="field" :placeholder="$t('quotes.details.projectNamePlaceholder')" @update:model-value="changed('title')" />
            </div>
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.fileName') }}</label>
                <v-text-field v-model="form.file_name" v-bind="field" :placeholder="$t('quotes.details.fileNamePlaceholder')" @update:model-value="changed('file_name')" />
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.clientName') }}</label>
                    <v-text-field v-model="form.client_name" v-bind="field" @update:model-value="changed('client_name')" />
                </div>
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.phone') }}</label>
                    <v-text-field v-model="form.phone" v-bind="field" type="tel" @update:model-value="changed('phone')" />
                </div>
            </div>
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.address') }}</label>
                <v-text-field v-model="form.address" v-bind="field" :placeholder="$t('quotes.details.addressPlaceholder')" @update:model-value="changed('address')" />
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.visitDate') }}</label>
                    <v-text-field v-model="form.visit_date" v-bind="field" type="date" @update:model-value="changed('visit_date')" />
                </div>
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.quoteDate') }}</label>
                    <v-text-field v-model="form.quote_date" v-bind="field" type="date" @update:model-value="changed('quote_date')" />
                </div>
            </div>
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.purpose') }}</label>
                <v-textarea v-model="form.purpose" v-bind="field" rows="2" auto-grow :placeholder="$t('quotes.details.purposePlaceholder')" @update:model-value="changed('purpose')" />
            </div>
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.structureDescription') }}</label>
                <v-textarea v-model="form.structure_description" v-bind="field" rows="3" auto-grow @update:model-value="changed('structure_description')" />
            </div>

            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.structureImage') }}</label>
                <div v-if="form.structure_image" class="img-preview">
                    <img :src="imageSrc(form.structure_image)" :alt="$t('quotes.details.structureImage')" />
                    <v-btn size="small" variant="outlined" color="error" prepend-icon="mdi-delete" @click="setImage('')">{{ $t('common.remove') }}</v-btn>
                </div>
                <div v-else class="img-picker">
                    <button type="button" class="img-btn" @click="takePhoto"><v-icon color="primary">mdi-camera</v-icon>{{ $t('quotes.details.takePhoto') }}</button>
                    <button type="button" class="img-btn" @click="fileInput?.click()"><v-icon color="primary">mdi-image-multiple</v-icon>{{ $t('quotes.details.fromGallery') }}</button>
                </div>
                <input ref="fileInput" type="file" accept="image/*" class="d-none" @change="onFile" />
            </div>

            <!-- Quote recipient -->
            <h2 class="qdet-section">{{ $t('quotes.recipient.title') }}</h2>
            <p class="qdet-section-sub">{{ $t('quotes.recipient.subtitle') }}</p>
            <RecipientFields :model-value="form" @update:model-value="(v) => Object.assign(form, v)" @field="changed" />

            <!-- Document settings -->
            <h2 class="qdet-section">{{ $t('quotes.details.documentSettings') }}</h2>
            <div class="form-row">
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.language') }}</label>
                    <v-btn-toggle v-model="form.locale" mandatory density="comfortable" color="primary" class="toggle" @update:model-value="changed('locale')">
                        <v-btn value="en">English</v-btn>
                        <v-btn value="he">עברית</v-btn>
                    </v-btn-toggle>
                </div>
                <div class="form-group">
                    <label class="field-label">{{ $t('quotes.details.units') }}</label>
                    <v-btn-toggle v-model="form.unit_system" mandatory density="comfortable" color="primary" class="toggle"
                        :disabled="switchingUnits" @update:model-value="unitsChanged">
                        <v-btn value="imperial">{{ $t('quotes.details.imperial') }}</v-btn>
                        <v-btn value="metric">{{ $t('quotes.details.metric') }}</v-btn>
                    </v-btn-toggle>
                    <p class="field-hint">{{ $t('quotes.details.unitsHint') }}</p>
                </div>
            </div>
            <div class="form-group">
                <label class="field-label">{{ $t('quotes.details.notes') }}</label>
                <v-textarea v-model="form.notes" v-bind="field" rows="2" auto-grow @update:model-value="changed('notes')" />
            </div>

            <div class="qdet-actions">
                <v-btn class="submit-btn" size="large" elevation="0" :loading="busy" :disabled="!form.title?.trim()" @click="submit">
                    <v-icon start>{{ isEdit ? 'mdi-check' : 'mdi-arrow-right' }}</v-icon>
                    {{ isEdit ? $t('quotes.details.done') : $t('quotes.details.continue') }}
                </v-btn>
            </div>
        </v-card>
    </v-container>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Capacitor } from '@capacitor/core'
import { Camera, CameraResultType, CameraSource, CameraDirection } from '@capacitor/camera'
import { useQuoteStore } from '@/stores/quote'
import { useSnackbar } from '@/composables/useSnackbar'
import { compressImage } from '@/utils/imageCompression'
import { DEFAULT_UNIT_SYSTEM, normalizeUnitSystem } from '@/utils/quoteUnits'
import { getImgUrl } from '@/utils/urlHelper'
import RecipientFields from '@/components/quotes/RecipientFields.vue'
import SaveStatus from '@/components/quotes/SaveStatus.vue'

/**
 * Screen 0 — "the property details screen that already exists for every report
 * type", duplicated for quotes, plus the quote recipient.
 */
const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const { showSnackbar } = useSnackbar()
const store = useQuoteStore()
const setBackButton = inject('setBackButton', null)

const FIELDS = [
    'title', 'file_name', 'client_name', 'phone', 'address', 'visit_date', 'quote_date', 'purpose',
    'structure_description', 'structure_image', 'notes', 'locale', 'unit_system',
    'recipient_first_name', 'recipient_last_name', 'recipient_address', 'recipient_zip', 'recipient_phone',
    'recipient_email', 'claim_number', 'received_date',
]

const isEdit = computed(() => !!route.params.quoteId)
const quoteType = computed(() => (isEdit.value ? store.quote?.quote_type : route.params.type) || 'drawing')
const typeIcon = computed(() => ({ standard: 'mdi-file-document-edit-outline', drawing: 'mdi-ruler-square-compass', pdf_plan: 'mdi-file-pdf-box', photo: 'mdi-cube-scan' }[quoteType.value]))

const today = () => new Date().toISOString().slice(0, 10)
const form = reactive(Object.fromEntries(FIELDS.map((f) => [f, ''])))
// A new quote is written in the language the user is working in. Without this
// a Hebrew user got an English, left-to-right document unless they noticed the
// toggle below — which is why a Hebrew quote came out with an LTR header.
form.locale = locale.value === 'he' ? 'he' : 'en'
form.unit_system = DEFAULT_UNIT_SYSTEM
form.visit_date = today()
form.quote_date = today()

const busy = ref(false)
const switchingUnits = ref(false)
const fileInput = ref(null)
const field = { variant: 'outlined', density: 'comfortable', hideDetails: true, class: 'custom-field' }

const imageSrc = (v) => (String(v).startsWith('data:') ? v : getImgUrl(v))

/** In edit mode every change autosaves as a draft. */
const changed = (key) => {
    if (!isEdit.value || !store.quote) return
    store.updateHeader({ [key]: form[key] === '' ? null : form[key] })
}

/**
 * Units are one setting for the whole project: the quote row owns it, and the
 * store pushes it through the drawing and every line that was already priced
 * (quantity and unit price convert together, so no total moves). The drawing's
 * geometry is kept in metres, so nothing in it is converted or reinterpreted.
 */
async function unitsChanged() {
    const next = normalizeUnitSystem(form.unit_system)
    form.unit_system = next
    if (!isEdit.value || !store.quote) return
    switchingUnits.value = true
    try {
        const result = await store.setUnitSystem(next)
        if (!result.changed) return
        showSnackbar(
            result.ok
                ? t('quotes.details.unitsChanged', { units: t(`quotes.details.${next}`) })
                : t('quotes.savedOffline'),
            result.ok ? 'success' : 'info',
        )
    } finally {
        switchingUnits.value = false
    }
}

const setImage = (value) => {
    form.structure_image = value
    changed('structure_image')
}

async function takePhoto() {
    if (!Capacitor.isNativePlatform()) {
        const input = document.createElement('input')
        input.type = 'file'
        input.accept = 'image/*'
        input.capture = 'environment'
        input.onchange = (e) => useFile(e.target.files?.[0])
        input.click()
        return
    }
    try {
        const photo = await Camera.getPhoto({
            quality: 70, width: 1200, height: 1200, resultType: CameraResultType.Base64,
            source: CameraSource.Camera, direction: CameraDirection.Rear,
        })
        setImage(`data:image/jpeg;base64,${photo.base64String}`)
    } catch (e) {
        if (e?.message !== 'User cancelled photos app') showSnackbar(t('common.cameraError'), 'error')
    }
}

const onFile = (e) => {
    useFile(e.target.files?.[0])
    e.target.value = ''
}

async function useFile(file) {
    if (!file) return
    if (!file.type.startsWith('image/')) return showSnackbar(t('common.imageOnly'), 'error')
    try {
        setImage(await compressImage(file, { maxWidth: 1200, maxHeight: 1200, quality: 0.7, mimeType: 'image/jpeg' }))
    } catch {
        showSnackbar(t('image.uploadError'), 'error')
    }
}

const nextStep = (type) => ({ standard: 'quantities', photo: 'scan', pdf_plan: 'plan' }[type] || 'drawing')

async function submit() {
    if (!form.title?.trim()) return
    busy.value = true
    try {
        if (isEdit.value) {
            await store.saveHeaderNow()
            router.push(route.query.back ? String(route.query.back) : `/quotes/${store.uuid}/document`)
            return
        }
        const payload = Object.fromEntries(FIELDS.map((f) => [f, form[f] === '' ? null : form[f]]))
        const result = await store.createQuote({ ...payload, quote_type: quoteType.value })
        if (!result.ok) {
            showSnackbar(result.code === 'offline_no_catalog' ? t('quotes.errors.offlineFirstTime') : (result.message || t('quotes.errors.generic')), 'error')
            return
        }
        if (result.offline) showSnackbar(t('quotes.savedOffline'), 'info')
        router.replace(`/quotes/${result.uuid}/${nextStep(quoteType.value)}`)
    } finally {
        busy.value = false
    }
}

onMounted(async () => {
    setBackButton?.(true, () => router.push(isEdit.value ? `/quotes/${route.params.quoteId}/document` : '/quotes'))
    if (!isEdit.value) return
    const ok = await store.load(String(route.params.quoteId))
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    for (const f of FIELDS) form[f] = store.quote[f] ?? ''
    form.locale = store.quote.locale || 'en'
    form.unit_system = normalizeUnitSystem(store.quote.unit_system)
})

onBeforeRouteLeave(async () => {
    if (isEdit.value) await store.saveHeaderNow()
})
onBeforeUnmount(() => setBackButton?.(false, null))
</script>

<style scoped>
.qdet {
    display: flex;
    justify-content: center;
    padding: 24px 16px calc(100px + var(--safe-area-bottom, 0px));
}

.qdet-card {
    max-width: 720px;
    width: 100%;
    padding: 36px 32px;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.12);
}

.qdet-head {
    text-align: center;
    margin-bottom: 28px;
    padding-bottom: 18px;
    border-bottom: 2px solid #f0f0f0;
}

.qdet-type {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 10px;
    background: #f0fdf4;
    color: #15803d;
    font-size: 12px;
    font-weight: 700;
}

.qdet-title {
    font-size: 26px;
    font-weight: 700;
    color: #333;
    margin: 10px 0 6px;
}

.qdet-sub {
    color: #666;
    font-size: 14px;
    margin: 0 0 6px;
}

.qdet-section {
    font-size: 18px;
    font-weight: 700;
    color: #1f2937;
    margin: 26px 0 2px;
    padding-top: 18px;
    border-top: 2px solid #f3f4f6;
}

.qdet-section-sub {
    color: #6b7280;
    font-size: 13px;
    margin: 0 0 12px;
}

.form-group {
    margin-bottom: 16px;
}

.form-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.field-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 7px;
}

.required {
    color: #dc3545;
}

.field-hint {
    margin: 6px 0 0;
    font-size: 12.5px;
    color: #6b7280;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    background-color: #f8f9fa;
}

.toggle {
    width: 100%;
    border-radius: 10px;
}

.toggle :deep(.v-btn) {
    flex: 1;
    text-transform: none;
}

.img-picker {
    display: flex;
    gap: 12px;
}

.img-btn {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 18px 10px;
    border: 2px dashed #d0d7e2;
    border-radius: 12px;
    background: #f8f9fa;
    color: #555;
    font-size: 13px;
    cursor: pointer;
}

.img-preview {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 10px;
}

.img-preview img {
    width: 100%;
    max-height: 260px;
    object-fit: cover;
    border-radius: 10px;
}

.qdet-actions {
    position: fixed;
    inset-inline: 0;
    bottom: 0;
    display: flex;
    justify-content: center;
    padding: 12px 16px calc(12px + var(--safe-area-bottom, 0px));
    z-index: 100;
}

.submit-btn {
    width: 100%;
    max-width: 320px;
    height: 54px !important;
    border-radius: 12px;
    background: var(--main-gradient);
    color: #fff;
    font-size: 16px;
    font-weight: 600;
    text-transform: none;
}

@media (max-width: 600px) {
    .qdet-card {
        padding: 26px 18px;
    }

    .form-row {
        grid-template-columns: 1fr;
        gap: 0;
    }
}
</style>
