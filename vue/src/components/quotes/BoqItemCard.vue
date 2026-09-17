<template>
    <article class="bic" :class="{ 'bic--missing': item.price_source === 'missing', 'bic--excluded': !item.include_in_quote }">
        <header class="bic-head">
            <div class="bic-name">
                <div class="bic-title">{{ item.name }}</div>
                <div class="bic-meta">
                    <span v-if="item.element_label">{{ item.element_label }}</span>
                    <span v-if="item.source === 'manual'" class="bic-chip">{{ $t('quotes.boq.manualItem') }}</span>
                    <button v-if="item.source === 'drawing' && item.element_uid" type="button" class="bic-link" @click="$emit('show-in-drawing', item.element_uid)">
                        <v-icon size="13">mdi-map-marker-outline</v-icon>{{ $t('quotes.boq.showInDrawing') }}
                    </button>
                </div>
            </div>
            <v-switch :model-value="item.include_in_quote" density="compact" hide-details color="primary" inset
                :disabled="readonly" :aria-label="$t('quotes.boq.includeInQuote')" @update:model-value="patch({ include_in_quote: $event })" />
        </header>

        <!-- Missing price -->
        <div v-if="item.price_source === 'missing' && item.include_in_quote" class="bic-missing">
            <div class="bic-missing-title"><v-icon size="16">mdi-alert</v-icon>{{ $t('quotes.boq.noPriceSet') }}</div>
            <div class="bic-missing-actions">
                <v-btn size="small" variant="flat" color="warning" @click="focusPrice">{{ $t('quotes.boq.enterPriceQuote') }}</v-btn>
                <v-btn v-if="canApprove && canSaveToList" size="small" variant="tonal" :disabled="!(priceInput > 0)" @click="$emit('save-price', item, priceInput)">{{ $t('quotes.boq.savePriceSettings') }}</v-btn>
                <v-btn size="small" variant="tonal" @click="$emit('change-material', item)">{{ $t('quotes.boq.chooseAlternative') }}</v-btn>
                <v-btn size="small" variant="text" color="error" @click="patch({ include_in_quote: false })">{{ $t('quotes.boq.removeFromQuote') }}</v-btn>
            </div>
        </div>

        <div class="bic-grid">
            <!-- Quantity with its calculation -->
            <div class="bic-cell">
                <div class="bic-label">{{ $t('quotes.boq.calculatedQty') }}</div>
                <button type="button" class="bic-qty" :aria-expanded="showCalc" @click="showCalc = !showCalc">
                    <span class="bic-qty-value">{{ formatQty(item.qty_final) }} {{ unitLabel(item.unit, locale) }}</span>
                    <v-icon size="16">{{ showCalc ? 'mdi-chevron-up' : 'mdi-information-outline' }}</v-icon>
                </button>
                <div v-if="item.qty_override !== null" class="bic-override">
                    <v-icon size="13">mdi-hand-back-right-outline</v-icon>{{ $t('quotes.boq.overriddenTag') }}
                </div>
                <div v-if="item.override_conflict" class="bic-conflict">{{ $t('quotes.boq.overrideConflict') }}</div>
            </div>

            <!-- Unit (locked by default) -->
            <div class="bic-cell">
                <div class="bic-label">{{ $t('quotes.boq.unit') }}</div>
                <div v-if="item.unit_locked && !unlockUnit" class="bic-locked">
                    <v-icon size="14">mdi-lock-outline</v-icon>{{ unitLabel(item.unit, locale) }}
                    <button v-if="canApprove && !readonly" type="button" class="bic-link" @click="unlockUnit = true">{{ $t('quotes.boq.changeUnit') }}</button>
                </div>
                <v-select v-else :model-value="item.unit" :items="unitOptions" density="compact" variant="outlined" hide-details
                    :disabled="readonly" @update:model-value="patch({ unit: $event })" />
            </div>

            <!-- Unit price with its source -->
            <div class="bic-cell bic-cell--price">
                <div class="bic-label">
                    {{ $t('quotes.boq.unitPrice') }}
                    <PriceSourceBadge :source="item.price_source" />
                    <v-menu location="top" :close-on-content-click="false">
                        <template #activator="{ props: menu }">
                            <button v-bind="menu" type="button" class="bic-info" :aria-label="$t('quotes.boq.priceInfo')"><v-icon size="15">mdi-information-outline</v-icon></button>
                        </template>
                        <v-card class="bic-popover">
                            <div class="bic-pop-row"><span>{{ $t('quotes.boq.sourceList') }}</span><strong>{{ priceListName || '—' }}</strong></div>
                            <div class="bic-pop-row"><span>{{ $t('quotes.boq.lastUpdated') }}</span><strong>{{ updatedText }}</strong></div>
                            <div class="bic-pop-row"><span>{{ $t('quotes.boq.materialPrice') }}</span><strong>{{ money(item.material_price) }}</strong></div>
                            <div class="bic-pop-row"><span>{{ $t('quotes.boq.laborPrice') }}</span><strong>{{ money(item.labor_price) }}</strong></div>
                            <div v-if="item.equipment_price" class="bic-pop-row"><span>{{ $t('quotes.boq.equipmentPrice') }}</span><strong>{{ money(item.equipment_price) }}</strong></div>
                            <div class="bic-pop-row"><span>{{ $t('quotes.boq.margin') }}</span><strong>{{ formatPercent(item.margin_pct) }}</strong></div>
                            <div class="bic-pop-row bic-pop-total"><span>{{ $t('quotes.boq.salePrice') }}</span><strong>{{ money(item.unit_price) }}</strong></div>
                            <v-btn v-if="item.price_source === 'manual' && item.price_list_item_id" block size="small" variant="tonal" class="mt-2" @click="patch({ reset_price: true })">
                                {{ $t('quotes.boq.resetPrice') }}
                            </v-btn>
                        </v-card>
                    </v-menu>
                </div>
                <v-text-field ref="priceField" :model-value="priceInput" type="number" min="0" step="0.01" density="compact" variant="outlined"
                    hide-details :prefix="symbol" :disabled="readonly" @update:model-value="priceInput = Number($event)"
                    @blur="commitPrice" @keydown.enter="commitPrice" />
            </div>

            <div class="bic-cell bic-cell--total">
                <div class="bic-label">{{ $t('quotes.boq.lineTotal') }}</div>
                <div class="bic-total">{{ money(item.line_total) }}</div>
                <div v-if="item.min_applied" class="bic-min">{{ $t('quotes.boq.minimumApplied') }}</div>
            </div>
        </div>

        <!-- How the quantity was calculated -->
        <div v-if="showCalc" class="bic-calc">
            <div v-for="(row, i) in calcRows" :key="i" class="bic-calc-row" :class="{ 'bic-calc-row--total': row.total }">
                <span>{{ row.label }}</span><strong>{{ row.value }}</strong>
            </div>
            <div v-if="item.override_meta" class="bic-calc-note">
                {{ $t('quotes.boq.overrideBy', { user: item.override_meta.user_name || '—', date: formatDate(item.override_meta.at) }) }}
                <span v-if="item.override_meta.reason"> — “{{ item.override_meta.reason }}”</span>
            </div>
        </div>

        <!-- Material -->
        <div class="bic-material">
            <span class="bic-label">{{ $t('quotes.boq.selectedMaterial') }}:</span>
            <strong>{{ item.name }}</strong>
            <button v-if="!readonly" type="button" class="bic-link" @click="$emit('change-material', item)">
                {{ item.source === 'drawing' ? $t('quotes.boq.changeMaterialDrawing') : $t('quotes.boq.changeMaterial') }}
            </button>
        </div>

        <!-- Editable details -->
        <button type="button" class="bic-more" :aria-expanded="showMore" @click="showMore = !showMore">
            <v-icon size="16">{{ showMore ? 'mdi-chevron-up' : 'mdi-tune-variant' }}</v-icon>{{ $t('quotes.boq.moreFields') }}
        </button>
        <div v-if="showMore" class="bic-edit">
            <div class="bic-edit-grid">
                <v-text-field v-if="item.source === 'manual'" :model-value="item.geo_qty" type="number" min="0" step="0.01" :label="$t('quotes.boq.quantity')" v-bind="fieldProps" @change="patch({ qty: num($event) })" />
                <v-text-field :model-value="item.waste_pct" type="number" min="0" step="0.5" suffix="%" :label="$t('quotes.boq.waste')" v-bind="fieldProps" @change="patch({ waste_pct: num($event) })" />
                <v-text-field :model-value="item.discount_pct" type="number" min="0" max="100" step="0.5" suffix="%" :label="$t('quotes.boq.discount')" v-bind="fieldProps" @change="patch({ discount_pct: num($event) })" />
                <v-text-field :model-value="item.min_price" type="number" min="0" step="1" :prefix="symbol" :label="$t('quotes.boq.minimumPrice')" v-bind="fieldProps" @change="patch({ min_price: num($event) })" />
            </div>
            <v-textarea :model-value="item.description || ''" rows="2" auto-grow :label="$t('quotes.boq.description')" v-bind="fieldProps" @change="patch({ description: $event.target.value })" />
            <v-textarea :model-value="item.client_note || ''" rows="1" auto-grow :label="$t('quotes.boq.clientNote')" v-bind="fieldProps" @change="patch({ client_note: $event.target.value })" />

            <div v-if="item.source === 'drawing'" class="bic-locked-info">
                <span class="bic-chip bic-chip--src"><v-icon size="12">mdi-lock</v-icon>{{ $t('quotes.boq.sourceDrawing') }}</span>
                <span>{{ $t('quotes.boq.elementType') }}: {{ item.element_type }}</span>
                <span>{{ $t('quotes.boq.elementId') }}: {{ item.element_uid }}</span>
            </div>
            <div class="bic-edit-actions">
                <v-btn v-if="item.source === 'drawing'" size="small" variant="tonal" prepend-icon="mdi-pencil-ruler" :disabled="readonly" @click="$emit('override', item)">
                    {{ item.qty_override !== null ? $t('quotes.boq.editOverride') : $t('quotes.boq.overrideQty') }}
                </v-btn>
                <v-btn v-if="item.source === 'manual'" size="small" variant="text" color="error" prepend-icon="mdi-delete-outline" :disabled="readonly" @click="$emit('remove', item)">
                    {{ $t('common.delete') }}
                </v-btn>
            </div>
        </div>
    </article>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import PriceSourceBadge from './PriceSourceBadge.vue'
import { UNITS, unitDimension } from '@/utils/quoteCalc'
import { formatArea, formatLength, formatMoney, formatPercent, formatQty, formatVolume, unitLabel } from '@/utils/quoteUnits'

/**
 * One line of the bill of quantities (simpleai.pdf 3.2): calculated quantity
 * with its breakdown, locked unit, unit price with its source, missing-price
 * actions and the fields that may be edited by hand.
 */
const props = defineProps({
    item: { type: Object, required: true },
    system: { type: String, default: 'imperial' },
    locale: { type: String, default: 'en' },
    currency: { type: String, default: 'USD' },
    priceListName: { type: String, default: '' },
    canApprove: { type: Boolean, default: false },
    canSaveToList: { type: Boolean, default: false },
    applyWaste: { type: Boolean, default: true },
    readonly: { type: Boolean, default: false },
})
const emit = defineEmits(['update', 'override', 'change-material', 'save-price', 'remove', 'show-in-drawing'])
const { t } = useI18n()

const showCalc = ref(false)
const showMore = ref(false)
const unlockUnit = ref(false)
const priceField = ref(null)
const priceInput = ref(props.item.unit_price)
watch(() => props.item.unit_price, (v) => { priceInput.value = v })

const fieldProps = { density: 'compact', variant: 'outlined', hideDetails: true, disabled: props.readonly }
const symbol = computed(() => formatMoney(0, props.currency, props.locale).replace(/[\d.,\s]/g, '') || '$')
const money = (v) => formatMoney(v, props.currency, props.locale)
const num = (e) => Number(e?.target ? e.target.value : e) || 0
const formatDate = (v) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString() : '—')
const updatedText = computed(() => formatDate(props.item.price_list_updated_at))

/** Only units that measure the same thing (area ↔ area…) for drawing items. */
const unitOptions = computed(() => {
    const dim = unitDimension(props.item.unit)
    return Object.keys(UNITS)
        .filter((u) => props.item.source === 'manual' || unitDimension(u) === dim)
        .map((u) => ({ title: unitLabel(u, props.locale), value: u }))
})

const patch = (changes) => emit('update', props.item, changes)

const commitPrice = () => {
    const value = Math.max(0, Number(priceInput.value) || 0)
    if (Math.abs(value - props.item.unit_price) > 0.001) patch({ unit_price: value })
}

const focusPrice = () => {
    priceField.value?.focus?.()
}

const calcRows = computed(() => {
    const b = props.item.calc_breakdown
    const rows = []
    const L = (v) => formatLength(v, props.system)
    const A = (v) => formatArea(v, props.system)
    const unit = unitLabel(props.item.unit, props.locale)
    if (b) {
        if (b.geometry === 'line') {
            rows.push({ label: t('quotes.calc.wallLength'), value: L(b.length) })
            if (b.height) rows.push({ label: t('quotes.calc.wallHeight'), value: L(b.height) })
            if (['gross_area', 'net_area', 'volume'].includes(b.basis)) {
                rows.push({ label: t('quotes.calc.grossArea'), value: A(b.gross_area) })
                if (b.basis !== 'gross_area' && b.openings_area > 0) rows.push({ label: t('quotes.calc.openingsDeduction'), value: `−${A(b.openings_area)}` })
                if (b.basis !== 'gross_area') rows.push({ label: t('quotes.calc.netArea'), value: A(b.net_area) })
            }
        } else if (b.geometry === 'polygon') {
            rows.push({ label: t('quotes.calc.area'), value: A(b.gross_area) })
            if (b.basis === 'perimeter') rows.push({ label: t('quotes.calc.perimeter'), value: L(b.perimeter) })
        } else if (b.geometry === 'opening') {
            rows.push({ label: t('quotes.calc.width'), value: L(b.width) })
            rows.push({ label: t('quotes.calc.height'), value: L(b.height) })
        } else if (b.geometry === 'point' || b.basis === 'count') {
            rows.push({ label: t('quotes.calc.count'), value: formatQty(b.count) })
        }
        if (b.basis === 'volume') {
            rows.push({ label: t('quotes.calc.thickness'), value: L(b.thickness) })
            rows.push({ label: t('quotes.calc.volume'), value: formatVolume(b.si_qty, props.system) })
        }
        rows.push({ label: t('quotes.calc.measuredQty'), value: `${formatQty(b.qty)} ${unit}` })
    } else {
        rows.push({ label: t('quotes.calc.enteredQty'), value: `${formatQty(props.item.geo_qty)} ${unit}` })
    }
    if (props.item.qty_override !== null) rows.push({ label: t('quotes.calc.manualQty'), value: `${formatQty(props.item.qty_override)} ${unit}` })
    rows.push({ label: t('quotes.calc.waste'), value: props.applyWaste ? formatPercent(props.item.waste_pct) : '0%' })
    rows.push({ label: t('quotes.calc.qtyForPricing'), value: `${formatQty(props.item.qty_final)} ${unit}`, total: true })
    return rows
})
</script>

<style scoped>
.bic {
    background: #fff;
    border: 1px solid #e8ebef;
    border-radius: 14px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.bic--missing {
    border-color: #fbbf24;
    box-shadow: 0 0 0 2px rgba(251, 191, 36, 0.25);
}

.bic--excluded {
    opacity: 0.6;
}

.bic-head {
    display: flex;
    align-items: flex-start;
    gap: 8px;
}

.bic-name {
    flex: 1;
    min-width: 0;
}

.bic-title {
    font-weight: 700;
    color: #111827;
    font-size: 15px;
}

.bic-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 10px;
    font-size: 12px;
    color: #6b7280;
}

.bic-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 1px 7px;
    border-radius: 8px;
    background: #eef2ff;
    color: #4338ca;
    font-size: 11px;
    font-weight: 700;
}

.bic-chip--src {
    background: #f1f5f9;
    color: #475569;
}

.bic-link {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    background: none;
    border: none;
    padding: 0;
    color: #0369a1;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.bic-missing {
    background: #fffbeb;
    border-radius: 10px;
    padding: 10px;
}

.bic-missing-title {
    display: flex;
    align-items: center;
    gap: 6px;
    font-weight: 700;
    color: #b45309;
    font-size: 13.5px;
    margin-bottom: 8px;
}

.bic-missing-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.bic-missing-actions .v-btn {
    text-transform: none;
}

.bic-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 14px;
}

@media (min-width: 720px) {
    .bic-grid {
        grid-template-columns: 1.1fr 0.8fr 1.2fr 0.9fr;
    }
}

.bic-label {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 11.5px;
    color: #6b7280;
    font-weight: 600;
    margin-bottom: 3px;
}

.bic-qty {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    border-radius: 8px;
    padding: 4px 8px;
    color: #14532d;
    cursor: pointer;
}

.bic-qty-value {
    font-weight: 800;
    font-size: 15px;
}

.bic-override {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    margin-top: 4px;
    font-size: 11px;
    font-weight: 700;
    color: #7c3aed;
}

.bic-conflict {
    margin-top: 3px;
    font-size: 11px;
    color: #b45309;
}

.bic-locked {
    display: flex;
    align-items: center;
    gap: 5px;
    padding-top: 4px;
    font-weight: 700;
    color: #374151;
}

.bic-info {
    background: none;
    border: none;
    padding: 0;
    color: #6b7280;
    cursor: pointer;
    line-height: 1;
}

.bic-popover {
    padding: 12px 14px;
    min-width: 240px;
}

.bic-pop-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    font-size: 13px;
    padding: 3px 0;
}

.bic-pop-total {
    border-top: 1px solid #e5e7eb;
    margin-top: 4px;
    padding-top: 6px;
}

.bic-total {
    font-size: 17px;
    font-weight: 800;
    color: #111827;
    padding-top: 2px;
}

.bic-min {
    font-size: 11px;
    color: #6b7280;
}

.bic-calc {
    background: #f8fafc;
    border-radius: 10px;
    padding: 8px 12px;
}

.bic-calc-row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    padding: 2px 0;
    color: #374151;
}

.bic-calc-row--total {
    border-top: 1px solid #e2e8f0;
    margin-top: 4px;
    padding-top: 5px;
    color: #111827;
}

.bic-calc-note {
    margin-top: 6px;
    font-size: 12px;
    color: #6b7280;
}

.bic-material {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 6px;
    font-size: 13px;
}

.bic-more {
    align-self: flex-start;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: none;
    border: none;
    padding: 0;
    font-size: 12.5px;
    font-weight: 600;
    color: #4b5563;
    cursor: pointer;
}

.bic-edit {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.bic-edit-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
    gap: 8px;
}

.bic-locked-info {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    font-size: 12px;
    color: #6b7280;
}

.bic-edit-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.bic-edit-actions .v-btn {
    text-transform: none;
}
</style>
