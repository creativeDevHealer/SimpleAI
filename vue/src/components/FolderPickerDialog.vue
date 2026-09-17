<template>
    <v-dialog :model-value="modelValue" max-width="520" @update:model-value="updateDialog">
        <v-card class="modern-dialog-card folder-picker-card">
            <div class="modern-dialog-header">
                <div class="modern-dialog-icon-wrap icon-primary">
                    <v-icon size="24" color="white">mdi-folder-move-outline</v-icon>
                </div>
                <div class="folder-picker-heading">
                    <h3 class="modern-dialog-title">{{ title }}</h3>
                    <p v-if="subtitle" class="modern-dialog-subtitle">{{ subtitle }}</p>
                </div>
            </div>

            <div class="modern-dialog-body folder-picker-body">
                <nav class="folder-picker-breadcrumbs" :aria-label="t('report.folder.hierarchy.breadcrumb')">
                    <button type="button" class="folder-picker-breadcrumb"
                        :class="{ 'folder-picker-breadcrumb--current': !currentParentUuid }"
                        :disabled="loading || !currentParentUuid" @click="navigateTo(null)">
                        <v-icon size="17">mdi-home-outline</v-icon>
                        <span>{{ t('report.folder.hierarchy.rootDestination') }}</span>
                    </button>
                    <template v-for="folder in breadcrumbs" :key="folder.uuid">
                        <v-icon class="folder-picker-breadcrumb-separator" size="16">mdi-chevron-right</v-icon>
                        <button type="button" class="folder-picker-breadcrumb"
                            :class="{ 'folder-picker-breadcrumb--current': folder.uuid === currentParentUuid }"
                            :disabled="loading || folder.uuid === currentParentUuid" @click="navigateTo(folder.uuid)">
                            {{ folder.name }}
                        </button>
                    </template>
                </nav>

                <div v-if="loading" class="folder-picker-loading">
                    <v-progress-circular indeterminate :size="28" :width="2" color="primary" />
                </div>
                <div v-else-if="visibleFolders.length === 0" class="folder-picker-empty">
                    <v-icon size="30">mdi-folder-open-outline</v-icon>
                    <span>{{ t('report.folder.hierarchy.pickerEmpty') }}</span>
                </div>
                <div v-else class="folder-picker-list">
                    <div v-for="folder in visibleFolders" :key="folder.uuid" class="folder-picker-row"
                        :class="{ 'folder-picker-row--selected': folder.uuid === selectedFolderUuid }">
                        <button type="button" class="folder-picker-select"
                            :disabled="loading || unselectableFolderUuids.includes(folder.uuid)"
                            :aria-label="t('report.folder.hierarchy.pickerSelect', { name: folder.name })"
                            @click="$emit('select', folder)">
                            <v-icon size="23" color="#e6a91e">mdi-folder</v-icon>
                            <span>{{ folder.name }}</span>
                            <v-icon v-if="folder.uuid === selectedFolderUuid" size="19"
                                color="#2e9d50">mdi-check-circle</v-icon>
                        </button>
                        <button v-if="folderHasChildren(folder.uuid)" type="button" class="folder-picker-enter"
                            :disabled="loading"
                            :aria-label="t('report.folder.hierarchy.pickerOpen', { name: folder.name })"
                            @click="navigateTo(folder.uuid)">
                            <v-icon size="20">mdi-chevron-right</v-icon>
                        </button>
                        <span v-else class="folder-picker-enter-placeholder" aria-hidden="true"></span>
                    </div>
                </div>
            </div>

            <div class="modern-dialog-actions folder-picker-actions">
                <button v-if="allowClear && selectedFolderUuid" type="button" class="dialog-btn btn-clear"
                    :disabled="loading" @click="$emit('clear')">
                    <v-icon size="18">mdi-folder-remove-outline</v-icon>
                    {{ t('report.folder.hierarchy.pickerClear') }}
                </button>
                <button type="button" class="dialog-btn btn-cancel" :disabled="loading" @click="updateDialog(false)">
                    {{ t('common.cancel') }}
                </button>
            </div>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getFolderBreadcrumbs } from '@/utils/folderHierarchy'

const props = defineProps({
    modelValue: { type: Boolean, default: false },
    folders: { type: Array, default: () => [] },
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    selectedFolderUuid: { type: String, default: null },
    unselectableFolderUuids: { type: Array, default: () => [] },
    allowClear: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'select', 'clear'])
const { t } = useI18n()
const currentParentUuid = ref(null)

const availableFolders = computed(() => props.folders
    .filter(folder => Number(folder.is_default) !== 1 && !folder.is_special && !folder.deleted_at)
    .sort((first, second) =>
        (Number(first.sort_order) || 0) - (Number(second.sort_order) || 0) ||
        String(first.name || '').localeCompare(String(second.name || ''))
    ))

const visibleFolders = computed(() => availableFolders.value.filter(
    folder => (folder.parent_uuid || null) === currentParentUuid.value,
))

const breadcrumbs = computed(() => currentParentUuid.value
    ? getFolderBreadcrumbs(currentParentUuid.value, availableFolders.value)
    : [])

const folderHasChildren = folderUuid => availableFolders.value.some(
    folder => folder.parent_uuid === folderUuid,
)

const navigateTo = folderUuid => {
    if (props.loading) return
    currentParentUuid.value = folderUuid
}

const updateDialog = value => {
    if (!value && props.loading) return
    emit('update:modelValue', value)
}

watch(() => props.modelValue, isOpen => {
    if (isOpen) currentParentUuid.value = null
})
</script>

<style scoped>
.modern-dialog-card {
    overflow: hidden;
    border-radius: 20px !important;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 24px 16px;
    border-bottom: 1px solid #f0f2f5;
}

.modern-dialog-icon-wrap {
    display: flex;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
}

.icon-primary {
    background: var(--main-gradient, linear-gradient(135deg, #6654e8, #4f46d8));
}

.folder-picker-heading {
    min-width: 0;
}

.modern-dialog-title {
    margin: 0;
    color: #222;
    font-size: 17px;
    font-weight: 700;
}

.modern-dialog-subtitle {
    overflow: hidden;
    margin: 5px 0 0;
    color: #8a94a4;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.folder-picker-body {
    padding: 18px 24px 8px;
}

.folder-picker-breadcrumbs {
    display: flex;
    min-height: 34px;
    align-items: center;
    gap: 3px;
    overflow-x: auto;
    padding-bottom: 10px;
    white-space: nowrap;
}

.folder-picker-breadcrumb {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 7px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #667085;
    font-family: inherit;
    font-size: 12px;
    cursor: pointer;
}

.folder-picker-breadcrumb:not(:disabled):hover {
    background: #f2f5f3;
    color: #2f6f45;
}

.folder-picker-breadcrumb--current {
    color: #27364a;
    font-weight: 700;
}

.folder-picker-breadcrumb-separator {
    flex: 0 0 auto;
    color: #a7b0bd;
}

.folder-picker-list {
    display: grid;
    max-height: 310px;
    gap: 8px;
    overflow-y: auto;
}

.folder-picker-row {
    display: grid;
    min-height: 50px;
    grid-template-columns: minmax(0, 1fr) 42px;
    overflow: hidden;
    border: 1px solid #dfe5eb;
    border-radius: 8px;
    background: #fff;
    transition: border-color 0.16s ease, background-color 0.16s ease;
}

.folder-picker-row:hover {
    border-color: #c9d4de;
}

.folder-picker-row--selected {
    border-color: #9bd3ab;
    background: #f2faf4;
}

.folder-picker-select {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 10px;
    padding: 10px 13px;
    border: 0;
    background: transparent;
    color: #344054;
    font-family: inherit;
    font-size: 14px;
    font-weight: 650;
    text-align: start;
    cursor: pointer;
}

.folder-picker-select span {
    overflow: hidden;
    flex: 1;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.folder-picker-select:disabled {
    cursor: default;
    opacity: 0.55;
}

.folder-picker-enter {
    display: grid;
    width: 42px;
    height: 100%;
    place-items: center;
    border: 0;
    border-inline-start: 1px solid #e7ebef;
    background: #f8faf9;
    color: #667085;
    cursor: pointer;
}

.folder-picker-enter:hover {
    background: #edf5ef;
    color: #26713f;
}

.folder-picker-enter-placeholder {
    border-inline-start: 1px solid #f0f2f4;
    background: #fbfcfc;
}

.folder-picker-loading,
.folder-picker-empty {
    display: flex;
    min-height: 120px;
    align-items: center;
    justify-content: center;
}

.folder-picker-empty {
    flex-direction: column;
    gap: 8px;
    color: #8993a2;
    font-size: 13px;
}

.modern-dialog-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    justify-content: flex-end;
    padding: 16px 24px 20px;
}

.dialog-btn {
    display: inline-flex;
    min-height: 42px;
    align-items: center;
    gap: 6px;
    padding: 10px 18px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.btn-cancel {
    border: 1px solid #d8dee6;
    background: #fff;
    color: #465467;
}

.btn-clear {
    margin-inline-end: auto;
    border: 1px solid #f1c3c3;
    background: #fff7f7;
    color: #bd3535;
}

.dialog-btn:disabled {
    cursor: wait;
    opacity: 0.6;
}

@media (max-width: 600px) {
    .modern-dialog-header,
    .folder-picker-body,
    .modern-dialog-actions {
        padding-inline: 18px;
    }
}
</style>