<template>
    <div class="share-dialog-overlay" @click="$emit('close')">
        <div class="share-dialog" @click.stop>
            <div class="dialog-header">
                <h2 class="dialog-title">{{ $t('report.share.title') }}</h2>
                <button @click="$emit('close')" class="btn-close">✕</button>
            </div>

            <div class="dialog-body">
                <div class="report-info">
                    <h3 class="report-title">{{ report?.title || $t('report.share.noTitle') }}</h3>
                    <p class="report-subtitle">{{ $t('report.share.subtitle') }}</p>
                </div>

                <div class="share-options">
                    <!-- Gmail -->
                    <button @click="shareViaGmail" class="share-option gmail">
                        <div class="option-icon">📧</div>
                        <div class="option-content">
                            <div class="option-title">{{ $t('report.share.gmail.title') }}</div>
                            <div class="option-subtitle">{{ $t('report.share.gmail.subtitle') }}</div>
                        </div>
                    </button>

                    <!-- WhatsApp -->
                    <button @click="shareViaWhatsApp" class="share-option whatsapp">
                        <div class="option-icon">💬</div>
                        <div class="option-content">
                            <div class="option-title">{{ $t('report.share.whatsapp.title') }}</div>
                            <div class="option-subtitle">{{ $t('report.share.whatsapp.subtitle') }}</div>
                        </div>
                    </button>

                    <!-- Telegram -->
                    <button @click="shareViaTelegram" class="share-option telegram">
                        <div class="option-icon">✈️</div>
                        <div class="option-content">
                            <div class="option-title">{{ $t('report.share.telegram.title') }}</div>
                            <div class="option-subtitle">{{ $t('report.share.telegram.subtitle') }}</div>
                        </div>
                    </button>

                    <!-- Facebook -->
                    <button @click="shareViaFacebook" class="share-option facebook">
                        <div class="option-icon">📘</div>
                        <div class="option-content">
                            <div class="option-title">{{ $t('report.share.facebook.title') }}</div>
                            <div class="option-subtitle">{{ $t('report.share.facebook.subtitle') }}</div>
                        </div>
                    </button>

                    <!-- Copy Link -->
                    <button @click="copyLink" class="share-option copy-link">
                        <div class="option-icon">🔗</div>
                        <div class="option-content">
                            <div class="option-title">{{ $t('report.share.copyLink.title') }}</div>
                            <div class="option-subtitle">{{ linkCopied ? $t('report.share.copyLink.copied') :
                                $t('report.share.copyLink.subtitle') }}</div>
                        </div>
                    </button>
                </div>

                <!-- Link Preview -->
                <div class="link-section">
                    <label class="link-label">{{ $t('report.share.link.label') }}</label>
                    <div class="link-box">
                        <input ref="linkInput" type="text" :value="reportLink" readonly class="link-input" />
                        <button @click="copyLink" class="btn-copy" :class="{ copied: linkCopied }">
                            {{ linkCopied ? $t('report.share.link.copied') : $t('report.share.link.copy') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiBaseUrl } from '@/config/baseUrl'

const { t } = useI18n()

const props = defineProps({
    report: {
        type: Object,
        required: true
    },
    // אפשרות לשלוח URL מותאם במקום לחשב אוטומטית (למשל ליומן עבודה)
    shareUrl: {
        type: String,
        default: null
    }
})

const emit = defineEmits(['close'])

// State
const linkCopied = ref(false)
const linkInput = ref(null)

// Computed
const reportLink = computed(() => {
    if (props.shareUrl) return props.shareUrl
    if (!props.report) return ''
    // getApiBaseUrl() מחזיר את ה-URL הנכון מהקונפיג - עובד גם על מובייל ולא יחזיר capacitor://localhost
    const baseUrl = getApiBaseUrl()
    const identifier = props.report.uuid || props.report.id
    return `${baseUrl}/pdf/view/${identifier}`
})

const shareText = computed(() => {
    return t('report.share.socialMessage')
})

// Methods
const shareViaGmail = () => {
    const title = props.report?.title || t('report.share.noTitle')
    const subject = encodeURIComponent(t('report.share.emailSubject', { title }))
    const body = encodeURIComponent(t('report.share.emailBody', { link: reportLink.value }))

    window.open(`https://mail.google.com/mail/?view=cm&fs=1&su=${subject}&body=${body}`, '_blank')
}

const shareViaWhatsApp = () => {
    const text = encodeURIComponent(`${shareText.value}\n${reportLink.value}`)
    window.open(`https://wa.me/?text=${text}`, '_blank')
}

const shareViaTelegram = () => {
    const text = encodeURIComponent(shareText.value)
    const url = encodeURIComponent(reportLink.value)
    window.open(`https://t.me/share/url?url=${url}&text=${text}`, '_blank')
}

const shareViaFacebook = () => {
    const url = encodeURIComponent(reportLink.value)
    window.open(`https://www.facebook.com/sharer/sharer.php?u=${url}`, '_blank')
}

const copyLink = async () => {
    try {
        // Try modern clipboard API first
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(reportLink.value)
        } else {
            // Fallback for older browsers
            if (linkInput.value) {
                linkInput.value.select()
                document.execCommand('copy')
            }
        }

        linkCopied.value = true

        // Reset after 2 seconds
        setTimeout(() => {
            linkCopied.value = false
        }, 2000)
    } catch (error) {
        console.error('Failed to copy link:', error)
        alert(t('report.share.error'))
    }
}
</script>

<style scoped>
.share-dialog-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.6);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 2000;
    animation: fadeIn 0.2s ease-in-out;
}

@keyframes fadeIn {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}

.share-dialog {
    background: white;
    border-radius: 20px;
    padding: 0;
    width: 90%;
    max-width: 500px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 12px 48px rgba(0, 0, 0, 0.3);
    animation: slideUp 0.3s ease-out;
}

@keyframes slideUp {
    from {
        transform: translateY(50px);
        opacity: 0;
    }

    to {
        transform: translateY(0);
        opacity: 1;
    }
}

.dialog-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 24px 24px 16px;
    border-bottom: 1px solid #e0e0e0;
}

.dialog-title {
    font-size: 24px;
    font-weight: bold;
    color: #333;
    margin: 0;
}

.btn-close {
    background: #f5f5f5;
    border: none;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    font-size: 20px;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-close:hover {
    background: #e0e0e0;
    transform: rotate(90deg);
}

.dialog-body {
    padding: 24px;
}

.report-info {
    margin-bottom: 24px;
    text-align: center;
}

.report-title {
    font-size: 20px;
    font-weight: bold;
    color: #333;
    margin-bottom: 8px;
}

.report-subtitle {
    font-size: 16px;
    color: #666;
}

.share-options {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 24px;
}

.share-option {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
    text-align: start;
}

.share-option:hover {
    border-color: #4caf50;
    background: #f5f5f5;
    transform: translateX(-4px);
}

.option-icon {
    font-size: 32px;
    min-width: 40px;
    text-align: center;
}

.option-content {
    flex: 1;
}

.option-title {
    font-size: 16px;
    font-weight: bold;
    color: #333;
    margin-bottom: 2px;
}

.option-subtitle {
    font-size: 14px;
    color: #666;
}

.share-option.gmail:hover {
    border-color: #ea4335;
    background: #fff5f5;
}

.share-option.whatsapp:hover {
    border-color: #25d366;
    background: #f0fff4;
}

.share-option.telegram:hover {
    border-color: #0088cc;
    background: #f0f8ff;
}

.share-option.facebook:hover {
    border-color: #1877f2;
    background: #f0f5ff;
}

.share-option.copy-link:hover {
    border-color: #ff9800;
    background: #fff8f0;
}

.link-section {
    margin-top: 24px;
    padding-top: 24px;
    border-top: 1px solid #e0e0e0;
}

.link-label {
    display: block;
    font-size: 14px;
    font-weight: bold;
    color: #666;
    margin-bottom: 8px;
}

.link-box {
    display: flex;
    gap: 8px;
}

.link-input {
    flex: 1;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 14px;
    background: #f9f9f9;
    color: #333;
    direction: ltr;
    text-align: end;
}

.link-input:focus {
    outline: none;
    border-color: #4caf50;
    background: white;
}

.btn-copy {
    padding: 12px 24px;
    background: #4caf50;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
}

.btn-copy:hover {
    background: #45a049;
}

.btn-copy.copied {
    background: #2196f3;
}

/* Responsive */
@media (max-width: 600px) {
    .share-dialog {
        width: 95%;
        max-height: 95vh;
    }

    .dialog-header {
        padding: 20px 16px 12px;
    }

    .dialog-body {
        padding: 16px;
    }

    .dialog-title {
        font-size: 20px;
    }

    .option-icon {
        font-size: 28px;
    }

    .option-title {
        font-size: 15px;
    }

    .option-subtitle {
        font-size: 13px;
    }
}
</style>
