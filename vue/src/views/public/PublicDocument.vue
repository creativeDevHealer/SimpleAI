<template>
    <div class="pd" :dir="doc?.dir || 'ltr'">
        <div v-if="loading" class="pd-center"><v-progress-circular indeterminate color="primary" /></div>
        <div v-else-if="error" class="pd-center pd-error">
            <v-icon size="48" color="#cbd5e1">mdi-file-alert-outline</v-icon>
            <p>{{ $t('publicDoc.notFound') }}</p>
        </div>
        <template v-else>
            <div class="pd-top">
                <v-btn variant="tonal" prepend-icon="mdi-file-pdf-box" :href="pdfUrl" target="_blank" rel="noopener">{{ $t('publicDoc.downloadPdf') }}</v-btn>
            </div>

            <v-alert v-if="kind === 'quote' && justSigned" type="success" variant="tonal" class="mb-3">{{ $t('publicDoc.thanks') }}</v-alert>
            <v-alert v-else-if="kind === 'quote' && status === 'signed'" type="success" variant="tonal" class="mb-3">{{ $t('publicDoc.alreadySigned') }}</v-alert>
            <v-alert v-else-if="kind === 'quote' && status === 'draft'" type="info" variant="tonal" class="mb-3">{{ $t('publicDoc.beingUpdated') }}</v-alert>

            <DocumentView :doc="doc" />

            <!-- Remote signature -->
            <section v-if="kind === 'quote' && canSign" class="pd-sign">
                <h2>{{ $t('publicDoc.signTitle') }}</h2>
                <p>{{ $t('publicDoc.signIntro', { company: doc.contractor?.name || '' }) }}</p>
                <v-text-field v-model="name" :label="$t('publicDoc.fullName')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                <SignaturePad v-model="signature" :placeholder="$t('publicDoc.signHere')" :clear-text="$t('publicDoc.clear')" />
                <label class="pd-agree">
                    <input v-model="agree" type="checkbox" />
                    <span>{{ $t('publicDoc.agree') }}</span>
                </label>
                <v-btn class="pd-sign-btn" size="large" block :loading="signing" :disabled="!name.trim() || !signature || !agree" @click="sign">
                    {{ $t('publicDoc.signButton') }}
                </v-btn>
            </section>

            <p class="pd-footer">{{ $t('publicDoc.poweredBy') }}</p>
        </template>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { PublicDocumentApi } from '@/services/QuoteService'
import { updateDirection } from '@/utils/language'
import DocumentView from '@/components/quotes/DocumentView.vue'
import SignaturePad from '@/components/SignaturePad.vue'

/**
 * What the contractor's client sees from the link: the quote with a signature
 * box (remote signing, simpleai.pdf 3.4) or the invoice. No login needed.
 */
const props = defineProps({
    kind: { type: String, default: 'quote' }, // quote | invoice
})

const route = useRoute()
const { t, locale } = useI18n({ useScope: 'global' })
const { showSnackbar } = useSnackbar()

const token = computed(() => String(route.params.token || ''))
const loading = ref(true)
const error = ref(false)
const doc = ref(null)
const status = ref(null)
const canSign = ref(false)
const pdfUrl = ref('')
const name = ref('')
const signature = ref('')
const agree = ref(false)
const signing = ref(false)
const justSigned = ref(false)

function apply(data) {
    doc.value = data.document
    status.value = data.status
    canSign.value = !!data.can_sign
    pdfUrl.value = data.pdf_url
    // The page speaks the document's language.
    locale.value = data.document.locale
    updateDirection(data.document.locale)
    document.title = `${data.document.title} ${data.document.number} — ${data.document.contractor?.name || ''}`
}

async function sign() {
    signing.value = true
    const res = await PublicDocumentApi.signQuote(token.value, name.value.trim(), signature.value)
    signing.value = false
    if (res?.status) {
        apply(res.data)
        justSigned.value = true
        window.scrollTo({ top: 0, behavior: 'smooth' })
    } else {
        const key = { already_signed: 'publicDoc.alreadySigned', quote_updating: 'publicDoc.beingUpdated', invalid_signature: 'publicDoc.invalidSignature', name_required: 'publicDoc.nameRequired' }[res?.error_code]
        showSnackbar(key ? t(key) : (res?.message || t('publicDoc.signFailed')), 'error')
    }
}

onMounted(async () => {
    const res = props.kind === 'invoice' ? await PublicDocumentApi.invoice(token.value) : await PublicDocumentApi.quote(token.value)
    loading.value = false
    if (res?.status) apply(res.data)
    else error.value = true
})
</script>

<style scoped>
.pd {
    max-width: 880px;
    margin: 0 auto;
    padding: 20px 12px 40px;
    min-height: 100vh;
    width: 100%;
}

.pd-center {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 80px 0;
    color: #6b7280;
}

.pd-top {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 10px;
}

.pd-top .v-btn {
    text-transform: none;
}

.pd-sign {
    margin-top: 18px;
    background: #fff;
    border-radius: 16px;
    padding: 18px 16px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
}

.pd-sign h2 {
    font-size: 19px;
    font-weight: 800;
    color: #111827;
}

.pd-sign p {
    color: #4b5563;
    margin: 4px 0 12px;
}

.pd-agree {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin: 12px 0;
    font-size: 14px;
    color: #374151;
}

.pd-sign-btn {
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
    text-transform: none;
}

.pd-footer {
    text-align: center;
    color: #9ca3af;
    font-size: 12px;
    margin-top: 24px;
}
</style>
