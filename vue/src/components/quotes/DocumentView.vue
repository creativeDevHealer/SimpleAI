<template>
    <article class="dv" :dir="doc.dir" :lang="doc.locale">
        <div v-if="doc.stamp" class="dv-stamp" :class="{ 'dv-stamp--paid': doc.status === 'paid' }">{{ doc.stamp }}</div>

        <header class="dv-top">
            <div class="dv-brand">
                <img v-if="c.logo" :src="c.logo" alt="" class="dv-logo" />
                <div>
                    <div class="dv-brand-name">{{ c.name }}</div>
                    <div class="dv-brand-meta">{{ [c.address, c.phone, c.email, c.website].filter(Boolean).join(' · ') }}</div>
                </div>
            </div>
            <div class="dv-head">
                <h2 class="dv-doc-title">{{ doc.title }}</h2>
                <div class="dv-number">{{ doc.number }}</div>
                <div class="dv-dates">
                    {{ doc.date_label }}: {{ date(doc.date) }}
                    <template v-if="doc.second_date"> · {{ doc.second_date_label }}: {{ date(doc.second_date) }}</template>
                </div>
                <span v-if="doc.revision > 1" class="dv-chip">{{ l.revision }} {{ doc.revision }}</span>
            </div>
        </header>

        <div class="dv-parties">
            <div class="dv-party">
                <h3>{{ l.from }}</h3>
                <div class="dv-party-name">{{ c.name }}</div>
                <div v-if="c.person && c.person !== c.name">{{ c.person }}</div>
                <div v-if="c.address">{{ c.address }}</div>
                <div v-if="c.phone">{{ l.phone }}: {{ c.phone }}</div>
                <div v-if="c.email">{{ l.email }}: {{ c.email }}</div>
            </div>
            <div class="dv-party">
                <h3>{{ doc.kind === 'invoice' ? l.bill_to : l.prepared_for }}</h3>
                <div class="dv-party-name">{{ doc.client.name || '—' }}</div>
                <div v-if="doc.client.address">{{ doc.client.address }} {{ doc.client.zip || '' }}</div>
                <div v-if="doc.client.phone">{{ l.phone }}: {{ doc.client.phone }}</div>
                <div v-if="doc.client.email">{{ l.email }}: {{ doc.client.email }}</div>
                <div v-if="doc.client.claim_number">{{ l.claim_number }} {{ doc.client.claim_number }}</div>
                <div v-if="doc.client.received_date">{{ l.received_date }}: {{ date(doc.client.received_date) }}</div>
            </div>
        </div>

        <p v-if="doc.project" class="dv-project"><strong>{{ l.project }}:</strong> {{ doc.project }}</p>

        <div class="dv-table-wrap">
            <table class="dv-table">
                <thead>
                    <tr>
                        <th class="dv-col-item">{{ l.item }}</th>
                        <th class="dv-num">{{ l.qty }}</th>
                        <th>{{ l.unit }}</th>
                        <template v-if="doc.show_prices">
                            <th class="dv-num">{{ l.unit_price }}</th>
                            <th v-if="hasDiscount" class="dv-num">{{ l.discount }}</th>
                            <th class="dv-num">{{ l.line_total }}</th>
                        </template>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!doc.items.length"><td :colspan="colCount" class="dv-empty">{{ l.no_items }}</td></tr>
                    <template v-for="group in groups" :key="group.key">
                        <tr v-if="showGroups" class="dv-group"><td :colspan="colCount">{{ group.name }}</td></tr>
                        <tr v-for="(item, i) in group.items" :key="`${group.key}-${i}`">
                            <td>
                                <div class="dv-item-name">{{ item.name }}<span v-if="item.element && item.element !== item.name" class="dv-muted"> · {{ item.element }}</span></div>
                                <div v-if="item.description" class="dv-item-desc">{{ item.description }}</div>
                                <div v-if="item.client_note" class="dv-item-note">{{ item.client_note }}</div>
                            </td>
                            <td class="dv-num">{{ qty(item.qty) }}</td>
                            <td>{{ item.unit_label }}</td>
                            <template v-if="doc.show_prices">
                                <td class="dv-num">{{ money(item.unit_price) }}</td>
                                <td v-if="hasDiscount" class="dv-num">{{ item.discount_pct > 0 ? `${item.discount_pct}%` : '' }}</td>
                                <td class="dv-num">{{ money(item.line_total) }}<div v-if="item.min_applied" class="dv-muted dv-small">{{ l.minimum_charge }}</div></td>
                            </template>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <table v-if="doc.show_prices" class="dv-totals">
            <tr><td>{{ l.subtotal }}</td><td class="dv-num">{{ money(doc.subtotal) }}</td></tr>
            <tr><td>{{ doc.tax_label }} ({{ doc.tax_rate }}%)</td><td class="dv-num">{{ money(doc.tax_amount) }}</td></tr>
            <tr class="dv-grand"><td>{{ l.grand_total }}</td><td class="dv-num">{{ money(doc.total) }}</td></tr>
        </table>

        <section v-if="doc.cancel_reason" class="dv-block"><h4>{{ l.cancel_reason }}</h4><p>{{ doc.cancel_reason }}</p></section>
        <section v-if="doc.notes" class="dv-block"><h4>{{ l.notes }}</h4><p>{{ doc.notes }}</p></section>
        <section v-if="doc.terms" class="dv-block"><h4>{{ l.terms }}</h4><p>{{ doc.terms }}</p></section>

        <footer v-if="doc.mode === 'quote' || doc.kind === 'invoice'" class="dv-signatures">
            <div class="dv-sig">
                <div class="dv-sig-box"><img v-if="doc.contractor_signature" :src="doc.contractor_signature" alt="" /></div>
                <div class="dv-sig-line">{{ l.contractor_signature }}<template v-if="c.person"> — {{ c.person }}</template></div>
            </div>
            <div v-if="doc.kind !== 'invoice'" class="dv-sig">
                <div class="dv-sig-box">
                    <img v-if="doc.client_signature" :src="doc.client_signature" alt="" />
                    <slot v-else name="client-signature" />
                </div>
                <div class="dv-sig-line">
                    {{ l.client_signature }}
                    <template v-if="doc.client_signed_name"> — {{ doc.client_signed_name }}</template>
                    <template v-if="doc.signed_at"> · {{ l.signed_on }} {{ date(doc.signed_at) }}</template>
                </div>
            </div>
        </footer>
    </article>
</template>

<script setup>
import { computed } from 'vue'
import { formatMoney, formatQty } from '@/utils/quoteUnits'

/**
 * On-screen rendering of a quote, bill of quantities or invoice — the same
 * document object the PDF template and the client's link use.
 */
const props = defineProps({
    doc: { type: Object, required: true },
})

const l = computed(() => props.doc.labels || {})
const c = computed(() => props.doc.contractor || {})
const money = (v) => formatMoney(v, props.doc.currency, props.doc.locale)
const qty = (v) => formatQty(v)
const date = (v) => {
    if (!v) return ''
    const d = new Date(String(v).length <= 10 ? `${v}T00:00:00` : String(v).replace(' ', 'T'))
    return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString(props.doc.locale === 'he' ? 'he-IL' : 'en-US')
}

const hasDiscount = computed(() => props.doc.items.some((i) => i.discount_pct > 0))
const colCount = computed(() => 3 + (props.doc.show_prices ? 2 + (hasDiscount.value ? 1 : 0) : 0))

const groups = computed(() => {
    const map = new Map()
    for (const item of props.doc.items) {
        const key = item.room || ''
        if (!map.has(key)) map.set(key, { key, name: key || l.value.general, items: [] })
        map.get(key).items.push(item)
    }
    return [...map.values()]
})
const showGroups = computed(() => groups.value.length > 1 || (groups.value.length === 1 && groups.value[0].key !== ''))
</script>

<style scoped>
.dv {
    position: relative;
    background: #fff;
    color: #1f2937;
    border-radius: 14px;
    padding: 26px 26px 30px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    font-size: 13.5px;
    line-height: 1.5;
    overflow: hidden;
}

.dv-stamp {
    position: absolute;
    top: 38%;
    inset-inline: 0;
    text-align: center;
    font-size: clamp(48px, 12vw, 96px);
    font-weight: 900;
    color: rgba(220, 38, 38, 0.13);
    transform: rotate(-16deg);
    pointer-events: none;
    letter-spacing: 6px;
}

.dv-stamp--paid {
    color: rgba(22, 163, 74, 0.15);
}

.dv-top {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 16px;
    padding-bottom: 14px;
    border-bottom: 3px solid #2ab252;
}

.dv-brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.dv-logo {
    max-height: 56px;
    max-width: 160px;
    object-fit: contain;
}

.dv-brand-name {
    font-size: 17px;
    font-weight: 800;
    color: #111827;
}

.dv-brand-meta {
    font-size: 12px;
    color: #6b7280;
}

.dv-head {
    text-align: end;
}

.dv-doc-title {
    margin: 0;
    font-size: 24px;
    font-weight: 800;
    color: #14532d;
}

.dv-number {
    font-weight: 700;
    color: #374151;
}

.dv-dates {
    font-size: 12px;
    color: #6b7280;
}

.dv-chip {
    display: inline-block;
    margin-top: 4px;
    padding: 1px 9px;
    border-radius: 10px;
    background: #dcfce7;
    color: #166534;
    font-size: 11px;
    font-weight: 700;
}

.dv-parties {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin: 16px 0 10px;
}

.dv-party {
    background: #f8faf8;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 10px 12px;
    color: #4b5563;
    font-size: 12.5px;
}

.dv-party h3 {
    margin: 0 0 4px;
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #16a34a;
}

.dv-party-name {
    font-size: 14px;
    font-weight: 700;
    color: #111827;
}

.dv-project {
    margin: 0 0 8px;
}

.dv-table-wrap {
    overflow-x: auto;
}

.dv-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 460px;
}

.dv-table th {
    background: #f3f4f6;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #374151;
    padding: 7px 8px;
    text-align: start;
    border-bottom: 1px solid #d1d5db;
}

.dv-table td {
    padding: 8px;
    border-bottom: 1px solid #eef0f2;
    vertical-align: top;
}

.dv-col-item {
    width: 46%;
}

.dv-num {
    text-align: end !important;
    white-space: nowrap;
}

.dv-group td {
    background: #f0fdf4;
    color: #166534;
    font-weight: 700;
    padding: 5px 8px;
}

.dv-item-name {
    font-weight: 700;
    color: #111827;
}

.dv-item-desc {
    font-size: 12px;
    color: #6b7280;
    white-space: pre-line;
}

.dv-item-note {
    font-size: 12px;
    color: #92400e;
}

.dv-muted {
    color: #9ca3af;
    font-weight: 400;
}

.dv-small {
    font-size: 10.5px;
}

.dv-empty {
    text-align: center;
    color: #9ca3af;
    padding: 20px;
}

.dv-totals {
    margin-top: 10px;
    margin-inline-start: auto;
    min-width: 260px;
    border-collapse: collapse;
}

.dv-totals td {
    padding: 4px 8px;
}

.dv-grand td {
    font-size: 16px;
    font-weight: 800;
    border-top: 2px solid #111827;
    padding-top: 7px;
}

.dv-block {
    margin-top: 16px;
}

.dv-block h4 {
    margin: 0 0 3px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: #16a34a;
}

.dv-block p {
    margin: 0;
    white-space: pre-line;
    color: #374151;
}

.dv-signatures {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
    margin-top: 26px;
}

.dv-sig-box {
    min-height: 70px;
    display: flex;
    align-items: flex-end;
}

.dv-sig-box img {
    max-height: 64px;
    max-width: 220px;
}

.dv-sig-line {
    border-top: 1px solid #9ca3af;
    padding-top: 5px;
    font-size: 12px;
    color: #6b7280;
}

@media (max-width: 560px) {
    .dv {
        padding: 18px 14px 22px;
        font-size: 13px;
    }

    .dv-parties,
    .dv-signatures {
        grid-template-columns: 1fr;
    }

    .dv-head {
        text-align: start;
    }
}
</style>
