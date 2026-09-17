<template>
    <BottomSheet v-model="isOpen" :title="$t('subscription.payment.title')" icon="mdi-credit-card" icon-color="success"
        :persistent="false">

        <!-- CardCom Loading Overlay -->
        <div v-if="loadingCardComIframe && !isFreeCheckout" class="cardcom-iframe-loader-full">
            <v-progress-circular indeterminate color="success" size="64"></v-progress-circular>
            <p class="mt-4">{{ $t('subscription.payment.loadingPaymentForm') }}</p>
        </div>

        <!-- CardCom Init Error State -->
        <div v-if="cardComError && !loadingCardComIframe && !isFreeCheckout" class="cardcom-error-state">
            <div class="cardcom-error-icon">💳</div>
            <h2 class="cardcom-error-title">{{ t('payment.initError') }}</h2>
            <p class="cardcom-error-message">{{ t('payment.initErrorHint') }}</p>
            <div class="cardcom-error-actions">
                <button @click="retryCardComInit" class="cardcom-btn cardcom-btn-accept">{{ t('payment.retry') }}</button>
                <button @click="isOpen = false" class="cardcom-btn cardcom-btn-cancel">{{ t('common.close') }}</button>
            </div>
        </div>

        <div v-if="plan && !cardComError" class="payment-sheet-content">
            <!-- Order Summary Card -->
            <div class="order-summary mb-4">
                <div class="summary-card">
                    <!-- Plan Header -->
                    <div class="summary-plan-header">
                        <div class="summary-plan-icon">
                            <v-icon :color="getPlanIconColor(plan)" size="22">{{ getPlanIcon(plan) }}</v-icon>
                        </div>
                        <div class="summary-plan-info">
                            <div class="summary-plan-name">{{ getPlanDisplayName(plan) }}</div>
                            <div class="summary-plan-sub">
                                {{ plan.monthly_pdf_limit === -1 ? $t('subscription.unlimited') : plan.monthly_pdf_limit
                                }}
                                {{ $t('subscription.payment.pdfsPerMonth') }}
                            </div>
                        </div>
                        <div class="summary-header-price">
                            <span class="header-currency">₪</span>{{ plan.price_monthly }}<span
                                class="header-period">/{{ t('payment.perMonth') }}</span>
                        </div>
                    </div>

                    <!-- Discount row (coupon applied) -->
                    <div v-if="appliedCoupon" class="summary-discount-row">
                        <div class="coupon-badge-wrap">
                            <v-icon size="14" color="#2e7d32">mdi-ticket-percent</v-icon>
                            <span class="coupon-badge-name">{{ appliedCoupon.name }}</span>
                            <span class="coupon-badge-pct">-{{ appliedCoupon.discount_percent }}%</span>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px">
                            <span class="summary-discount-value">-₪{{ (plan.price_monthly -
                                appliedCoupon.discounted_price).toFixed(2) }}</span>
                            <button class="coupon-remove-btn" @click="removeCoupon">
                                <v-icon size="13">mdi-close</v-icon>
                            </button>
                        </div>
                    </div>

                    <!-- Total row -->
                    <div class="summary-plan-header summary-total-row">
                        <div class="summary-plan-icon summary-plan-icon--total">
                            <v-icon color="#1565c0" size="22">mdi-receipt-text-outline</v-icon>
                        </div>
                        <div class="summary-plan-info">
                            <div class="summary-plan-name">{{ $t('subscription.payment.monthlyTotal') }}</div>
                            <div class="summary-plan-sub">{{ t('payment.monthlyBilling') }}</div>
                        </div>
                        <div class="summary-header-price">
                            <span v-if="appliedCoupon" class="header-original-price">₪{{ plan.price_monthly }}</span>
                            <span class="header-currency">₪</span>{{ appliedCoupon ? appliedCoupon.discounted_price :
                                plan.price_monthly }}<span class="header-period">/{{ t('payment.perMonth') }}</span>
                        </div>
                    </div>

                    <!-- Coupon section -->
                    <div class="summary-plan-header summary-coupon-header">
                        <div class="summary-plan-icon summary-plan-icon--coupon">
                            <v-icon color="#6a1b9a" size="22">mdi-ticket-percent-outline</v-icon>
                        </div>
                        <div class="summary-plan-info">
                            <div class="summary-plan-name">{{ t('payment.couponCode') }}</div>
                            <div v-if="appliedCoupon" class="summary-plan-sub">{{ t('payment.discountActive') }}</div>
                            <div v-else class="summary-plan-sub">{{ t('payment.ifYouHaveCode') }}</div>
                        </div>
                        <div class="coupon-input-area">
                            <div v-if="!appliedCoupon" class="coupon-input-row">
                                <v-text-field v-model="couponCode" :label="$t('coupon.enterCode')" variant="solo"
                                    density="compact" hide-details class="coupon-input" :disabled="validatingCoupon"
                                    @keyup.enter="validateCoupon" flat />
                                <button class="coupon-apply-btn" @click="validateCoupon"
                                    :disabled="validatingCoupon || !couponCode.trim()">
                                    <v-progress-circular v-if="validatingCoupon" indeterminate size="14" width="2"
                                        color="white" />
                                    <span v-else>{{ $t('coupon.apply') }}</span>
                                </button>
                            </div>
                            <div v-else class="coupon-applied-inline">
                                <span class="coupon-badge-pct">-{{ appliedCoupon.discount_percent }}%</span>
                                <button class="coupon-remove-btn" @click="removeCoupon">
                                    <v-icon size="14">mdi-close</v-icon>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Form -->
            <div class="payment-form">

                <!-- Free Checkout (100% coupon) -->
                <div v-if="isFreeCheckout" class="free-checkout-block">
                    <div class="free-checkout-icon">
                        <v-icon size="40" color="success">mdi-gift-outline</v-icon>
                    </div>
                    <h3 class="free-checkout-title">{{ t('payment.freeTitle') }}</h3>
                    <p class="free-checkout-subtitle">{{ t('payment.freeSubtitle') }}</p>
                    <v-btn color="success" variant="flat" size="large" block :loading="processingPayment"
                        @click="activateFree" class="payment-submit-btn mt-4">
                        <v-icon start>mdi-check-circle-outline</v-icon>
                        {{ t('payment.activateFree') }}
                    </v-btn>
                </div>

                <template v-else>
                    <h3 class="form-title mb-3">{{ $t('subscription.payment.paymentDetails') }}</h3>

                    <!-- CardCom Hidden Master iframe -->
                    <iframe ref="masterIframe" id="CardComMasterFrame" name="CardComMasterFrame"
                        src="https://secure.cardcom.solutions/api/openfields/master"
                        style="display:none; width:0; height:0;"></iframe>

                    <!-- Card Holder Name -->
                    <v-text-field v-model="paymentForm.cardHolder" :label="$t('subscription.payment.cardHolder')"
                        variant="outlined" density="comfortable" prepend-inner-icon="mdi-account" hide-details
                        class="mb-2" />

                    <!-- Card Number + CVV on same row -->
                    <div class="card-number-cvv-row mb-2">
                        <div class="iframe-field-wrapper iframe-field-cardnumber">
                            <label class="iframe-field-label">{{ $t('subscription.payment.cardNumber') }}</label>
                            <iframe ref="cardNumberIframe" id="CardComCardNumber" name="CardComCardNumber"
                                src="https://secure.cardcom.solutions/api/openfields/cardNumber"
                                class="cardcom-iframe"></iframe>
                        </div>
                        <div class="iframe-field-wrapper iframe-field-cvv">
                            <label class="iframe-field-label">{{ $t('subscription.payment.cvv') }}</label>
                            <iframe ref="cvvIframe" id="CardComCvv" name="CardComCvv"
                                src="https://secure.cardcom.solutions/api/openfields/CVV"
                                class="cardcom-iframe cvv-iframe"></iframe>
                        </div>
                    </div>

                    <!-- Expiry Date -->
                    <div class="card-row">
                        <v-text-field v-model="paymentForm.expiryMonth" :label="t('common.month')" variant="outlined"
                            density="comfortable" prepend-inner-icon="mdi-calendar" hide-details maxlength="2"
                            placeholder="12" class="mb-2" />
                        <v-text-field v-model="paymentForm.expiryYear" :label="t('payment.year')" variant="outlined"
                            density="comfortable" hide-details maxlength="2" placeholder="25" class="mb-2" />
                    </div>

                    <!-- ID Number -->
                    <v-text-field v-model="paymentForm.idNumber" :label="$t('subscription.payment.idNumber')"
                        variant="outlined" density="comfortable" prepend-inner-icon="mdi-card-account-details"
                        hide-details maxlength="9" class="mb-2" />

                    <!-- Invoice Name Options -->
                    <v-checkbox v-model="paymentForm.useCustomInvoiceName"
                        :label="$t('subscription.payment.useCustomInvoiceName')" color="success" density="compact"
                        hide-details class="mb-2" />

                    <!-- Custom Invoice Name -->
                    <v-text-field v-if="paymentForm.useCustomInvoiceName" v-model="paymentForm.customInvoiceName"
                        :label="$t('subscription.payment.customInvoiceName')" variant="outlined" density="comfortable"
                        prepend-inner-icon="mdi-file-document-edit" hide-details class="mb-2" />

                    <!-- Loading indicator -->
                    <div v-if="cardComLoading" class="cardcom-loading">
                        <v-progress-circular indeterminate color="success" size="24"></v-progress-circular>
                        <span>{{ t('payment.initialising') }}</span>
                    </div>

                    <!-- Submit Button -->
                    <v-btn color="success" variant="flat" size="large" block
                        :loading="processingPayment || cardComLoading"
                        :disabled="!isPaymentFormValid || loadingCardComIframe" @click="processPayment"
                        class="payment-submit-btn">
                        <v-icon start>mdi-lock-check</v-icon>
                        {{ $t('subscription.payment.completePayment') }}
                    </v-btn>

                    <!-- Security Notice -->
                    <div class="security-notice">
                        <v-icon size="16" color="grey">mdi-shield-check</v-icon>
                        <span>{{ $t('subscription.payment.securePayment') }}</span>
                    </div>
                </template>
            </div>
        </div>
    </BottomSheet>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useCardCom } from '@/composables/useCardCom'
import BottomSheet from '@/components/BottomSheet.vue'

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    plan: { type: Object, default: null }
})

const emit = defineEmits(['update:modelValue', 'payment-success'])

const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const {
    isLoading: cardComLoading,
    isReady: cardComReady,
    cardNumberIframe,
    cvvIframe,
    masterIframe,
    initialize: initCardCom,
    load3DSScript,
    setupIframes,
    handleFrameMessages,
    submitPayment: submitCardComPayment,
    updateCardOwnerDetails
} = useCardCom()

// v-model bridge
const isOpen = computed({
    get: () => props.modelValue,
    set: (v) => emit('update:modelValue', v)
})

// State
const loadingCardComIframe = ref(false)
const cardComInitialized = ref(false)
const cardComError = ref(null)
const cardNumberValid = ref(false)
const cvvValid = ref(false)
const processingPayment = ref(false)

// Track last successful LowProfile init params to avoid re-initializing on each Pay attempt
const lastInitParams = ref(null) // { invoiceName, couponCode }

// Coupon state
const couponCode = ref('')
const appliedCoupon = ref(null)
const validatingCoupon = ref(false)

// Payment form
const paymentForm = ref({
    cardHolder: '',
    expiryMonth: '',
    expiryYear: '',
    idNumber: '',
    email: '',
    phone: '',
    useCustomInvoiceName: false,
    customInvoiceName: ''
})

// Free checkout (100% coupon)
const isFreeCheckout = computed(() => {
    return appliedCoupon.value && Number(appliedCoupon.value.discount_percent) >= 100
})

// Form validation
const isPaymentFormValid = computed(() => {
    const form = paymentForm.value
    const base = cardNumberValid.value &&
        cvvValid.value &&
        form.cardHolder.trim().length > 0 &&
        /^(0[1-9]|1[0-2])$/.test(form.expiryMonth) &&
        /^\d{2}$/.test(form.expiryYear) &&
        form.idNumber.length === 9
    if (form.useCustomInvoiceName) {
        return base && form.customInvoiceName.trim().length > 0
    }
    return base
})

// Plan display helpers
const getPlanDisplayName = (plan) => {
    const nameMap = { starter: 'Starter', professional: 'Professional', expert: 'Expert' }
    return nameMap[plan.slug] || plan.name
}

const getPlanIcon = (plan) => {
    const icons = { starter: 'mdi-rocket-launch-outline', professional: 'mdi-star-outline', expert: 'mdi-crown-outline' }
    return icons[plan.slug] || 'mdi-package-variant'
}

const getPlanIconColor = (plan) => {
    const colors = { starter: '#43A047', professional: '#1E88E5', expert: '#8E24AA' }
    return colors[plan.slug] || 'primary'
}

// Coupon methods
const validateCoupon = async () => {
    if (!couponCode.value.trim() || !props.plan) return
    validatingCoupon.value = true
    try {
        const res = await fetchApi('api/coupons/validate', {
            method: 'POST',
            data: { code: couponCode.value.trim(), plan_id: props.plan.id }
        })
        if (res.status) {
            appliedCoupon.value = {
                name: res.data.coupon.name,
                code: res.data.coupon.code,
                discount_percent: res.data.coupon.discount_percent,
                discounted_price: res.data.final_amount
            }
            showSnackbar(t('coupon.applied'), 'success')
        } else {
            showSnackbar(res.message || t('coupon.invalid'), 'error')
        }
    } catch {
        showSnackbar(t('coupon.invalid'), 'error')
    } finally {
        validatingCoupon.value = false
    }
}

const removeCoupon = () => {
    appliedCoupon.value = null
    couponCode.value = ''
}

// Free checkout activation — no CardCom needed
const activateFree = async () => {
    processingPayment.value = true
    try {
        const res = await fetchApi('api/payment/cardcom/free-checkout', {
            method: 'POST',
            data: { plan_id: props.plan.id, coupon_code: couponCode.value.trim() }
        })
        if (res.status) {
            isOpen.value = false
            resetForm()
            emit('payment-success')
        } else {
            showSnackbar(res.message || t('subscription.payment.error'), 'error')
        }
    } catch {
        showSnackbar(t('subscription.payment.error'), 'error')
    } finally {
        processingPayment.value = false
    }
}

// CardCom initialization
const initializeCardCom = async () => {
    if (cardComInitialized.value || !props.plan) return
    if (isFreeCheckout.value) return  // skip CardCom for 100% coupon
    try {
        await load3DSScript()
        const result = await initCardCom(
            props.plan.price_monthly,
            props.plan,
            appliedCoupon.value ? couponCode.value : null
            // No invoice name — backend uses user's full name as default
        )
        if (result.success) {
            await nextTick()
            setTimeout(() => {
                setupIframes()
                cardComInitialized.value = true
                // Record what params were used so processPayment can skip re-init
                // when the same conditions apply (no custom name, no coupon change)
                lastInitParams.value = {
                    invoiceName: null,
                    couponCode: appliedCoupon.value ? couponCode.value : null
                }
            }, 500)
        } else {
            cardComError.value = result.message || t('subscription.payment.error')
        }
    } catch (error) {
        console.error('CardCom initialization error:', error)
        cardComError.value = t('subscription.payment.error')
    }
}

const retryCardComInit = async () => {
    cardComError.value = null
    cardComInitialized.value = false
    loadingCardComIframe.value = true
    setTimeout(() => { loadingCardComIframe.value = false }, 3500)
    await nextTick()
    await initializeCardCom()
}

// Process payment
const processPayment = async () => {
    if (!isPaymentFormValid.value) {
        showSnackbar(t('subscription.payment.invalidForm'), 'error')
        return
    }
    processingPayment.value = true
    try {
        // For the CardCom document: only use custom name if the user explicitly set one.
        // null → backend falls back to user's full name (same as the open-time LowProfile).
        const invoiceNameForLP = paymentForm.value.useCustomInvoiceName
            ? paymentForm.value.customInvoiceName
            : null
        // For the org record (future recurring charges): use custom name or card holder name
        const invoiceNameForOrg = paymentForm.value.useCustomInvoiceName
            ? paymentForm.value.customInvoiceName
            : paymentForm.value.cardHolder

        // Save invoice name to org record so future recurring charges use the correct name
        if (invoiceNameForOrg) {
            try {
                await fetchApi('api/subscriptions/update-invoice-name', {
                    method: 'POST',
                    data: { invoice_name: invoiceNameForOrg }
                })
            } catch (e) {
                console.error('Error updating invoice name:', e)
            }
        }

        // Re-create the LowProfile only when the invoice name or coupon changed
        // relative to the open-time init. This avoids a redundant CardCom API
        // call (and potential 429) when no custom name was entered.
        const currentCoupon = appliedCoupon.value ? couponCode.value : null
        const paramsChanged = !lastInitParams.value ||
            lastInitParams.value.invoiceName !== invoiceNameForLP ||
            lastInitParams.value.couponCode !== currentCoupon

        if (paramsChanged) {
            const initResult = await initCardCom(
                props.plan.price_monthly,
                props.plan,
                currentCoupon,
                invoiceNameForLP
            )
            if (!initResult.success) {
                showSnackbar(initResult.message || t('subscription.payment.error'), 'error')
                processingPayment.value = false
                return
            }
            await nextTick()
            setupIframes()
            // Allow master iframe to process the init message before submitting
            await new Promise(resolve => setTimeout(resolve, 400))
            lastInitParams.value = { invoiceName: invoiceNameForLP, couponCode: currentCoupon }
        }

        updateCardOwnerDetails(invoiceNameForOrg, '', '')

        const success = submitCardComPayment({
            cardHolder: paymentForm.value.cardHolder,
            expiryMonth: paymentForm.value.expiryMonth,
            expiryYear: paymentForm.value.expiryYear,
            idNumber: paymentForm.value.idNumber,
            email: '',
            phone: ''
        })

        if (!success) {
            showSnackbar(t('subscription.payment.error'), 'error')
            processingPayment.value = false
        }
    } catch (error) {
        console.error('Payment error:', error)
        showSnackbar(t('subscription.payment.error'), 'error')
        processingPayment.value = false
    }
}

// Handle CardCom messages
const handlePaymentSuccess = (data) => {
    if (!isOpen.value) return  // guard: only handle when sheet is open
    processingPayment.value = false
    if (data.IsSuccess) {
        isOpen.value = false
        resetForm()
        emit('payment-success')
    }
}

const handlePaymentError = (message, data) => {
    if (!isOpen.value) return  // guard: only handle when sheet is open
    processingPayment.value = false
    let errorMessage = t('subscription.payment.error')
    const errorCode = data?.ResponseCode || data?.errorCode
    const errorDesc = data?.message || message
    if (errorCode || errorDesc) {
        const errorStr = String(errorCode || errorDesc).toLowerCase()
        if (errorStr.includes('id') || errorStr.includes(t('common.idNumber'))) {
            errorMessage = t('subscription.payment.errors.invalidId')
        } else if (errorStr.includes('cvv')) {
            errorMessage = t('subscription.payment.errors.invalidCvv')
        } else if (errorStr.includes('card') || errorStr.includes(t('common.card')) || errorCode === '33' || errorCode === '006') {
            errorMessage = t('subscription.payment.errors.invalidCard')
        } else if (errorStr.includes('expir') || errorStr.includes(t('common.expiry')) || errorCode === '54') {
            errorMessage = t('subscription.payment.errors.invalidExpiry')
        } else if (errorCode === '51' || errorStr.includes('insufficient')) {
            errorMessage = t('subscription.payment.errors.insufficientFunds')
        } else if (errorCode === '05' || errorCode === '57' || errorStr.includes('declined')) {
            errorMessage = t('subscription.payment.errors.declined')
        } else if (errorCode === '43' || errorStr.includes('block')) {
            errorMessage = t('subscription.payment.errors.cardBlocked')
        } else if (errorDesc && errorDesc.length > 0) {
            errorMessage = errorDesc
        }
    } else if (message) {
        errorMessage = message
    }
    showSnackbar(errorMessage, 'error')
}

const resetForm = () => {
    paymentForm.value = {
        cardHolder: '', expiryMonth: '', expiryYear: '', idNumber: '',
        email: '', phone: '', useCustomInvoiceName: false, customInvoiceName: ''
    }
    couponCode.value = ''
    appliedCoupon.value = null
    validatingCoupon.value = false
    cardComInitialized.value = false
    cardComError.value = null
    cardNumberValid.value = false
    cvvValid.value = false
    lastInitParams.value = null
}

// Watch sheet open/close
watch(isOpen, (open) => {
    if (open) {
        cardComError.value = null
        if (!isFreeCheckout.value) {
            loadingCardComIframe.value = true
            setTimeout(() => { loadingCardComIframe.value = false }, 3500)
        }
        nextTick().then(() => initializeCardCom())
    } else {
        loadingCardComIframe.value = false
        resetForm()
    }
})

// Message handler
let cleanupHandler = null
onMounted(() => {
    cleanupHandler = handleFrameMessages((message) => {
        switch (message.type) {
            case 'success':
                handlePaymentSuccess(message.data)
                break
            case 'error':
                handlePaymentError(message.message, message.data)
                break
            case 'validation':
                if (!isOpen.value) break  // guard
                if (message.field === 'cardNumber') cardNumberValid.value = message.isValid
                else if (message.field === 'cvv') cvvValid.value = message.isValid
                break
        }
    })
})

onUnmounted(() => {
    if (cleanupHandler) cleanupHandler()
})
</script>

<style scoped>
.payment-sheet-content {
    font-family: 'Assistant', sans-serif;
}

/* === Free Checkout Block === */
.free-checkout-block {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 24px 16px 8px;
}

.free-checkout-icon {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    background: linear-gradient(135deg, #e8f5e9 0%, #c8e6c9 100%);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 16px;
    box-shadow: 0 4px 16px rgba(76, 175, 80, 0.2);
}

.free-checkout-title {
    font-size: 20px;
    font-weight: 800;
    color: #2e7d32;
    margin: 0 0 8px;
}

.free-checkout-subtitle {
    font-size: 14px;
    color: #555;
    margin: 0;
    line-height: 1.5;
}

/* === Order Summary Card === */
.order-summary {
    position: sticky;
    top: -16px;
    background: #fff;
    z-index: 10;
    padding: 15px 0 12px;
    margin: -16px 0 20px;
}

.summary-card {
    background: #ffffff;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 24px rgba(0, 0, 0, 0.09), 0 1px 4px rgba(0, 0, 0, 0.04);
    border: 1px solid rgba(0, 0, 0, 0.07);
}

.summary-plan-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 18px;
    background: linear-gradient(135deg, #f0faf2 0%, #e6f4ea 100%);
    border-bottom: 1px solid #d4edda;
}

.summary-plan-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
    flex-shrink: 0;
}

.summary-plan-icon--total {
    background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
}

.summary-plan-icon--coupon {
    background: linear-gradient(135deg, #f3e5f5 0%, #e1bee7 100%);
}

.summary-plan-info {
    flex: 1;
    min-width: 0;
}

.summary-plan-name {
    font-size: 15px;
    font-weight: 700;
    color: #1a2e1a;
    line-height: 1.2;
}

.summary-plan-sub {
    font-size: 12px;
    color: #4a7a4e;
    margin-top: 2px;
}

.summary-header-price {
    font-size: 19px;
    font-weight: 800;
    color: #3b7d6e;
    display: flex;
    align-items: baseline;
    gap: 1px;
    flex-shrink: 0;
}

.header-currency {
    font-size: 13px;
    font-weight: 600;
    color: #4a7a4e;
}

.header-period {
    font-size: 11px;
    font-weight: 400;
    color: #3b7d6e;
    margin-inline-start: 1px;
}

.header-original-price {
    font-size: 13px;
    color: #888;
    text-decoration: line-through;
    font-weight: 400;
    margin-inline-end: 6px;
}

.summary-total-row {
    border-top: 1px solid #d4edda;
}

.summary-coupon-header {
    border-top: 1px solid #d4edda;
    border-radius: 0 0 16px 16px;
}

/* Discount row */
.summary-discount-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 18px;
    font-size: 13px;
    color: #2e7d32;
    font-weight: 500;
    background: #f6fff7;
    border-top: 1px solid #e8f5e9;
    border-bottom: 1px solid #e8f5e9;
}

.summary-discount-value {
    font-weight: 700;
}

/* Coupon input area */
.coupon-input-area {
    flex-shrink: 0;
    width: 180px;
}

.coupon-input-row {
    display: flex;
    gap: 6px;
    align-items: center;
}

.coupon-input {
    flex: 1;
    min-width: 0;
}

.coupon-input :deep(.v-field) {
    border-radius: 10px !important;
    background: white !important;
    box-shadow: none !important;
    border: none !important;
}

.coupon-apply-btn {
    background: var(--main-gradient);
    color: white;
    border: none;
    border-radius: 8px;
    padding: 0 12px;
    height: 36px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: opacity 0.2s, transform 0.15s;
    white-space: nowrap;
}

.coupon-apply-btn:not(:disabled):hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

.coupon-apply-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

.coupon-badge-wrap {
    display: flex;
    align-items: center;
    gap: 6px;
}

.coupon-badge-name {
    font-size: 13px;
    font-weight: 600;
    color: #2e7d32;
}

.coupon-badge-pct {
    font-size: 11px;
    background: #2e7d32;
    color: white;
    padding: 2px 7px;
    border-radius: 6px;
    font-weight: 700;
}

.coupon-applied-inline {
    display: flex;
    align-items: center;
    gap: 8px;
    justify-content: flex-end;
}

.coupon-remove-btn {
    background: none;
    border: none;
    cursor: pointer;
    color: #bdbdbd;
    padding: 2px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s;
}

.coupon-remove-btn:hover {
    color: #e53935;
}

/* === Payment Form === */
.payment-form {
    margin-top: 24px;
}

.form-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 16px;
}

.iframe-field-wrapper {
    margin-bottom: 12px;
}

.iframe-field-label {
    display: block;
    font-size: 0.875rem;
    color: rgba(0, 0, 0, 0.6);
    margin-bottom: 8px;
    font-weight: 500;
}

.cardcom-iframe {
    width: 100%;
    height: 56px;
    border: none;
    border-radius: 4px;
    overflow: hidden;
    display: block;
    background: transparent;
}

.cvv-iframe {
    max-width: 100%;
}

.card-number-cvv-row {
    display: grid;
    grid-template-columns: 1fr 90px;
    gap: 10px;
    align-items: end;
}

.iframe-field-cardnumber,
.iframe-field-cvv {
    margin-bottom: 0;
}

.card-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.cardcom-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 16px;
    background: #f5f5f5;
    border-radius: 8px;
    margin-bottom: 16px;
    color: #666;
    font-size: 0.9rem;
}

.payment-submit-btn {
    margin-top: 8px;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
    height: 48px !important;
}

.security-notice {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: 16px;
    font-size: 0.8rem;
    color: #9CA3AF;
}

/* === CardCom iframe loader === */
.cardcom-iframe-loader-full {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(8px);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    border-radius: 16px 16px 0 0;
}

.cardcom-iframe-loader-full p {
    margin-top: 20px;
    font-size: 16px;
    color: #10b981;
    font-weight: 700;
    text-align: center;
}

/* === CardCom error state === */
.cardcom-error-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    text-align: center;
    animation: dialogFadeIn 0.3s ease;
}

.cardcom-error-icon {
    font-size: 64px;
    margin-bottom: 16px;
}

.cardcom-error-title {
    font-size: 1.4rem;
    font-weight: 700;
    color: #1a2e50;
    margin-bottom: 8px;
}

.cardcom-error-message {
    font-size: 0.95rem;
    color: #6b7280;
    line-height: 1.6;
    margin-bottom: 24px;
}

.cardcom-error-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    justify-content: center;
}

.cardcom-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 12px 24px;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: all 0.2s ease;
    min-width: 120px;
}

.cardcom-btn-accept {
    background: var(--main-gradient);
    color: white;
}

.cardcom-btn-accept:hover {
    opacity: 0.9;
    transform: translateY(-1px);
}

.cardcom-btn-cancel {
    background: #f3f4f6;
    color: #374151;
    border: 1.5px solid #e5e7eb;
}

.cardcom-btn-cancel:hover {
    background: #e5e7eb;
}

@keyframes dialogFadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>
