<template>
    <v-container class="subscription-page">
        <!-- Loading State - Full screen white -->
        <div v-if="loading" class="loading-overlay">
            <v-progress-circular indeterminate color="success" size="48"></v-progress-circular>
        </div>

        <!-- Free Account (is_free = true) - Special Screen -->
        <transition name="fade-page">
            <v-card v-if="!loading && authStore.user.is_free" class="free-account-card" elevation="0">
                <div class="free-account-content">
                    <v-icon color="success" size="80" class="mb-4">mdi-gift</v-icon>
                    <h1 class="free-account-title">{{ $t('subscription.freeAccount.title') }}</h1>
                    <p class="free-account-subtitle">{{ $t('subscription.freeAccount.subtitle') }}</p>

                    <div class="free-account-features">
                        <div class="feature-item">
                            <v-icon color="success">mdi-check-circle</v-icon>
                            <span>{{ $t('subscription.freeAccount.unlimitedAccess') }}</span>
                        </div>
                        <div class="feature-item">
                            <v-icon color="success">mdi-check-circle</v-icon>
                            <span>{{ $t('subscription.freeAccount.allFeatures') }}</span>
                        </div>
                        <div class="feature-item">
                            <v-icon color="success">mdi-check-circle</v-icon>
                            <span>{{ $t('subscription.freeAccount.noPayment') }}</span>
                        </div>
                    </div>

                    <v-btn color="primary" variant="flat" size="large" @click="$router.push('/')" class="mt-6">
                        <v-icon start>mdi-home</v-icon>
                        {{ $t('subscription.freeAccount.backToHome') }}
                    </v-btn>
                </div>
            </v-card>
        </transition>

        <!-- Main Card Container - Only shown after loading and if NOT free account -->
        <transition name="fade-page">
            <v-card v-if="!loading && !authStore.user.is_free" class="current-plan-card" elevation="0">
                <!-- Header -->
                <div v-if="!hasActiveSubscription" class="page-header">
                    <h1 class="page-title">
                        {{ actionRequired ? $t('subscription.heroActionTitle') : $t('subscription.heroTitle') }}
                    </h1>
                    <p class="page-subtitle">
                        {{ actionRequired ? $t('subscription.heroActionSubtitle') : $t('subscription.heroSubtitle') }}
                    </p>
                </div>

                <!-- Plans Section -->
                <div v-if="!hasActiveSubscription && canManageSubscription" class="plans-section mb-6">
                    <h2 class="section-title mb-4">{{ $t('subscription.plansTitle') }}</h2>

                    <!-- Loading -->
                    <div v-if="loading" class="text-center py-8">
                        <v-progress-circular indeterminate color="success" size="40"></v-progress-circular>
                    </div>

                    <!-- Plans Grid -->
                    <div v-else class="plans-grid">
                        <div v-for="plan in plans" :key="plan.id" :class="['plan-box', {
                            'current-plan-box': isCurrentPlan(plan),
                            'selected': expandedPlan === plan.id,
                            'trial-plan-box': isTrialPlan(plan)
                        }]" @click="togglePlan(plan.id)">
                            <!-- Most Popular Badge -->
                            <div v-if="isRecommended(plan)" class="popular-badge">
                                {{ $t('subscription.recommended') }}
                            </div>

                            <!-- Plan Header -->
                            <div class="plan-box-header">
                                <h3 class="plan-box-name">{{ getPlanDisplayName(plan) }}</h3>

                                <!-- Price -->
                                <div v-if="plan.price_monthly > 0" class="plan-box-price">
                                    <span class="currency">{{ currencySymbol(plan) }}</span>
                                    <span class="amount">{{ formatAmount(plan.price_monthly) }}</span>
                                    <span class="period">{{ $t('subscription.tiers.perMonthShort') }}</span>
                                </div>
                                <div v-else class="plan-box-price free-price">
                                    {{ $t('subscription.free') }}
                                </div>

                                <!-- Yearly price, paid up front -->
                                <div v-if="plan.price_yearly > 0" class="plan-box-yearly">
                                    {{ currencySymbol(plan) }}{{ formatAmount(plan.price_yearly) }}
                                    {{ $t('subscription.tiers.perYearShort') }}
                                </div>
                                <div v-else-if="isTrialPlan(plan)" class="plan-box-yearly">
                                    {{ $t('subscription.tiers.trialLength', { days: plan.trial_days }) }}
                                </div>

                                <!-- Creator users + AI quota -->
                                <dl class="plan-box-specs">
                                    <div class="spec-row">
                                        <dt>
                                            <v-icon size="15" color="success">mdi-account-multiple-outline</v-icon>
                                            {{ $t('subscription.tiers.creatorUsers') }}
                                        </dt>
                                        <dd>{{ plan.included_users }}</dd>
                                    </div>
                                    <div class="spec-row">
                                        <dt>
                                            <v-icon size="15" color="success">mdi-robot-outline</v-icon>
                                            {{ $t('subscription.tiers.aiProjects') }}
                                        </dt>
                                        <dd>{{ aiQuotaValue(plan) }}</dd>
                                    </div>
                                </dl>

                                <div v-if="!isTrialPlan(plan) && Number(plan.ai_projects_shared)
                                    && Number(plan.ai_projects_included) !== 0" class="plan-box-note">
                                    {{ $t('subscription.tiers.sharedAcrossTeam') }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="pricing-note">
                        {{ $t('subscription.tiers.pricingNote', { currency: listedCurrency }) }}
                    </p>
                    <p class="pricing-note pricing-note-muted">
                        {{ $t('subscription.tiers.aiProjectMeaning') }}
                    </p>
                </div>

                <!-- Contact Section -->
                <div v-if="!hasActiveSubscription" class="contact-card">
                    <div class="contact-content">
                        <v-icon size="40" color="success" class="mb-3">mdi-email-outline</v-icon>
                        <h3 class="contact-title">{{ $t('subscription.contactTitle') }}</h3>
                        <p class="contact-subtitle">{{ $t('subscription.contactSubtitle') }}</p>
                        <v-btn color="success" size="large" variant="flat" href="mailto:support@simpleai.co.il"
                            class="mt-4" block>
                            <v-icon start>mdi-email</v-icon>
                            {{ $t('subscription.contactBtn') }}
                        </v-btn>
                    </div>
                </div>

                <!-- Active Subscription Management -->
                <div v-if="hasActiveSubscription" class="active-subscription-section">
                    <!-- Loading State -->
                    <div v-if="loading" class="text-center py-8">
                        <v-progress-circular indeterminate color="success" size="48"></v-progress-circular>
                    </div>

                    <!-- Subscription Details Card -->
                    <div v-else class="subscription-details-card mb-4">
                        <div class="details-header">
                            <v-icon color="success" size="24">mdi-check-decagram</v-icon>
                            <h3>{{ $t('subscription.activeSubscription.title') }}</h3>
                        </div>


                        <!-- Pdf Usage Info -->
                        <div v-if="pdfUsage" class="current-plan-info mb-4"
                            :class="{ 'inactive-plan-info': !hasActiveSubscription }">
                            <div v-if="hasActiveSubscription" class="usage-row">
                                <span class="usage-label">{{ $t('subscription.pdfUsage') }}:</span>
                                <div class="usage-bar-wrapper">
                                    <span class="usage-number-start">{{ pdfUsage.monthly_count }}</span>
                                    <v-progress-linear :model-value="pdfUsagePercent" :color="getPdfUsageColor()"
                                        height="8" rounded class="usage-bar-compact" />
                                    <span class="usage-number-end">{{ pdfUsage.is_unlimited ? '∞' :
                                        pdfUsage.monthly_limit
                                        }}</span>
                                </div>
                            </div>
                        </div>


                        <div class="details-grid">
                            <!-- Plan Name -->
                            <div class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.planName') }}</div>
                                <div class="detail-value plan-name">
                                    {{ subscriptionDetails?.plan_name || pdfUsage?.plan_name || '-' }}
                                </div>
                            </div>

                            <!-- Monthly Cost -->
                            <div class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.monthlyCost') }}</div>
                                <div class="detail-value cost">
                                    <span
                                        v-if="subscriptionDetails?.original_amount && subscriptionDetails?.coupon_name">
                                        <span class="original-price">₪{{ subscriptionDetails.original_amount }}</span>
                                        ₪{{ subscriptionDetails?.amount || '0' }}
                                    </span>
                                    <span v-else>₪{{ subscriptionDetails?.amount || '0' }}</span>
                                </div>
                            </div>

                            <!-- Coupon -->
                            <div v-if="subscriptionDetails?.coupon_name" class="detail-item">
                                <div class="detail-label">{{ $t('coupon.title') }}</div>
                                <v-chip color="success" variant="tonal" size="small">
                                    <v-icon start size="14">mdi-ticket-percent</v-icon>
                                    {{ subscriptionDetails.coupon_name }} (-{{ subscriptionDetails.discount_percent }}%)
                                </v-chip>
                            </div>

                            <!-- Billing Cycle -->
                            <div v-if="!isFreeSubscription" class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.billingCycle') }}</div>
                                <div class="detail-value">{{ $t('subscription.activeSubscription.monthly') }}</div>
                            </div>

                            <!-- Next Payment Date -->
                            <div v-if="!isFreeSubscription" class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.nextPayment') }}</div>
                                <div class="detail-value next-payment">
                                    <template v-if="subscriptionDetails?.status === 'non_renewing'">
                                        -
                                    </template>
                                    <template v-else>
                                        {{ subscriptionDetails?.next_billing_date ?
                                            formatDate(subscriptionDetails.next_billing_date) : '-' }}
                                    </template>
                                </div>
                            </div>

                            <!-- Status -->
                            <div class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.status') }}</div>
                                <v-chip :color="getStatusColor(subscriptionDetails?.status || 'active')" size="small">
                                    {{ $t(`subscription.statuses.${subscriptionDetails?.status || 'active'}`) }}
                                </v-chip>
                            </div>

                            <!-- PDF Limit -->
                            <div v-if="!isFreeSubscription" class="detail-item">
                                <div class="detail-label">{{ $t('subscription.activeSubscription.cardNumber') }}</div>
                                <div class="detail-value card-number">
                                    <v-icon size="18" class="me-1">mdi-credit-card-outline</v-icon>
                                    <span v-if="subscriptionDetails?.card_last4">
                                        •••• {{ subscriptionDetails.card_last4 }}
                                    </span>
                                    <span v-else>-</span>
                                </div>
                            </div>
                        </div>

                        <!-- Failed Payment Warning -->
                        <AlertBox v-if="subscriptionDetails?.status === 'payment_failed'" type="warning" class="mt-4">
                            <div class="alert-row-1">
                                <v-icon color="white" size="24" class="me-2">mdi-alert-circle</v-icon>
                                <strong class="alert-title">{{ $t('subscription.activeSubscription.paymentFailed')
                                    }}</strong>
                            </div>
                            <div class="alert-row-2">
                                <p class="mb-0">{{ $t('subscription.activeSubscription.paymentFailedDesc') }}</p>
                            </div>
                            <div class="alert-row-3">
                                <v-btn v-if="canManageSubscription" color="white" variant="flat"
                                    @click="showUpdatePaymentDialog = true" class="update-payment-btn">
                                    <v-icon start>mdi-credit-card-refresh</v-icon>
                                    {{ $t('subscription.activeSubscription.updatePayment') }}
                                </v-btn>
                            </div>
                        </AlertBox>

                        <!-- Non-Renewing (Cancelled) Warning -->
                        <AlertBox v-if="subscriptionDetails?.status === 'non_renewing'" type="info" class="mt-4">
                            <div class="alert-row-1">
                                <v-icon color="white" size="24" class="me-2">mdi-information</v-icon>
                                <strong class="alert-title">{{ $t('subscription.nonRenewing.title') }}</strong>
                            </div>
                            <div class="alert-row-2">
                                <p class="mb-0">
                                    {{ $t('subscription.nonRenewing.description') }}
                                </p>
                            </div>
                            <div class="alert-row-3">
                                <v-btn v-if="canManageSubscription" color="white" variant="flat"
                                    @click="renewSubscription" class="renew-subscription-btn">
                                    <v-icon start>mdi-refresh</v-icon>
                                    {{ $t('subscription.nonRenewing.renewButton') }}
                                </v-btn>
                            </div>
                        </AlertBox>
                    </div>

                    <!-- Invoices Section -->
                    <div v-if="!loading && authStore.canViewInvoices" class="invoices-card mt-4 mb-4">
                        <div class="card-header">
                            <v-icon color="primary">mdi-receipt-text</v-icon>
                            <h3>{{ $t('subscription.activeSubscription.invoices') }}</h3>
                        </div>

                        <div v-if="loadingInvoices" class="text-center py-4">
                            <v-progress-circular indeterminate color="primary" size="32"></v-progress-circular>
                        </div>

                        <div v-else-if="invoices.length === 0" class="no-invoices">
                            <v-icon size="48" color="grey-lighten-1">mdi-receipt-text-outline</v-icon>
                            <p>{{ $t('subscription.activeSubscription.noInvoices') }}</p>
                        </div>

                        <div v-else class="invoices-list">
                            <div v-for="invoice in invoices" :key="invoice.id" class="invoice-item">
                                <div class="invoice-row-1">
                                    <div class="invoice-date">{{ formatDate(invoice.created_at) }}</div>
                                    <div v-if="invoice.invoice_number" class="invoice-number">
                                        <v-icon size="12" color="grey">mdi-pound</v-icon>
                                        {{ invoice.invoice_number }}
                                    </div>
                                </div>
                                <div class="invoice-row-2">
                                    <v-chip color="success" size="small" variant="flat" class="amount-chip">
                                        ₪{{ invoice.amount }}
                                    </v-chip>
                                    <div v-if="invoice.description" class="invoice-description">{{ invoice.description
                                        }}
                                    </div>
                                </div>
                                <div class="invoice-row-3">
                                    <div v-if="invoice.invoice_url" class="invoice-actions">
                                        <v-btn size="x-small" icon class="action-btn-icon view-btn"
                                            :href="invoice.invoice_url" target="_blank" elevation="0">
                                            <v-icon size="18">mdi-eye</v-icon>
                                        </v-btn>
                                        <v-btn size="x-small" icon class="action-btn-icon download-btn"
                                            :href="invoice.invoice_url" download target="_blank" elevation="0">
                                            <v-icon size="18">mdi-download</v-icon>
                                        </v-btn>
                                    </div>
                                    <div v-else class="invoice-actions">
                                        <v-chip size="x-small" color="grey" variant="flat">
                                            {{ $t('subscription.activeSubscription.noInvoice') }}
                                        </v-chip>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div v-if="canManageSubscription" class="subscription-actions">
                        <!-- Show "Continue Subscription" button if non_renewing -->
                        <v-btn v-if="subscriptionDetails?.status === 'non_renewing'" color="success" variant="outlined"
                            size="large" @click="renewSubscription" block>
                            <v-icon start>mdi-refresh</v-icon>
                            {{ $t('subscription.nonRenewing.renewButton') }}
                        </v-btn>
                        <!-- Show "Cancel Subscription" button if active -->
                        <v-btn v-else color="error" variant="outlined" size="large" @click="showCancelDialog = true"
                            block>
                            <v-icon start>mdi-cancel</v-icon>
                            {{ $t('subscription.activeSubscription.cancelSubscription') }}
                        </v-btn>
                    </div>
                </div>
            </v-card>
        </transition>

        <!-- Plan Details Bottom Sheet -->
        <BottomSheet v-model="showPlanDetailsSheet" icon="mdi-star" icon-color="success" :persistent="false">
            <template #title>
                <div class="sheet-title-with-badges">
                    <h2 class="plan-name-title">{{ getPlanDisplayName(getSelectedPlan() || {}) || '' }}</h2>
                    <div class="title-badges-row-compact">
                        <span v-if="isRecommended(getSelectedPlan() || {})"
                            class="sheet-badge-compact recommended-badge-compact">
                            <v-icon size="12">mdi-star</v-icon>
                            <span class="badge-text">{{ $t('subscription.recommended') }}</span>
                        </span>
                        <span v-if="getDiscount(getSelectedPlan() || {}) > 0"
                            class="sheet-badge-compact discount-badge-compact">
                            <v-icon size="12">mdi-sale</v-icon>
                            <span class="badge-text">{{ getDiscount(getSelectedPlan() || {}) }}%</span>
                        </span>
                    </div>
                </div>
            </template>
            <div v-if="getSelectedPlan()" class="plan-details-sheet-content">

                <!-- Price Hero Section -->
                <div class="price-hero-section">
                    <div v-if="getSelectedPlan().price_monthly > 0" class="price-display">
                        <span class="price-currency">{{ currencySymbol(getSelectedPlan()) }}</span>
                        <span class="price-amount">{{ formatAmount(getSelectedPlan().price_monthly) }}</span>
                        <span class="price-period">/{{ $t('subscription.month') }}</span>
                    </div>
                    <div v-else class="price-display">
                        <span class="price-amount">{{ $t('subscription.free') }}</span>
                    </div>
                    <div v-if="getSelectedPlan().price_yearly > 0" class="price-subtitle">
                        {{ currencySymbol(getSelectedPlan()) }}{{ formatAmount(getSelectedPlan().price_yearly) }}
                        {{ $t('subscription.tiers.perYearUpFront') }}
                    </div>
                    <div v-else-if="isTrialPlan(getSelectedPlan())" class="price-subtitle">
                        {{ $t('subscription.tiers.trialLength', { days: getSelectedPlan().trial_days }) }}
                    </div>
                </div>

                <!-- What the tier includes, as figures -->
                <div class="tier-spec-grid">
                    <div class="tier-spec">
                        <div class="tier-spec-label">{{ $t('subscription.tiers.creatorUsers') }}</div>
                        <div class="tier-spec-value">{{ getSelectedPlan().included_users }}</div>
                    </div>
                    <div class="tier-spec">
                        <div class="tier-spec-label">{{ $t('subscription.tiers.aiProjects') }}</div>
                        <div class="tier-spec-value">{{ aiQuotaValue(getSelectedPlan()) }}</div>
                    </div>
                    <div v-if="getSelectedPlan().ai_overage_price > 0" class="tier-spec">
                        <div class="tier-spec-label">{{ $t('subscription.tiers.extraAiProject') }}</div>
                        <div class="tier-spec-value">
                            {{ currencySymbol(getSelectedPlan()) }}{{
                                formatAmount(getSelectedPlan().ai_overage_price) }}
                        </div>
                    </div>
                    <div v-if="getSelectedPlan().user_overage_price_monthly > 0" class="tier-spec">
                        <div class="tier-spec-label">{{ $t('subscription.tiers.extraCreatorUser') }}</div>
                        <div class="tier-spec-value">
                            {{ currencySymbol(getSelectedPlan()) }}{{
                                formatAmount(getSelectedPlan().user_overage_price_monthly) }}{{
                                $t('subscription.tiers.perMonthShort') }}
                        </div>
                    </div>
                </div>

                <p v-if="getSelectedPlan().ai_overage_price > 0" class="tier-fineprint">
                    {{ $t('subscription.tiers.overageNoLicence') }}
                </p>

                <!-- Features List -->
                <div v-if="getSelectedPlanFeatures().length > 0" class="features-section">
                    <h3 class="section-header">
                        <v-icon size="20" color="success" class="me-2">mdi-check-decagram</v-icon>
                        {{ $t('subscription.featuresTitle') }}
                    </h3>
                    <div class="plan-features-list">
                        <div v-for="(feature, index) in getSelectedPlanFeatures()" :key="index"
                            class="feature-item-sheet">
                            <div class="feature-icon-wrapper">
                                <v-icon size="16" color="success">mdi-check-bold</v-icon>
                            </div>
                            <span class="feature-text">{{ feature }}</span>
                        </div>
                    </div>
                </div>

                <!-- AI project limits -->
                <div v-if="aiLimitLines(getSelectedPlan()).length > 0" class="features-section">
                    <h3 class="section-header">
                        <v-icon size="20" color="success" class="me-2">mdi-ruler-square</v-icon>
                        {{ $t('subscription.tiers.limitsTitle') }}
                    </h3>
                    <div class="plan-features-list">
                        <div v-for="(line, index) in aiLimitLines(getSelectedPlan())" :key="index"
                            class="feature-item-sheet">
                            <div class="feature-icon-wrapper">
                                <v-icon size="16" color="success">mdi-information-outline</v-icon>
                            </div>
                            <span class="feature-text">{{ line }}</span>
                        </div>
                    </div>
                </div>

                <!-- Trial terms -->
                <AlertBox v-if="isTrialPlan(getSelectedPlan())" type="info" class="mt-2">
                    <div class="alert-row-2">
                        <p class="mb-0">
                            {{ $t('subscription.tiers.trialTerms', {
                                days: getSelectedPlan().trial_days,
                                graceDays: getSelectedPlan().trial_grace_days,
                                projects: trialMaxRealProjects(getSelectedPlan())
                            }) }}
                        </p>
                    </div>
                </AlertBox>

                <!-- Not billed as an extra project -->
                <p class="tier-fineprint">{{ $t('subscription.tiers.notBilled') }}</p>

                <!-- Action Button -->
                <v-btn v-if="isCurrentPlan(getSelectedPlan())" color="grey-lighten-2" variant="flat" block
                    size="x-large" disabled class="sheet-action-btn mt-6">
                    <v-icon start size="20">mdi-check-circle</v-icon>
                    {{ $t('subscription.currentPlanBtn') }}
                </v-btn>
                <v-btn v-else-if="getSelectedPlan()?.slug === 'free'" color="grey-lighten-3" variant="text" block
                    size="x-large" disabled class="sheet-action-btn mt-6">
                    {{ $t('subscription.freePlanBtn') }}
                </v-btn>
                <!--
                    Checkout is wired to CardCom, which is set up for shekels only.
                    A tier priced in any other currency cannot be charged correctly
                    yet, so it points at the contact route instead of taking money.
                -->
                <div v-else-if="!isPurchasable(getSelectedPlan())" class="tier-unavailable mt-6">
                    <div class="tier-unavailable-title">
                        <v-icon size="18" color="warning" class="me-1">mdi-clock-outline</v-icon>
                        {{ $t('subscription.tiers.unavailableTitle') }}
                    </div>
                    <p class="tier-unavailable-text">{{ $t('subscription.tiers.unavailableText') }}</p>
                    <v-btn color="success" variant="flat" block size="large" href="mailto:support@simpleai.co.il">
                        <v-icon start>mdi-email</v-icon>
                        {{ $t('subscription.contactBtn') }}
                    </v-btn>
                </div>
                <v-btn v-else color="success" variant="flat" block size="x-large" class="sheet-action-btn mt-6"
                    @click="selectPlanForPurchase(getSelectedPlan())" elevation="2">
                    <v-icon start size="22">mdi-credit-card-check</v-icon>
                    {{ $t('subscription.choosePlan') }}
                </v-btn>
            </div>
        </BottomSheet>

        <!-- Payment Sheet Component -->
        <PaymentSheet v-model="showPaymentSheet" :plan="selectedPlanForPayment" @payment-success="onPaymentSuccess" />

        <!-- Processing Animation Dialog -->
        <v-dialog v-model="showProcessingAnimation" persistent max-width="450">
            <v-card class="processing-card" :class="`processing-step-${currentProcessingStep}`">
                <v-card-text class="text-center pa-8">
                    <v-fade-transition mode="out-in">
                        <div :key="currentProcessingStep" class="processing-step">
                            <div class="processing-icon-wrapper">
                                <v-icon :icon="processingSteps[currentProcessingStep].icon" size="80" color="white"
                                    class="processing-icon"></v-icon>
                            </div>
                            <h3 class="text-h5 mb-3 processing-title">{{ processingSteps[currentProcessingStep].title }}
                            </h3>
                            <p class="text-body-1 processing-subtitle">{{
                                processingSteps[currentProcessingStep].subtitle }}</p>
                            <v-progress-linear v-if="currentProcessingStep < processingSteps.length - 1" indeterminate
                                color="white" class="mt-6 progress-bar-animated" height="4" rounded></v-progress-linear>
                        </div>
                    </v-fade-transition>
                </v-card-text>
            </v-card>
        </v-dialog>

        <!-- Cancel Subscription Dialog -->
        <v-dialog v-model="showCancelDialog" max-width="500px" persistent>
            <v-card>
                <v-card-title class="text-h5 pa-6 d-flex align-center">
                    <v-icon color="error" size="28" class="me-3">mdi-alert-circle</v-icon>
                    {{ $t('subscription.cancel.title') }}
                </v-card-title>

                <v-card-text class="pa-6">
                    <p class="mb-4">{{ $t('subscription.cancel.confirmMessage') }}</p>

                    <v-alert type="warning" variant="tonal" class="mb-4">
                        {{ $t('subscription.cancel.warningMessage') }}
                    </v-alert>
                </v-card-text>

                <v-card-actions class="pa-6 pt-0">
                    <v-btn variant="text" @click="showCancelDialog = false" :disabled="cancellingSubscription">
                        {{ $t('common.cancel') }}
                    </v-btn>
                    <v-spacer />
                    <v-btn color="error" variant="flat" @click="cancelSubscription" :loading="cancellingSubscription">
                        <v-icon start>mdi-cancel</v-icon>
                        {{ $t('subscription.cancel.confirm') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- Update Payment Method Dialog -->
        <v-dialog v-model="showUpdatePaymentDialog" max-width="600px" persistent>
            <v-card>
                <v-card-title class="text-h5 pa-6 d-flex align-center">
                    <v-icon color="warning" size="28" class="me-3">mdi-credit-card-refresh</v-icon>
                    {{ $t('subscription.updatePayment.title') }}
                </v-card-title>

                <v-card-text class="pa-6">
                    <v-alert type="info" variant="tonal" class="mb-4">
                        {{ $t('subscription.updatePayment.description') }}
                    </v-alert>

                    <!-- Payment form - use CardCom iframes -->
                    <div class="payment-form">
                        <!-- CardCom Hidden Master iframe for update dialog -->
                        <iframe ref="masterIframe" id="CardComMasterFrame" name="CardComMasterFrame"
                            src="https://secure.cardcom.solutions/api/openfields/master"
                            style="display:none; width:0; height:0;"></iframe>

                        <!-- Card Holder Name -->
                        <v-text-field v-model="updatePaymentForm.cardHolder"
                            :label="$t('subscription.payment.cardHolder')" variant="outlined" density="comfortable"
                            prepend-inner-icon="mdi-account" class="mb-2" />

                        <!-- Card Number iframe -->
                        <div class="iframe-field-wrapper mb-2">
                            <label class="iframe-field-label">{{ $t('subscription.payment.cardNumber') }}</label>
                            <iframe ref="cardNumberIframe" id="CardComCardNumber" name="CardComCardNumber"
                                src="https://secure.cardcom.solutions/api/openfields/cardNumber"
                                class="cardcom-iframe"></iframe>
                        </div>

                        <!-- CVV iframe -->
                        <div class="iframe-field-wrapper mb-2">
                            <label class="iframe-field-label">{{ $t('subscription.payment.cvv') }}</label>
                            <iframe ref="cvvIframe" id="CardComCvv" name="CardComCvv"
                                src="https://secure.cardcom.solutions/api/openfields/CVV"
                                class="cardcom-iframe cvv-iframe"></iframe>
                        </div>

                        <!-- Expiry Date -->
                        <div class="card-row">
                            <v-text-field v-model="updatePaymentForm.expiryMonth" :label="t('common.month')" variant="outlined"
                                prepend-inner-icon="mdi-calendar" maxlength="2" placeholder="12" class="mb-2" />
                            <v-text-field v-model="updatePaymentForm.expiryYear" :label="t('payment.year')" variant="outlined"
                                maxlength="2" placeholder="25" class="mb-2" />
                        </div>

                        <!-- ID Number -->
                        <v-text-field v-model="updatePaymentForm.idNumber" :label="$t('subscription.payment.idNumber')"
                            variant="outlined" prepend-inner-icon="mdi-card-account-details" maxlength="9"
                            class="mb-2" />

                        <!-- Loading indicator -->
                        <div v-if="cardComLoadingUpdate" class="cardcom-loading">
                            <v-progress-circular indeterminate color="success" size="24"></v-progress-circular>
                            <span>{{ t('payment.initialising') }}</span>
                        </div>
                    </div>
                </v-card-text>

                <v-card-actions class="pa-6 pt-0">
                    <v-btn variant="text" @click="closeUpdatePaymentDialog" :disabled="updatingPayment">
                        {{ $t('common.cancel') }}
                    </v-btn>
                    <v-spacer />
                    <v-btn color="success" variant="flat" @click="updatePaymentMethod" :loading="updatingPayment"
                        :disabled="cardComLoadingUpdate">
                        <v-icon start>mdi-check</v-icon>
                        {{ $t('subscription.updatePayment.confirm') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import { usePdfUsage } from '@/composables/usePdfUsage'
import BottomSheet from '@/components/BottomSheet.vue'
import AlertBox from '@/components/AlertBox.vue'
import PaymentSheet from '@/components/PaymentSheet.vue'
import { useCardCom } from '@/composables/useCardCom'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()
const { pdfUsage, fetchPdfUsage: fetchPdfUsageComposable } = usePdfUsage()
const canManageSubscription = computed(() => authStore.isOwner)

// CardCom composable
const {
    isLoading: cardComLoading,
    isReady: cardComReady,
    cardNumberIframe,
    cvvIframe,
    masterIframe,
    lowProfileCode,
    initialize: initCardCom,
    load3DSScript,
    setupIframes,
    handleFrameMessages,
    submitPayment: submitCardComPayment,
    updateCardOwnerDetails
} = useCardCom()

// State
const loading = ref(false)
const plans = ref([])
// pdfUsage now comes from composable
const expandedPlan = ref(null)
const showPlanDetailsSheet = ref(false)
const showPaymentSheet = ref(false)
const selectedPlanForPayment = ref(null)
const showProcessingAnimation = ref(false)
const currentProcessingStep = ref(0)

// Subscription management state
const subscriptionDetails = ref(null)
const invoices = ref([])
const loadingInvoices = ref(false)
const showCancelDialog = ref(false)
const showUpdatePaymentDialog = ref(false)
const cancellingSubscription = ref(false)
const updatingPayment = ref(false)

// Update payment form
const updatePaymentForm = ref({
    cardHolder: '',
    expiryMonth: '',
    expiryYear: '',
    idNumber: ''
})

const cardComLoadingUpdate = ref(false)
const cardComInitializedUpdate = ref(false)

// Processing animation steps
const processingSteps = computed(() => [
    {
        icon: 'mdi-credit-card-check',
        color: 'success',
        title: t('subscription.payment.processing.step1Title'),
        subtitle: t('subscription.payment.processing.step1Subtitle')
    },
    {
        icon: 'mdi-account-cog',
        color: 'primary',
        title: t('subscription.payment.processing.step2Title'),
        subtitle: t('subscription.payment.processing.step2Subtitle')
    },
    {
        icon: 'mdi-check-circle',
        color: 'success',
        title: t('subscription.payment.processing.step3Title'),
        subtitle: t('subscription.payment.processing.step3Subtitle')
    }
])

// Check if user has a subscription record (even if payment_failed)
const hasActiveSubscription = computed(() => {
    if (!pdfUsage.value) return false
    const { plan_slug } = pdfUsage.value
    // Show subscription management screen if user has a paid plan (not trial/free)
    // Trial means no active subscription - show plan selection
    // This includes payment_failed status - we want to show update payment option
    return plan_slug && plan_slug !== 'free' && plan_slug !== 'trial'
})

// True when active subscription has amount=0 (free plan - no billing)
const isFreeSubscription = computed(() => {
    return hasActiveSubscription.value && Number(subscriptionDetails.value?.amount ?? -1) === 0
})

// Check if user came here because action requires subscription
const actionRequired = computed(() => route.query.action === 'required')

// PDF usage computed values
const remainingReports = computed(() => {
    if (!pdfUsage.value) return '0 / 0'
    const { monthly_count, monthly_limit, is_unlimited } = pdfUsage.value
    if (is_unlimited) return `${monthly_count} / ∞`
    return `${monthly_count} / ${monthly_limit}`
})

const pdfUsagePercent = computed(() => {
    if (!pdfUsage.value || pdfUsage.value.is_unlimited) return 0
    const { monthly_count, monthly_limit } = pdfUsage.value
    if (!monthly_limit || monthly_limit === 0) return 0
    return (monthly_count / monthly_limit) * 100
})

// Main features list
const mainFeatures = computed(() => [
    t('subscription.features.reports'),
    t('subscription.features.offline'),
    t('subscription.features.sync'),
    t('subscription.features.standards'),
    t('subscription.features.categories'),
    t('subscription.features.images'),
    t('subscription.features.signatures'),
    t('subscription.features.branding')
])

// Fetch plans from server
const fetchPlans = async () => {
    try {
        const response = await fetchApi('api/subscription/plans', { method: 'GET' })
        if (response.status) {
            plans.value = response.data.plans || []
            console.log('📋 Plans loaded:', plans.value)
            // Log each plan's slug and discount
            plans.value.forEach(plan => {
                console.log(`Plan: ${plan.name}, slug: ${plan.slug}, discount: ${getDiscount(plan)}%`)
            })
        } else {
            showSnackbar(t('subscription.errors.fetchPlans'), 'error')
        }
    } catch (error) {
        console.error('Error fetching plans:', error)
        showSnackbar(t('subscription.errors.fetchPlans'), 'error')
    }
}

// Unified function to load all subscription data
const loadAllSubscriptionData = async () => {
    loading.value = true
    try {
        // Fetch plans
        await fetchPlans()

        // Fetch all subscription data (includes pdf_usage, invoices, subscription details)
        await fetchSubscriptionDetails()

        // Fetch PDF usage from composable
        await fetchPdfUsageComposable()

        // Refresh auth store to sync user data
        await authStore.me()
    } catch (error) {
        console.error('Error loading subscription data:', error)
    } finally {
        loading.value = false
    }
}

// Fetch detailed subscription info
const fetchSubscriptionDetails = async () => {
    try {
        const response = await fetchApi('api/subscriptions/details', { method: 'GET' })
        console.log('Subscription details response:', response)
        if (response.status === true && response.data) {
            const data = response.data

            // Update subscription details
            subscriptionDetails.value = data.subscription
            console.log('Updated subscriptionDetails:', subscriptionDetails.value)

            // Update invoices
            invoices.value = data.invoices || []

            // PDF usage is now handled by the composable - no need to update it here
            // The composable will be refreshed separately in loadAllSubscriptionData
        }
    } catch (error) {
        console.error('Error fetching subscription details:', error)
    }
}

// Fetch invoices
const fetchInvoices = async () => {
    // Removed - now part of fetchSubscriptionDetails
    return
}

// Cancel subscription
const cancelSubscription = async () => {
    cancellingSubscription.value = true
    try {
        const response = await fetchApi('api/subscriptions/cancel', {
            method: 'POST'
        })

        console.log('Cancel subscription response:', response)

        if (response.status === true) {
            const expiresAt = response.data?.expires_at
            const message = expiresAt
                ? `${t('subscription.cancel.success')} ${formatDate(expiresAt)}`
                : t('subscription.cancel.success')
            showSnackbar(message, 'success')
            showCancelDialog.value = false

            // Reload all subscription data
            await loadAllSubscriptionData()
        } else {
            showSnackbar(response.message || t('subscription.cancel.error'), 'error')
        }
    } catch (error) {
        console.error('Error canceling subscription:', error)
        showSnackbar(t('subscription.cancel.error'), 'error')
    } finally {
        cancellingSubscription.value = false
    }
}

// Renew subscription (reactivate)
const renewSubscription = async () => {
    try {
        const response = await fetchApi('api/subscriptions/renew', {
            method: 'POST'
        })

        console.log('Renew subscription response:', response)

        if (response.status === true) {
            showSnackbar(t('subscription.renewed'), 'success')

            // Reload all subscription data
            await loadAllSubscriptionData()
        } else {
            showSnackbar(response.message || t('subscription.renewError'), 'error')
        }
    } catch (error) {
        console.error('Error renewing subscription:', error)
        showSnackbar(t('subscription.renewError'), 'error')
    }
}

// Initialize CardCom for update payment dialog
const initializeCardComForUpdate = async () => {
    if (cardComInitializedUpdate.value) return

    try {
        cardComLoadingUpdate.value = true
        console.log('🔄 Initializing CardCom for update payment dialog...')

        // Get current subscription details for amount
        if (!subscriptionDetails.value || !subscriptionDetails.value.plan_name) {
            console.error('❌ No subscription details found')
            showSnackbar(t('subscription.updatePayment.error'), 'error')
            cardComLoadingUpdate.value = false
            return
        }

        const amount = subscriptionDetails.value.amount || 0
        const planName = subscriptionDetails.value.plan_name

        console.log(`💳 Creating LowProfile for: ${planName}, Amount: ₪${amount}`)

        // Load 3DS script
        await load3DSScript()

        // Create LowProfile with actual subscription amount
        const result = await initCardCom(amount, {
            id: subscriptionDetails.value.plan_id,
            name: planName,
            slug: subscriptionDetails.value.plan_slug || 'subscription'
        })

        if (!result.success) {
            console.error('❌ CardCom initialization failed')
            showSnackbar(result.message || t('subscription.payment.error'), 'error')
            cardComLoadingUpdate.value = false
            return
        }

        // Wait for iframes to be ready
        await nextTick()
        await new Promise(resolve => setTimeout(resolve, 800))

        // Setup iframes with CardCom styling
        setupIframes()

        console.log('✅ CardCom initialized successfully for update payment')

        cardComInitializedUpdate.value = true
        cardComLoadingUpdate.value = false
    } catch (error) {
        console.error('CardCom update payment initialization error:', error)
        showSnackbar(t('subscription.payment.error'), 'error')
        cardComLoadingUpdate.value = false
    }
}

// Close update payment dialog and reset
const closeUpdatePaymentDialog = () => {
    showUpdatePaymentDialog.value = false
    updatePaymentForm.value = {
        cardHolder: '',
        expiryMonth: '',
        expiryYear: '',
        idNumber: ''
    }
    cardComInitializedUpdate.value = false
}

// Update payment method
const updatePaymentMethod = async () => {
    updatingPayment.value = true
    try {
        // Validate form
        const form = updatePaymentForm.value
        if (!form.cardHolder || !form.expiryMonth || !form.expiryYear || !form.idNumber) {
            showSnackbar(t('subscription.payment.invalidForm'), 'error')
            updatingPayment.value = false
            return
        }

        console.log('💳 Submitting payment update to CardCom...')

        // Update card owner details
        updateCardOwnerDetails(form.cardHolder, '', '')

        // Submit payment through CardCom (this will create a new token)
        const success = submitCardComPayment({
            cardHolder: form.cardHolder,
            expiryMonth: form.expiryMonth,
            expiryYear: form.expiryYear,
            idNumber: form.idNumber,
            email: '',
            phone: ''
        })

        if (!success) {
            showSnackbar(t('subscription.payment.error'), 'error')
            updatingPayment.value = false
            return
        }

        // Success will be handled by handleFrameMessages -> handlePaymentSuccess
        // which will then call the backend to update the subscription token

    } catch (error) {
        console.error('Error updating payment method:', error)
        showSnackbar(t('subscription.updatePayment.error'), 'error')
        updatingPayment.value = false
    }
}

// Format date helper
const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('he-IL', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    })
}

// Get status color
const getStatusColor = (status) => {
    const colors = {
        'active': 'success',
        'payment_failed': 'warning',
        'cancelled': 'error',
        'expired': 'grey'
    }
    return colors[status] || 'grey'
}

// Get invoice status color
const getInvoiceStatusColor = (status) => {
    const colors = {
        'completed': 'success',
        'failed': 'error',
        'pending': 'warning',
        'refunded': 'info'
    }
    return colors[status] || 'grey'
}

// Get plan display name. The tier names live in the database so that
// management can rename a tier; only the three legacy slugs still have
// translated names in the locale files.
const getPlanDisplayName = (plan) => {
    const nameMap = {
        'starter': t('subscription.plans.starter'),
        'professional': t('subscription.plans.professional'),
        'expert': t('subscription.plans.expert')
    }
    if (nameMap[plan.slug]) return nameMap[plan.slug]
    return isHebrew.value ? (plan.name || plan.name_en) : (plan.name_en || plan.name)
}

// ─── AI pricing model helpers ───────────────────────────────────────────────
// Every figure below comes from the plan row, never from this file: the client
// requires prices, quotas and add-ons to be changeable in management.

const isHebrew = computed(() => String(locale.value || '').toLowerCase().startsWith('he'))

const currencySymbols = { USD: '$', ILS: '₪', EUR: '€' }

const currencySymbol = (plan) => currencySymbols[plan?.currency] || plan?.currency || '₪'

// The currency the price list is quoted in, for the "before tax" note.
const listedCurrency = computed(() => plans.value[0]?.currency || 'USD')

const formatAmount = (value) => {
    const n = Number(value)
    if (!isFinite(n)) return '0'
    return n % 1 === 0 ? String(n) : n.toFixed(2)
}

const isTrialPlan = (plan) => !!Number(plan?.is_trial)

// Highest included AI allowance that is not the trial — the tier we push.
const isRecommended = (plan) => {
    const paid = plans.value.filter(p => !Number(p.is_trial) && Number(p.ai_projects_included) > 0)
    if (paid.length === 0) return false
    const best = paid.reduce((a, b) =>
        Number(b.ai_projects_included) > Number(a.ai_projects_included) ? b : a)
    return best.id === plan?.id && paid.length > 1
}

// 0 = none included, -1 = unlimited, otherwise that many. The trial's allowance
// is a one-off total rather than a monthly one.
const aiQuotaValue = (plan) => {
    const n = Number(plan?.ai_projects_included ?? 0)
    if (n < 0) return t('subscription.unlimited')
    if (n === 0) return t('subscription.tiers.aiAsNeeded')
    if (isTrialPlan(plan)) return t('subscription.tiers.aiTotal', { count: n })
    return t('subscription.tiers.aiPerMonth', { count: n })
}

const aiLimitLines = (plan) => {
    if (!plan) return []
    const lines = []
    if (plan.ai_max_area_sqm) {
        lines.push(t('subscription.tiers.limitArea', { area: plan.ai_max_area_sqm }))
    }
    if (plan.ai_max_plan_pages) {
        lines.push(t('subscription.tiers.limitPages', { pages: plan.ai_max_plan_pages }))
    }
    if (Number(plan.ai_processing_passes) > 0) {
        lines.push(t('subscription.tiers.limitPasses', { passes: plan.ai_processing_passes }))
    }
    if (Number(plan.ai_projects_included) > 0 && !isTrialPlan(plan)) {
        lines.push(Number(plan.ai_quota_cumulative)
            ? t('subscription.tiers.quotaCumulative')
            : t('subscription.tiers.quotaNotCumulative'))
    }
    return lines
}

const trialMaxRealProjects = (plan) =>
    plan?.capabilities?.trial_max_real_projects ?? plan?.ai_projects_included ?? 0

// Checkout runs through CardCom, which is configured for shekels. Anything
// priced in another currency, and the trial, must not open the payment sheet.
const isPurchasable = (plan) => {
    if (!plan || isTrialPlan(plan)) return false
    if (Number(plan.price_monthly) <= 0) return false
    return (plan.currency || 'ILS') === 'ILS'
}

// Check if plan is current plan
const isCurrentPlan = (plan) => {
    return pdfUsage.value?.plan_slug === plan.slug
}

// Get plan icon
const getPlanIcon = (plan) => {
    const icons = {
        free: 'mdi-account',
        basic: 'mdi-briefcase',
        premium: 'mdi-star',
        enterprise: 'mdi-office-building'
    }
    return icons[plan.slug] || 'mdi-package-variant'
}

// Get plan icon color
const getPlanIconColor = (plan) => {
    const colors = {
        free: 'grey',
        basic: 'blue',
        premium: 'purple',
        enterprise: 'orange'
    }
    return colors[plan.slug] || 'primary'
}

// Get plan features (with language support)
const getPlanFeatures = (plan) => {
    if (!plan.features) return []

    let features = []
    if (typeof plan.features === 'string') {
        try {
            features = JSON.parse(plan.features)
        } catch (e) {
            return []
        }
    } else {
        features = plan.features
    }

    // Check if features support multiple languages
    if (features.length > 0 && features[0].he && features[0].en) {
        const currentLang = isHebrew.value ? 'he' : 'en'
        return features.map(f => f[currentLang] || f.he || f.en || '')
    }

    // Legacy format - return as is
    return features
}

// What paying a year up front saves against twelve monthly payments, derived
// from the plan's own two prices rather than from a hardcoded table.
const getDiscount = (plan) => {
    const monthly = Number(plan?.price_monthly ?? 0)
    const yearly = Number(plan?.price_yearly ?? 0)
    if (monthly <= 0 || yearly <= 0) return 0
    const full = monthly * 12
    if (yearly >= full) return 0
    return Math.round(((full - yearly) / full) * 100)
}

// Get PDF usage color
const getPdfUsageColor = () => {
    if (pdfUsagePercent.value >= 90) return 'error'
    if (pdfUsagePercent.value >= 70) return 'warning'
    return 'success'
}

// Toggle plan details
const togglePlan = (planId) => {
    expandedPlan.value = planId
    showPlanDetailsSheet.value = true
}

// Get selected plan
const getSelectedPlan = () => {
    return plans.value.find(p => p.id === expandedPlan.value)
}

// Get selected plan features
const getSelectedPlanFeatures = () => {
    const plan = getSelectedPlan()
    if (!plan) return []
    return getPlanFeatures(plan)
}

// Select plan (open payment sheet)
const selectPlan = (plan) => {
    selectedPlanForPayment.value = plan
    showPaymentSheet.value = true
}

// Select plan for purchase (from details sheet)
const selectPlanForPurchase = (plan) => {
    showPlanDetailsSheet.value = false
    setTimeout(() => {
        selectPlan(plan)
    }, 300)
}

// Handle successful new subscription payment from PaymentSheet component
const onPaymentSuccess = async () => {
    showProcessingAnimation.value = true
    currentProcessingStep.value = 0

    await new Promise(resolve => setTimeout(resolve, 2500))
    currentProcessingStep.value = 1
    await new Promise(resolve => setTimeout(resolve, 2500))
    currentProcessingStep.value = 2
    await new Promise(resolve => setTimeout(resolve, 2500))

    showProcessingAnimation.value = false
    await loadAllSubscriptionData()
}

// Watch for update payment dialog opening
watch(showUpdatePaymentDialog, async (isOpen) => {
    if (isOpen && !cardComInitializedUpdate.value) {
        await nextTick()
        await initializeCardComForUpdate()
    } else if (!isOpen) {
        cardComInitializedUpdate.value = false
    }
})

// Handle CardCom messages (update payment dialog only)
const setupCardComMessageHandler = () => {
    return handleFrameMessages((message) => {
        switch (message.type) {
            case 'success':
                handlePaymentSuccess(message.data)
                break
            case 'error':
                handlePaymentError(message.message, message.data)
                break
        }
    })
}

// Setup message handler on mount (for update payment dialog only)
let cleanupMessageHandler = null
onMounted(() => {
    cleanupMessageHandler = setupCardComMessageHandler()
})

onUnmounted(() => {
    if (cleanupMessageHandler) cleanupMessageHandler()
})

// Handle payment success (update payment dialog only)
const handlePaymentSuccess = async (data) => {
    if (!showUpdatePaymentDialog.value) return  // guard: only handle update payment flow
    updatingPayment.value = false

    if (data.IsSuccess) {
        try {
            const response = await fetchApi('api/subscriptions/update-payment', {
                method: 'POST',
                data: {
                    cardToken: data.InternalDealNumber || data.LowProfileCode,
                    cardLast4: data.CardMask ? data.CardMask.slice(-4) : '',
                    cardHolder: updatePaymentForm.value.cardHolder
                }
            })
            if (response.status) {
                showSnackbar(t('subscription.updatePayment.success'), 'success')
                closeUpdatePaymentDialog()
                await loadAllSubscriptionData()
            } else {
                showSnackbar(response.message || t('subscription.updatePayment.error'), 'error')
            }
        } catch (error) {
            console.error('Error updating payment on server:', error)
            showSnackbar(t('subscription.updatePayment.error'), 'error')
        }
    }
}

// Handle payment error (update payment dialog only)
const handlePaymentError = (message, data) => {
    if (!showUpdatePaymentDialog.value) return  // guard: only handle update payment flow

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

// Initialize on mount
onMounted(async () => {
    // Use unified data loading function
    await loadAllSubscriptionData()
})
</script>

<style scoped>
.subscription-page {
    max-width: 600px;
    margin: 0 auto;
    padding: 20px 16px;
    font-family: 'Assistant', sans-serif;
}

/* Free Account Card */
.free-account-card {
    background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
    border-radius: 24px;
    padding: 48px 24px;
    text-align: center;
    color: white;
}

.free-account-content {
    display: flex;
    flex-direction: column;
    align-items: center;
}

.free-account-title {
    font-size: 32px;
    font-weight: 700;
    margin-bottom: 12px;
    color: white;
}

.free-account-subtitle {
    font-size: 18px;
    opacity: 0.95;
    line-height: 1.6;
    max-width: 500px;
}

.free-account-features {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-top: 24px;
}

.free-account-features .feature-item {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 16px;
    background: rgba(255, 255, 255, 0.15);
    padding: 16px 24px;
    border-radius: 12px;
    backdrop-filter: blur(10px);
}

.free-account-features .feature-item i {
    font-size: 24px;
}

/* Fade-in animation */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: white;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.fade-page-enter-active {
    transition: opacity 0.5s ease;
}

.fade-page-enter-from {
    opacity: 0;
}

.fade-page-enter-to {
    opacity: 1;
}

.page-content {
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from {
        opacity: 0;
    }

    to {
        opacity: 1;
    }
}

/* Main Card Container */
.current-plan-card {
    background: linear-gradient(135deg, #f9fff9 0%, #ffffff 100%);
    /* border: 1px solid #4CAF50; */
    border-radius: 16px;
    padding: 20px;
}

/* Page Header */
.page-header {
    text-align: center;
    margin-bottom: 24px;
}

.page-title {
    font-size: 1.5rem;
    font-weight: 600;
    color: #2c3e50;
    line-height: 1.3;
}

.page-subtitle {
    font-size: 0.95rem;
    color: #7f8c8d;
    line-height: 1.5;
}

/* Plans Section */
.plans-section {
    margin-bottom: 24px;
}

.section-title {
    font-size: 1.3rem;
    font-weight: 600;
    color: #2c3e50;
    text-align: center;
    margin-bottom: 16px;
}

/* Four tiers read best as a 2x2 block on this narrow page. */
.plans-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-bottom: 16px;
}

.pricing-note {
    font-size: 0.78rem;
    color: #7f8c8d;
    text-align: center;
    line-height: 1.5;
    margin: 0 0 6px;
}

.pricing-note-muted {
    color: #9aa5a6;
}

/* Plan Box */
.plan-box {
    background: white;
    border: 2px solid #e0e0e0;
    border-radius: 12px;
    padding: 16px;
    position: relative;
    cursor: pointer;
    transition: all 0.3s ease;
    min-height: 140px;
}

.plan-box:hover {
    border-color: #4CAF50;
    box-shadow: 0 4px 12px rgba(76, 175, 80, 0.15);
    transform: translateY(-2px);
}

.plan-box.current-plan-box {
    border-color: #4CAF50;
    background: #f9fff9;
}

.plan-box.selected {
    border-color: #4CAF50;
    border-width: 3px;
}

.plan-box.trial-plan-box {
    border-style: dashed;
}

.popular-badge {
    position: absolute;
    top: -8px;
    left: 50%;
    transform: translateX(-50%);
    background: #66BB6A;
    color: white;
    padding: 4px 12px;
    border-radius: 12px;
    font-size: 0.65rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    box-shadow: 0 2px 4px rgba(102, 187, 106, 0.3);
    z-index: 1;
}

.plan-box-header {
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}

.plan-box-name {
    font-size: 1.1rem;
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 4px;
}

.plan-box-price {
    display: flex;
    align-items: baseline;
    gap: 2px;
    justify-content: center;
}

.currency {
    font-size: 0.9rem;
    font-weight: 600;
    color: #2c3e50;
}

.amount {
    font-size: 1.6rem;
    font-weight: 700;
    color: #2c3e50;
    line-height: 1;
}

.free-price {
    font-size: 1.1rem;
    font-weight: 600;
    color: #7f8c8d;
}

.plan-box-price .period {
    font-size: 0.75rem;
    font-weight: 500;
    color: #7f8c8d;
}

.plan-box-yearly {
    font-size: 0.75rem;
    color: #7f8c8d;
    text-align: center;
}

/* Creator users + AI quota, the only two figures that differ by tier */
.plan-box-specs {
    width: 100%;
    margin: 4px 0 0;
    padding: 8px 0 0;
    border-top: 1px solid #f0f0f0;
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.spec-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
}

.spec-row dt {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 0.72rem;
    color: #7f8c8d;
    line-height: 1.2;
}

.spec-row dd {
    margin: 0;
    font-size: 0.78rem;
    font-weight: 700;
    color: #2c3e50;
    text-align: end;
    line-height: 1.2;
}

.plan-box-note {
    font-size: 0.68rem;
    color: #9aa5a6;
    text-align: center;
}

.plan-box-limit {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 0.8rem;
    color: #7f8c8d;
    justify-content: center;
}

.discount-badge-small {
    background: #FFC107;
    color: #1a1a1a;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 0.7rem;
    font-weight: 600;
    margin-top: 4px;
}

/* Plan Details Container (Below Grid) */
.plan-details-container {
    background: white;
    border: 2px solid #4CAF50;
    border-radius: 12px;
    padding: 20px;
    margin-top: 16px;
}

.plan-details-content {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.details-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: #2c3e50;
    text-align: center;
    margin-bottom: 8px;
}

/* Plan Details (Expanded) */
.plan-details {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #f0f0f0;
}

.plan-features-expanded {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    margin-bottom: 16px;
}

.feature-item-expanded {
    display: flex;
    align-items: center;
    font-size: 0.9rem;
    color: #7f8c8d;
    padding: 6px 0;
    border-bottom: 1px solid #e7e7e7;
}

.plan-action-btn {
    text-transform: none;
    font-weight: 600;
    letter-spacing: 0;
    border-radius: 8px;
    height: 44px !important;
}

/* Fade Slide Animation */
.fade-slide-enter-active,
.fade-slide-leave-active {
    transition: all 0.4s ease;
}

.fade-slide-enter-from {
    opacity: 0;
    transform: translateY(20px);
}

.fade-slide-leave-to {
    opacity: 0;
    transform: translateY(-10px);
}

.fade-slide-enter-to,
.fade-slide-leave-from {
    opacity: 1;
    transform: translateY(0);
}

/* Contact Card */
.contact-card {
    background: white;
    border-radius: 12px;
    padding: 24px 20px;
    margin-top: 16px;
}

.contact-content {
    text-align: center;
}

.contact-title {
    font-size: 1.2rem;
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 8px;
}

.contact-subtitle {
    font-size: 0.9rem;
    color: #7f8c8d;
    line-height: 1.5;
}

/* Usage Bar Styles */
.usage-row {
    display: flex;
    align-items: center;
    gap: 12px;
}

.usage-label {
    font-size: 0.9rem;
    font-weight: 600;
    color: #2c3e50;
    white-space: nowrap;
}

.usage-bar-wrapper {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1;
}

.usage-number-start,
.usage-number-end {
    font-size: 0.85rem;
    font-weight: 600;
    color: #2c3e50;
    min-width: 24px;
    text-align: center;
}

.usage-number-start {
    color: #4CAF50;
}

.usage-number-end {
    color: #7f8c8d;
}

.usage-bar-compact {
    flex: 1;
}

/* Responsive */
@media (max-width: 600px) {
    .subscription-page {
        padding: 16px 12px;
    }

    .page-title {
        font-size: 1.3rem;
    }

    .page-subtitle {
        font-size: 0.9rem;
    }

    .plans-grid {
        gap: 8px;
    }

    .plan-box {
        padding: 12px;
        min-height: 120px;
    }

    .plan-box-name {
        font-size: 0.9rem;
    }

    .amount {
        font-size: 1.3rem;
    }

    .plan-box-limit {
        font-size: 0.9rem;
    }

    .discount-badge-small {
        font-size: 0.65rem;
        padding: 2px 6px;
    }

    .plan-details-container {
        padding: 16px;
    }

    .details-title {
        font-size: 1.1rem;
    }

    .plan-features-expanded {
        grid-template-columns: 1fr;
    }

    .feature-item-expanded {
        font-size: 0.85rem;
    }
}

@media (min-width: 601px) {
    .subscription-page {
        max-width: 700px;
    }
}

/* Payment Sheet Styles */
.payment-sheet-content {
    font-family: 'Assistant', sans-serif;
}

/* CardCom iframe styling */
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

/* CardCom iframe loader overlay - OLD (removed) */

/* CardCom iframe loader - Full Sheet Coverage */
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

/* Plan Details Sheet Styles */
.plan-details-sheet-content {
    font-family: 'Assistant', sans-serif;
    padding: 8px 0;
}

/* Title with Badges in Header */
.sheet-title-with-badges {
    display: flex;
    align-items: center;
    gap: 10px;
}

.plan-name-title {
    font-size: 1.3rem;
    font-weight: 700;
    color: #2c3e50;
    margin: 0;
}

.title-badges-row-compact {
    display: flex;
    gap: 6px;
    align-items: center;
}

.sheet-badge-compact {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px 8px;
    border-radius: 12px;
    font-size: 0.65rem;
    font-weight: 600;
    white-space: nowrap;
}

.recommended-badge-compact {
    background: linear-gradient(135deg, #66BB6A 0%, #4CAF50 100%);
    color: white;
}

.discount-badge-compact {
    background: linear-gradient(135deg, #FFB300 0%, #FFA000 100%);
    color: white;
}

.sheet-badge-compact .v-icon {
    opacity: 0.9;
}

.badge-text {
    line-height: 1;
}

.sheet-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.3px;
}

.recommended-badge-sheet {
    background: linear-gradient(135deg, #66BB6A 0%, #4CAF50 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(76, 175, 80, 0.3);
}

.discount-badge-sheet {
    background: linear-gradient(135deg, #FFB300 0%, #FFA000 100%);
    color: white;
    box-shadow: 0 2px 8px rgba(255, 179, 0, 0.3);
}

/* Price Hero Section */
.price-hero-section {
    text-align: center;
    padding: 12px 20px;
    background: linear-gradient(135deg, #f9fff9 0%, #ffffff 100%);
    border: 2px solid #4CAF50;
    border-radius: 16px;
    margin-bottom: 24px;
}

.price-display {
    display: flex;
    align-items: baseline;
    justify-content: center;
    gap: 4px;
}

.price-currency {
    font-size: 1.5rem;
    font-weight: 700;
    color: #4CAF50;
}

.price-amount {
    font-size: 2rem;
    font-weight: 800;
    color: #4CAF50;
    line-height: 1;
}

.price-period {
    font-size: 1.1rem;
    font-weight: 500;
    color: #7f8c8d;
}

.price-subtitle {
    font-size: 0.95rem;
    color: #555;
    font-weight: 500;
}

/* Tier figures in the details sheet */
.tier-spec-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 14px;
}

.tier-spec {
    background: #f9fff9;
    border: 1px solid #e8f5e9;
    border-radius: 10px;
    padding: 10px 12px;
}

.tier-spec-label {
    font-size: 0.75rem;
    color: #7f8c8d;
    margin-bottom: 2px;
}

.tier-spec-value {
    font-size: 1rem;
    font-weight: 700;
    color: #2c3e50;
}

.tier-fineprint {
    font-size: 0.75rem;
    color: #9aa5a6;
    line-height: 1.5;
    margin: 0 0 16px;
}

.tier-unavailable {
    background: #fffaf0;
    border: 1px solid #ffe2b3;
    border-radius: 12px;
    padding: 14px;
}

.tier-unavailable-title {
    display: flex;
    align-items: center;
    font-size: 0.9rem;
    font-weight: 700;
    color: #8a5a00;
    margin-bottom: 4px;
}

.tier-unavailable-text {
    font-size: 0.8rem;
    color: #7f8c8d;
    line-height: 1.5;
    margin-bottom: 12px;
}

.features-section {
    margin-bottom: 24px;
}

.section-header {
    display: flex;
    align-items: center;
    font-size: 1.1rem;
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 16px;
}

.plan-features-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.feature-item-sheet {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 14px;
    background: #f9fff9;
    border-radius: 10px;
    border: 1px solid #e8f5e9;
    transition: all 0.2s ease;
}

.feature-item-sheet:hover {
    background: #f1f8f1;
    border-color: #c8e6c9;
    transform: translateX(4px);
}

.feature-icon-wrapper {
    flex-shrink: 0;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: white;
    border-radius: 50%;
    box-shadow: 0 2px 4px rgba(76, 175, 80, 0.15);
}

.feature-text {
    flex: 1;
    font-size: 0.9rem;
    color: #2c3e50;
    line-height: 1.5;
    font-weight: 500;
}

.plan-info-section {
    background: linear-gradient(135deg, #f9fff9 0%, #ffffff 100%);
    border: 1px solid #4CAF50;
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 20px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
}

.info-row:not(:last-child) {
    border-bottom: 1px solid #e8f5e9;
}

.info-label {
    font-size: 0.9rem;
    color: #7f8c8d;
    font-weight: 500;
}

.info-value {
    font-size: 1rem;
    color: #2c3e50;
    font-weight: 600;
}

.price-value {
    font-size: 1.3rem;
    color: #4CAF50;
    font-weight: 700;
    display: flex;
    align-items: baseline;
    gap: 2px;
}

.price-value .currency {
    font-size: 0.9rem;
}

.discount-info .info-value {
    color: #FFC107;
    font-weight: 700;
}

.sheet-action-btn {
    text-transform: none;
    font-weight: 700;
    letter-spacing: 0.3px;
    border-radius: 14px;
    height: 56px !important;
    font-size: 1.05rem;
    box-shadow: 0 4px 12px rgba(76, 175, 80, 0.25) !important;
    transition: all 0.3s ease;
}

.sheet-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(76, 175, 80, 0.35) !important;
}

/* Order Summary */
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

/* Plan header strip */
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
    color: #1a2e1a;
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
    color: #4a7a4e;
    margin-inline-start: 1px;
}

.summary-total-row {
    border-top: 1px solid #d4edda;
}

.summary-coupon-header {
    border-top: 1px solid #d4edda;
    border-radius: 0 0 16px 16px;
}

.header-original-price {
    font-size: 13px;
    color: #888;
    text-decoration: line-through;
    font-weight: 400;
    margin-inline-end: 6px;
}

.coupon-input-area {
    flex-shrink: 0;
    max-width: 200px;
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

.coupon-apply-btn {
    background: var(--main-gradient);
    color: white;
    border: none;
    border-radius: 8px;
    padding: 0 14px;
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

/* Payment Form */
.payment-form {
    margin-top: 24px;
}

.coupon-input-row {
    display: flex;
    gap: 8px;
    align-items: center;
}

.coupon-input {
    flex: 1;
}

.coupon-input :deep(.v-field) {
    border-radius: 10px !important;
    background: white !important;
    box-shadow: none !important;
    border: none !important;
}

.original-price {
    text-decoration: line-through;
    color: #9CA3AF;
    margin-inline-end: 8px;
    font-weight: 400;
    font-size: 0.85em;
}

.form-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 16px;
}

.card-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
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
    padding: 12px;
    background: #f5f5f5;
    border-radius: 8px;
    font-size: 0.85rem;
    color: #7f8c8d;
}

/* Processing Animation */
.processing-card {
    border-radius: 20px !important;
    overflow: hidden;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15) !important;
    transition: background 0.6s ease;
}

/* Step 1: Blue/Cyan - Processing Payment */
.processing-step-0 {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    animation: gradientShift 3s ease infinite;
}

/* Step 2: Purple/Pink - Setting Up Account */
.processing-step-1 {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    animation: gradientShift 3s ease infinite;
}

/* Step 3: Green - Success */
.processing-step-2 {
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    animation: gradientShift 3s ease infinite;
}

@keyframes gradientShift {

    0%,
    100% {
        background-position: 0% 50%;
    }

    50% {
        background-position: 100% 50%;
    }
}

.processing-step {
    min-height: 280px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    animation: fadeInUp 0.6s ease-in-out;
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px) scale(0.95);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

.processing-icon-wrapper {
    width: 120px;
    height: 120px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 24px;
    backdrop-filter: blur(10px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    animation: pulse 2s ease-in-out infinite;
}

@keyframes pulse {

    0%,
    100% {
        transform: scale(1);
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
    }

    50% {
        transform: scale(1.05);
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
    }
}

.processing-icon {
    filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.2));
    animation: iconBounce 2s ease-in-out infinite;
}

@keyframes iconBounce {

    0%,
    100% {
        transform: translateY(0);
    }

    50% {
        transform: translateY(-10px);
    }
}

.processing-title {
    font-weight: 700;
    color: white;
    text-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
    letter-spacing: 0.5px;
}

.processing-subtitle {
    max-width: 350px;
    color: rgba(255, 255, 255, 0.95);
    text-shadow: 0 1px 4px rgba(0, 0, 0, 0.15);
    line-height: 1.6;
    font-weight: 500;
}

.progress-bar-animated {
    background: rgba(255, 255, 255, 0.3) !important;
    backdrop-filter: blur(5px);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

/* Active Subscription Section */

.details-header,
.card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    padding-bottom: 8px;
    border-bottom: 1px solid #f0f0f0;
}

.details-header h3,
.card-header h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 700;
    color: #2d3748;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.detail-item {
    padding: 12px;
    background: #f8faf9;
    border-radius: 12px;
}

.detail-label {
    font-size: 13px;
    color: #718096;
    margin-bottom: 6px;
    font-weight: 600;
}

.detail-value {
    font-size: 16px;
    color: #2d3748;
    font-weight: 700;
}

.detail-value.plan-name {
    color: #10b981;
}

.detail-value.cost {
    color: #3b82f6;
    font-size: 20px;
}

.detail-value.next-payment {
    color: #f59e0b;
}

/* Invoices Section */
.no-invoices {
    text-align: center;
    padding: 40px 20px;
    color: #a0aec0;
}

.no-invoices p {
    margin-top: 12px;
    font-size: 15px;
}

.invoices-list {
    display: flex;
    flex-direction: column;
    gap: 0;
}

.invoice-item {
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 14px 12px;
    background: transparent;
    border-bottom: 1px solid #e5e7eb;
    transition: all 0.2s ease;
}

.invoice-item:hover {
    background: #f9fafb;
}

.invoice-row-1 {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 8px;
    border-bottom: 1px solid #f3f4f6;
    direction: ltr;
}

.invoice-row-2 {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 8px;
    border-bottom: 1px solid #f3f4f6;
    direction: ltr;
}

.invoice-row-3 {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    direction: ltr;
}

.invoice-date {
    font-size: 14px;
    font-weight: 600;
    color: #1f2937;
}

.invoice-number {
    display: flex;
    align-items: center;
    gap: 3px;
    font-size: 12px;
    color: #6b7280;
    font-weight: 500;
}

.invoice-description {
    font-size: 13px;
    color: #6b7280;
    font-weight: 500;
}

.amount-chip {
    font-size: 13px !important;
    height: 28px !important;
    padding: 0 12px !important;
}

.invoice-actions {
    display: flex;
    gap: 6px;
    align-items: center;
}

.action-btn-icon {
    width: 36px !important;
    height: 36px !important;
    border-radius: 8px !important;
    transition: all 0.3s ease;
}

.view-btn {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
    color: white !important;
}

.view-btn:hover {
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
    transform: scale(1.05);
}

.download-btn {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%) !important;
    color: white !important;
}

.download-btn:hover {
    box-shadow: 0 4px 12px rgba(240, 147, 251, 0.4);
    transform: scale(1.05);
}

/* Mobile optimizations */
@media (max-width: 600px) {
    .invoice-item {
        gap: 6px;
        padding: 12px 8px;
    }

    .invoice-row-1,
    .invoice-row-2 {
        gap: 8px;
    }

    .invoice-date {
        font-size: 13px;
    }

    .invoice-number {
        font-size: 11px;
    }

    .invoice-description {
        font-size: 12px;
    }

    .invoice-amount {
        font-size: 15px;
    }

    .action-btn-icon {
        width: 32px !important;
        height: 32px !important;
    }

    .status-chip {
        height: 20px !important;
        font-size: 10px !important;
    }
}

.invoice-date {
    font-size: 14px;
    color: #718096;
    min-width: 120px;
}

.invoice-amount {
    font-size: 16px;
    font-weight: 700;
    color: #2d3748;
    min-width: 80px;
}

.subscription-actions {
    margin-top: 24px;
}

/* CardCom error state */
.cardcom-error-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 32px 28px;
    animation: dialogFadeIn 0.2s ease-out;
}

@keyframes dialogFadeIn {
    from {
        opacity: 0;
        transform: scale(0.95) translateY(10px);
    }

    to {
        opacity: 1;
        transform: scale(1) translateY(0);
    }
}

.cardcom-error-icon {
    font-size: 52px;
    line-height: 1;
    margin-bottom: 16px;
}

.cardcom-error-title {
    font-size: 20px;
    font-weight: 700;
    color: #333;
    margin-bottom: 12px;
}

.cardcom-error-message {
    font-size: 14px;
    color: #666;
    line-height: 1.7;
    margin-bottom: 24px;
    max-width: 320px;
}

.cardcom-error-actions {
    display: flex;
    flex-direction: column;
    gap: 10px;
    width: 100%;
}

.cardcom-btn {
    width: 100%;
    padding: 13px 24px;
    border: none;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    letter-spacing: 0.2px;
    font-family: 'Assistant', sans-serif;
}

.cardcom-btn-accept {
    background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
    color: #fff;
    box-shadow: 0 4px 12px rgba(42, 178, 82, 0.3);
}

.cardcom-btn-accept:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(42, 178, 82, 0.4);
}

.cardcom-btn-cancel {
    background: #f0f0f0;
    color: #666;
}

.cardcom-btn-cancel:hover {
    background: #e0e0e0;
}

/* Mobile responsiveness */
@media (max-width: 600px) {

    .invoice-info {
        flex-wrap: wrap;
        gap: 8px;
    }

    .invoice-date,
    .invoice-amount {
        min-width: auto;
    }
}
</style>
