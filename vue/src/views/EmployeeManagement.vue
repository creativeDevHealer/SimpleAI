<template>
    <v-container class="org-page">
        <div class="page-header">
            <div class="page-header-icon">
                <v-icon size="28" color="white">mdi-account-group</v-icon>
            </div>
            <div>
                <h1 class="page-title">{{ $t('organization.employees.title') }}</h1>
                <p class="page-subtitle">
                    {{ $t('organization.employees.seatsUsed', { used: seatsUsed, max: seatsMax }) }}
                </p>
            </div>
        </div>

        <v-progress-linear v-if="loading" indeterminate color="primary" class="mb-4" />

        <!-- Add button -->
        <v-btn block size="large" elevation="0" class="add-btn mb-4" :disabled="!canAddMore" @click="openAddDialog">
            <v-icon start>mdi-account-plus</v-icon>
            {{ $t('organization.employees.addEmployee') }}
        </v-btn>
        <p v-if="!planAllowsEmployees" class="seat-limit-note">
            {{ $t('organization.employees.planUpgradeRequired') }}
        </p>
        <p v-else-if="!canAddMore" class="seat-limit-note">
            {{ $t('organization.employees.seatLimitReached', { max: seatsMax }) }}
        </p>

        <!-- Members list -->
        <div class="section-label">{{ $t('organization.employees.membersLabel') }}</div>
        <v-card v-for="m in members" :key="'m' + m.id" class="member-card" elevation="0">
            <div class="member-info">
                <div class="member-avatar">
                    <v-icon color="white" size="22">mdi-account</v-icon>
                </div>
                <div class="member-text">
                    <div class="member-name">
                        {{ m.name || m.email }}
                        <span v-if="m.is_owner" class="owner-badge">{{ $t('organization.employees.owner') }}</span>
                    </div>
                    <div class="member-email">{{ m.email }}</div>
                    <div class="member-role">{{ m.role ? m.role.name : $t('organization.employees.noRole') }}</div>
                </div>
            </div>
            <div class="member-actions" v-if="!m.is_owner">
                <v-btn icon variant="text" size="small" @click="openRoleDialog(m)">
                    <v-icon size="20" color="primary">mdi-shield-account</v-icon>
                </v-btn>
                <v-btn icon variant="text" size="small" @click="confirmRemove(m)">
                    <v-icon size="20" color="error">mdi-delete-outline</v-icon>
                </v-btn>
            </div>
        </v-card>

        <!-- Pending invitations -->
        <template v-if="invitations.length">
            <div class="section-label mt-5">{{ $t('organization.employees.pendingLabel') }}</div>
            <v-card v-for="inv in invitations" :key="'i' + inv.id" class="member-card invite-card" elevation="0">
                <div class="member-info">
                    <div class="member-avatar invite-avatar">
                        <v-icon color="white" size="22">mdi-email-clock</v-icon>
                    </div>
                    <div class="member-text">
                        <div class="member-name">{{ inv.email }}</div>
                        <div class="member-role">{{ inv.role ? inv.role.name : '' }}</div>
                    </div>
                </div>
                <div class="member-actions">
                    <v-btn icon variant="text" size="small" @click="resend(inv)">
                        <v-icon size="20" color="primary">mdi-email-sync</v-icon>
                    </v-btn>
                    <v-btn icon variant="text" size="small" @click="revoke(inv)">
                        <v-icon size="20" color="error">mdi-close-circle-outline</v-icon>
                    </v-btn>
                </div>
            </v-card>
        </template>

        <!-- Add dialog -->
        <v-dialog v-model="addDialog" max-width="520">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-account-plus</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('organization.employees.addEmployee') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <v-tabs v-model="addMode" density="compact" class="mb-4" color="primary" grow>
                        <v-tab value="invite">{{ $t('organization.employees.byEmail') }}</v-tab>
                        <v-tab value="direct">{{ $t('organization.employees.directCreate') }}</v-tab>
                    </v-tabs>

                    <v-text-field v-model="form.email" :label="$t('organization.employees.email')" type="email"
                        variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />

                    <template v-if="addMode === 'direct'">
                        <v-text-field v-model="form.first_name" :label="$t('organization.employees.firstName')"
                            variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />
                        <v-text-field v-model="form.last_name" :label="$t('organization.employees.lastName')"
                            variant="outlined" density="comfortable" hide-details class="modern-field mb-3" />
                        <v-text-field v-model="form.password" :label="$t('organization.employees.tempPassword')"
                            type="text" variant="outlined" density="comfortable" hide-details
                            class="modern-field mb-3" />
                    </template>

                    <v-select v-model="form.organization_role_id" :items="assignableRoles" item-title="name"
                        item-value="id" :label="$t('organization.employees.role')" variant="outlined"
                        density="comfortable" hide-details class="modern-field" />
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="addDialog = false">{{ $t('common.cancel') }}</button>
                    <button class="dialog-btn btn-primary" :disabled="saving" @click="submitAdd">
                        {{ addMode === 'invite' ? $t('organization.employees.sendInvite') : $t('common.create') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Change role dialog -->
        <v-dialog v-model="roleDialog" max-width="440">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-shield-account</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('organization.employees.changeRole') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <div class="role-target">{{ roleTarget?.name || roleTarget?.email }}</div>
                    <v-select v-model="roleTargetRoleId" :items="assignableRoles" item-title="name" item-value="id"
                        :label="$t('organization.employees.role')" variant="outlined" density="comfortable" hide-details
                        class="modern-field" />
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="roleDialog = false">{{ $t('common.cancel') }}</button>
                    <button class="dialog-btn btn-primary" :disabled="saving" @click="submitRole">{{ $t('common.save')
                        }}</button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Remove confirm dialog -->
        <v-dialog v-model="removeDialog" max-width="420">
            <v-card class="modern-dialog-card">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-danger">
                        <v-icon size="24" color="white">mdi-delete-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ $t('organization.employees.removeTitle') }}</h3>
                </div>
                <div class="modern-dialog-body">
                    <p class="remove-text">
                        {{ $t('organization.employees.removeConfirm', {
                            name: removeTarget?.name || removeTarget?.email
                        }) }}
                    </p>
                </div>
                <div class="modern-dialog-actions">
                    <button class="dialog-btn btn-cancel" @click="removeDialog = false">{{ $t('common.cancel')
                        }}</button>
                    <button class="dialog-btn btn-danger" :disabled="saving" @click="submitRemove">{{
                        $t('common.remove')
                        }}</button>
                </div>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import {
    getMembers, inviteMember, createMember, updateMemberRole,
    removeMember, resendInvitation, revokeInvitation, getRoles,
} from '@/services/OrganizationService'

const { t } = useI18n()
const { showSnackbar } = useSnackbar()

const loading = ref(false)
const saving = ref(false)
const members = ref([])
const invitations = ref([])
const roles = ref([])
const seatsUsed = ref(0)
const seatsMax = ref(0)
const planAllowsEmployees = ref(true)
const canAddServer = ref(false)

const addDialog = ref(false)
const addMode = ref('invite')
const form = ref({ email: '', first_name: '', last_name: '', password: '', organization_role_id: null })

const roleDialog = ref(false)
const roleTarget = ref(null)
const roleTargetRoleId = ref(null)

const removeDialog = ref(false)
const removeTarget = ref(null)

const canAddMore = computed(() => canAddServer.value)
// Owner role (org_manager) is not assignable to employees.
const assignableRoles = computed(() =>
    roles.value.filter((r) => r.slug !== 'org_manager')
)

const loadAll = async () => {
    loading.value = true
    try {
        const [mRes, rRes] = await Promise.all([getMembers(), getRoles()])
        if (mRes?.status) {
            members.value = mRes.data.members || []
            invitations.value = mRes.data.invitations || []
            seatsUsed.value = mRes.data.seats_used || 0
            seatsMax.value = mRes.data.seats_max || 0
            planAllowsEmployees.value = mRes.data.plan_allows_employees ?? (seatsMax.value > 0)
            canAddServer.value = mRes.data.can_add_employees ?? (seatsUsed.value < seatsMax.value)
        }
        if (rRes?.status) {
            roles.value = rRes.data.roles || []
        }
    } catch (e) {
        showSnackbar(t('organization.employees.loadError'), 'error')
    } finally {
        loading.value = false
    }
}

const openAddDialog = () => {
    form.value = {
        email: '', first_name: '', last_name: '', password: '',
        organization_role_id: assignableRoles.value[0]?.id || null,
    }
    addMode.value = 'invite'
    addDialog.value = true
}

const submitAdd = async () => {
    if (!form.value.email) return showSnackbar(t('organization.employees.emailRequired'), 'error')
    if (!form.value.organization_role_id) return showSnackbar(t('organization.employees.roleRequired'), 'error')
    saving.value = true
    try {
        let res
        if (addMode.value === 'invite') {
            res = await inviteMember(form.value.email, form.value.organization_role_id)
        } else {
            if (!form.value.password || form.value.password.length < 6) {
                saving.value = false
                return showSnackbar(t('organization.employees.passwordShort'), 'error')
            }
            res = await createMember({
                email: form.value.email,
                password: form.value.password,
                first_name: form.value.first_name,
                last_name: form.value.last_name,
                organization_role_id: form.value.organization_role_id,
            })
        }
        if (res?.status) {
            showSnackbar(res.message || t('common.saved'), 'success')
            addDialog.value = false
            await loadAll()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

const openRoleDialog = (m) => {
    roleTarget.value = m
    roleTargetRoleId.value = m.role?.id || null
    roleDialog.value = true
}

const submitRole = async () => {
    if (!roleTargetRoleId.value) return showSnackbar(t('organization.employees.roleRequired'), 'error')
    saving.value = true
    try {
        const res = await updateMemberRole(roleTarget.value.id, roleTargetRoleId.value)
        if (res?.status) {
            showSnackbar(res.message || t('common.saved'), 'success')
            roleDialog.value = false
            await loadAll()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

const confirmRemove = (m) => {
    removeTarget.value = m
    removeDialog.value = true
}

const submitRemove = async () => {
    saving.value = true
    try {
        const res = await removeMember(removeTarget.value.id)
        if (res?.status) {
            showSnackbar(res.message || t('common.removed'), 'success')
            removeDialog.value = false
            await loadAll()
        } else {
            showSnackbar(res?.message || t('common.error'), 'error')
        }
    } finally {
        saving.value = false
    }
}

const resend = async (inv) => {
    const res = await resendInvitation(inv.id)
    showSnackbar(res?.message || (res?.status ? t('common.saved') : t('common.error')), res?.status ? 'success' : 'error')
}

const revoke = async (inv) => {
    const res = await revokeInvitation(inv.id)
    if (res?.status) {
        showSnackbar(res.message || t('common.removed'), 'success')
        await loadAll()
    } else {
        showSnackbar(res?.message || t('common.error'), 'error')
    }
}

onMounted(loadAll)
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

.seat-limit-note {
    font-size: 12px;
    color: #e65100;
    text-align: center;
    margin: -8px 0 12px;
}

.section-label {
    font-size: 13px;
    font-weight: 700;
    color: #888;
    margin: 8px 4px;
}

.member-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid #eef0f3;
    margin-bottom: 10px;
}

.invite-card {
    background: #fffdf5;
}

.member-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.member-avatar {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    background: var(--main-gradient);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.invite-avatar {
    background: linear-gradient(135deg, #ff9800 0%, #e65100 100%);
}

.member-name {
    font-size: 15px;
    font-weight: 600;
    color: #222;
}

.owner-badge {
    font-size: 11px;
    font-weight: 700;
    color: #2a7d2e;
    background: #e8f5e9;
    border-radius: 6px;
    padding: 1px 8px;
    margin-inline-start: 6px;
}

.member-email {
    font-size: 12.5px;
    color: #777;
}

.member-role {
    font-size: 12px;
    color: #1976d2;
    font-weight: 600;
}

.member-actions {
    display: flex;
    gap: 2px;
}

.role-target {
    font-size: 15px;
    font-weight: 600;
    margin-bottom: 14px;
    color: #333;
}

.remove-text {
    font-size: 14px;
    color: #444;
    text-align: center;
}

/* Modern dialog shared styles */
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
