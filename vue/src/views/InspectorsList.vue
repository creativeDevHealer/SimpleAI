<template>
    <v-container class="inspectors-container">
        <v-card class="inspectors-card" elevation="0">
            <!-- כותרת -->
            <div class="page-header">
                <h1 class="page-title">{{ $t('inspectors.title') }}</h1>
                <p class="page-subtitle">{{ $t('inspectors.subtitle') }}</p>
            </div>

            <!-- כפתור הוספה -->
            <div class="action-header">
                <v-btn prepend-icon="mdi-plus" :disabled="!canAddInspector || loading" @click="goToAdd" class="add-btn"
                    size="large" elevation="0">
                    {{ $t('inspectors.addNew') }}
                </v-btn>
                <span v-if="!canAddInspector" class="limit-text">{{ $t('inspectors.limitReached') }}</span>
            </div>

            <!-- טוען -->
            <div v-if="loading && inspectors.length === 0" class="loading-container">
                <v-progress-circular indeterminate color="primary" />
            </div>

            <!-- רשימת בודקים -->
            <div v-else-if="inspectors.length > 0" class="inspectors-list">
                <v-card v-for="inspector in inspectors" :key="inspector.uuid" class="inspector-card" elevation="0"
                    @click="goToEdit(inspector.uuid)">
                    <v-card-text>
                        <div class="inspector-header">
                            <div class="inspector-info">
                                <h3 class="inspector-name">{{ inspector.name }}</h3>
                            </div>

                            <div class="inspector-actions">
                                <v-btn icon size="small" @click.stop="confirmDelete(inspector)"
                                    :title="$t('inspectors.delete')" class="action-icon-btn delete-icon-btn">
                                    <v-icon>mdi-delete</v-icon>
                                </v-btn>
                            </div>
                        </div>
                    </v-card-text>
                </v-card>
            </div>

            <!-- אין בודקים -->
            <div v-else class="empty-state">
                <v-icon size="80" color="grey-lighten-1">mdi-account-tie</v-icon>
                <p class="empty-text">{{ $t('inspectors.empty') }}</p>
                <v-btn prepend-icon="mdi-plus" @click="goToAdd" class="add-btn" size="large" elevation="0">
                    {{ $t('inspectors.addFirst') }}
                </v-btn>
            </div>
        </v-card>

        <!-- דיאלוג אישור מחיקה -->
        <v-dialog v-model="deleteDialog" max-width="400">
            <v-card>
                <v-card-title class="delete-dialog-title">
                    <v-icon color="error" class="me-2">mdi-alert-circle</v-icon>
                    {{ $t('inspectors.deleteConfirm') }}
                </v-card-title>
                <v-card-text>
                    {{ $t('inspectors.deleteMessage') }} <strong>{{ inspectorToDelete?.name }}</strong>?
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn variant="text" @click="deleteDialog = false" class="dialog-cancel-btn">{{ $t('common.cancel')
                    }}</v-btn>
                    <v-btn variant="flat" @click="deleteInspector" :loading="deleting" class="dialog-delete-btn">
                        {{ $t('common.delete') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useInspectorStore } from '@/stores/inspector'
import { useSnackbar } from '@/composables/useSnackbar'

const router = useRouter()
const { t } = useI18n()
const inspectorStore = useInspectorStore()
const { showSnackbar } = useSnackbar()
const setBackButton = inject('setBackButton')

const loading = ref(false)
const deleting = ref(false)
const deleteDialog = ref(false)
const inspectorToDelete = ref(null)

const inspectors = computed(() => inspectorStore.allInspectors)
const canAddInspector = computed(() => inspectorStore.canAddInspector)

const truncate = (text, length) => {
    if (!text) return ''
    return text.length > length ? text.substring(0, length) + '...' : text
}

const loadInspectors = async () => {
    loading.value = true
    const result = await inspectorStore.loadInspectors()
    loading.value = false

    if (!result.status) {
        showSnackbar(result.message || t('inspectors.form.error'), 'error')
    }
}

const goToAdd = () => {
    router.push('/inspectors/add')
}

const goToEdit = (uuid) => {
    router.push(`/inspectors/edit/${uuid}`)
}

const confirmDelete = (inspector) => {
    inspectorToDelete.value = inspector
    deleteDialog.value = true
}

const deleteInspector = async () => {
    if (!inspectorToDelete.value) return

    deleting.value = true
    const result = await inspectorStore.deleteInspector(inspectorToDelete.value.uuid)
    deleting.value = false

    if (result.status) {
        showSnackbar(t('inspectors.deleteSuccess'), 'success')
        deleteDialog.value = false
        inspectorToDelete.value = null
    } else {
        showSnackbar(result.message || t('inspectors.form.error'), 'error')
    }
}

const goBack = () => {
    router.push('/profile')
}

onMounted(() => {
    setBackButton(true, goBack)
    loadInspectors()
})

onUnmounted(() => {
    setBackButton(false, null)
})
</script>

<style scoped>
.inspectors-container {
    min-height: 100vh;
    padding: 40px 20px;
    padding-bottom: calc(90px + var(--safe-area-bottom, 0px));
}

.inspectors-card {
    max-width: 900px;
    width: 100%;
    margin: 0 auto;
    padding: 32px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* כותרת */
.page-header {
    text-align: center;
    margin-bottom: 5px;
    padding-bottom: 20px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    margin: 0;
}

/* כפתור הוספה */
.action-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 24px;
}

.add-btn {
    height: 38px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 12px;
    background: var(--main-gradient);
    color: #fff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.2s ease;
}

.add-btn:not(:disabled):active {
    opacity: 0.85;
}

.add-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

.limit-text {
    font-size: 13px;
    color: #ff9800;
    font-weight: 500;
}

/* טוען */
.loading-container {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

/* רשימת בודקים */
.inspectors-list {
    display: flex;
    flex-direction: column;
}

.inspector-card {
    border-radius: 12px;
    transition: all 0.2s ease;
    cursor: pointer;
}

.inspector-card :deep(.v-card-text) {
    padding: 12px 16px;
}

.inspector-card:hover {
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15) !important;
    transform: translateY(-2px);
}

.inspector-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
}

.inspector-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: baseline;
    gap: 6px;
}

.inspector-name {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin: 0;
}

.default-chip {
    font-size: 11px;
    width: fit-content;
}

.inspector-actions {
    display: flex;
    gap: 8px;
}

.action-icon-btn {
    border-radius: 10px;
    transition: all 0.2s ease;
}

.default-icon-btn {
    background-color: rgba(76, 175, 80, 0.1);
    color: #4caf50;
}

.default-icon-btn:hover {
    background-color: rgba(76, 175, 80, 0.2);
}

.delete-icon-btn {
    background-color: rgba(239, 83, 80, 0.1);
    color: #ef5350;
}

.delete-icon-btn:hover {
    background-color: rgba(239, 83, 80, 0.2);
}

/* אין בודקים */
.empty-state {
    text-align: center;
    padding: 80px 20px;
}

.empty-text {
    font-size: 16px;
    color: #666;
    margin: 16px 0 24px 0;
}

/* דיאלוג מחיקה */
.delete-dialog-title {
    display: flex;
    align-items: center;
    font-size: 18px;
    font-weight: 600;
}

.dialog-cancel-btn {
    text-transform: none;
    font-weight: 500;
}

.dialog-delete-btn {
    height: 40px;
    text-transform: none;
    font-weight: 600;
    border-radius: 8px;
    background: linear-gradient(135deg, #ef5350 0%, #e53935 100%);
    color: #fff;
    box-shadow: 0 2px 8px rgba(239, 83, 80, 0.3);
}

.dialog-delete-btn:active {
    opacity: 0.85;
}

/* Responsive */
@media (max-width: 768px) {
    .inspectors-container {
        padding: 20px 16px;
    }

    .inspectors-card {
        padding: 24px 20px;
    }

    .page-title {
        font-size: 24px;
    }

}
</style>
