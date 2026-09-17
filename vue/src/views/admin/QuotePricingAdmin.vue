<template>
    <v-container class="qpa">
        <div class="qpa-head">
            <h1>{{ $t('quotesAdmin.title') }}</h1>
            <p>{{ $t('quotesAdmin.subtitle') }}</p>
        </div>

        <v-tabs v-model="tab" color="primary" class="mb-4">
            <v-tab value="lists">{{ $t('quotesAdmin.priceLists') }}</v-tab>
            <v-tab value="elements">{{ $t('quotesAdmin.elements') }}</v-tab>
        </v-tabs>

        <!-- System price lists -->
        <section v-if="tab === 'lists'">
            <div class="qpa-lists">
                <button v-for="l in lists" :key="l.uuid" type="button" class="qpa-list" :class="{ 'qpa-list--on': selectedList === l.uuid }" @click="selectedList = l.uuid">
                    <div class="qpa-list-name">{{ l.name }} <v-chip v-if="l.is_default" size="x-small" color="green" variant="flat">{{ $t('quotesAdmin.default') }}</v-chip></div>
                    <div class="qpa-muted">{{ l.currency }} · {{ l.item_count }} {{ $t('quotes.pricing.materialsCount') }}</div>
                    <v-btn v-if="!l.is_default" size="x-small" variant="text" @click.stop="setDefault(l)">{{ $t('quotesAdmin.makeDefault') }}</v-btn>
                </button>
                <button type="button" class="qpa-list qpa-list--add" @click="newListOpen = true">
                    <v-icon>mdi-plus</v-icon>{{ $t('quotesAdmin.newList') }}
                </button>
            </div>
            <PriceListEditor v-if="selectedList" :key="selectedList" :list-uuid="selectedList" :locale="locale" @changed="loadLists" />
        </section>

        <!-- Drawing elements (section A) -->
        <section v-else>
            <div class="qpa-toolbar">
                <v-btn color="primary" prepend-icon="mdi-plus" @click="openType(null)">{{ $t('quotesAdmin.addElement') }}</v-btn>
            </div>
            <v-table class="qpa-table" density="comfortable">
                <thead>
                    <tr>
                        <th></th>
                        <th>{{ $t('quotesAdmin.code') }}</th>
                        <th>{{ $t('quotesAdmin.nameHe') }}</th>
                        <th>{{ $t('quotesAdmin.nameEn') }}</th>
                        <th>{{ $t('quotesAdmin.geometry') }}</th>
                        <th>{{ $t('quotesAdmin.priced') }}</th>
                        <th>{{ $t('quotesAdmin.active') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="type in types" :key="type.id" :class="{ 'qpa-off': !type.is_active }">
                        <td><v-icon :color="type.color || undefined">{{ type.icon || 'mdi-shape-outline' }}</v-icon></td>
                        <td><code>{{ type.code }}</code></td>
                        <td>{{ type.name_he }}</td>
                        <td>{{ type.name_en }}</td>
                        <td>{{ $t(`quotesAdmin.geometries.${type.geometry}`) }}</td>
                        <td><v-icon :color="type.is_priced ? 'green' : 'grey'">{{ type.is_priced ? 'mdi-check' : 'mdi-minus' }}</v-icon></td>
                        <td>
                            <v-switch :model-value="type.is_active" color="primary" density="compact" hide-details inset @update:model-value="toggleActive(type, $event)" />
                        </td>
                        <td class="text-no-wrap">
                            <v-btn icon size="small" variant="text" @click="openType(type)"><v-icon>mdi-pencil</v-icon></v-btn>
                            <v-btn v-if="!['wall', 'room'].includes(type.code)" icon size="small" variant="text" color="error" @click="removeType(type)"><v-icon>mdi-delete</v-icon></v-btn>
                        </td>
                    </tr>
                </tbody>
            </v-table>
        </section>

        <v-dialog v-model="newListOpen" max-width="440">
            <v-card>
                <v-card-title class="font-weight-bold">{{ $t('quotesAdmin.newList') }}</v-card-title>
                <v-card-text>
                    <v-text-field v-model="newList.name" :label="$t('quotes.pricing.listName')" variant="outlined" density="comfortable" hide-details class="mb-3" />
                    <v-select v-model="newList.copy_from_uuid" :items="lists.map((l) => ({ title: l.name, value: l.uuid }))" clearable
                        :label="$t('quotesAdmin.copyFrom')" variant="outlined" density="comfortable" hide-details />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="newListOpen = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="!newList.name.trim()" :loading="busy" @click="createList">{{ $t('common.create') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="typeOpen" max-width="520">
            <v-card>
                <v-card-title class="font-weight-bold">{{ typeForm.id ? $t('quotesAdmin.editElement') : $t('quotesAdmin.addElement') }}</v-card-title>
                <v-card-text class="qpa-type-form">
                    <v-text-field v-model="typeForm.code" :label="$t('quotesAdmin.code')" :disabled="!!typeForm.id" dir="ltr" v-bind="fp" :hint="$t('quotesAdmin.codeHint')" />
                    <v-text-field v-model="typeForm.name_he" :label="$t('quotesAdmin.nameHe')" v-bind="fp" />
                    <v-text-field v-model="typeForm.name_en" :label="$t('quotesAdmin.nameEn')" dir="ltr" v-bind="fp" />
                    <v-select v-model="typeForm.geometry" :items="geometryOptions" :label="$t('quotesAdmin.geometry')" v-bind="fp" />
                    <div class="qpa-type-row">
                        <v-text-field v-model.number="typeForm.default_height" type="number" step="0.01" min="0" :label="$t('quotesAdmin.defaultHeight')" suffix="m" v-bind="fp" />
                        <v-text-field v-model.number="typeForm.default_width" type="number" step="0.01" min="0" :label="$t('quotesAdmin.defaultWidth')" suffix="m" v-bind="fp" />
                    </div>
                    <div class="qpa-type-row">
                        <v-text-field v-model="typeForm.icon" :label="$t('quotesAdmin.icon')" dir="ltr" :prepend-inner-icon="typeForm.icon || 'mdi-shape-outline'" v-bind="fp" />
                        <v-text-field v-model="typeForm.color" :label="$t('quotesAdmin.color')" dir="ltr" type="color" v-bind="fp" />
                        <v-text-field v-model.number="typeForm.sort_order" type="number" :label="$t('quotesAdmin.sort')" v-bind="fp" />
                    </div>
                    <v-switch v-model="typeForm.is_priced" :label="$t('quotesAdmin.priced')" color="primary" hide-details density="compact" />
                    <v-switch v-model="typeForm.is_active" :label="$t('quotesAdmin.active')" color="primary" hide-details density="compact" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="typeOpen = false">{{ $t('common.cancel') }}</v-btn>
                    <v-btn color="primary" variant="flat" :loading="busy" :disabled="!typeForm.name_en?.trim() || (!typeForm.id && !typeForm.code?.trim())" @click="saveType">{{ $t('common.save') }}</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { AdminPricingApi } from '@/services/QuoteService'
import PriceListEditor from '@/components/quotes/PriceListEditor.vue'

/**
 * Admin → quote pricing (simpleai.pdf 3.6 "once for us in the admin"): the
 * default price lists every user starts from, and the drawing elements (A).
 */
const { t, locale } = useI18n()
const { showSnackbar } = useSnackbar()

const tab = ref('lists')
const lists = ref([])
const selectedList = ref(null)
const types = ref([])
const busy = ref(false)
const newListOpen = ref(false)
const newList = reactive({ name: '', copy_from_uuid: null })
const typeOpen = ref(false)
const typeForm = reactive({})
const fp = { variant: 'outlined', density: 'comfortable', hideDetails: 'auto', class: 'mb-3' }

const geometryOptions = computed(() => ['line', 'polygon', 'opening', 'point'].map((g) => ({ title: t(`quotesAdmin.geometries.${g}`), value: g })))

async function loadLists() {
    const res = await AdminPricingApi.priceLists()
    if (!res?.status) return
    lists.value = res.data
    if (!selectedList.value || !lists.value.some((l) => l.uuid === selectedList.value)) {
        selectedList.value = (lists.value.find((l) => l.is_default) || lists.value[0])?.uuid || null
    }
}

async function loadTypes() {
    const res = await AdminPricingApi.elementTypes()
    if (res?.status) types.value = res.data
}

async function createList() {
    busy.value = true
    const res = await AdminPricingApi.createPriceList({ ...newList })
    busy.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    newListOpen.value = false
    newList.name = ''
    newList.copy_from_uuid = null
    await loadLists()
    selectedList.value = res.data.uuid
}

async function setDefault(list) {
    const res = await AdminPricingApi.setDefault(list.uuid)
    if (res?.status) lists.value = res.data
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

function openType(type) {
    Object.keys(typeForm).forEach((k) => delete typeForm[k])
    Object.assign(typeForm, type ? { ...type } : { code: '', name_en: '', name_he: '', geometry: 'polygon', is_priced: true, is_active: true, icon: 'mdi-shape-outline', color: '#64748b', sort_order: types.value.length, default_height: null, default_width: null })
    typeOpen.value = true
}

async function saveType() {
    busy.value = true
    const payload = { ...typeForm }
    const res = typeForm.id ? await AdminPricingApi.updateElementType(typeForm.id, payload) : await AdminPricingApi.createElementType(payload)
    busy.value = false
    if (!res?.status) return showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
    typeOpen.value = false
    await loadTypes()
}

async function toggleActive(type, value) {
    const res = await AdminPricingApi.updateElementType(type.id, { is_active: value })
    if (res?.status) await loadTypes()
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

async function removeType(type) {
    if (!window.confirm(t('quotesAdmin.confirmDelete', { name: type.name_he || type.name_en }))) return
    const res = await AdminPricingApi.deleteElementType(type.id)
    if (res?.status) await loadTypes()
    else showSnackbar(res?.message || t('quotes.errors.generic'), 'error')
}

onMounted(() => {
    loadLists()
    loadTypes()
})
</script>

<style scoped>
.qpa {
    max-width: 1300px;
    padding: 24px;
}

.qpa-head h1 {
    font-size: 24px;
    font-weight: 800;
    color: #111827;
}

.qpa-head p {
    color: #6b7280;
    margin: 4px 0 14px;
}

.qpa-lists {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
}

.qpa-list {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    min-width: 200px;
    padding: 10px 12px;
    border: 2px solid #e5e7eb;
    border-radius: 12px;
    background: #fff;
    text-align: start;
    color: #111827;
    cursor: pointer;
}

.qpa-list--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.qpa-list--add {
    flex-direction: row;
    align-items: center;
    justify-content: center;
    gap: 6px;
    border-style: dashed;
    color: #16a34a;
    font-weight: 700;
}

.qpa-list-name {
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 6px;
}

.qpa-muted {
    font-size: 12px;
    color: #6b7280;
}

.qpa-toolbar {
    display: flex;
    justify-content: flex-end;
    margin-bottom: 10px;
}

.qpa-table {
    border-radius: 12px;
    overflow: hidden;
}

.qpa-off td {
    opacity: 0.55;
}

.qpa-type-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 10px;
}
</style>
