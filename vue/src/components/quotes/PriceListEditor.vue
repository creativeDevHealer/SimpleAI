<template>
    <div class="ple">
        <div v-if="loading" class="ple-center"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else-if="list">
            <!-- List settings -->
            <v-expansion-panels class="ple-settings">
                <v-expansion-panel>
                    <v-expansion-panel-title>
                        <div class="ple-list-head">
                            <strong>{{ list.name }}</strong>
                            <span class="ple-muted">{{ list.currency }} · {{ list.unit_system === 'metric' ? $t('quotes.details.metric') : $t('quotes.details.imperial') }} · {{ items.length }} {{ $t('quotes.pricing.materialsCount') }}</span>
                        </div>
                    </v-expansion-panel-title>
                    <v-expansion-panel-text>
                        <div class="ple-grid">
                            <v-text-field v-model="settings.name" :label="$t('quotes.pricing.listName')" v-bind="fieldProps" />
                            <v-select v-model="settings.list_type" :items="listTypes" :label="$t('quotes.pricing.listType')" v-bind="fieldProps" />
                            <v-text-field v-model="settings.currency" :label="$t('quotes.pricing.currency')" maxlength="3" v-bind="fieldProps" />
                            <v-select v-model="settings.unit_system" :items="unitSystems" :label="$t('quotes.details.units')" v-bind="fieldProps" />
                            <v-text-field v-model="settings.tax_label" :label="$t('quotes.totals.taxLabel')" v-bind="fieldProps" />
                            <v-text-field v-model.number="settings.tax_rate" type="number" min="0" max="100" step="0.001" suffix="%" :label="$t('quotes.totals.taxRate')" v-bind="fieldProps" />
                        </div>
                        <v-textarea v-model="settings.default_terms" rows="3" auto-grow :label="$t('quotes.pricing.defaultTerms')" v-bind="fieldProps" class="mt-3" />

                        <!-- Section E — calculation rules -->
                        <h4 class="ple-h4"><span class="ple-letter">E</span>{{ $t('quotes.pricing.rules') }}</h4>
                        <div class="ple-rules">
                            <v-switch v-model="settings.rules.deduct_openings" :label="$t('quotes.pricing.deductOpenings')" color="primary" density="compact" hide-details :disabled="!canEdit" />
                            <v-switch v-model="settings.rules.apply_waste" :label="$t('quotes.pricing.applyWaste')" color="primary" density="compact" hide-details :disabled="!canEdit" />
                            <v-switch v-model="settings.rules.round_qty_up" :label="$t('quotes.pricing.roundUp')" color="primary" density="compact" hide-details :disabled="!canEdit" />
                        </div>
                        <div class="ple-grid mt-2">
                            <v-select v-model="settings.rules.qty_decimals" :items="[0, 1, 2, 3, 4]" :label="$t('quotes.pricing.qtyDecimals')" v-bind="fieldProps" />
                            <v-select v-model="settings.rules.money_decimals" :items="[0, 1, 2, 3, 4]" :label="$t('quotes.pricing.moneyDecimals')" v-bind="fieldProps" />
                            <v-text-field v-model.number="settings.rules.stale_after_days" type="number" min="0" :label="$t('quotes.pricing.staleAfter')" v-bind="fieldProps" />
                        </div>
                        <div v-if="canEdit" class="ple-actions">
                            <v-btn color="primary" variant="flat" :loading="savingSettings" @click="saveSettings">{{ $t('common.save') }}</v-btn>
                        </div>
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </v-expansion-panels>

            <div class="ple-body">
                <!-- Section A — elements -->
                <section class="ple-col ple-col--a">
                    <h4 class="ple-h4"><span class="ple-letter">A</span>{{ $t('quotes.pricing.elements') }}</h4>
                    <div class="ple-types">
                        <button v-for="type in elementTypes" :key="type.code" type="button" class="ple-type"
                            :class="{ 'ple-type--on': selectedType === type.code, 'ple-type--hidden': isHidden(type.code) }" @click="selectType(type.code)">
                            <v-icon size="18" :color="type.color || undefined">{{ type.icon || 'mdi-shape-outline' }}</v-icon>
                            <span>{{ typeName(type) }}</span>
                            <small>{{ countFor(type.code) }}</small>
                            <v-btn v-if="canEdit && type.is_priced" icon size="x-small" variant="text" :title="isHidden(type.code) ? $t('quotes.pricing.showElement') : $t('quotes.pricing.hideElement')"
                                @click.stop="toggleHidden(type.code)">
                                <v-icon size="16">{{ isHidden(type.code) ? 'mdi-eye-off-outline' : 'mdi-eye-outline' }}</v-icon>
                            </v-btn>
                        </button>
                    </div>
                    <slot name="elements-footer" />
                </section>

                <!-- Section B — materials of the element -->
                <section class="ple-col ple-col--b">
                    <div class="ple-col-head">
                        <h4 class="ple-h4"><span class="ple-letter">B</span>{{ $t('quotes.pricing.materials') }}</h4>
                        <v-btn v-if="canEdit && selectedTypeObj?.is_priced" size="small" variant="tonal" prepend-icon="mdi-plus" :loading="adding" @click="addMaterial">{{ $t('common.add') }}</v-btn>
                    </div>
                    <div v-if="!selectedTypeObj?.is_priced" class="ple-muted ple-pad">{{ $t('quotes.pricing.notPriced') }}</div>
                    <div v-else-if="!materials.length" class="ple-muted ple-pad">{{ $t('quotes.pricing.noMaterials') }}</div>
                    <button v-for="m in materials" :key="m.uuid" type="button" class="ple-mat" :class="{ 'ple-mat--on': selectedUuid === m.uuid, 'ple-mat--off': !m.is_active }" @click="selectMaterial(m)">
                        <span class="ple-mat-name">{{ matName(m) }}</span>
                        <span class="ple-mat-price" :class="{ 'ple-warn': !m.sale_price }">{{ m.sale_price ? `${money(m.sale_price)}/${unitLabel(m.unit, locale)}` : $t('quotes.drawing.panel.noPrice') }}</span>
                        <v-switch v-if="canEdit" :model-value="m.is_active" color="primary" density="compact" hide-details inset @click.stop @update:model-value="toggleActive(m, $event)" />
                    </button>
                </section>

                <!-- Section C — the material's prices -->
                <section class="ple-col ple-col--c">
                    <h4 class="ple-h4"><span class="ple-letter">C</span>{{ $t('quotes.pricing.priceDetails') }}</h4>
                    <div v-if="!form" class="ple-muted ple-pad">{{ $t('quotes.pricing.pickMaterial') }}</div>
                    <template v-else>
                        <div class="ple-grid">
                            <v-text-field v-model="form.name_en" :label="$t('quotes.pricing.nameEn')" v-bind="fieldProps" />
                            <v-text-field v-model="form.name_he" :label="$t('quotes.pricing.nameHe')" dir="rtl" v-bind="fieldProps" />
                            <v-select v-model="form.unit" :items="unitOptions" :label="$t('quotes.boq.unit')" v-bind="fieldProps" />
                            <v-select v-model="form.calc_basis" :items="basisOptions" :label="$t('quotes.pricing.calcBasis')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.material_price" type="number" min="0" step="0.01" :label="$t('quotes.boq.materialPrice')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.labor_price" type="number" min="0" step="0.01" :label="$t('quotes.boq.laborPrice')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.equipment_price" type="number" min="0" step="0.01" :label="$t('quotes.boq.equipmentPrice')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.margin_pct" type="number" step="0.5" suffix="%" :label="$t('quotes.boq.margin')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.waste_pct" type="number" min="0" step="0.5" suffix="%" :label="$t('quotes.boq.waste')" v-bind="fieldProps" />
                            <v-text-field v-model.number="form.min_price" type="number" min="0" step="1" :label="$t('quotes.boq.minimumPrice')" v-bind="fieldProps" />
                            <v-text-field v-model="form.sku" :label="$t('quotes.pricing.sku')" v-bind="fieldProps" />
                            <v-select v-model="form.finish_texture" :items="textureOptions" :label="$t('quotes.pricing.finishTexture')" clearable
                                :placeholder="$t('quotes.pricing.finishAuto')" persistent-placeholder v-bind="fieldProps" />
                        </div>
                        <!-- How the material looks in the 3D room view -->
                        <div class="ple-finish">
                            <span>{{ $t('quotes.pricing.finishColor') }}</span>
                            <input type="color" class="ple-finish-input" :value="form.finish_color || '#ffffff'" :disabled="!canEdit"
                                :aria-label="$t('quotes.pricing.finishColor')" @input="form.finish_color = $event.target.value">
                            <span v-if="!form.finish_color" class="ple-muted">{{ $t('quotes.pricing.finishAuto') }}</span>
                            <v-btn v-else-if="canEdit" size="x-small" variant="text" @click="form.finish_color = null">{{ $t('quotes.pricing.finishReset') }}</v-btn>
                        </div>
                        <v-textarea v-model="form.description" rows="2" auto-grow :label="$t('quotes.boq.description')" v-bind="fieldProps" class="mt-2" />
                        <div class="ple-sale">
                            {{ $t('quotes.boq.salePrice') }}: <strong>{{ money(salePreview) }}</strong> / {{ unitLabel(form.unit, locale) }}
                            <span class="ple-muted">· {{ $t('quotes.pricing.updated') }} {{ formatDate(selected?.price_updated_at) }}</span>
                        </div>
                        <div v-if="canEdit" class="ple-actions">
                            <v-btn variant="text" color="error" prepend-icon="mdi-delete-outline" @click="removeMaterial">{{ $t('common.delete') }}</v-btn>
                            <v-spacer />
                            <v-btn color="primary" variant="flat" :loading="savingItem" :disabled="!form.name_en?.trim()" @click="saveMaterial">{{ $t('common.save') }}</v-btn>
                        </div>
                    </template>
                </section>
            </div>
        </template>
    </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { PriceListApi } from '@/services/QuoteService'
import { BASES, UNITS, normalizeRules, salePrice } from '@/utils/quoteCalc'
import { formatMoney, unitLabel } from '@/utils/quoteUnits'
import { FINISH_TEXTURES } from '@/utils/finishes'

/**
 * Screen 3.6 — price lists, materials and drawing data. Used by the admin for
 * the default lists and by each organization for its own list.
 *   A elements · B materials of an element · C prices · E calculation rules
 */
const props = defineProps({
    listUuid: { type: String, required: true },
    locale: { type: String, default: 'en' },
    forceReadonly: { type: Boolean, default: false },
})
const emit = defineEmits(['loaded', 'changed'])
const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const loading = ref(true)
const list = ref(null)
const items = ref([])
const elementTypes = ref([])
const canEditList = ref(false)
const selectedType = ref(null)
const selectedUuid = ref(null)
const form = ref(null)
const adding = ref(false)
const savingItem = ref(false)
const savingSettings = ref(false)
const settings = reactive({ name: '', list_type: 'standard', currency: 'USD', unit_system: 'imperial', tax_label: '', tax_rate: 0, default_terms: '', rules: normalizeRules({}) })

const canEdit = computed(() => canEditList.value && !props.forceReadonly)
const fieldProps = computed(() => ({ variant: 'outlined', density: 'compact', hideDetails: true, disabled: !canEdit.value }))
const money = (v) => formatMoney(v, list.value?.currency || 'USD', props.locale)
const formatDate = (v) => (v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString() : '—')
const typeName = (type) => (props.locale === 'he' && type.name_he ? type.name_he : type.name_en)
const matName = (m) => (props.locale === 'he' && m.name_he ? m.name_he : m.name_en)

const listTypes = computed(() => ['standard', 'contractor', 'business', 'region', 'project', 'client'].map((v) => ({ title: t(`quotes.pricing.types.${v}`), value: v })))
const unitSystems = computed(() => [{ title: t('quotes.details.imperial'), value: 'imperial' }, { title: t('quotes.details.metric'), value: 'metric' }])
const unitOptions = computed(() => Object.keys(UNITS).map((u) => ({ title: `${unitLabel(u, props.locale)} (${u})`, value: u })))
const basisOptions = computed(() => BASES.map((b) => ({ title: t(`quotes.pricing.bases.${b}`), value: b })))
const textureOptions = computed(() => FINISH_TEXTURES.map((code) => ({ title: t(`quotes.pricing.textures.${code}`), value: code })))

const selectedTypeObj = computed(() => elementTypes.value.find((tp) => tp.code === selectedType.value))
const materials = computed(() => items.value.filter((i) => i.element_type === selectedType.value))
const selected = computed(() => items.value.find((i) => i.uuid === selectedUuid.value) || null)
const salePreview = computed(() => (form.value ? salePrice(form.value) : 0))
const countFor = (code) => items.value.filter((i) => i.element_type === code && i.is_active).length
const isHidden = (code) => (list.value?.hidden_element_types || []).includes(code)

async function load() {
    loading.value = true
    const res = await PriceListApi.get(props.listUuid)
    loading.value = false
    if (!res?.status) {
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
        return
    }
    list.value = res.data.list
    items.value = res.data.items
    elementTypes.value = res.data.element_types
    canEditList.value = !!res.data.can_edit
    Object.assign(settings, {
        name: list.value.name,
        list_type: list.value.list_type,
        currency: list.value.currency,
        unit_system: list.value.unit_system,
        tax_label: list.value.tax_label || '',
        tax_rate: list.value.tax_rate,
        default_terms: list.value.default_terms || '',
        rules: { ...list.value.rules },
    })
    if (!selectedType.value || !elementTypes.value.some((tp) => tp.code === selectedType.value)) {
        selectedType.value = elementTypes.value.find((tp) => tp.is_priced)?.code || elementTypes.value[0]?.code || null
    }
    emit('loaded', res.data)
}

function selectType(code) {
    selectedType.value = code
    selectedUuid.value = null
    form.value = null
}

function selectMaterial(m) {
    selectedUuid.value = m.uuid
    form.value = { ...m }
}

async function saveSettings() {
    savingSettings.value = true
    const res = await PriceListApi.update(props.listUuid, { ...settings, currency: String(settings.currency || '').toUpperCase() })
    savingSettings.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    list.value = res.data.list
    showSnackbar(t('quotes.saved'), 'success')
    emit('changed')
}

async function toggleHidden(code) {
    const hidden = new Set(list.value.hidden_element_types || [])
    hidden.has(code) ? hidden.delete(code) : hidden.add(code)
    const res = await PriceListApi.update(props.listUuid, { hidden_element_types: [...hidden] })
    if (res?.status) {
        list.value = res.data.list
        emit('changed')
    } else {
        showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    }
}

function defaultUnit() {
    const geometry = selectedTypeObj.value?.geometry
    if (geometry === 'opening' || geometry === 'point') return 'EA'
    return settings.unit_system === 'metric' ? 'M2' : 'SF'
}

async function addMaterial() {
    adding.value = true
    const res = await PriceListApi.createItem(props.listUuid, {
        element_type: selectedType.value,
        name_en: t('quotes.pricing.newMaterial'),
        unit: defaultUnit(),
    })
    adding.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    items.value.push(res.data)
    selectMaterial(res.data)
    emit('changed')
}

async function saveMaterial() {
    savingItem.value = true
    const payload = {
        name_en: form.value.name_en, name_he: form.value.name_he, sku: form.value.sku, description: form.value.description,
        unit: form.value.unit, calc_basis: form.value.calc_basis,
        finish_color: form.value.finish_color || null, finish_texture: form.value.finish_texture || null,
        material_price: form.value.material_price, labor_price: form.value.labor_price, equipment_price: form.value.equipment_price,
        margin_pct: form.value.margin_pct, waste_pct: form.value.waste_pct, min_price: form.value.min_price,
    }
    const res = await PriceListApi.updateItem(props.listUuid, form.value.uuid, payload)
    savingItem.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    const idx = items.value.findIndex((i) => i.uuid === res.data.uuid)
    if (idx >= 0) items.value.splice(idx, 1, res.data)
    form.value = { ...res.data }
    showSnackbar(t('quotes.saved'), 'success')
    emit('changed')
}

async function toggleActive(m, value) {
    const res = await PriceListApi.updateItem(props.listUuid, m.uuid, { is_active: value })
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    const idx = items.value.findIndex((i) => i.uuid === m.uuid)
    if (idx >= 0) items.value.splice(idx, 1, res.data)
    emit('changed')
}

async function removeMaterial() {
    if (!window.confirm(t('quotes.pricing.confirmDeleteMaterial'))) return
    const res = await PriceListApi.deleteItem(props.listUuid, form.value.uuid)
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    items.value = items.value.filter((i) => i.uuid !== form.value.uuid)
    form.value = null
    selectedUuid.value = null
    emit('changed')
}

watch(() => props.listUuid, load, { immediate: true })
defineExpose({ reload: load })
</script>

<style scoped>
.ple-center {
    display: flex;
    justify-content: center;
    padding: 40px 0;
}

.ple-settings {
    margin-bottom: 12px;
}

.ple-list-head {
    display: flex;
    flex-direction: column;
}

.ple-muted {
    color: #6b7280;
    font-size: 12.5px;
}

.ple-pad {
    padding: 12px 4px;
}

.ple-warn {
    color: #d97706 !important;
    font-weight: 700;
}

.ple-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
    gap: 10px;
}

.ple-rules {
    display: flex;
    flex-wrap: wrap;
    gap: 0 18px;
}

.ple-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 12px;
}

.ple-body {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}

@media (min-width: 1000px) {
    .ple-body {
        grid-template-columns: 220px 1fr 1.3fr;
        align-items: start;
    }
}

.ple-col {
    background: #fff;
    border: 1px solid #e8ebef;
    border-radius: 14px;
    padding: 12px;
}

.ple-col-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.ple-h4 {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 14px;
    font-weight: 800;
    color: #1f2937;
    margin: 4px 0 10px;
}

.ple-letter {
    display: inline-grid;
    place-items: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: #fef2f2;
    color: #dc2626;
    font-size: 12px;
    font-weight: 900;
}

.ple-types {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

@media (min-width: 1000px) {
    .ple-types {
        flex-direction: column;
        flex-wrap: nowrap;
    }
}

.ple-type {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 8px;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    background: #fff;
    color: #111827;
    font-size: 13px;
    cursor: pointer;
    text-align: start;
}

.ple-type span {
    flex: 1;
}

.ple-type small {
    color: #9ca3af;
}

.ple-type--on {
    border-color: #22c55e;
    background: #f0fdf4;
    font-weight: 700;
}

.ple-type--hidden {
    opacity: 0.55;
}

.ple-mat {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    padding: 6px 10px;
    margin-bottom: 6px;
    border: 1.5px solid #e5e7eb;
    border-radius: 10px;
    background: #fff;
    color: #111827;
    text-align: start;
    font-size: 13.5px;
    cursor: pointer;
}

.ple-mat--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.ple-mat--off {
    opacity: 0.55;
}

.ple-mat-name {
    flex: 1;
    min-width: 0;
}

.ple-mat-price {
    font-size: 12px;
    color: #4b5563;
    white-space: nowrap;
}

.ple-finish {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
    font-size: 13px;
    color: #374151;
}

.ple-finish-input {
    width: 36px;
    height: 28px;
    padding: 0;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    background: none;
    cursor: pointer;
}

.ple-sale {
    margin-top: 10px;
    padding: 8px 10px;
    border-radius: 10px;
    background: #f0fdf4;
    color: #14532d;
    font-size: 13.5px;
}
</style>
