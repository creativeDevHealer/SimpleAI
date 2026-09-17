<template>
    <div class="rf">
        <div class="rf-row">
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.firstName') }}</label>
                <v-text-field :model-value="modelValue.recipient_first_name" v-bind="field" @update:model-value="set('recipient_first_name', $event)" />
            </div>
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.lastName') }}</label>
                <v-text-field :model-value="modelValue.recipient_last_name" v-bind="field" @update:model-value="set('recipient_last_name', $event)" />
            </div>
        </div>
        <div class="rf-field">
            <label>{{ $t('quotes.recipient.address') }}</label>
            <v-text-field :model-value="modelValue.recipient_address" v-bind="field" @update:model-value="set('recipient_address', $event)" />
        </div>
        <div class="rf-row">
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.zip') }}</label>
                <v-text-field :model-value="modelValue.recipient_zip" v-bind="field" inputmode="numeric" @update:model-value="set('recipient_zip', $event)" />
            </div>
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.phone') }}</label>
                <v-text-field :model-value="modelValue.recipient_phone" v-bind="field" type="tel" @update:model-value="set('recipient_phone', $event)" />
            </div>
        </div>
        <div class="rf-field">
            <label>{{ $t('quotes.recipient.email') }}</label>
            <v-text-field :model-value="modelValue.recipient_email" v-bind="field" type="email" @update:model-value="set('recipient_email', $event)" />
        </div>
        <div class="rf-row">
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.claimNumber') }}</label>
                <v-text-field :model-value="modelValue.claim_number" v-bind="field" @update:model-value="set('claim_number', $event)" />
            </div>
            <div class="rf-field">
                <label>{{ $t('quotes.recipient.receivedDate') }}</label>
                <v-text-field :model-value="modelValue.received_date" v-bind="field" type="date" @update:model-value="set('received_date', $event)" />
            </div>
        </div>
    </div>
</template>

<script setup>
/**
 * Who the quote is addressed to (simpleai.pdf 3.2 — "edit quote recipient"):
 * name, surname, address, claim #, ZIP, phone and the date the quote was received.
 */
const props = defineProps({
    modelValue: { type: Object, required: true },
})
const emit = defineEmits(['update:modelValue', 'field'])

const field = { variant: 'outlined', density: 'comfortable', hideDetails: true, class: 'custom-field' }

const set = (key, value) => {
    emit('update:modelValue', { ...props.modelValue, [key]: value })
    emit('field', key, value)
}
</script>

<style scoped>
.rf {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.rf-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.rf-field label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #333;
    margin-bottom: 6px;
}

.custom-field :deep(.v-field) {
    border-radius: 10px;
    background-color: #f8f9fa;
}

@media (max-width: 480px) {
    .rf-row {
        grid-template-columns: 1fr;
    }
}
</style>
