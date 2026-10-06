<template>
    <v-container fluid class="adm-page plans-page">

        <!-- Page Header -->
        <div class="adm-header">
            <div class="adm-header-left">
                <div class="adm-title-icon">
                    <v-icon size="20" color="white">mdi-layers-outline</v-icon>
                </div>
                <div>
                    <div class="adm-breadcrumb">
                        <span>ניהול</span>
                        <v-icon size="12" color="#98a2b3">mdi-chevron-left</v-icon>
                        <span class="adm-breadcrumb-current">תוכניות מנוי</span>
                    </div>
                    <h1 class="adm-title">ניהול תוכניות מנוי</h1>
                </div>
            </div>
            <div class="adm-header-right">
                <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="openCreate"
                    class="adm-btn-primary">
                    הוסף תוכנית
                </v-btn>
            </div>
        </div>

        <!-- Plans Table -->
        <div class="adm-table-card">
            <v-data-table :headers="headers" :items="plans" :loading="loading" density="comfortable" disable-sort
                class="adm-table" no-data-text="אין תוכניות להצגה">

                <!-- Name column -->
                <template #item.name="{ item }">
                    <div class="d-flex flex-column" style="gap: 2px;">
                        <span class="font-weight-medium">{{ item.name }}</span>
                        <span v-if="item.name_en" class="text-caption text-medium-emphasis">{{ item.name_en }}</span>
                    </div>
                </template>

                <!-- Slug column -->
                <template #item.slug="{ item }">
                    <code class="slug-badge">{{ item.slug }}</code>
                </template>

                <!-- Prices column -->
                <template #item.price_monthly="{ item }">
                    <div class="d-flex flex-column" style="gap: 2px;">
                        <span class="text-caption"><strong>{{ formatPrice(item.price_monthly) }} {{
                            currencySymbol(item.currency) }}</strong> /חודש</span>
                        <span class="text-caption text-medium-emphasis">{{ formatPrice(item.price_yearly) }} {{
                            currencySymbol(item.currency) }}
                            /שנה</span>
                    </div>
                </template>

                <!-- AI projects column -->
                <template #item.ai_projects_included="{ item }">
                    <v-chip size="x-small" variant="tonal"
                        :color="Number(item.ai_projects_included) === 0 ? 'blue-grey' : 'deep-purple'">
                        {{ aiQuotaLabel(item) }}
                    </v-chip>
                </template>

                <!-- Creator users column -->
                <template #item.included_users="{ item }">
                    <v-chip size="x-small" color="indigo" variant="tonal">{{ item.included_users ?? 1 }}</v-chip>
                </template>

                <!-- PDF limit column -->
                <template #item.monthly_pdf_limit="{ item }">
                    <v-chip size="x-small" :color="item.monthly_pdf_limit == 0 ? 'deep-purple' : 'blue-grey'"
                        variant="tonal">
                        {{ item.monthly_pdf_limit == 0 ? 'ללא הגבלה' : item.monthly_pdf_limit }}
                    </v-chip>
                </template>

                <!-- Max employees column -->
                <template #item.max_employees="{ item }">
                    <span v-if="item.max_employees == 0" class="text-caption text-medium-emphasis">ללא</span>
                    <v-chip v-else size="x-small" color="teal" variant="tonal">{{ item.max_employees }}</v-chip>
                </template>

                <!-- Organization feature column -->
                <template #item.has_organization="{ item }">
                    <v-chip v-if="Number(item.has_organization)" size="x-small" color="teal" variant="tonal">
                        <v-icon size="12" start>mdi-check</v-icon>
                        כן
                    </v-chip>
                    <span v-else class="text-caption text-medium-emphasis">—</span>
                </template>

                <!-- Features column -->
                <template #item.features="{ item }">
                    <span class="text-caption">{{ parseFeatures(item.features).length }} תכונות</span>
                </template>

                <!-- Status column -->
                <template #item.is_active="{ item }">
                    <div class="d-flex flex-column align-center" style="gap: 3px;">
                        <v-chip v-if="item.deleted_at" size="x-small" color="grey">מחוק</v-chip>
                        <v-chip v-else :color="item.is_active ? 'success' : 'grey'" size="x-small">
                            {{ item.is_active ? 'פעיל' : 'לא פעיל' }}
                        </v-chip>
                        <span v-if="!item.deleted_at && !Number(item.is_listed ?? 1)"
                            class="text-caption text-medium-emphasis">לא בדף המחירים</span>
                    </div>
                </template>

                <!-- Actions column -->
                <template #item.actions="{ item }">
                    <div class="d-flex align-center justify-center" style="gap: 4px;">
                        <v-btn v-if="!item.deleted_at" icon size="small" variant="text" color="primary"
                            @click.stop="openEdit(item)">
                            <v-icon size="18">mdi-pencil</v-icon>
                        </v-btn>
                        <v-btn v-if="!item.deleted_at" icon size="small" variant="text" color="error"
                            @click.stop="confirmDelete(item)">
                            <v-icon size="18">mdi-delete-outline</v-icon>
                        </v-btn>
                    </div>
                </template>

            </v-data-table>
        </div>

        <!-- Add / Edit Popup -->
        <BasePopup v-model="showFormPopup" :title="isEdit ? `עריכת תוכנית — ${form.name}` : 'הוספת תוכנית חדשה'"
            width="760" :persistent="saving">
            <template #default>
                <div class="plan-editor">
                    <div class="editor-tabs">
                        <button type="button" class="editor-tab" :class="{ active: formTab === 'details' }"
                            @click="formTab = 'details'">
                            <v-icon size="18">mdi-tune-variant</v-icon>
                            פרטי התוכנית
                        </button>
                        <button type="button" class="editor-tab" :class="{ active: formTab === 'ai' }"
                            @click="formTab = 'ai'">
                            <v-icon size="18">mdi-robot-outline</v-icon>
                            AI ומכסות
                        </button>
                        <button type="button" class="editor-tab" :class="{ active: formTab === 'features' }"
                            @click="formTab = 'features'">
                            <v-icon size="18">mdi-check-decagram-outline</v-icon>
                            תכונות
                            <span class="tab-count">{{ formFeatures.length }}</span>
                        </button>
                    </div>

                    <div v-show="formTab === 'details'" class="details-pane">

                        <div class="form-section">
                            <div class="section-heading">
                                <v-icon size="19">mdi-card-text-outline</v-icon>
                                <div><strong>זהות התוכנית</strong><span>שמות ומזהה פנימי</span></div>
                            </div>

                            <!-- Row 1: names -->
                            <div class="two-col">
                                <v-text-field v-model="form.name" label="שם בעברית *" variant="outlined"
                                    density="compact" hide-details />
                                <v-text-field v-model="form.name_en" label="Name in English" variant="outlined"
                                    density="compact" hide-details dir="ltr" />
                            </div>

                            <!-- Row 2: slug -->
                            <div class="slug-row">
                                <v-text-field v-model="form.slug" label="מזהה ייחודי (Slug) *" variant="outlined"
                                    density="compact" hide-details class="flex-1" placeholder="basic, premium"
                                    dir="ltr" />
                                <v-btn size="small" variant="tonal" color="secondary" @click="autoGenerateSlug">
                                    <v-icon size="16" start>mdi-auto-fix</v-icon>
                                    יצירה אוטומטית
                                </v-btn>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-heading">
                                <v-icon size="19">mdi-cash-multiple</v-icon>
                                <div><strong>תמחור ומגבלות</strong><span>מחירים ומכסות שימוש</span></div>
                            </div>

                            <!-- Row 3: prices -->
                            <div class="two-col">
                                <v-text-field v-model.number="form.price_monthly" label="מחיר חודשי" type="number"
                                    min="0" variant="outlined" density="compact" hide-details
                                    :prefix="currencySymbol(form.currency)" />
                                <v-text-field v-model.number="form.price_yearly" label="מחיר שנתי (מראש)" type="number"
                                    min="0" variant="outlined" density="compact" hide-details
                                    :prefix="currencySymbol(form.currency)" />
                            </div>

                            <!-- Row 3b: currency -->
                            <div class="two-col">
                                <v-select v-model="form.currency" :items="currencyOptions" item-title="label"
                                    item-value="code" label="מטבע" variant="outlined" density="compact" hide-details />
                                <div></div>
                            </div>

                            <!-- Row 4: limits -->
                            <div class="two-col">
                                <v-text-field v-model.number="form.monthly_pdf_limit" label="PDF בחודש" type="number"
                                    min="0" variant="outlined" density="compact" hide-details />
                                <v-text-field v-model.number="form.max_employees" label="מקסימום עובדים" type="number"
                                    min="0" variant="outlined" density="compact" hide-details />
                            </div>
                            <div class="field-hints">
                                <span>0 ב-PDF = ללא הגבלה</span>
                                <span>0 בעובדים = ללא עובדים</span>
                            </div>
                        </div>

                        <div class="form-section form-section-last">
                            <div class="section-heading">
                                <v-icon size="19">mdi-shield-cog-outline</v-icon>
                                <div><strong>זמינות והרשאות</strong><span>הצגה ויכולות ארגוניות</span></div>
                            </div>

                            <div class="availability-grid">
                                <v-text-field v-model.number="form.sort_order" label="סדר מיון" type="number" min="0"
                                    variant="outlined" density="compact" hide-details class="sort-field" />
                                <div class="toggle-options">
                                    <v-switch v-model="form.is_active" label="תוכנית פעילה" color="success" hide-details
                                        inset />
                                    <v-switch v-model="form.has_organization" label="ניהול ארגון" color="teal"
                                        hide-details inset />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- AI & quotas pane -->
                    <div v-show="formTab === 'ai'" class="details-pane">

                        <div class="form-section">
                            <div class="section-heading">
                                <v-icon size="19">mdi-robot-outline</v-icon>
                                <div><strong>מכסת פרויקטי AI</strong><span>עיבוד סריקה או תוכנית PDF</span></div>
                            </div>

                            <div class="two-col">
                                <v-text-field v-model.number="form.ai_projects_included" label="פרויקטי AI לחודש"
                                    type="number" min="-1" variant="outlined" density="compact" hide-details />
                                <v-text-field v-model.number="form.ai_overage_price"
                                    label="עלות פרויקט AI נוסף (חריגה)" type="number" min="0" variant="outlined"
                                    density="compact" hide-details :prefix="currencySymbol(form.currency)" />
                            </div>
                            <div class="field-hints">
                                <span>0 = לא כלול, ‎-1 = ללא הגבלה</span>
                                <span>חריגה אינה דורשת רישיון ואינה חוסמת</span>
                            </div>

                            <div class="toggle-options mt-4">
                                <v-switch v-model="form.ai_projects_shared" label="מכסה משותפת לכל הצוות" color="indigo"
                                    hide-details inset />
                                <v-switch v-model="form.ai_quota_cumulative" label="מכסה מצטברת" color="deep-purple"
                                    hide-details inset />
                            </div>
                            <div class="field-hints">
                                <span>ברירת המחדל: לא מצטברת — מכסה שלא נוצלה אובדת בסוף החודש</span>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-heading">
                                <v-icon size="19">mdi-ruler-square</v-icon>
                                <div><strong>מגבלות פרויקט בודד</strong><span>ריק = בלי מגבלה</span></div>
                            </div>

                            <div class="two-col">
                                <v-text-field v-model="form.ai_max_area_sqm" label="שטח מקסימלי (מ&quot;ר)" type="number"
                                    min="0" variant="outlined" density="compact" hide-details />
                                <v-text-field v-model="form.ai_max_plan_pages" label="עמודי PDF מקסימליים"
                                    type="number" min="0" variant="outlined" density="compact" hide-details />
                            </div>
                            <div class="two-col">
                                <v-text-field v-model.number="form.ai_processing_passes" label="מעברי עיבוד כלולים"
                                    type="number" min="1" variant="outlined" density="compact" hide-details />
                                <div></div>
                            </div>
                            <div class="field-hints">
                                <span>מעבר נוסף מעל המספר הזה מחויב כפרויקט חדש</span>
                            </div>
                        </div>

                        <div class="form-section">
                            <div class="section-heading">
                                <v-icon size="19">mdi-account-multiple-outline</v-icon>
                                <div><strong>משתמשים יוצרים</strong><span>כולל בעל הארגון</span></div>
                            </div>

                            <div class="two-col">
                                <v-text-field v-model.number="form.included_users" label="משתמשים יוצרים כלולים"
                                    type="number" min="1" variant="outlined" density="compact" hide-details />
                                <v-text-field v-model.number="form.user_overage_price_monthly"
                                    label="עלות חודשית למשתמש נוסף" type="number" min="0" variant="outlined"
                                    density="compact" hide-details :prefix="currencySymbol(form.currency)" />
                            </div>
                            <div class="field-hints">
                                <span>שדה "מקסימום עובדים" בלשונית פרטי התוכנית סופר מושבים מלבד הבעלים</span>
                            </div>
                        </div>

                        <div class="form-section form-section-last">
                            <div class="section-heading">
                                <v-icon size="19">mdi-timer-sand</v-icon>
                                <div><strong>תקופת ניסיון</strong><span>0 בתוכנית בתשלום</span></div>
                            </div>

                            <div class="two-col">
                                <v-text-field v-model.number="form.trial_days" label="ימי ניסיון" type="number" min="0"
                                    variant="outlined" density="compact" hide-details />
                                <v-text-field v-model.number="form.trial_grace_days" label="ימי צפייה וייצוא אחרי הניסיון"
                                    type="number" min="0" variant="outlined" density="compact" hide-details />
                            </div>

                            <div class="toggle-options mt-4">
                                <v-switch v-model="form.is_trial" label="זו תוכנית הניסיון" color="orange" hide-details
                                    inset />
                                <v-switch v-model="form.is_listed" label="מוצגת בדף המחירים" color="success"
                                    hide-details inset />
                            </div>
                        </div>
                    </div>

                    <!-- Features section -->
                    <div v-show="formTab === 'features'" class="features-section">
                        <div class="features-label">
                            <v-icon size="16" class="ml-1">mdi-check-decagram-outline</v-icon>
                            תכונות התוכנית
                            <v-chip size="x-small" class="mr-2">{{ formFeatures.length }}</v-chip>
                        </div>

                        <div class="add-feature-box">
                            <div class="add-feature-inputs">
                                <v-text-field v-model="newFeature.he" label="תכונה חדשה בעברית" variant="outlined"
                                    density="compact" hide-details class="feature-input" dir="rtl"
                                    @keyup.enter="addFeature" />
                                <v-text-field v-model="newFeature.en" label="New feature in English" variant="outlined"
                                    density="compact" hide-details class="feature-input" dir="ltr"
                                    @keyup.enter="addFeature" />
                            </div>
                            <v-btn color="primary" variant="flat" height="40" @click="addFeature"
                                :disabled="!newFeature.he.trim() && !newFeature.en.trim()">
                                <v-icon size="18" start>mdi-plus</v-icon>
                                הוספה
                            </v-btn>
                        </div>

                        <!-- Existing features -->
                        <div v-if="formFeatures.length > 0" class="features-rows">
                            <div v-for="(feat, idx) in formFeatures" :key="idx" class="feature-row">
                                <span class="feature-row-num">{{ idx + 1 }}</span>
                                <div class="feature-row-inputs">
                                    <v-text-field v-model="feat.he" label="עברית" variant="outlined" density="compact"
                                        hide-details class="feature-input" dir="rtl" />
                                    <v-text-field v-model="feat.en" label="English" variant="outlined" density="compact"
                                        hide-details class="feature-input" dir="ltr" />
                                </div>
                                <v-btn icon size="small" variant="text" color="error" @click="removeFeature(idx)">
                                    <v-icon size="18">mdi-delete-outline</v-icon>
                                </v-btn>
                            </div>
                        </div>
                        <div v-else class="features-empty">
                            <v-icon size="30" color="grey-lighten-1">mdi-format-list-checks</v-icon>
                            <span>אין תכונות בתוכנית. אפשר להוסיף את הראשונה למעלה.</span>
                        </div>
                    </div>

                    <!-- Form actions -->
                    <div class="form-actions">
                        <v-btn variant="text" @click="showFormPopup = false" :disabled="saving">ביטול</v-btn>
                        <v-btn color="primary" variant="flat" @click="savePlan" :loading="saving">
                            {{ isEdit ? 'עדכן תוכנית' : 'צור תוכנית' }}
                        </v-btn>
                    </div>

                </div>
            </template>
        </BasePopup>

        <!-- Delete Confirmation Dialog -->
        <v-dialog v-model="showDeleteDialog" max-width="420">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-alert-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">מחיקת תוכנית</h3>
                </div>
                <div class="modern-dialog-body">
                    <p class="mb-1">
                        האם אתה בטוח שברצונך למחוק את התוכנית
                        <strong>{{ planToDelete?.name }}</strong>?
                    </p>
                    <p class="text-caption text-medium-emphasis mb-0">
                        לא ניתן למחוק תוכניות עם מנויים פעילים.
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="showDeleteDialog = false">ביטול</button>
                    <button class="dialog-btn btn-danger" @click="deletePlan" :disabled="deleting">
                        <v-progress-circular v-if="deleting" size="14" width="2" indeterminate color="white"
                            style="margin-left: 4px;" />
                        מחק
                    </button>
                </div>
            </v-card>
        </v-dialog>

    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import BasePopup from '@/components/BasePopup.vue'

const { showSnackbar } = useSnackbar()

const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)

// ─── Table ─────────────────────────────────────────────────────────────────

const plans = ref([])

const headers = [
    { title: 'תוכנית', value: 'name' },
    { title: 'Slug', value: 'slug' },
    { title: 'מחיר', value: 'price_monthly' },
    { title: 'פרויקטי AI', value: 'ai_projects_included', align: 'center' },
    { title: 'משתמשים', value: 'included_users', align: 'center' },
    { title: 'PDF חודשי', value: 'monthly_pdf_limit', align: 'center' },
    { title: 'עובדים', value: 'max_employees', align: 'center' },
    { title: 'ארגון', value: 'has_organization', align: 'center' },
    { title: 'תכונות', value: 'features', align: 'center' },
    { title: 'סדר', value: 'sort_order', align: 'center' },
    { title: 'סטטוס', value: 'is_active', align: 'center' },
    { title: 'פעולות', value: 'actions', sortable: false, align: 'center' },
]

const currencyOptions = [
    { code: 'USD', label: 'USD — דולר ($)' },
    { code: 'ILS', label: 'ILS — שקל (₪)' },
    { code: 'EUR', label: 'EUR — אירו (€)' },
]

// ─── Form state ─────────────────────────────────────────────────────────────

const showFormPopup = ref(false)
const isEdit = ref(false)
const selectedPlan = ref(null)
const form = ref({})
const formTab = ref('details')
const formFeatures = ref([])
const newFeature = ref({ he: '', en: '' })

// ─── Delete state ───────────────────────────────────────────────────────────

const showDeleteDialog = ref(false)
const planToDelete = ref(null)

// ─── Helpers ────────────────────────────────────────────────────────────────

const formatPrice = (val) => {
    const n = parseFloat(val)
    if (isNaN(n)) return '0'
    return n % 1 === 0 ? String(n) : n.toFixed(2)
}

const parseFeatures = (features) => {
    if (!features) return []
    if (Array.isArray(features)) return features
    try { return JSON.parse(features) } catch { return [] }
}

const currencySymbol = (code) => {
    const symbols = { USD: '$', ILS: '₪', EUR: '€' }
    return symbols[code] || code || '₪'
}

// 0 = none included, -1 = unlimited, anything else = that many per month.
const aiQuotaLabel = (plan) => {
    const n = Number(plan.ai_projects_included ?? 0)
    if (n < 0) return 'ללא הגבלה'
    if (n === 0) return 'לא כלול'
    return plan.ai_projects_shared ? `${n} משותף` : String(n)
}

// ─── Data fetching ──────────────────────────────────────────────────────────

const fetchPlans = async () => {
    loading.value = true
    try {
        const res = await fetchApi('api/plans')
        plans.value = res.data || []
    } catch (err) {
        console.error(err)
        showSnackbar('שגיאה בטעינת תוכניות', 'error')
    } finally {
        loading.value = false
    }
}

onMounted(fetchPlans)

// ─── Open create ────────────────────────────────────────────────────────────

const openCreate = () => {
    isEdit.value = false
    selectedPlan.value = null
    form.value = {
        name: '',
        name_en: '',
        slug: '',
        currency: 'USD',
        price_monthly: 0,
        price_yearly: 0,
        monthly_pdf_limit: 0,
        max_employees: 0,
        has_organization: false,
        sort_order: 0,
        is_active: true,
        // AI pricing model
        included_users: 1,
        user_overage_price_monthly: 0,
        ai_projects_included: 0,
        ai_projects_shared: false,
        ai_quota_cumulative: false,
        ai_overage_price: 0,
        ai_max_area_sqm: '',
        ai_max_plan_pages: '',
        ai_processing_passes: 1,
        trial_days: 0,
        trial_grace_days: 0,
        is_trial: false,
        is_listed: true,
    }
    formFeatures.value = []
    formTab.value = 'details'
    newFeature.value = { he: '', en: '' }
    showFormPopup.value = true
}

// ─── Open edit ──────────────────────────────────────────────────────────────

const openEdit = (plan) => {
    isEdit.value = true
    selectedPlan.value = plan
    form.value = {
        name: plan.name,
        name_en: plan.name_en || '',
        slug: plan.slug,
        currency: plan.currency || 'ILS',
        price_monthly: Number(plan.price_monthly ?? 0),
        price_yearly: Number(plan.price_yearly ?? 0),
        monthly_pdf_limit: plan.monthly_pdf_limit ?? 0,
        max_employees: plan.max_employees ?? 0,
        has_organization: !!Number(plan.has_organization),
        sort_order: plan.sort_order ?? 0,
        is_active: !!Number(plan.is_active),
        // AI pricing model. A blank cap stays blank, which the API stores as
        // NULL = "no cap"; 0 would mean "nothing allowed".
        included_users: Number(plan.included_users ?? 1),
        user_overage_price_monthly: Number(plan.user_overage_price_monthly ?? 0),
        ai_projects_included: Number(plan.ai_projects_included ?? 0),
        ai_projects_shared: !!Number(plan.ai_projects_shared),
        ai_quota_cumulative: !!Number(plan.ai_quota_cumulative),
        ai_overage_price: Number(plan.ai_overage_price ?? 0),
        ai_max_area_sqm: plan.ai_max_area_sqm ?? '',
        ai_max_plan_pages: plan.ai_max_plan_pages ?? '',
        ai_processing_passes: Number(plan.ai_processing_passes ?? 1),
        trial_days: Number(plan.trial_days ?? 0),
        trial_grace_days: Number(plan.trial_grace_days ?? 0),
        is_trial: !!Number(plan.is_trial),
        is_listed: plan.is_listed === undefined ? true : !!Number(plan.is_listed),
    }
    formFeatures.value = parseFeatures(plan.features).map(normalizeFeature)
    formTab.value = 'details'
    newFeature.value = { he: '', en: '' }
    showFormPopup.value = true
}

// ─── Slug auto-generate ──────────────────────────────────────────────────────

const autoGenerateSlug = () => {
    const base = form.value.name_en || form.value.name || ''
    form.value.slug = base
        .toLowerCase()
        .replace(/\s+/g, '-')
        .replace(/[^a-z0-9-]/g, '')
        .replace(/-+/g, '-')
        .replace(/^-|-$/g, '')
}

// ─── Features management ─────────────────────────────────────────────────────

const normalizeFeature = (feat) => {
    if (feat && typeof feat === 'object' && (feat.he !== undefined || feat.en !== undefined)) {
        return { he: feat.he || '', en: feat.en || '' }
    }
    // Legacy plain string
    return { he: String(feat || ''), en: '' }
}

const addFeature = () => {
    const he = newFeature.value.he.trim()
    const en = newFeature.value.en.trim()
    if (!he && !en) return
    formFeatures.value.push({ he, en })
    newFeature.value = { he: '', en: '' }
}

const removeFeature = (idx) => {
    formFeatures.value.splice(idx, 1)
}

// ─── Save plan ───────────────────────────────────────────────────────────────

const savePlan = async () => {
    if (!form.value.name?.trim()) {
        showSnackbar('שם התוכנית הוא שדה חובה', 'error')
        return
    }
    if (!form.value.slug?.trim()) {
        showSnackbar('Slug הוא שדה חובה', 'error')
        return
    }

    saving.value = true
    try {
        const payload = { ...form.value, features: formFeatures.value }

        let res
        if (isEdit.value && selectedPlan.value?.id) {
            res = await fetchApi(`api/plans/${selectedPlan.value.id}`, { method: 'PUT', data: payload })
        } else {
            res = await fetchApi('api/plans', { method: 'POST', data: payload })
        }

        if (res?.status) {
            showSnackbar(isEdit.value ? 'תוכנית עודכנה בהצלחה' : 'תוכנית נוצרה בהצלחה', 'success')
            showFormPopup.value = false
            await fetchPlans()
        } else {
            showSnackbar(res?.message || 'שגיאה בשמירת התוכנית', 'error')
        }
    } catch (err) {
        console.error(err)
        showSnackbar('שגיאה בשמירת התוכנית', 'error')
    } finally {
        saving.value = false
    }
}

// ─── Delete plan ─────────────────────────────────────────────────────────────

const confirmDelete = (plan) => {
    planToDelete.value = plan
    showDeleteDialog.value = true
}

const deletePlan = async () => {
    if (!planToDelete.value) return
    deleting.value = true
    try {
        const res = await fetchApi(`api/plans/${planToDelete.value.id}`, { method: 'DELETE' })
        if (res?.status) {
            showSnackbar('תוכנית נמחקה בהצלחה', 'success')
            showDeleteDialog.value = false
            planToDelete.value = null
            await fetchPlans()
        } else {
            showSnackbar(res?.message || 'שגיאה במחיקת התוכנית', 'error')
        }
    } catch (err) {
        console.error(err)
        showSnackbar('שגיאה במחיקת התוכנית', 'error')
    } finally {
        deleting.value = false
    }
}
</script>

<style scoped>
/* ─── Table ──────────────────────────────────────────────────────────────── */

.slug-badge {
    font-family: monospace;
    font-size: 12px;
    background: #f1f3f5;
    padding: 2px 6px;
    border-radius: 4px;
    color: #495057;
}

/* ─── Plan editor ───────────────────────────────────────────────────────── */

.plan-editor {
    display: flex;
    flex-direction: column;
    min-height: 430px;
}

.editor-tabs {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 4px;
    background: #f1f3f5;
    border-radius: 8px;
    padding: 4px;
    margin-bottom: 4px;
}

.editor-tab {
    min-height: 42px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #667085;
    font: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
}

.editor-tab.active {
    background: #fff;
    color: #16843c;
    box-shadow: 0 1px 4px rgba(16, 24, 40, 0.1);
}

.tab-count {
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 10px;
    background: #e9f7ed;
    color: #16843c;
    font-size: 11px;
    line-height: 20px;
}

.details-pane {
    display: flex;
    flex-direction: column;
}

.form-section {
    padding: 17px 2px;
    border-bottom: 1px solid #eaecf0;
}

.form-section-last {
    border-bottom: 0;
    padding-bottom: 8px;
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 12px;
    color: #344054;
}

.section-heading>div {
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.section-heading strong {
    font-size: 14px;
}

.section-heading span,
.field-hints {
    color: #98a2b3;
    font-size: 11px;
}

.field-hints {
    display: flex;
    justify-content: space-between;
    margin-top: 7px;
}

.two-col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.two-col+.two-col {
    margin-top: 12px;
}

.slug-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 10px;
}

.availability-grid {
    display: grid;
    grid-template-columns: 150px 1fr;
    align-items: center;
    gap: 20px;
}

.toggle-options {
    display: flex;
    align-items: center;
    gap: 28px;
}

/* ─── Features ───────────────────────────────────────────────────────────── */

.features-section {
    padding: 18px 2px 8px;
}

.features-label {
    display: flex;
    align-items: center;
    font-size: 13px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 10px;
}

.features-rows {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-top: 12px;
}

.feature-row {
    display: flex;
    align-items: center;
    gap: 8px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 8px 10px;
}

.feature-row-num {
    font-size: 11px;
    font-weight: 700;
    color: #9ca3af;
    min-width: 18px;
    text-align: center;
}

.feature-row-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    flex: 1;
}

.feature-input {
    font-size: 13px;
}

.add-feature-box {
    display: flex;
    align-items: center;
    gap: 8px;
    background: #f6fbf7;
    border: 1px solid #ccebd4;
    border-radius: 8px;
    padding: 10px 12px;
}

.features-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 120px;
    color: #98a2b3;
    font-size: 13px;
}

.add-feature-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    flex: 1;
}

/* ─── Form actions ───────────────────────────────────────────────────────── */

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    position: sticky;
    bottom: -20px;
    z-index: 2;
    margin: 12px -20px -20px;
    padding: 12px 20px;
    background: #fff;
    border-top: 1px solid #eaecf0;
}

@media (max-width: 600px) {
    .plan-editor {
        min-height: 0;
    }

    .editor-tabs {
        grid-template-columns: 1fr;
    }

    .editor-tab {
        min-height: 38px;
    }

    .two-col,
    .feature-row-inputs,
    .add-feature-inputs,
    .availability-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .slug-row,
    .add-feature-box,
    .feature-row {
        align-items: stretch;
        flex-direction: column;
    }

    .toggle-options {
        justify-content: space-between;
        gap: 12px;
    }

    .section-heading>div {
        align-items: flex-start;
        flex-direction: column;
        gap: 1px;
    }

    .field-hints {
        flex-direction: column;
        gap: 2px;
    }

    .feature-row-num {
        display: none;
    }
}

/* ─── Modern Dialog ──────────────────────────────────────────────────────── */

.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
    direction: rtl;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 24px 16px;
    border-bottom: 1px solid #f0f2f5;
}

.modern-dialog-icon-wrap {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
}

.modern-dialog-title {
    font-size: 17px;
    font-weight: 700;
    color: #222;
    margin: 0;
}

.modern-dialog-body {
    padding: 20px 24px 8px;
}

.modern-dialog-actions {
    display: flex;
    gap: 10px;
    padding: 16px 24px 20px;
    justify-content: flex-end;
}

.dialog-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: all 0.2s ease;
}

.btn-cancel {
    background: #f0f2f5;
    color: #555;
    border: 1.5px solid #e0e4e8;
}

.btn-cancel:hover {
    background: #e4e7ec;
    color: #333;
}

.btn-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
    color: white;
    box-shadow: 0 3px 10px rgba(246, 78, 96, 0.35);
}

.btn-danger:not(:disabled):hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 16px rgba(246, 78, 96, 0.45);
}

.btn-danger:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}
</style>