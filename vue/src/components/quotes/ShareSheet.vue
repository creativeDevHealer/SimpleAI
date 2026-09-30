<template>
    <v-dialog :model-value="modelValue" max-width="480" @update:model-value="$emit('update:modelValue', $event)">
        <v-card class="ss">
            <v-card-title class="ss-title">{{ title }}</v-card-title>
            <v-card-subtitle v-if="subtitle" class="ss-sub">{{ subtitle }}</v-card-subtitle>
            <v-card-text>
                <div v-if="!url" class="ss-loading"><v-progress-circular indeterminate color="primary" size="28" /></div>
                <template v-else>
                    <button type="button" class="ss-option ss-whatsapp" @click="whatsapp">
                        <v-icon size="26">mdi-whatsapp</v-icon>
                        <span><strong>{{ $t('quotes.share.whatsapp') }}</strong><small>{{ phone ? phone : $t('quotes.share.whatsappAny') }}</small></span>
                    </button>
                    <button type="button" class="ss-option ss-gmail" @click="gmail">
                        <v-icon size="26">mdi-gmail</v-icon>
                        <span><strong>{{ $t('quotes.share.gmail') }}</strong><small>{{ email || $t('quotes.share.gmailAny') }}</small></span>
                    </button>

                    <div class="ss-server">
                        <div class="ss-server-title"><v-icon size="18">mdi-email-fast-outline</v-icon>{{ $t('quotes.share.emailPdf') }}</div>
                        <div class="ss-server-row">
                            <v-text-field v-model="emailInput" type="email" density="compact" variant="outlined" hide-details
                                :placeholder="$t('quotes.share.clientEmail')" />
                            <v-btn color="primary" variant="flat" :loading="sending" :disabled="!validEmail" @click="$emit('send-email', emailInput)">
                                {{ $t('quotes.share.send') }}
                            </v-btn>
                        </div>
                    </div>

                    <div class="ss-link">
                        <input :value="url" readonly class="ss-link-input" @focus="$event.target.select()" />
                        <v-btn size="small" variant="tonal" :prepend-icon="copied ? 'mdi-check' : 'mdi-content-copy'" @click="copy">
                            {{ copied ? $t('quotes.share.copied') : $t('quotes.share.copy') }}
                        </v-btn>
                    </div>
                    <p v-if="hint" class="ss-hint">{{ hint }}</p>
                </template>
            </v-card-text>
            <v-card-actions>
                <v-spacer />
                <v-btn variant="text" @click="$emit('update:modelValue', false)">{{ $t('common.close') }}</v-btn>
            </v-card-actions>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { openUrl } from '@/utils/fileSave'

/**
 * Send a document to the client: WhatsApp, Gmail, an email with the PDF
 * attached (sent by inspectoAI) or the link itself.
 */
const props = defineProps({
    modelValue: { type: Boolean, default: false },
    url: { type: String, default: '' },
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    message: { type: String, default: '' },
    subject: { type: String, default: '' },
    email: { type: String, default: '' },
    phone: { type: String, default: '' },
    sending: { type: Boolean, default: false },
    hint: { type: String, default: '' },
})
defineEmits(['update:modelValue', 'send-email'])

const emailInput = ref(props.email)
const copied = ref(false)
watch(() => [props.email, props.modelValue], () => { emailInput.value = props.email })

const validEmail = computed(() => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value || ''))
const text = computed(() => `${props.message}\n${props.url}`.trim())

/** wa.me wants the number in international format, digits only. */
const whatsapp = () => {
    const digits = String(props.phone || '').replace(/\D/g, '')
    const target = digits.length >= 8 ? digits : ''
    openUrl(`https://wa.me/${target}?text=${encodeURIComponent(text.value)}`)
}

const gmail = () => {
    const params = new URLSearchParams({ view: 'cm', fs: '1', to: props.email || '', su: props.subject, body: text.value })
    openUrl(`https://mail.google.com/mail/?${params.toString()}`)
}

const copy = async () => {
    try {
        await navigator.clipboard.writeText(props.url)
    } catch {
        const input = document.querySelector('.ss-link-input')
        input?.select()
        document.execCommand('copy')
    }
    copied.value = true
    setTimeout(() => { copied.value = false }, 2000)
}
</script>

<style scoped>
.ss-title {
    font-weight: 800;
    white-space: normal;
}

.ss-sub {
    white-space: normal;
}

.ss-loading {
    display: flex;
    justify-content: center;
    padding: 20px;
}

.ss-option {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 12px 14px;
    margin-bottom: 8px;
    border: 1.5px solid #e5e7eb;
    border-radius: 12px;
    background: #fff;
    text-align: start;
    color: #111827;
    cursor: pointer;
}

.ss-option span {
    display: flex;
    flex-direction: column;
}

.ss-option small {
    color: #6b7280;
    font-size: 12px;
}

.ss-whatsapp .v-icon {
    color: #25d366;
}

.ss-gmail .v-icon {
    color: #ea4335;
}

.ss-server {
    border: 1.5px solid #e5e7eb;
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 10px;
}

.ss-server-title {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 700;
    margin-bottom: 8px;
}

.ss-server-row {
    display: flex;
    gap: 8px;
}

.ss-link {
    display: flex;
    gap: 8px;
    align-items: center;
}

.ss-link-input {
    flex: 1;
    min-width: 0;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 7px 10px;
    font-size: 12.5px;
    color: #374151;
    background: #f8f9fa;
}

.ss-hint {
    margin: 10px 0 0;
    font-size: 12.5px;
    color: #6b7280;
}
</style>
