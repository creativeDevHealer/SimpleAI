<template>
    <v-container class="org-page">
        <div class="page-header">
            <div class="page-header-icon">
                <v-icon size="28" color="white">mdi-shield-key</v-icon>
            </div>
            <div>
                <h1 class="page-title">{{ $t('organization.roles.title') }}</h1>
                <p class="page-subtitle">{{ $t('organization.roles.subtitle') }}</p>
            </div>
        </div>

        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

        <v-btn block size="large" elevation="0" class="add-btn mb-4" @click="openCreate">
            <v-icon start>mdi-plus</v-icon>
            {{ $t('organization.roles.addRole') }}
        </v-btn>

        <v-card v-for="role in roles" :key="role.id" class="role-card" elevation="0">
            <div class="role-head">
                <div class="role-title">
                    {{ role.name }}
                    <span v-if="role.is_system_default" class="system-badge">{{ $t('organization.roles.system')
                        }}</span>
                </div>
                <div class="role-actions" v-if="!role.is_system_default">
                    <v-btn icon variant="text" size="small" @click="openEdit(role)">
                        <v-icon size="20" color="primary">mdi-pencil</v-icon>
                    </v-btn>
                    <v-btn icon variant="text" size="small" @click="confirmDelete(role)">
                        <v-icon size="20" color="error">mdi-delete-outline</v-icon>
                    </v-btn>
                </div>
            </div>
            <div class="role-perms">
                <v-chip v-for="p in role.permissions" :key="p" size="x-small" class="perm-chip" variant="tonal">
                    {{ $t('organization.permissions.' + p) }}
                </v-chip>
                <span v-if="!role.permissions || !role.permissions.length" class="no-perms">
                    {{ $t('organization.roles.noPermissions') }}
                </span>
            </div>
        </v-card>

        <!-- Create / edit dialog -->
        <v-dialog v-model="dialog" max-width="520">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-shield-key</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">
                        {{ editing ? $t('organization.roles.editRole') : $t('organization.roles.addRole') }}
                    </h3>
                </div>
                <div class="modern-dialog-body">
                    <v-text-field v-model="form.name" :label="$t('organization.roles.roleName')" variant="outlined"
                        density="comfortable" hide-details class="modern-field mb-4" />
                    <div class="perms-label">{{ $t('organization.roles.permissionsLabel') }}</div>
                    <div class="perms-grid">
                        <label v-for="p in availablePermissions" :key="p" class="perm-row">
                            <input type="checkbox" :value="p" v-model="form.permissions" />
                            <span>{{ $t('organization.permissions.' + p) }}</span>
                        </label>
                    </div>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="dialog = false">{{ $t('common.cancel') }}</button>
                    <button class="dialog-btn btn-primary" :disabled="saving" @click="submit">{{ $t('common.save')
                        }}</button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Delete confirm -->
        <v-dialog v-model="deleteDialog" max-width="420">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-delete-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('organization.roles.deleteTitle') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <p class="remove-text">{{ $t('organization.roles.deleteConfirm', { name: deleteTarget?.name }) }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="deleteDialog = false">{{ $t('common.cancel')
                        }}</button>
                    <button class="dialog-btn btn-danger" :disabled="saving" @click="submitDelete">{{
                        $t('common.delete') }}</button>
                </div>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { getRoles, createRole, updateRole, deleteRole } from '@/services/OrganizationService'

const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const loading = ref(false)
const saving = ref(false)
const roles = ref([])
const availablePermissions = ref([])

const dialog = ref(false)
const editing = ref(false)
const editId = ref(null)
const form = ref({ name: '', permissions: [] })

const deleteDialog = ref(false)
const deleteTarget = ref(null)

const load = async () => {
    loading.value = true
    try {
        const res = await getRoles()
        if (res?.status) {
            roles.value = res.data.roles || []
            availablePermissions.value = res.data.available_permissions || []
        }
    } catch (e) {
        showSnackbar(t('common.error'), 'error')
    } finally {
        loading.value = false
    }
}

const openCreate = () => {
    editing.value = false
    editId.value = null
    form.value = { name: '', permissions: [] }
    dialog.value = true
}

const openEdit = (role) => {
    editing.value = true
    editId.value = role.id
    form.value = { name: role.name, permissions: [...(role.permissions || [])] }
    dialog.value = true
}

const submit = async () => {
    if (!form.value.name.trim()) return showSnackbar(t('organization.roles.nameRequired'), 'error')
    saving.value = true
    try {
        const res = editing.value
            ? await updateRole(editId.value, { name: form.value.name, permissions: form.value.permissions })
            : await createRole(form.value.name, form.value.permissions)
        if (res?.status) {
            showSnackbar(res.message || t('common.saved'), 'success')
            dialog.value = false
            await load()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

const confirmDelete = (role) => {
    deleteTarget.value = role
    deleteDialog.value = true
}

const submitDelete = async () => {
    saving.value = true
    try {
        const res = await deleteRole(deleteTarget.value.id)
        if (res?.status) {
            showSnackbar(res.message || t('common.deleted'), 'success')
            deleteDialog.value = false
            await load()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

onMounted(load)
</script>

<style scoped>
.org-page {
    max-width: 700px;
    padding: 24px 16px calc(40px + var(--safe-area-bottom, 0px));
}

.page-header {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 22px;
}

.page-header-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: var(--main-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.page-title {
    font-size: 22px;
    font-weight: 700;
    margin: 0;
    color: #222;
}

.page-subtitle {
    font-size: 13px;
    color: #777;
    margin: 2px 0 0;
}

.add-btn {
    background: var(--main-gradient);
    color: #fff;
    border-radius: 12px;
    font-weight: 600;
}

.role-card {
    padding: 16px;
    border-radius: 14px;
    border: 1px solid #eef0f3;
    margin-bottom: 12px;
}

.role-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
}

.role-title {
    font-size: 16px;
    font-weight: 700;
    color: #222;
}

.system-badge {
    font-size: 11px;
    font-weight: 700;
    color: #555;
    background: #eceff1;
    border-radius: 6px;
    padding: 1px 8px;
    margin-inline-start: 6px;
}

.role-perms {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.perm-chip {
    font-size: 11px;
}

.no-perms {
    font-size: 12px;
    color: #999;
}

.perms-label {
    font-size: 13px;
    font-weight: 700;
    color: #666;
    margin-bottom: 10px;
}

.perms-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.perm-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #333;
    cursor: pointer;
}

.perm-row input {
    width: 16px;
    height: 16px;
    accent-color: #2ab252;
}

.remove-text {
    font-size: 14px;
    color: #444;
    text-align: center;
}

.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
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

.icon-primary {
    background: var(--main-gradient);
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

.modern-field :deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background: #f8f9fa;
}

.modern-dialog-actions {
    display: flex;
    gap: 10px;
    padding: 16px 24px 20px;
    justify-content: flex-end;
}

.dialog-btn {
    display: flex;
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

.btn-primary {
    background: var(--main-gradient);
    color: white;
    box-shadow: 0 3px 10px rgba(42, 178, 82, 0.35);
}

.btn-primary:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.btn-danger {
    background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
    color: white;
}

.btn-danger:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}
</style>
