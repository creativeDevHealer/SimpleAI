<template>
  <div class="sp" dir="rtl">

    <!-- ══ HEADER ══════════════════════════════════════════════════════ -->
    <div class="sp-header">
      <div class="sp-header-left">
        <div class="sp-title-icon">
          <v-icon size="20" color="white">mdi-credit-card-multiple-outline</v-icon>
        </div>
        <div>
          <div class="sp-breadcrumb">
            <span>ניהול</span>
            <v-icon size="13" color="#94a3b8">mdi-chevron-left</v-icon>
            <span class="sp-breadcrumb-active">מנויים</span>
          </div>
          <h1 class="sp-title">ניהול מנויים</h1>
        </div>
      </div>
      <div class="sp-header-right">
        <span v-if="lastUpdated" class="sp-updated">
          <v-icon size="12" color="#94a3b8">mdi-clock-outline</v-icon>
          {{ lastUpdated }}
        </span>
        <button class="sp-refresh-btn" :disabled="loading" @click="loadData">
          <v-icon size="14" :class="{ 'spin': loading }">mdi-refresh</v-icon>
          רענון
        </button>
      </div>
    </div>

    <!-- ══ KPI CARDS ════════════════════════════════════════════════════ -->
    <div class="kpi-row">
      <div v-for="kpi in kpis" :key="kpi.key" class="kpi-card"
        :class="[`kpi-card--${kpi.color}`, { 'kpi-card--active': filterStatus === kpi.filterKey }]"
        @click="toggleFilter(kpi.filterKey)" role="button">
        <div class="kpi-icon-box" :class="`kpi-ic--${kpi.color}`">
          <v-icon size="19" color="white">{{ kpi.icon }}</v-icon>
        </div>
        <div class="kpi-body">
          <div class="kpi-number">{{ kpi.value }}</div>
          <div class="kpi-label">{{ kpi.label }}</div>
        </div>
        <v-icon class="kpi-watermark" size="62" :color="kpi.watermarkColor">{{ kpi.icon }}</v-icon>
      </div>
    </div>

    <!-- ══ BILLING WORKSPACE ══════════════════════════════════════════════ -->
    <div class="sp-board">
      <section class="sp-main-panel">
        <div class="section-toolbar">
          <div class="section-title-stack">
            <span class="section-eyebrow">Billing workspace</span>
            <h2 class="section-title">מנויים לפי ארגון</h2>
          </div>
          <div class="filter-strip">
            <div class="filter-pills">
              <button class="fpill" :class="{ 'fpill--on': !filterStatus }" @click="filterStatus = null">
                הכל <span class="fpill-cnt">{{ countByStatus.total }}</span>
              </button>
              <button v-for="(cfg, key) in visibleStatuses" :key="key" class="fpill"
                :class="{ 'fpill--on': filterStatus === key, [`fpill--${key}`]: true }"
                @click="filterStatus = filterStatus === key ? null : key">
                <span class="fpill-dot" :class="`fdot-${key}`"></span>
                {{ cfg.label }}
                <span class="fpill-cnt">{{ countByStatus[key] ?? 0 }}</span>
              </button>
            </div>
            <div class="search-box" :class="{ 'search-box--focus': searchFocused }">
              <v-icon size="15" color="#98a2b3">mdi-magnify</v-icon>
              <input v-model="search" placeholder="חיפוש לפי ארגון, תוכנית..." class="search-input"
                @focus="searchFocused = true" @blur="searchFocused = false" />
              <button v-if="search" class="search-clear" @click="search = ''">
                <v-icon size="14">mdi-close</v-icon>
              </button>
            </div>
          </div>
        </div>

        <div class="table-shell">
          <v-data-table :headers="headers" :items="filteredSubscriptions" :loading="loading" density="comfortable"
            no-data-text="אין מנויים להצגה" :items-per-page="25" class="sp-table" loading-text="טוען..."
            @click:row="(_, { item }) => openDetails(item)">
            <!-- Org column -->
            <template #item.organization_name="{ item }">
              <div class="tc-org">
                <div class="tc-avatar" :style="{ background: getOrgGradient(item.organization_name) }">
                  {{ getInitials(item.organization_name) }}
                </div>
                <div class="tc-org-info">
                  <span class="tc-org-name">{{ item.organization_name || '—' }}</span>
                  <span v-if="item.invoice_name && item.invoice_name !== item.organization_name" class="tc-org-sub">
                    {{ item.invoice_name }}
                  </span>
                </div>
              </div>
            </template>

            <!-- Plan column -->
            <template #item.plan_name="{ item }">
              <div class="tc-plan">
                <span class="tc-plan-name">{{ item.plan_name }}</span>
                <span class="tc-cycle" :class="item.billing_cycle === 'yearly' ? 'tc-cycle--y' : 'tc-cycle--m'">
                  {{ item.billing_cycle === 'yearly' ? 'שנתי' : 'חודשי' }}
                </span>
              </div>
            </template>

            <!-- Amount column -->
            <template #item.amount="{ item }">
              <span class="tc-amount">{{ item.amount ? `₪${formatAmount(item.amount)}` : '—' }}</span>
            </template>

            <!-- Status column -->
            <template #item.status="{ item }">
              <div class="tc-status" :class="`tc-status--${item.status}`">
                <span class="tc-status-dot"></span>
                {{ statusConfig[item.status]?.label ?? item.status }}
              </div>
            </template>

            <!-- Period column -->
            <template #item.started_at="{ item }">
              <div class="tc-period">
                <span class="tc-date">{{ formatDate(item.started_at) }}</span>
                <v-icon size="11" color="#cbd5e1" class="mx-1">mdi-arrow-left</v-icon>
                <span class="tc-date" :class="{ 'tc-date--warn': isExpiringSoon(item) }">
                  {{ item.expires_at ? formatDate(item.expires_at) : '♾' }}
                </span>
              </div>
            </template>

            <!-- Provider column -->
            <template #item.payment_provider="{ item }">
              <span class="tc-provider">{{ item.payment_provider || 'manual' }}</span>
            </template>

            <!-- Actions column -->
            <template #item.actions="{ item }">
              <v-menu :close-on-content-click="true" location="start" offset="4">
                <template #activator="{ props }">
                  <button class="tc-action-btn" v-bind="props">
                    <v-icon size="16">mdi-dots-horizontal</v-icon>
                  </button>
                </template>
                <div class="actions-menu">
                  <button class="am-item" @click="openDetails(item)">
                    <v-icon size="14">mdi-eye-outline</v-icon> פרטים מלאים
                  </button>
                  <button class="am-item" @click="openChangePlan(item)">
                    <v-icon size="14">mdi-swap-horizontal</v-icon> שינוי תוכנית
                  </button>
                  <div class="am-sep"></div>
                  <button v-if="item.status !== 'frozen'" class="am-item am-item--warn" @click="confirmFreeze(item)">
                    <v-icon size="14">mdi-snowflake</v-icon> הקפא מנוי
                  </button>
                  <button v-else class="am-item am-item--ok" @click="doUnfreeze(item)">
                    <v-icon size="14">mdi-fire</v-icon> בטל הקפאה
                  </button>
                  <div class="am-sep"></div>
                  <button class="am-item am-item--danger" @click="confirmDelete(item)">
                    <v-icon size="14">mdi-delete-outline</v-icon> מחק מנוי
                  </button>
                </div>
              </v-menu>
            </template>
          </v-data-table>
        </div>
      </section>

      <aside class="sp-side-panel">
        <div class="side-topline"></div>
        <div class="side-head">
          <div>
            <span class="side-eyebrow">Overview</span>
            <h3 class="side-title">תמונת חיובים</h3>
          </div>
          <button class="side-icon-btn" :disabled="loading" @click="loadData">
            <v-icon size="15" :class="{ 'spin': loading }">mdi-refresh</v-icon>
          </button>
        </div>

        <div class="side-metric-card">
          <span class="side-label">סך סכומים מוצגים</span>
          <strong>₪{{ formatAmount(displayedAmountTotal) }}</strong>
          <small>{{ filteredSubscriptions.length }} ארגונים בתצוגה</small>
        </div>

        <div class="side-section">
          <div class="side-section-head">
            <span>חידושים קרובים</span>
            <v-icon size="15">mdi-calendar-clock-outline</v-icon>
          </div>
          <button v-for="item in upcomingRenewals" :key="item.id" class="side-row" @click="openDetails(item)">
            <span class="side-row-main">
              <span class="side-row-title">{{ item.organization_name || '—' }}</span>
              <span class="side-row-sub">{{ formatDate(item.expires_at) || 'ללא תאריך' }}</span>
            </span>
            <span class="side-row-pill">₪{{ formatAmount(item.amount) }}</span>
          </button>
          <div v-if="upcomingRenewals.length === 0" class="side-empty">אין חידושים קרובים</div>
        </div>

        <div class="side-section">
          <div class="side-section-head">
            <span>דורש תשומת לב</span>
            <v-icon size="15">mdi-alert-circle-outline</v-icon>
          </div>
          <button v-for="item in attentionItems" :key="item.id" class="side-row side-row--warn"
            @click="openDetails(item)">
            <span class="side-row-main">
              <span class="side-row-title">{{ item.organization_name || '—' }}</span>
              <span class="side-row-sub">{{ statusConfig[item.status]?.label ?? item.status }}</span>
            </span>
            <span class="side-row-dot"></span>
          </button>
          <div v-if="attentionItems.length === 0" class="side-empty side-empty--ok">אין פריטים לטיפול</div>
        </div>
      </aside>
    </div>

    <!-- ══ DETAILS DIALOG ════════════════════════════════════════════════ -->
    <v-dialog v-model="showDetails" max-width="900" scrollable>
      <div class="dlg dlg--details" v-if="selectedSub">
        <!-- Banner -->
        <div class="dlg-banner" :style="{ background: getOrgGradient(selectedSub.organization_name) }">
          <div class="dlg-banner-avatar">{{ getInitials(selectedSub.organization_name) }}</div>
          <div class="dlg-banner-info">
            <div class="dlg-banner-org">{{ selectedSub.organization_name || '—' }}</div>
            <div class="dlg-banner-plan">{{ selectedSub.plan_name }} · {{ selectedSub.billing_cycle === 'yearly' ?
              'שנתי' :
              'חודשי' }}</div>
          </div>
          <div class="tc-status ms-auto me-3" :class="`tc-status--${selectedSub.status}`"
            style="background:rgba(255,255,255,.2);color:#fff;">
            <span class="tc-status-dot" style="background:#fff"></span>
            {{ statusConfig[selectedSub.status]?.label ?? selectedSub.status }}
          </div>
          <button class="dlg-close" @click="showDetails = false">
            <v-icon size="18" color="rgba(255,255,255,.8)">mdi-close</v-icon>
          </button>
        </div>

        <!-- Body -->
        <div class="dlg-body pb-0">
          <!-- Current subscription details grid (always shown) -->
          <div class="detail-grid mb-4">
            <div class="dg-item">
              <span class="dg-label">ארגון</span>
              <span class="dg-value">{{ selectedSub.organization_name || '—' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">שם חשבונית</span>
              <span class="dg-value">{{ selectedSub.invoice_name || '—' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">תוכנית</span>
              <span class="dg-value dg-value--bold">{{ selectedSub.plan_name }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">מחזור חיוב</span>
              <span class="dg-value">{{ selectedSub.billing_cycle === 'yearly' ? 'שנתי' : 'חודשי' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">סכום</span>
              <span class="dg-value dg-value--amount">{{ selectedSub.amount ? `₪${formatAmount(selectedSub.amount)}` :
                '—'
                }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">ספק תשלום</span>
              <span class="dg-value">{{ selectedSub.payment_provider || '—' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">תחילת מנוי</span>
              <span class="dg-value">{{ formatDate(selectedSub.started_at) || '—' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">סיום / חידוש</span>
              <span class="dg-value" :class="{ 'dg-value--warn': isExpiringSoon(selectedSub) }">
                {{ selectedSub.expires_at ? formatDate(selectedSub.expires_at) : 'ללא תוקף' }}
              </span>
            </div>
            <div v-if="selectedSub.cancelled_at" class="dg-item">
              <span class="dg-label">בוטל בתאריך</span>
              <span class="dg-value dg-value--danger">{{ formatDate(selectedSub.cancelled_at) }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">אסמכתא</span>
              <span class="dg-value dg-value--mono">{{ selectedSub.payment_reference || '—' }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">נוצר</span>
              <span class="dg-value">{{ formatDate(selectedSub.created_at) }}</span>
            </div>
            <div class="dg-item">
              <span class="dg-label">מזהה</span>
              <span class="dg-value dg-value--mono">#{{ selectedSub.id }}</span>
            </div>
          </div>

          <!-- Tabs: payment history + subscription history -->
          <div class="dlg-tabs">
            <button class="dlg-tab" :class="{ 'dlg-tab--on': detailsTab === 'payments' }"
              @click="detailsTab = 'payments'">
              <v-icon size="14">mdi-receipt-text-outline</v-icon>
              היסטוריית תשלומים
              <span v-if="!loadingInvoices" class="dlg-tab-cnt">{{ invoices.length }}</span>
            </button>
            <button class="dlg-tab" :class="{ 'dlg-tab--on': detailsTab === 'history' }"
              @click="detailsTab = 'history'">
              <v-icon size="14">mdi-history</v-icon>
              היסטוריית מנויים
              <span v-if="!loadingSubHistory" class="dlg-tab-cnt">{{ subHistory.length }}</span>
            </button>
          </div>

          <!-- TAB: payments -->
          <div v-show="detailsTab === 'payments'" class="dlg-tab-body">
            <div v-if="loadingInvoices" class="inv-loading">
              <v-progress-circular indeterminate size="24" color="#6366f1" />
            </div>
            <div v-else-if="invoices.length === 0" class="inv-empty">
              <v-icon size="36" color="#e2e8f0">mdi-receipt-text-remove-outline</v-icon>
              <p>אין היסטוריית תשלומים</p>
            </div>
            <div v-else class="inv-list">
              <div v-for="inv in invoices" :key="inv.id" class="inv-row">
                <div class="inv-row-main">
                  <div class="inv-amount">₪{{ formatAmount(inv.amount) }}</div>
                  <div class="inv-meta">
                    <span class="inv-desc">{{ inv.description || inv.invoice_number || `#${inv.id}` }}</span>
                    <span class="inv-date">{{ formatDate(inv.created_at) }}</span>
                  </div>
                </div>
                <div class="inv-row-side">
                  <span class="inv-status" :class="`inv-status--${(inv.status || '').toLowerCase()}`">
                    {{ invoiceStatusLabel(inv.status) }}
                  </span>
                  <a v-if="inv.invoice_url" :href="inv.invoice_url" target="_blank" class="inv-pdf-link">
                    <v-icon size="13">mdi-open-in-new</v-icon> PDF
                  </a>
                </div>
              </div>
            </div>
          </div>

          <!-- TAB: subscription history -->
          <div v-show="detailsTab === 'history'" class="dlg-tab-body">
            <div v-if="loadingSubHistory" class="inv-loading">
              <v-progress-circular indeterminate size="24" color="#6366f1" />
            </div>
            <div v-else-if="subHistory.length === 0" class="inv-empty">
              <v-icon size="36" color="#e2e8f0">mdi-history</v-icon>
              <p>אין היסטוריית מנויים</p>
            </div>
            <div v-else class="inv-list">
              <div v-for="sub in subHistory" :key="sub.id" class="inv-row">
                <div class="inv-row-main">
                  <div class="inv-amount" style="font-size:13px;min-width:90px">{{ sub.plan_name }}</div>
                  <div class="inv-meta">
                    <span class="inv-desc">
                      {{ formatDate(sub.started_at) }} → {{ sub.expires_at ? formatDate(sub.expires_at) : '♾' }}
                      <span class="tc-cycle ms-1"
                        :class="sub.billing_cycle === 'yearly' ? 'tc-cycle--y' : 'tc-cycle--m'"
                        style="font-size:10px">{{ sub.billing_cycle === 'yearly' ? 'שנתי' : 'חודשי' }}</span>
                    </span>
                    <span class="inv-date">#{{ sub.id }}</span>
                  </div>
                </div>
                <div class="inv-row-side">
                  <div class="tc-status" :class="`tc-status--${sub.status}`" style="font-size:11px;padding:3px 8px">
                    <span class="tc-status-dot"></span>
                    {{ statusConfig[sub.status]?.label ?? sub.status }}
                  </div>
                  <span v-if="sub.amount" class="inv-amount" style="font-size:12px;min-width:unset">₪{{
                    formatAmount(sub.amount) }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Footer actions -->
        <div class="dlg-footer">
          <button class="btn-ghost" @click="showDetails = false">סגור</button>
          <button class="btn-outline-blue" @click="openChangePlanFromDetails">
            <v-icon size="14">mdi-swap-horizontal</v-icon> שנה תוכנית
          </button>
          <button v-if="selectedSub.status !== 'frozen'" class="btn-outline-amber" @click="confirmFreezeFromDetails">
            <v-icon size="14">mdi-snowflake</v-icon> הקפא
          </button>
          <button v-else class="btn-outline-green" @click="doUnfreezeFromDetails" :disabled="saving">
            <v-icon size="14">mdi-fire</v-icon> בטל הקפאה
          </button>
        </div>
      </div>
    </v-dialog>

    <!-- ══ CHANGE PLAN DIALOG ════════════════════════════════════════════ -->
    <v-dialog v-model="showChangePlan" max-width="640">
      <div class="dlg" v-if="selectedSub">
        <div class="dlg-head">
          <div class="dlg-head-icon dlg-head-icon--primary">
            <v-icon size="20" color="white">mdi-swap-horizontal</v-icon>
          </div>
          <div>
            <div class="dlg-head-title">שינוי תוכנית מנוי</div>
            <div class="dlg-head-sub">{{ selectedSub.organization_name }}</div>
          </div>
          <button class="dlg-close ms-auto" @click="showChangePlan = false">
            <v-icon size="16">mdi-close</v-icon>
          </button>
        </div>

        <div class="dlg-body">
          <!-- Current plan indicator -->
          <div class="cp-current">
            <span class="cp-current-label">תוכנית נוכחית:</span>
            <strong>{{ selectedSub.plan_name }}</strong>
            <span class="tc-cycle ms-2" :class="selectedSub.billing_cycle === 'yearly' ? 'tc-cycle--y' : 'tc-cycle--m'">
              {{ selectedSub.billing_cycle === 'yearly' ? 'שנתי' : 'חודשי' }}
            </span>
          </div>

          <!-- Billing toggle -->
          <div class="cp-billing-row">
            <span class="cp-billing-label">מחזור חיוב:</span>
            <div class="cp-billing-toggle">
              <button class="cbt" :class="{ 'cbt--on': cpForm.billing_cycle === 'monthly' }"
                @click="cpForm.billing_cycle = 'monthly'">חודשי</button>
              <button class="cbt" :class="{ 'cbt--on': cpForm.billing_cycle === 'yearly' }"
                @click="cpForm.billing_cycle = 'yearly'">שנתי</button>
            </div>
          </div>

          <!-- Plan cards -->
          <div class="plan-cards">
            <div v-for="plan in plans" :key="plan.id" class="plan-card" :class="{
              'plan-card--sel': cpForm.plan_id === plan.id,
              'plan-card--cur': plan.id === selectedSub.plan_id
            }" @click="cpForm.plan_id = plan.id">
              <div class="pc-check" v-if="cpForm.plan_id === plan.id">
                <v-icon size="14" color="#6366f1">mdi-check</v-icon>
              </div>
              <span v-if="plan.id === selectedSub.plan_id" class="pc-cur-badge">נוכחי</span>
              <div class="pc-name">{{ plan.name }}</div>
              <div class="pc-price">
                ₪{{ formatAmount(cpForm.billing_cycle === 'yearly' ? plan.price_yearly : plan.price_monthly) }}
                <span class="pc-period">{{ cpForm.billing_cycle === 'yearly' ? '/שנה' : '/חודש' }}</span>
              </div>
              <div class="pc-pdfs">
                <v-icon size="11" color="#94a3b8">mdi-file-pdf-box</v-icon>
                {{ plan.monthly_pdf_limit == 0 ? 'ללא הגבלה' : plan.monthly_pdf_limit + ' PDF' }}
              </div>
            </div>
          </div>

          <!-- Custom amount -->
          <div class="cp-amount-row">
            <label class="cp-amount-label">סכום מותאם (₪) — אופציונלי:</label>
            <input v-model="cpForm.amount" type="number" class="cp-amount-input" placeholder="ריק = מחיר ברירת מחדל" />
          </div>
        </div>

        <div class="dlg-footer">
          <button class="btn-ghost" @click="showChangePlan = false">ביטול</button>
          <button class="btn-primary" @click="doChangePlan" :disabled="saving || !cpForm.plan_id">
            {{ saving ? 'שומר...' : 'שמור שינויים' }}
          </button>
        </div>
      </div>
    </v-dialog>

    <!-- ══ FREEZE CONFIRM ════════════════════════════════════════════════ -->
    <v-dialog v-model="showFreezeConfirm" max-width="420">
      <div class="dlg" v-if="selectedSub">
        <div class="dlg-head">
          <div class="dlg-head-icon dlg-head-icon--amber">
            <v-icon size="20" color="white">mdi-snowflake</v-icon>
          </div>
          <div class="dlg-head-title">הקפאת מנוי</div>
          <button class="dlg-close ms-auto" @click="showFreezeConfirm = false"><v-icon
              size="16">mdi-close</v-icon></button>
        </div>
        <div class="dlg-body">
          <p class="dlg-confirm-text">להקפיא את המנוי של <strong>{{ selectedSub.organization_name }}</strong>?</p>
          <div class="dlg-info-box">
            <v-icon size="14" color="#92400e">mdi-information-outline</v-icon>
            המנוי יסומן כמוקפא ולא יחודש אוטומטית. ניתן לבטל הקפאה בכל עת.
          </div>
        </div>
        <div class="dlg-footer">
          <button class="btn-ghost" @click="showFreezeConfirm = false">ביטול</button>
          <button class="btn-amber" @click="doFreeze" :disabled="saving">
            {{ saving ? 'מקפיא...' : 'הקפא מנוי' }}
          </button>
        </div>
      </div>
    </v-dialog>

    <!-- ══ DELETE CONFIRM ════════════════════════════════════════════════ -->
    <v-dialog v-model="showDeleteConfirm" max-width="420">
      <div class="dlg" v-if="selectedSub">
        <div class="dlg-head">
          <div class="dlg-head-icon dlg-head-icon--red">
            <v-icon size="20" color="white">mdi-delete-outline</v-icon>
          </div>
          <div class="dlg-head-title">מחיקת מנוי</div>
          <button class="dlg-close ms-auto" @click="showDeleteConfirm = false"><v-icon
              size="16">mdi-close</v-icon></button>
        </div>
        <div class="dlg-body">
          <p class="dlg-confirm-text">למחוק את המנוי של <strong>{{ selectedSub.organization_name }}</strong>?</p>
          <div class="dlg-danger-box">
            <v-icon size="14" color="#991b1b">mdi-alert-circle-outline</v-icon>
            פעולה זו אינה ניתנת לביטול.
          </div>
        </div>
        <div class="dlg-footer">
          <button class="btn-ghost" @click="showDeleteConfirm = false">ביטול</button>
          <button class="btn-red" @click="doDelete" :disabled="saving">
            {{ saving ? 'מוחק...' : 'מחק לצמיתות' }}
          </button>
        </div>
      </div>
    </v-dialog>

  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'

const { showSnackbar } = useSnackbar()

// ── Data ─────────────────────────────────────────────────────────────────────
const subscriptions = ref([])
const plans = ref([])
const invoices = ref([])
const subHistory = ref([])
const loading = ref(false)
const loadingInvoices = ref(false)
const loadingSubHistory = ref(false)
const saving = ref(false)
const lastUpdated = ref('')
const searchFocused = ref(false)
const detailsTab = ref('payments')

// ── Filters ───────────────────────────────────────────────────────────────────
const search = ref('')
const filterStatus = ref(null)

// ── Dialogs ───────────────────────────────────────────────────────────────────
const showDetails = ref(false)
const showChangePlan = ref(false)
const showFreezeConfirm = ref(false)
const showDeleteConfirm = ref(false)
const selectedSub = ref(null)
const cpForm = ref({ plan_id: null, billing_cycle: 'monthly', amount: '' })

// ── Status config ─────────────────────────────────────────────────────────────
const statusConfig = {
  active: { label: 'פעיל' },
  frozen: { label: 'מוקפא' },
  non_renewing: { label: 'לא מתחדש' },
  payment_failed: { label: 'כשל תשלום' },
  cancelled: { label: 'מבוטל' },
  expired: { label: 'פג תוקף' },
  completed: { label: 'הסתיים' },
}

// ── Table headers ─────────────────────────────────────────────────────────────
const headers = [
  { title: 'ארגון', value: 'organization_name', minWidth: '180px' },
  { title: 'תוכנית', value: 'plan_name', minWidth: '140px' },
  { title: 'סכום', value: 'amount', align: 'center', width: '95px' },
  { title: 'סטטוס', value: 'status', align: 'center', width: '130px' },
  { title: 'תקופה', value: 'started_at', minWidth: '165px' },
  { title: 'ספק', value: 'payment_provider', align: 'center', width: '100px' },
  { title: '', value: 'actions', align: 'center', sortable: false, width: '56px' },
]

// ── Computed ──────────────────────────────────────────────────────────────────
const searchFiltered = computed(() => {
  if (!search.value) return subscriptions.value
  const q = search.value.toLowerCase()
  return subscriptions.value.filter(s =>
    (s.organization_name || '').toLowerCase().includes(q) ||
    (s.invoice_name || '').toLowerCase().includes(q) ||
    (s.plan_name || '').toLowerCase().includes(q)
  )
})

const filteredSubscriptions = computed(() => {
  if (!filterStatus.value) return searchFiltered.value
  if (filterStatus.value === 'issues') {
    return searchFiltered.value.filter(s => ['payment_failed', 'cancelled', 'expired'].includes(s.status))
  }
  return searchFiltered.value.filter(s => s.status === filterStatus.value)
})

const countByStatus = computed(() => {
  const out = { total: searchFiltered.value.length }
  for (const key of Object.keys(statusConfig)) {
    out[key] = searchFiltered.value.filter(s => s.status === key).length
  }
  return out
})

const visibleStatuses = computed(() => {
  const out = {}
  for (const [k, v] of Object.entries(statusConfig)) {
    if ((countByStatus.value[k] ?? 0) > 0) out[k] = v
  }
  return out
})

const kpis = computed(() => [
  {
    key: 'total', label: 'סה"כ מנויים', icon: 'mdi-credit-card-multiple-outline', color: 'indigo',
    filterKey: null, watermarkColor: '#818cf8',
    value: subscriptions.value.length,
  },
  {
    key: 'active', label: 'פעילים', icon: 'mdi-check-circle-outline', color: 'green',
    filterKey: 'active', watermarkColor: '#34d399',
    value: subscriptions.value.filter(s => s.status === 'active').length,
  },
  {
    key: 'frozen', label: 'מוקפאים', icon: 'mdi-snowflake', color: 'blue',
    filterKey: 'frozen', watermarkColor: '#60a5fa',
    value: subscriptions.value.filter(s => s.status === 'frozen').length,
  },
  {
    key: 'issues', label: 'בעיות', icon: 'mdi-alert-circle-outline', color: 'red',
    filterKey: 'issues', watermarkColor: '#f87171',
    value: subscriptions.value.filter(s => ['payment_failed', 'cancelled', 'expired'].includes(s.status)).length,
  },
])

const displayedAmountTotal = computed(() =>
  filteredSubscriptions.value.reduce((sum, item) => sum + Number(item.amount || 0), 0)
)

const upcomingRenewals = computed(() =>
  filteredSubscriptions.value
    .filter(item => item.expires_at && ['active', 'non_renewing'].includes(item.status))
    .slice()
    .sort((a, b) => new Date(a.expires_at) - new Date(b.expires_at))
    .slice(0, 4)
)

const attentionItems = computed(() =>
  filteredSubscriptions.value
    .filter(item => ['payment_failed', 'cancelled', 'expired'].includes(item.status))
    .slice(0, 4)
)

// ── Load ──────────────────────────────────────────────────────────────────────
const loadData = async () => {
  loading.value = true
  try {
    const [subsRes, plansRes] = await Promise.all([
      fetchApi('api/subscriptions', { method: 'GET', params: { latest_per_org: 1 } }),
      fetchApi('api/plans', { method: 'GET' }),
    ])
    subscriptions.value = subsRes.data || []
    plans.value = plansRes.data || []
    const now = new Date()
    lastUpdated.value = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`
  } catch (err) {
    console.error('Failed to load data:', err)
    showSnackbar('שגיאה בטעינת נתונים', 'error')
  } finally {
    loading.value = false
  }
}
onMounted(loadData)

// ── Filter toggle ─────────────────────────────────────────────────────────────
const toggleFilter = (key) => { filterStatus.value = filterStatus.value === key ? null : key }

// ── Details ───────────────────────────────────────────────────────────────────
const openDetails = async (item) => {
  selectedSub.value = item
  showDetails.value = true
  detailsTab.value = 'payments'
  invoices.value = []
  subHistory.value = []
  loadingInvoices.value = true
  loadingSubHistory.value = true
  try {
    const [invRes, histRes] = await Promise.all([
      fetchApi(`api/subscriptions/${item.id}/invoices`, { method: 'GET' }),
      fetchApi(`api/subscriptions/${item.id}/org-history`, { method: 'GET' }),
    ])
    invoices.value = invRes.data || []
    subHistory.value = histRes.data || []
  } catch (err) {
    console.error('Failed to load details:', err)
  } finally {
    loadingInvoices.value = false
    loadingSubHistory.value = false
  }
}

// ── Change plan ───────────────────────────────────────────────────────────────
const openChangePlan = (item) => {
  selectedSub.value = item
  cpForm.value = { plan_id: item.plan_id || null, billing_cycle: item.billing_cycle || 'monthly', amount: '' }
  showChangePlan.value = true
}
const openChangePlanFromDetails = () => { showDetails.value = false; openChangePlan(selectedSub.value) }

const doChangePlan = async () => {
  if (!cpForm.value.plan_id) return
  saving.value = true
  try {
    const res = await fetchApi(`api/subscriptions/${selectedSub.value.id}/change-plan`, {
      method: 'POST',
      data: {
        plan_id: cpForm.value.plan_id,
        billing_cycle: cpForm.value.billing_cycle,
        amount: cpForm.value.amount !== '' ? Number(cpForm.value.amount) : null,
      },
    })
    if (res?.status === true) {
      showSnackbar(res.message || 'התוכנית שונתה בהצלחה', 'success')
      showChangePlan.value = false
      await loadData()
    } else { showSnackbar(res?.message || 'שגיאה בשינוי התוכנית', 'error') }
  } catch { showSnackbar('שגיאה בשינוי התוכנית', 'error') }
  finally { saving.value = false }
}

// ── Freeze ────────────────────────────────────────────────────────────────────
const confirmFreeze = (item) => { selectedSub.value = item; showFreezeConfirm.value = true }
const confirmFreezeFromDetails = () => { showDetails.value = false; showFreezeConfirm.value = true }

const doFreeze = async () => {
  saving.value = true
  try {
    const res = await fetchApi(`api/subscriptions/${selectedSub.value.id}/freeze`, { method: 'POST' })
    if (res?.status === true) {
      showSnackbar('המנוי הוקפא בהצלחה', 'success')
      showFreezeConfirm.value = false
      await loadData()
    } else { showSnackbar(res?.message || 'שגיאה בהקפאת המנוי', 'error') }
  } catch { showSnackbar('שגיאה בהקפאת המנוי', 'error') }
  finally { saving.value = false }
}

const doUnfreeze = async (item) => {
  selectedSub.value = item
  saving.value = true
  try {
    const res = await fetchApi(`api/subscriptions/${item.id}/unfreeze`, { method: 'POST' })
    if (res?.status === true) {
      showSnackbar('הקפאת המנוי בוטלה בהצלחה', 'success')
      await loadData()
    } else { showSnackbar(res?.message || 'שגיאה בביטול ההקפאה', 'error') }
  } catch { showSnackbar('שגיאה בביטול ההקפאה', 'error') }
  finally { saving.value = false }
}
const doUnfreezeFromDetails = async () => { await doUnfreeze(selectedSub.value); showDetails.value = false }

// ── Delete ────────────────────────────────────────────────────────────────────
const confirmDelete = (item) => { selectedSub.value = item; showDeleteConfirm.value = true }

const doDelete = async () => {
  saving.value = true
  try {
    const res = await fetchApi(`api/subscriptions/${selectedSub.value.id}`, { method: 'DELETE' })
    if (res?.status === true) {
      showSnackbar('המנוי נמחק בהצלחה', 'success')
      showDeleteConfirm.value = false
      await loadData()
    } else { showSnackbar(res?.message || 'שגיאה במחיקת המנוי', 'error') }
  } catch { showSnackbar('שגיאה במחיקת המנוי', 'error') }
  finally { saving.value = false }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
const orgGradients = [
  'linear-gradient(135deg,#6366f1,#8b5cf6)',
  'linear-gradient(135deg,#3b82f6,#06b6d4)',
  'linear-gradient(135deg,#10b981,#14b8a6)',
  'linear-gradient(135deg,#f59e0b,#ef4444)',
  'linear-gradient(135deg,#ec4899,#8b5cf6)',
  'linear-gradient(135deg,#14b8a6,#06b6d4)',
  'linear-gradient(135deg,#f97316,#ec4899)',
]
const getOrgGradient = (name) => {
  if (!name) return 'linear-gradient(135deg,#94a3b8,#64748b)'
  return orgGradients[name.charCodeAt(0) % orgGradients.length]
}
const getInitials = (name) => {
  if (!name) return '?'
  const w = name.trim().split(/\s+/)
  return w.length === 1 ? w[0].substring(0, 2).toUpperCase() : (w[0][0] + w[1][0]).toUpperCase()
}
const isExpiringSoon = (item) => {
  if (!item?.expires_at) return false
  return (new Date(item.expires_at) - new Date()) / 86400000 <= 7
}
const formatAmount = (val) => {
  if (!val && val !== 0) return '0'
  return Number(val).toLocaleString('he-IL', { maximumFractionDigits: 2 })
}
const formatDate = (d) => {
  if (!d) return ''
  try {
    const dt = new Date(d)
    if (isNaN(dt.getTime())) return ''
    return `${String(dt.getDate()).padStart(2, '0')}.${String(dt.getMonth() + 1).padStart(2, '0')}.${dt.getFullYear()}`
  } catch { return '' }
}
const invoiceStatusLabel = (s) => {
  const m = { completed: 'שולם', paid: 'שולם', pending: 'ממתין', failed: 'נכשל', refunded: 'הוחזר' }
  return m[s?.toLowerCase()] ?? s
}
</script>

<!-- Global CSS vars — must be outside scoped so teleported overlays (v-dialog, v-menu) can inherit them -->
<style>
:root {
  --c-bg: #f6f7fb;
  --c-surface: #ffffff;
  --c-surface-soft: #fbfcff;
  --c-border: #e4e7ec;
  --c-border-strong: #d0d5dd;
  --c-text1: #101828;
  --c-text2: #475467;
  --c-text3: #98a2b3;
  --c-primary: #4f46e5;
  --c-primary2: #2563eb;
  --c-success: #039855;
  --c-warning: #dc6803;
  --c-error: #d92d20;
  --c-info: #0b6bcb;
  --c-accent: #0f766e;
  --shadow-sm: 0 1px 2px rgba(16, 24, 40, .05);
  --shadow-md: 0 8px 24px rgba(16, 24, 40, .08);
  --shadow-lg: 0 24px 64px rgba(16, 24, 40, .16);
  --r-sm: 10px;
  --r-md: 14px;
  --r-lg: 18px;
  --r-xl: 22px;
}
</style>

<style scoped>
/* ═══════════════════════════════════════════════════════
   PAGE SHELL
═══════════════════════════════════════════════════════ */
.sp {
  padding: 0;
  min-height: 100%;
  direction: rtl;
}

/* ═══════════════════════════════════════════════════════
   HEADER
═══════════════════════════════════════════════════════ */
.sp-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 24px;
}

.sp-header-left {
  display: flex;
  align-items: center;
  gap: 14px;
}

.sp-header-right {
  display: flex;
  align-items: center;
  gap: 10px;
}

.sp-title-icon {
  width: 44px;
  height: 44px;
  border-radius: 13px;
  flex-shrink: 0;
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 6px 18px rgba(99, 102, 241, .38);
}

.sp-breadcrumb {
  display: flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 3px;
  font-size: 11.5px;
  color: var(--c-text3);
}

.sp-breadcrumb-active {
  color: var(--c-primary);
  font-weight: 600;
}

.sp-title {
  font-size: 22px;
  font-weight: 800;
  color: var(--c-text1);
  margin: 0;
}

.sp-updated {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  color: var(--c-text3);
}

.sp-refresh-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 8px 16px;
  border-radius: var(--r-sm);
  font-size: 13px;
  font-weight: 600;
  background: var(--c-surface);
  color: var(--c-text2);
  border: 1.5px solid var(--c-border);
  cursor: pointer;
  transition: all .15s ease;
  font-family: inherit;
}

.sp-refresh-btn:hover {
  border-color: var(--c-primary);
  color: var(--c-primary);
  background: #f5f3ff;
}

.sp-refresh-btn:disabled {
  opacity: .55;
  cursor: default;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.spin {
  animation: spin .7s linear infinite;
}

/* ═══════════════════════════════════════════════════════
   KPI CARDS
═══════════════════════════════════════════════════════ */
.kpi-row {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin-bottom: 22px;
}

.kpi-card {
  background: var(--c-surface);
  border-radius: var(--r-lg);
  padding: 20px;
  box-shadow: var(--shadow-sm);
  display: flex;
  align-items: flex-start;
  gap: 14px;
  cursor: pointer;
  transition: transform .18s ease, box-shadow .18s ease;
  position: relative;
  overflow: hidden;
  border: 1.5px solid transparent;
  user-select: none;
}

.kpi-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--shadow-md);
}

.kpi-card--active {
  border-color: var(--c-primary);
  box-shadow: 0 0 0 3px rgba(99, 102, 241, .12), var(--shadow-sm);
}

.kpi-icon-box {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.kpi-ic--indigo {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  box-shadow: 0 4px 12px rgba(99, 102, 241, .38);
}

.kpi-ic--green {
  background: linear-gradient(135deg, #10b981, #059669);
  box-shadow: 0 4px 12px rgba(16, 185, 129, .38);
}

.kpi-ic--blue {
  background: linear-gradient(135deg, #3b82f6, #2563eb);
  box-shadow: 0 4px 12px rgba(59, 130, 246, .38);
}

.kpi-ic--red {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  box-shadow: 0 4px 12px rgba(239, 68, 68, .38);
}

.kpi-body {
  flex: 1;
  z-index: 1;
}

.kpi-number {
  font-size: 32px;
  font-weight: 800;
  color: var(--c-text1);
  line-height: 1;
}

.kpi-label {
  font-size: 12px;
  color: var(--c-text3);
  font-weight: 500;
  margin-top: 5px;
}

.kpi-watermark {
  position: absolute;
  left: -10px;
  bottom: -10px;
  opacity: .07;
  pointer-events: none;
}

/* ═══════════════════════════════════════════════════════
   FILTER STRIP
═══════════════════════════════════════════════════════ */
.filter-strip {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
  flex-wrap: wrap;
}

.filter-pills {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.fpill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 13px;
  border-radius: 20px;
  cursor: pointer;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 500;
  border: 1.5px solid var(--c-border);
  background: var(--c-surface);
  color: var(--c-text2);
  transition: all .14s ease;
}

.fpill:hover {
  border-color: #a5b4fc;
  color: var(--c-primary);
}

.fpill--on {
  background: var(--c-primary);
  color: #fff;
  border-color: var(--c-primary);
  box-shadow: 0 2px 8px rgba(99, 102, 241, .35);
}

.fpill--on .fpill-cnt {
  background: rgba(255, 255, 255, .25);
  color: #fff;
}

.fpill-cnt {
  background: #f1f5f9;
  color: var(--c-text3);
  border-radius: 10px;
  padding: 1px 7px;
  font-size: 11px;
  font-weight: 700;
}

.fpill-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--c-text3);
}

.fdot-active {
  background: var(--c-success);
}

.fdot-frozen {
  background: var(--c-info);
}

.fdot-non_renewing {
  background: var(--c-warning);
}

.fdot-payment_failed {
  background: var(--c-error);
  animation: blink 1.4s infinite;
}

.fdot-cancelled,
.fdot-expired {
  background: var(--c-text3);
}

@keyframes blink {

  0%,
  100% {
    opacity: 1
  }

  50% {
    opacity: .35
  }
}

.search-box {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--c-surface);
  border: 1.5px solid var(--c-border);
  border-radius: var(--r-sm);
  padding: 8px 13px;
  min-width: 240px;
  transition: border-color .15s;
}

.search-box--focus {
  border-color: var(--c-primary);
  box-shadow: 0 0 0 3px rgba(99, 102, 241, .1);
}

.search-input {
  border: none;
  outline: none;
  font-size: 13px;
  flex: 1;
  color: var(--c-text1);
  background: transparent;
  font-family: inherit;
}

.search-input::placeholder {
  color: var(--c-text3);
}

.search-clear {
  background: none;
  border: none;
  cursor: pointer;
  color: var(--c-text3);
  display: flex;
  padding: 0;
  transition: color .12s;
}

.search-clear:hover {
  color: var(--c-text2);
}

/* ═══════════════════════════════════════════════════════
   TABLE
═══════════════════════════════════════════════════════ */
.table-shell {
  background: var(--c-surface);
  border-radius: var(--r-lg);
  box-shadow: var(--shadow-sm);
  border: 1px solid var(--c-border);
  overflow: hidden;
}

.sp-table {
  direction: rtl;
}

/* Header */
:deep(.v-table__wrapper thead th) {
  font-size: 10.5px !important;
  font-weight: 700 !important;
  text-transform: uppercase !important;
  letter-spacing: .8px !important;
  color: var(--c-text3) !important;
  background: #f8fafc !important;
  padding: 11px 16px !important;
  border-bottom: 1px solid var(--c-border) !important;
  white-space: nowrap;
}

/* Rows */
:deep(.v-table__wrapper tbody tr) {
  border-right: 3px solid transparent;
  transition: background .1s ease, border-color .1s ease;
  cursor: pointer;
}

:deep(.v-table__wrapper tbody tr:hover) {
  background: #f8f9ff !important;
  border-right-color: var(--c-primary) !important;
}

:deep(.v-table__wrapper tbody td) {
  padding: 0 16px !important;
  height: 68px !important;
  border-bottom: 1px solid #f8fafc !important;
  vertical-align: middle !important;
}

:deep(.v-table__wrapper tbody tr:last-child td) {
  border-bottom: none !important;
}

/* ── Table cells ── */
.tc-org {
  display: flex;
  align-items: center;
  gap: 10px;
}

.tc-avatar {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: -.3px;
}

.tc-org-info {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.tc-org-name {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--c-text1);
}

.tc-org-sub {
  font-size: 11px;
  color: var(--c-text3);
}

.tc-plan {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.tc-plan-name {
  font-size: 13px;
  font-weight: 600;
  color: var(--c-text1);
}

.tc-cycle {
  display: inline-block;
  font-size: 10.5px;
  font-weight: 600;
  padding: 2px 8px;
  border-radius: 10px;
}

.tc-cycle--y {
  background: #f3e8ff;
  color: #7c3aed;
}

.tc-cycle--m {
  background: #ccfbf1;
  color: #0f766e;
}

.tc-amount {
  font-size: 14.5px;
  font-weight: 800;
  color: var(--c-primary);
  letter-spacing: -.3px;
}

/* Status pill */
.tc-status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 20px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.tc-status-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
}

.tc-status--active {
  background: #d1fae5;
  color: #065f46;
}

.tc-status--active .tc-status-dot {
  background: #10b981;
}

.tc-status--frozen {
  background: #dbeafe;
  color: #1e40af;
}

.tc-status--frozen .tc-status-dot {
  background: #3b82f6;
}

.tc-status--non_renewing {
  background: #fef3c7;
  color: #92400e;
}

.tc-status--non_renewing .tc-status-dot {
  background: #f59e0b;
}

.tc-status--payment_failed {
  background: #fee2e2;
  color: #991b1b;
}

.tc-status--payment_failed .tc-status-dot {
  background: #ef4444;
  animation: blink 1.4s infinite;
}

.tc-status--cancelled {
  background: #f1f5f9;
  color: #475569;
}

.tc-status--cancelled .tc-status-dot {
  background: #94a3b8;
}

.tc-status--expired,
.tc-status--completed {
  background: #f1f5f9;
  color: #64748b;
}

.tc-status--expired .tc-status-dot,
.tc-status--completed .tc-status-dot {
  background: #94a3b8;
}

.tc-period {
  display: flex;
  align-items: center;
  font-size: 12px;
  color: var(--c-text2);
  gap: 2px;
  white-space: nowrap;
}

.tc-date--warn {
  color: var(--c-warning);
  font-weight: 700;
}

.tc-provider {
  font-size: 11.5px;
  color: var(--c-text3);
  background: #f1f5f9;
  border-radius: 6px;
  padding: 3px 8px;
  font-weight: 500;
}

/* Action button */
.tc-action-btn {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  background: #f8fafc;
  border: 1.5px solid var(--c-border);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  color: var(--c-text2);
  transition: all .13s ease;
}

.tc-action-btn:hover {
  background: #eef2ff;
  border-color: var(--c-primary);
  color: var(--c-primary);
}

/* Actions dropdown */
.actions-menu {
  background: var(--c-surface);
  border-radius: var(--r-md);
  padding: 6px;
  box-shadow: var(--shadow-lg), 0 0 0 1px rgba(0, 0, 0, .04);
  min-width: 182px;
}

.am-item {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  padding: 9px 12px;
  border-radius: var(--r-sm);
  background: none;
  border: none;
  cursor: pointer;
  font-size: 13px;
  font-weight: 500;
  color: var(--c-text1);
  font-family: inherit;
  text-align: right;
  transition: background .1s ease;
}

.am-item:hover {
  background: #f8fafc;
}

.am-item--warn {
  color: #d97706;
}

.am-item--warn:hover {
  background: #fffbeb;
}

.am-item--ok {
  color: #059669;
}

.am-item--ok:hover {
  background: #f0fdf4;
}

.am-item--danger {
  color: var(--c-error);
}

.am-item--danger:hover {
  background: #fff5f5;
}

.am-sep {
  height: 1px;
  background: var(--c-border);
  margin: 4px 0;
}

/* ═══════════════════════════════════════════════════════
   DIALOGS — shared base
═══════════════════════════════════════════════════════ */
.dlg {
  background: var(--c-surface);
  border-radius: var(--r-xl);
  overflow: hidden;
  direction: rtl;
}

.dlg-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 20px 22px 16px;
  border-bottom: 1px solid var(--c-border);
}

.dlg-head-icon {
  width: 40px;
  height: 40px;
  border-radius: 11px;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.dlg-head-icon--primary {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  box-shadow: 0 4px 12px rgba(99, 102, 241, .38);
}

.dlg-head-icon--amber {
  background: linear-gradient(135deg, #f59e0b, #d97706);
  box-shadow: 0 4px 12px rgba(245, 158, 11, .38);
}

.dlg-head-icon--red {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  box-shadow: 0 4px 12px rgba(239, 68, 68, .38);
}

.dlg-head-title {
  font-size: 17px;
  font-weight: 700;
  color: var(--c-text1);
}

.dlg-head-sub {
  font-size: 12px;
  color: var(--c-text3);
  margin-top: 2px;
}

.dlg-close {
  background: #f1f5f9;
  border: none;
  border-radius: 8px;
  width: 30px;
  height: 30px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  color: var(--c-text3);
  transition: all .13s ease;
}

.dlg-close:hover {
  background: #e2e8f0;
  color: var(--c-text1);
}

.dlg-body {
  padding: 20px 22px;
}

.dlg-footer {
  display: flex;
  gap: 8px;
  padding: 14px 22px 18px;
  justify-content: flex-end;
  border-top: 1px solid var(--c-border);
  flex-wrap: wrap;
}

/* Confirm dialogs */
.dlg-confirm-text {
  font-size: 15px;
  color: var(--c-text1);
  margin: 0 0 12px;
}

.dlg-info-box {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  background: #fef3c7;
  border-radius: var(--r-sm);
  padding: 10px 14px;
  font-size: 13px;
  color: #92400e;
}

.dlg-danger-box {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  background: #fef2f2;
  border-radius: var(--r-sm);
  padding: 10px 14px;
  font-size: 13px;
  color: #991b1b;
  border: 1px solid #fecaca;
}

/* ═══════════════════════════════════════════════════════
   DETAILS DIALOG
═══════════════════════════════════════════════════════ */
.dlg--details {
  max-height: 90vh;
  display: flex;
  flex-direction: column;
}

.dlg-banner {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 22px 24px;
  flex-shrink: 0;
  position: relative;
}

.dlg-banner-avatar {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  flex-shrink: 0;
  background: rgba(255, 255, 255, .2);
  backdrop-filter: blur(4px);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  font-weight: 800;
  color: #fff;
  letter-spacing: -.3px;
  border: 2px solid rgba(255, 255, 255, .3);
}

.dlg-banner-org {
  font-size: 17px;
  font-weight: 800;
  color: #fff;
}

.dlg-banner-plan {
  font-size: 12px;
  color: rgba(255, 255, 255, .75);
  margin-top: 2px;
}

.dlg-close.dlg-close-banner {
  background: rgba(255, 255, 255, .15);
  border-radius: 8px;
}

.dlg--details .dlg-body {
  overflow-y: auto;
  flex: 1;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px 20px;
  margin-bottom: 24px;
}

.dg-item {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.dg-label {
  font-size: 10.5px;
  font-weight: 700;
  color: var(--c-text3);
  text-transform: uppercase;
  letter-spacing: .6px;
}

.dg-value {
  font-size: 13.5px;
  color: var(--c-text2);
}

.dg-value--bold {
  color: var(--c-text1);
  font-weight: 700;
}

.dg-value--amount {
  color: var(--c-primary);
  font-weight: 800;
  font-size: 16px;
}

.dg-value--warn {
  color: var(--c-warning);
  font-weight: 700;
}

.dg-value--danger {
  color: var(--c-error);
}

.dg-value--mono {
  font-family: monospace;
  font-size: 12.5px;
  color: var(--c-text3);
}

/* ── Dialog tabs ─────────────────────────── */
.dlg-tabs {
  display: flex;
  gap: 4px;
  border-bottom: 2px solid var(--c-border);
  margin-bottom: 0;
  padding: 0 22px;
  background: #f8fafc;
}

.dlg-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 11px 14px;
  font-size: 13px;
  font-weight: 500;
  color: var(--c-text3);
  background: none;
  border: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -2px;
  cursor: pointer;
  font-family: inherit;
  transition: color .13s;
}

.dlg-tab:hover {
  color: var(--c-text2);
}

.dlg-tab--on {
  color: var(--c-primary);
  border-bottom-color: var(--c-primary);
  font-weight: 600;
}

.dlg-tab-cnt {
  background: var(--c-border);
  color: var(--c-text3);
  border-radius: 10px;
  font-size: 10.5px;
  font-weight: 700;
  padding: 1px 7px;
}

.dlg-tab--on .dlg-tab-cnt {
  background: #eef2ff;
  color: var(--c-primary);
}

.dlg-tab-body {
  padding: 16px 22px 4px;
}

.pb-0 {
  padding-bottom: 0 !important;
}

/* Invoices list */
.inv-section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14px;
}

.inv-section-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 700;
  color: var(--c-text1);
}

.inv-count {
  font-size: 12px;
  color: var(--c-text3);
}

.inv-loading {
  display: flex;
  justify-content: center;
  padding: 24px 0;
}

.inv-empty {
  text-align: center;
  padding: 24px 0;
  color: var(--c-text3);
}

.inv-empty p {
  margin: 8px 0 0;
  font-size: 13px;
}

.inv-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.inv-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  border-radius: var(--r-sm);
  background: #f8fafc;
  border: 1px solid var(--c-border);
  transition: background .1s ease;
}

.inv-row:hover {
  background: #f0f4ff;
}

.inv-row-main {
  display: flex;
  align-items: center;
  gap: 12px;
}

.inv-amount {
  font-size: 14px;
  font-weight: 800;
  color: var(--c-primary);
  min-width: 70px;
}

.inv-meta {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.inv-desc {
  font-size: 12.5px;
  color: var(--c-text1);
  font-weight: 500;
}

.inv-date {
  font-size: 11px;
  color: var(--c-text3);
}

.inv-row-side {
  display: flex;
  align-items: center;
  gap: 8px;
}

.inv-status {
  font-size: 11.5px;
  font-weight: 600;
  padding: 3px 9px;
  border-radius: 12px;
}

.inv-status--completed,
.inv-status--paid {
  background: #d1fae5;
  color: #065f46;
}

.inv-status--pending {
  background: #fef3c7;
  color: #92400e;
}

.inv-status--failed {
  background: #fee2e2;
  color: #991b1b;
}

.inv-status--refunded {
  background: #f1f5f9;
  color: #64748b;
}

.inv-pdf-link {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  font-weight: 600;
  color: var(--c-primary);
  text-decoration: none;
  padding: 3px 8px;
  border-radius: 6px;
  border: 1px solid #c7d2fe;
  transition: all .12s ease;
}

.inv-pdf-link:hover {
  background: #eef2ff;
}

/* ═══════════════════════════════════════════════════════
   CHANGE PLAN DIALOG
═══════════════════════════════════════════════════════ */
.cp-current {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  background: #f8fafc;
  border-radius: var(--r-sm);
  padding: 10px 14px;
  font-size: 13px;
  color: var(--c-text2);
  margin-bottom: 16px;
}

.cp-current-label {
  color: var(--c-text3);
}

.cp-billing-row {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 16px;
}

.cp-billing-label {
  font-size: 13px;
  color: var(--c-text2);
  font-weight: 500;
  white-space: nowrap;
}

.cp-billing-toggle {
  display: flex;
  border-radius: 8px;
  overflow: hidden;
  border: 1.5px solid var(--c-border);
}

.cbt {
  padding: 6px 16px;
  border: none;
  cursor: pointer;
  font-family: inherit;
  font-size: 13px;
  font-weight: 500;
  color: var(--c-text2);
  background: var(--c-surface);
  transition: all .12s ease;
}

.cbt:first-child {
  border-left: 1px solid var(--c-border);
}

.cbt--on {
  background: var(--c-primary);
  color: #fff;
}

.plan-cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
  gap: 10px;
  margin-bottom: 16px;
}

.plan-card {
  border: 2px solid var(--c-border);
  border-radius: var(--r-md);
  padding: 14px 12px;
  cursor: pointer;
  transition: all .15s ease;
  background: var(--c-surface);
  position: relative;
  overflow: hidden;
}

.plan-card:hover {
  border-color: #a5b4fc;
  background: #fafaff;
}

.plan-card--sel {
  border-color: var(--c-primary);
  background: #eef2ff;
  box-shadow: 0 0 0 3px rgba(99, 102, 241, .12);
}

.pc-cur-badge {
  position: absolute;
  top: -1px;
  left: -1px;
  background: var(--c-success);
  color: #fff;
  font-size: 9px;
  font-weight: 700;
  padding: 3px 8px;
  border-radius: 0 0 8px 0;
}

.pc-check {
  position: absolute;
  top: 8px;
  left: 8px;
}

.pc-name {
  font-size: 13px;
  font-weight: 700;
  color: var(--c-text1);
  margin-bottom: 6px;
}

.pc-price {
  font-size: 18px;
  font-weight: 800;
  color: var(--c-primary);
  margin-bottom: 5px;
}

.pc-period {
  font-size: 12px;
  font-weight: 400;
  color: var(--c-text3);
}

.pc-pdfs {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 11.5px;
  color: var(--c-text3);
}

.cp-amount-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.cp-amount-label {
  font-size: 12.5px;
  color: var(--c-text2);
  white-space: nowrap;
}

.cp-amount-input {
  border: 1.5px solid var(--c-border);
  border-radius: var(--r-sm);
  padding: 7px 12px;
  font-size: 13px;
  font-family: inherit;
  color: var(--c-text1);
  background: var(--c-surface);
  width: 160px;
  transition: border-color .12s;
}

.cp-amount-input:focus {
  outline: none;
  border-color: var(--c-primary);
  box-shadow: 0 0 0 3px rgba(99, 102, 241, .1);
}

/* ═══════════════════════════════════════════════════════
   BUTTONS
═══════════════════════════════════════════════════════ */
.btn-ghost,
.btn-primary,
.btn-amber,
.btn-red,
.btn-outline-blue,
.btn-outline-amber,
.btn-outline-green {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 9px 20px;
  border-radius: var(--r-sm);
  font-size: 13.5px;
  font-weight: 600;
  cursor: pointer;
  border: none;
  font-family: inherit;
  transition: all .15s ease;
}

.btn-ghost {
  background: #f1f5f9;
  color: var(--c-text2);
  border: 1.5px solid var(--c-border);
}

.btn-ghost:hover {
  background: #e2e8f0;
}

.btn-primary {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  color: #fff;
  box-shadow: 0 3px 10px rgba(99, 102, 241, .35);
}

.btn-primary:hover {
  opacity: .9;
  transform: translateY(-1px);
}

.btn-primary:disabled {
  opacity: .45;
  cursor: default;
  transform: none;
}

.btn-amber {
  background: linear-gradient(135deg, #f59e0b, #d97706);
  color: #fff;
  box-shadow: 0 3px 10px rgba(245, 158, 11, .35);
}

.btn-amber:hover {
  opacity: .9;
}

.btn-amber:disabled {
  opacity: .45;
  cursor: default;
}

.btn-red {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  color: #fff;
  box-shadow: 0 3px 10px rgba(239, 68, 68, .35);
}

.btn-red:hover {
  opacity: .9;
}

.btn-red:disabled {
  opacity: .45;
  cursor: default;
}

.btn-outline-blue {
  background: #eef2ff;
  color: var(--c-primary);
  border: 1.5px solid #c7d2fe;
}

.btn-outline-blue:hover {
  background: #e0e7ff;
}

.btn-outline-amber {
  background: #fef3c7;
  color: #d97706;
  border: 1.5px solid #fde68a;
}

.btn-outline-amber:hover {
  background: #fef9c3;
}

.btn-outline-green {
  background: #d1fae5;
  color: #059669;
  border: 1.5px solid #a7f3d0;
}

.btn-outline-green:hover {
  background: #bbf7d0;
}

.btn-outline-green:disabled {
  opacity: .45;
  cursor: default;
}

/* Clean admin refinement */
.sp-header {
  margin-bottom: 18px;
}

.sp-title-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: #111827;
  box-shadow: none;
}

.kpi-row {
  gap: 12px;
  margin-bottom: 18px;
}

.kpi-card {
  align-items: center;
  min-height: 94px;
  padding: 18px 18px;
  border: 1px solid #dde3ee;
  box-shadow: none;
}

.kpi-card:hover {
  transform: none;
  border-color: #c7d2fe;
  box-shadow: 0 8px 24px rgba(15, 23, 42, .06);
}

.kpi-card--active {
  border-color: #818cf8;
  box-shadow: inset 0 3px 0 #6366f1;
}

.kpi-icon-box {
  width: 36px;
  height: 36px;
  border-radius: 11px;
  box-shadow: none !important;
}

.kpi-number {
  font-size: 26px;
  letter-spacing: 0;
}

.kpi-label {
  margin-top: 4px;
  color: #64748b;
  font-weight: 600;
}

.kpi-watermark {
  display: none;
}

.filter-strip {
  margin-bottom: 14px;
}

.fpill {
  padding: 6px 12px;
  border-radius: 999px;
  border-color: #dbe3ef;
  box-shadow: none;
}

.fpill--on {
  background: #111827;
  border-color: #111827;
  box-shadow: none;
}

.search-box {
  border-color: #dbe3ef;
  border-radius: 10px;
  box-shadow: none;
}

.search-box--focus {
  border-color: #818cf8;
  box-shadow: 0 0 0 3px rgba(99, 102, 241, .08);
}

.table-shell {
  border-color: #dbe3ef;
  border-radius: 14px;
  box-shadow: none;
}

:deep(.v-table__wrapper thead th) {
  height: 48px !important;
  background: #f8fafc !important;
  color: #64748b !important;
  font-size: 11.5px !important;
  letter-spacing: 0 !important;
  text-transform: none !important;
}

:deep(.v-table__wrapper tbody tr) {
  border-right-width: 2px;
}

:deep(.v-table__wrapper tbody tr:hover) {
  background: #fbfcff !important;
  border-right-color: #6366f1 !important;
}

:deep(.v-table__wrapper tbody td) {
  height: 64px !important;
  border-bottom-color: #eef2f7 !important;
}

.tc-avatar {
  background: #eef2ff !important;
  color: #4338ca;
  border: 1px solid #c7d2fe;
}

.tc-org-name,
.tc-plan-name {
  font-weight: 700;
}

.tc-plan {
  align-items: flex-start;
}

.tc-cycle {
  align-self: flex-start;
  width: fit-content;
  max-width: max-content;
  border-radius: 999px;
}

.tc-cycle--m {
  background: #ecfdf5;
  color: #047857;
}

.tc-cycle--y {
  background: #eef2ff;
  color: #4338ca;
}

.tc-amount {
  color: #4338ca;
}

.tc-status,
.inv-status {
  border-radius: 999px;
}

.tc-provider {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  color: #64748b;
}

.tc-action-btn {
  background: #fff;
  border-color: #dbe3ef;
}

.tc-action-btn:hover {
  background: #f8fafc;
  border-color: #94a3b8;
  color: #111827;
}

.actions-menu {
  border: 1px solid #e2e8f0;
  box-shadow: 0 16px 34px rgba(15, 23, 42, .12);
}

.dlg {
  border: 1px solid rgba(226, 232, 240, .9);
  box-shadow: 0 24px 70px rgba(15, 23, 42, .18);
}

.dlg-head {
  padding: 18px 22px;
  background: #fff;
}

.dlg-head-icon {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  box-shadow: none !important;
}

.dlg-banner {
  background: #fff !important;
  border-bottom: 1px solid #e2e8f0;
  padding: 20px 24px;
}

.dlg-banner-avatar {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: #eef2ff;
  border-color: #c7d2fe;
  color: #4338ca;
  backdrop-filter: none;
}

.dlg-banner-org {
  color: #0f172a;
  font-size: 16px;
}

.dlg-banner-plan {
  color: #64748b;
}

.dlg-banner .tc-status {
  background: #ecfdf5 !important;
  color: #047857 !important;
}

.dlg-banner .tc-status-dot {
  background: #10b981 !important;
}

.dlg-banner .dlg-close {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
}

:deep(.dlg-banner .dlg-close .v-icon) {
  color: #64748b !important;
}

.dlg-body {
  padding: 22px 24px;
}

.detail-grid {
  padding: 16px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #fbfcff;
  gap: 18px 22px;
}

.dg-label {
  letter-spacing: 0;
  text-transform: none;
  color: #94a3b8;
}

.dg-value {
  color: #334155;
}

.dg-value--amount {
  color: #4338ca;
}

.dlg-tabs {
  gap: 8px;
  padding: 8px;
  margin: 0 0 4px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #f8fafc;
}

.dlg-tab {
  flex: 1;
  justify-content: center;
  margin-bottom: 0;
  padding: 10px 14px;
  border: 1px solid transparent;
  border-radius: 10px;
  color: #64748b;
}

.dlg-tab:hover {
  color: #111827;
  background: #fff;
}

.dlg-tab--on {
  color: #111827;
  border-color: #dbe3ef;
  background: #fff;
  box-shadow: 0 2px 8px rgba(15, 23, 42, .05);
}

.dlg-tab-body {
  padding: 14px 0 2px;
}

.inv-list {
  gap: 8px;
}

.inv-row {
  background: #fff;
  border-color: #e2e8f0;
  border-radius: 12px;
}

.inv-row:hover {
  background: #fbfcff;
}

.inv-amount {
  color: #4338ca;
}

.inv-pdf-link {
  color: #4338ca;
  border-color: #c7d2fe;
  background: #fff;
}

.cp-current,
.plan-card {
  border: 1px solid #e2e8f0;
  background: #fbfcff;
}

.plan-card {
  border-width: 1px;
}

.plan-card:hover {
  border-color: #c7d2fe;
  background: #fff;
}

.plan-card--sel {
  border-color: #818cf8;
  background: #fff;
  box-shadow: inset 0 3px 0 #6366f1;
}

.pc-price {
  color: #4338ca;
}

.btn-primary,
.btn-amber,
.btn-red {
  box-shadow: none;
}

.btn-primary {
  background: #111827;
}

.btn-primary:hover,
.btn-amber:hover,
.btn-red:hover {
  transform: none;
}

.btn-outline-blue {
  background: #fff;
  color: #4338ca;
}

.btn-outline-amber {
  background: #fff;
}

.btn-outline-green {
  background: #fff;
}

/* Elevated SaaS admin pass */
.sp {
  color: var(--c-text1);
}

.sp-header {
  padding: 2px 0 4px;
}

.sp-title-icon {
  background: linear-gradient(135deg, #101828 0%, #344054 100%);
  border: 1px solid rgba(255, 255, 255, .14);
}

.sp-breadcrumb-active {
  color: #4f46e5;
}

.sp-refresh-btn {
  background: #fff;
  border: 1px solid #d0d5dd;
  color: #344054;
  box-shadow: var(--shadow-sm);
}

.sp-refresh-btn:hover {
  background: #f9fafb;
  border-color: #98a2b3;
  color: #101828;
}

.kpi-row {
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
}

.kpi-card {
  min-height: 104px;
  padding: 20px;
  border: 1px solid #eaecf0;
  border-radius: 18px;
  background: linear-gradient(180deg, #fff 0%, #fbfcff 100%);
  box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 10px 30px rgba(16, 24, 40, .04);
}

.kpi-card::after {
  content: '';
  position: absolute;
  inset-inline-start: 0;
  top: 18px;
  bottom: 18px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: #4f46e5;
  opacity: .85;
}

.kpi-card--green::after {
  background: #039855;
}

.kpi-card--blue::after {
  background: #1570ef;
}

.kpi-card--red::after {
  background: #d92d20;
}

.kpi-card:hover {
  border-color: #d0d5dd;
  box-shadow: 0 18px 42px rgba(16, 24, 40, .08);
}

.kpi-card--active {
  border-color: #b7c2ff;
  background: linear-gradient(180deg, #fff 0%, #f7f8ff 100%);
  box-shadow: 0 0 0 3px rgba(79, 70, 229, .08), 0 16px 38px rgba(16, 24, 40, .08);
}

.kpi-icon-box {
  width: 38px;
  height: 38px;
  border-radius: 12px;
}

.kpi-ic--indigo {
  background: #4f46e5;
}

.kpi-ic--green {
  background: #039855;
}

.kpi-ic--blue {
  background: #1570ef;
}

.kpi-ic--red {
  background: #d92d20;
}

.kpi-number {
  font-size: 28px;
  color: #101828;
}

.kpi-label {
  color: #667085;
}

.filter-strip {
  align-items: center;
}

.filter-pills {
  gap: 8px;
}

.fpill {
  height: 34px;
  padding: 0 13px;
  border: 1px solid #eaecf0;
  background: #fff;
  color: #475467;
  font-weight: 600;
}

.fpill:hover {
  border-color: #c7d7fe;
  color: #3538cd;
  background: #f8f9ff;
}

.fpill--on {
  background: #101828;
  border-color: #101828;
  color: #fff;
}

.fpill-cnt {
  background: #f2f4f7;
  color: #667085;
}

.search-box {
  height: 38px;
  min-width: 280px;
  border: 1px solid #d0d5dd;
  background: #fff;
  box-shadow: var(--shadow-sm);
}

.search-box--focus {
  border-color: #84adff;
  box-shadow: 0 0 0 4px rgba(47, 110, 231, .12);
}

.table-shell {
  border: 1px solid #eaecf0;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 18px 45px rgba(16, 24, 40, .05);
}

:deep(.v-table) {
  background: transparent !important;
}

:deep(.v-table__wrapper thead th) {
  height: 52px !important;
  background: #fcfcfd !important;
  color: #667085 !important;
  font-weight: 700 !important;
  border-bottom-color: #eaecf0 !important;
}

:deep(.v-table__wrapper tbody tr) {
  border-right: 0;
  box-shadow: inset 0 -1px #f2f4f7;
}

:deep(.v-table__wrapper tbody tr:hover) {
  background: #f9fafb !important;
  box-shadow: inset 3px 0 #4f46e5, inset 0 -1px #eaecf0;
}

:deep(.v-table__wrapper tbody td) {
  height: 70px !important;
  border-bottom: 0 !important;
}

:deep(.v-data-table-footer) {
  border-top: 1px solid #eaecf0;
  background: #fcfcfd;
}

.tc-avatar {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: #eef4ff !important;
  border: 1px solid #c7d7fe;
  color: #3538cd;
  letter-spacing: 0;
}

.tc-org-name {
  color: #101828;
  font-size: 13.5px;
}

.tc-org-sub,
.tc-provider,
.tc-date,
.inv-date {
  color: #98a2b3;
}

.tc-plan-name {
  color: #344054;
}

.tc-cycle {
  padding: 3px 9px;
  border: 1px solid transparent;
  letter-spacing: 0;
}

.tc-cycle--m {
  background: #ecfdf3;
  border-color: #abefc6;
  color: #067647;
}

.tc-cycle--y {
  background: #eef4ff;
  border-color: #c7d7fe;
  color: #3538cd;
}

.tc-amount,
.inv-amount,
.pc-price,
.dg-value--amount {
  color: #3538cd;
  letter-spacing: 0;
}

.tc-status {
  padding: 4px 10px;
  border: 1px solid transparent;
}

.tc-status--active,
.inv-status--completed,
.inv-status--paid {
  background: #ecfdf3;
  border-color: #abefc6;
  color: #067647;
}

.tc-status--frozen {
  background: #eff8ff;
  border-color: #b2ddff;
  color: #175cd3;
}

.tc-status--non_renewing,
.inv-status--pending {
  background: #fffaeb;
  border-color: #fedf89;
  color: #b54708;
}

.tc-status--payment_failed,
.inv-status--failed {
  background: #fef3f2;
  border-color: #fecdca;
  color: #b42318;
}

.tc-status--cancelled,
.tc-status--expired,
.tc-status--completed,
.inv-status--refunded {
  background: #f2f4f7;
  border-color: #eaecf0;
  color: #475467;
}

.tc-provider {
  background: #f9fafb;
  border-color: #eaecf0;
}

.tc-action-btn {
  width: 32px;
  height: 32px;
  background: #fff;
  border: 1px solid #d0d5dd;
}

.tc-action-btn:hover {
  background: #101828;
  border-color: #101828;
  color: #fff;
}

.actions-menu {
  border: 1px solid #eaecf0;
  box-shadow: 0 20px 50px rgba(16, 24, 40, .18);
}

.am-item {
  color: #344054;
}

.dlg {
  border: 1px solid rgba(234, 236, 240, .96);
  border-radius: 22px;
  box-shadow: 0 28px 80px rgba(16, 24, 40, .18);
}

.dlg-head,
.dlg-banner {
  background: #fff !important;
}

.dlg-head {
  border-bottom-color: #eaecf0;
}

.dlg-head-icon--primary {
  background: #4f46e5;
}

.dlg-head-icon--amber {
  background: #dc6803;
}

.dlg-head-icon--red {
  background: #d92d20;
}

.dlg-banner {
  border-bottom: 1px solid #eaecf0;
  position: relative;
}

.dlg-banner::after {
  content: '';
  position: absolute;
  inset-inline-start: 0;
  top: 18px;
  bottom: 18px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: #4f46e5;
}

.dlg-banner-avatar {
  background: #eef4ff !important;
  border: 1px solid #c7d7fe;
  color: #3538cd;
  letter-spacing: 0;
}

.dlg-banner-org {
  color: #101828;
}

.dlg-banner-plan,
.dlg-head-sub {
  color: #667085;
}

.dlg-banner .tc-status--active {
  background: #ecfdf3 !important;
  border-color: #abefc6 !important;
  color: #067647 !important;
}

.dlg-banner .tc-status--frozen {
  background: #eff8ff !important;
  border-color: #b2ddff !important;
  color: #175cd3 !important;
}

.dlg-banner .tc-status--non_renewing {
  background: #fffaeb !important;
  border-color: #fedf89 !important;
  color: #b54708 !important;
}

.dlg-banner .tc-status--payment_failed {
  background: #fef3f2 !important;
  border-color: #fecdca !important;
  color: #b42318 !important;
}

.dlg-banner .tc-status--cancelled,
.dlg-banner .tc-status--expired,
.dlg-banner .tc-status--completed {
  background: #f2f4f7 !important;
  border-color: #eaecf0 !important;
  color: #475467 !important;
}

.dlg-banner .tc-status-dot {
  background: currentColor !important;
}

.dlg-body {
  background: #fff;
}

.detail-grid {
  background: #fcfcfd;
  border-color: #eaecf0;
  border-radius: 16px;
}

.dg-label {
  color: #98a2b3;
  font-weight: 700;
}

.dg-value {
  color: #475467;
}

.dlg-tabs {
  background: #f2f4f7;
  border-color: #eaecf0;
  padding: 6px;
}

.dlg-tab {
  color: #667085;
  font-weight: 700;
}

.dlg-tab--on {
  color: #101828;
  background: #fff;
  border-color: #eaecf0;
  box-shadow: 0 1px 2px rgba(16, 24, 40, .06);
}

.dlg-tab-cnt {
  background: #eaecf0;
  color: #667085;
}

.dlg-tab--on .dlg-tab-cnt {
  background: #eef4ff;
  color: #3538cd;
}

.inv-row {
  background: #fff;
  border-color: #eaecf0;
  border-radius: 14px;
}

.inv-row:hover {
  background: #fcfcfd;
  border-color: #d0d5dd;
}

.inv-pdf-link {
  background: #fff;
  border-color: #c7d7fe;
  color: #3538cd;
}

.cp-current,
.plan-card {
  background: #fcfcfd;
  border-color: #eaecf0;
}

.plan-card {
  border-radius: 16px;
}

.plan-card:hover {
  background: #fff;
  border-color: #c7d7fe;
}

.plan-card--sel {
  border-color: #84adff;
  background: #fff;
  box-shadow: 0 0 0 4px rgba(47, 110, 231, .10), inset 0 3px 0 #4f46e5;
}

.cbt--on,
.btn-primary {
  background: #101828;
  color: #fff;
}

.btn-primary,
.btn-amber,
.btn-red,
.btn-outline-blue,
.btn-outline-amber,
.btn-outline-green,
.btn-ghost {
  border-radius: 10px;
  box-shadow: none;
}

.btn-outline-blue {
  border-color: #c7d7fe;
  color: #3538cd;
}

.btn-outline-amber {
  border-color: #fedf89;
  color: #b54708;
}

.btn-outline-green {
  border-color: #abefc6;
  color: #067647;
}

/* Reference-inspired billing workspace */
.sp-board {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 312px;
  gap: 16px;
  align-items: start;
}

.sp-main-panel,
.sp-side-panel {
  background: #fff;
  border: 1px solid #eaecf0;
  border-radius: 20px;
  box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 18px 42px rgba(16, 24, 40, .045);
  overflow: hidden;
}

.sp-main-panel {
  min-width: 0;
}

.section-toolbar {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 18px 14px;
  border-bottom: 1px solid #eaecf0;
}

.section-title-stack {
  min-width: 160px;
}

.section-eyebrow,
.side-eyebrow {
  display: block;
  margin-bottom: 4px;
  font-size: 11px;
  font-weight: 700;
  color: #667085;
}

.section-title,
.side-title {
  margin: 0;
  color: #101828;
  font-size: 17px;
  font-weight: 800;
}

.section-toolbar .filter-strip {
  flex: 1;
  margin-bottom: 0;
  justify-content: flex-end;
}

.section-toolbar .filter-pills {
  order: 2;
  justify-content: flex-end;
}

.section-toolbar .search-box {
  order: 1;
}

.sp-main-panel .table-shell {
  border: 0;
  border-radius: 0;
  box-shadow: none;
}

.sp-side-panel {
  position: sticky;
  top: 20px;
  background: linear-gradient(180deg, #ffffff 0%, #fbfcff 100%);
}

.side-topline {
  height: 5px;
  background: linear-gradient(90deg, #4f46e5 0%, #0f766e 46%, #f59e0b 100%);
}

.side-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 18px 12px;
}

.side-icon-btn {
  width: 32px;
  height: 32px;
  border-radius: 10px;
  border: 1px solid #d0d5dd;
  background: #fff;
  color: #344054;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

.side-icon-btn:hover {
  border-color: #98a2b3;
  background: #f9fafb;
}

.side-icon-btn:disabled {
  opacity: .55;
  cursor: default;
}

.side-metric-card {
  margin: 0 18px 16px;
  padding: 16px;
  border: 1px solid #d9e8dd;
  border-radius: 16px;
  background: linear-gradient(135deg, #effaf5 0%, #f8fbff 100%);
}

.side-metric-card strong {
  display: block;
  margin-top: 6px;
  font-size: 28px;
  line-height: 1;
  color: #101828;
}

.side-metric-card small {
  display: block;
  margin-top: 7px;
  color: #667085;
  font-size: 12px;
}

.side-label {
  color: #475467;
  font-size: 12px;
  font-weight: 700;
}

.side-section {
  padding: 0 18px 18px;
}

.side-section+.side-section {
  padding-top: 2px;
}

.side-section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 10px;
  color: #101828;
  font-size: 13px;
  font-weight: 800;
}

.side-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  width: 100%;
  min-height: 58px;
  margin-bottom: 8px;
  padding: 11px 12px;
  border: 1px solid #eaecf0;
  border-radius: 14px;
  background: #fff;
  color: inherit;
  text-align: right;
  cursor: pointer;
  font-family: inherit;
  transition: border-color .14s ease, transform .14s ease, box-shadow .14s ease;
}

.side-row:hover {
  transform: translateY(-1px);
  border-color: #c7d7fe;
  box-shadow: 0 10px 24px rgba(16, 24, 40, .07);
}

.side-row-main {
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

.side-row-title {
  color: #101828;
  font-size: 12.5px;
  font-weight: 800;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.side-row-sub {
  color: #98a2b3;
  font-size: 11px;
  font-weight: 600;
}

.side-row-pill {
  flex-shrink: 0;
  padding: 4px 8px;
  border-radius: 999px;
  background: #f2f4f7;
  color: #101828;
  font-size: 11px;
  font-weight: 800;
}

.side-row--warn {
  border-color: #fee4e2;
  background: #fffafa;
}

.side-row-dot {
  flex-shrink: 0;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: #d92d20;
  box-shadow: 0 0 0 4px #fef3f2;
}

.side-empty {
  padding: 14px 12px;
  border: 1px dashed #d0d5dd;
  border-radius: 14px;
  color: #98a2b3;
  font-size: 12px;
  font-weight: 700;
  text-align: center;
}

.side-empty--ok {
  border-color: #abefc6;
  color: #067647;
  background: #f6fef9;
}

/* ═══════════════════════════════════════════════════════
   RESPONSIVE
═══════════════════════════════════════════════════════ */
@media (max-width: 1024px) {
  .kpi-row {
    grid-template-columns: repeat(2, 1fr);
  }

  .sp-board {
    grid-template-columns: 1fr;
  }

  .sp-side-panel {
    position: static;
  }
}

@media (max-width: 640px) {
  .kpi-row {
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
  }

  .filter-strip {
    flex-direction: column;
    align-items: stretch;
  }

  .section-toolbar {
    flex-direction: column;
  }

  .section-toolbar .filter-strip {
    width: 100%;
  }

  .section-toolbar .filter-pills,
  .section-toolbar .search-box {
    order: initial;
  }

  .search-box {
    min-width: unset;
  }

  .detail-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .plan-cards {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>
