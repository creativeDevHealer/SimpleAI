<template>
    <div class="org-hub">

        <!-- ─── Header ─── -->
        <div class="hub-header">
            <div class="hub-header-bg" />
            <div class="hub-header-content">
                <div class="hub-org-logo">
                    <img v-if="orgLogo" :src="getImgUrl(orgLogo)" alt="logo" class="hub-logo-img" />
                    <v-icon v-else size="32" color="white">mdi-office-building</v-icon>
                </div>
                <div class="hub-org-info">
                    <h1 class="hub-org-name">{{ orgName }}</h1>
                    <p v-if="hasSeatData" class="hub-seat-badge">
                        <v-icon size="14" color="rgba(255,255,255,0.8)">mdi-account-group</v-icon>
                        {{ seatsUsed }}/{{ seatsMax }} {{ $t('organization.employees.membersLabel') }}
                    </p>
                </div>
            </div>

            <!-- Tab pills -->
            <div class="hub-tabs">
                <button v-for="tab in tabs" :key="tab.key" :class="['hub-tab', { active: activeTab === tab.key }]"
                    @click="activeTab = tab.key">
                    <v-icon size="18">{{ tab.icon }}</v-icon>
                    <span>{{ tab.label }}</span>
                </button>
            </div>
        </div>

        <!-- ─── Loading ─── -->
        <div v-if="loading" class="hub-loading">
            <v-progress-circular indeterminate color="primary" size="40" />
        </div>

        <div v-else class="hub-body">

            <!-- ═══ TAB: MEMBERS ═══ -->
            <div v-if="activeTab === 'members' && authStore.canManageEmployees" class="tab-pane">

                <!-- Seat gauge -->
                <div class="seat-gauge">
                    <div class="seat-gauge-bar">
                        <div class="seat-gauge-fill" :style="{ width: seatPercent + '%' }" />
                    </div>
                    <span class="seat-gauge-label">{{ t('organization.hub.seatsInUse', { used: seatsUsed, max: seatsMax }) }}</span>
                </div>

                <!-- Add member FAB -->
                <button :class="['add-fab', { disabled: !canAddMore }]" :disabled="!canAddMore" @click="openAddDialog">
                    <v-icon color="white" size="22">mdi-account-plus</v-icon>
                    <span>{{ $t('organization.employees.addEmployee') }}</span>
                </button>

                <!-- Members -->
                <p class="list-section-title" v-if="members.length">{{ t('organization.hub.activeEmployees') }}</p>
                <div class="member-list">
                    <div v-for="m in members" :key="'m' + m.id" class="member-row">

                        <!-- Avatar (inline start) -->
                        <div class="member-avatar-wrap" :class="{ owner: m.is_owner }">
                            <span class="member-initials">{{ initials(m.name || m.email) }}</span>
                        </div>

                        <!-- Info column -->
                        <div class="member-info">
                            <span class="member-name">{{ memberDisplayName(m) }}</span>
                            <span v-if="hasRealName(m)" class="member-email">{{ m.email }}</span>
                            <!-- Role tag -->
                            <span class="member-role-tag" :class="roleClass(m.role?.slug)">
                                {{ roleDisplayName(m.role, t) || t('organization.hub.noRole') }}
                            </span>
                        </div>

                        <!-- Inline end: badge + actions -->
                        <div class="member-end">
                            <span v-if="m.is_owner" class="badge badge-owner">👑 {{ t('organization.hub.owner') }}</span>
                            <div v-else class="member-menu">
                                <button class="icon-btn" @click="openRoleDialog(m)" :title="t('organization.hub.changeRole')">
                                    <v-icon size="20" color="#1976d2">mdi-shield-account-outline</v-icon>
                                </button>
                                <button class="icon-btn danger" @click="confirmRemove(m)" :title="t('organization.hub.remove')">
                                    <v-icon size="20" color="#e53935">mdi-account-remove-outline</v-icon>
                                </button>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Pending invitations -->
                <template v-if="invitations.length">
                    <p class="list-section-title mt-4">{{ t('organization.hub.pendingInvites') }}</p>
                    <div class="member-list">
                        <div v-for="inv in invitations" :key="'i' + inv.id" class="member-row invite-row">
                            <div class="member-avatar-wrap invite-avatar">
                                <v-icon size="20" color="white">mdi-email-clock</v-icon>
                            </div>
                            <div class="member-info">
                                <div class="member-name-row">
                                    <span class="member-name">{{ inv.email }}</span>
                                    <span class="badge badge-pending">{{ t('organization.hub.pending') }}</span>
                                </div>
                                <span class="member-role-tag">{{ roleDisplayName(inv.role, t) }}</span>
                            </div>
                            <div class="member-menu">
                                <button class="icon-btn" @click="resend(inv)" :title="t('organization.hub.resend')">
                                    <v-icon size="20" color="#1976d2">mdi-email-sync</v-icon>
                                </button>
                                <button class="icon-btn danger" @click="revoke(inv)" :title="t('organization.hub.revoke')">
                                    <v-icon size="20" color="#e53935">mdi-close-circle-outline</v-icon>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Empty state -->
                <div v-if="!members.length && !invitations.length" class="empty-state">
                    <v-icon size="64" color="#d0d5dd">mdi-account-group-outline</v-icon>
                    <p>{{ t('organization.hub.noEmployees') }}</p>
                </div>
            </div>


            <!-- ═══ TAB: ROLES ═══ -->
            <div v-if="activeTab === 'roles' && authStore.canManageRoles" class="tab-pane">

                <button class="add-fab" @click="openCreateRole">
                    <v-icon color="white" size="22">mdi-plus</v-icon>
                    <span>{{ t('organization.hub.newRole') }}</span>
                </button>

                <div class="role-cards">
                    <div v-for="role in roles" :key="role.id" :class="['role-card2', `rc-${roleClass(role.slug)}`]">

                        <!-- Header row -->
                        <div class="rc-header">
                            <div class="rc-icon" :class="`rci-${roleClass(role.slug)}`">
                                <v-icon size="22" color="white">{{ roleIcon(role.slug) }}</v-icon>
                            </div>
                            <div class="rc-title-block">
                                <span class="rc-name">{{ roleDisplayName(role, t) }}</span>
                                <span v-if="role.is_system_default" class="rc-system-badge">{{ t('organization.hub.systemDefault') }}</span>
                            </div>
                            <!-- Edit: not for org_manager. Delete: only custom roles -->
                            <div class="rc-actions">
                                <button v-if="role.slug !== 'org_manager'" class="rc-btn-edit"
                                    @click="openEditRole(role)" :title="t('organization.hub.editPermissions')">
                                    <v-icon size="17">mdi-pencil-outline</v-icon>
                                    {{ t('organization.hub.edit') }}
                                </button>
                                <button v-if="!role.is_system_default" class="rc-btn-del"
                                    @click="confirmDeleteRole(role)" :title="t('organization.hub.delete')">
                                    <v-icon size="16">mdi-delete-outline</v-icon>
                                </button>
                            </div>
                        </div>

                        <!-- Divider -->
                        <div class="rc-divider" />

                        <!-- Permission grid — ALL permissions shown as check/cross -->
                        <div class="rc-perms-grid">
                            <div v-for="p in availablePermissions" :key="p"
                                :class="['rc-perm-row', { granted: (role.permissions || []).includes(p) }]">
                                <div class="rc-perm-check">
                                    <v-icon size="14"
                                        :color="(role.permissions || []).includes(p) ? '#22c55e' : '#d0d5dd'">
                                        {{ (role.permissions || []).includes(p) ? 'mdi-check-circle' :
                                            'mdi-circle-outline' }}
                                    </v-icon>
                                </div>
                                <span class="rc-perm-label">{{ permLabel(p) }}</span>
                            </div>
                        </div>

                    </div>
                </div>
            </div>


            <!-- ═══ TAB: ORG PROFILE ═══ -->
            <div v-if="activeTab === 'profile' && authStore.canViewProfile" class="tab-pane">
                <div class="profile-form-card">

                    <!-- Logo zone -->
                    <div class="logo-zone" @click="fileInput?.click()">
                        <div class="logo-zone-img">
                            <img v-if="pf.logoPreview" :src="pf.logoPreview" alt="logo" />
                            <div v-else class="logo-zone-placeholder">
                                <v-icon size="36" color="#aaa">mdi-image-plus</v-icon>
                                <span>{{ t('organization.hub.uploadLogo') }}</span>
                            </div>
                        </div>
                        <div v-if="pf.logoPreview" class="logo-zone-overlay">
                            <v-icon color="white" size="24">mdi-pencil</v-icon>
                        </div>
                    </div>
                    <input ref="fileInput" type="file" accept="image/*" hidden @change="onLogoFile" />
                    <button v-if="pf.logoPreview" class="remove-logo-btn" @click.stop="removeLogoFn">
                        <v-icon size="14" color="#e53935">mdi-delete</v-icon> {{ t('organization.hub.removeLogo') }}
                    </button>

                    <!-- Fields -->
                    <div class="form-section-label">
                        <v-icon size="16" color="#1976d2">mdi-file-document-outline</v-icon>
                        {{ t('organization.hub.reportHeaderSection') }}
                    </div>
                    <div class="field-row">
                        <div class="field-group half">
                            <label>{{ t('organization.hub.email') }}</label>
                            <input v-model="pf.form.header_email" class="hub-input" type="email"
                                :placeholder="t('organization.hub.shownInHeader')" />
                        </div>
                        <div class="field-group half">
                            <label>{{ t('organization.hub.website') }}</label>
                            <input v-model="pf.form.header_website" class="hub-input" placeholder="www.example.com" />
                        </div>
                    </div>
                    <div class="field-row">
                        <div class="field-group half">
                            <label>{{ t('organization.hub.phone') }}</label>
                            <input v-model="pf.form.header_phone" class="hub-input" type="tel" placeholder="03-..." />
                        </div>
                        <div class="field-group half">
                            <label>{{ t('organization.hub.mobile') }}</label>
                            <input v-model="pf.form.header_phone_mobile" class="hub-input" type="tel"
                                placeholder="05x-..." />
                        </div>
                    </div>
                    <div class="field-group">
                        <label>{{ t('organization.hub.address') }}</label>
                        <input v-model="pf.form.address" class="hub-input" :placeholder="t('organization.hub.addressPlaceholder')" />
                    </div>

                    <button class="save-btn" :disabled="pf.saving" @click="savePf">
                        <v-icon color="white" size="20">mdi-content-save</v-icon>
                        {{ pf.saving ? t('organization.hub.saving') : t('organization.hub.saveChanges') }}
                    </button>
                </div>
            </div>

        </div>


        <!-- ════ DIALOGS ════ -->

        <!-- Add member -->
        <v-dialog v-model="addDialog" max-width="520" :scrim="true">
            <v-card class="hub-dialog">
                <div class="hub-dialog-header">
                    <div class="hub-dialog-icon icon-green"><v-icon color="white" size="22">mdi-account-plus</v-icon>
                    </div>
                    <h3>{{ $t('organization.employees.addEmployee') }}</h3>
                </div>
                <div class="hub-dialog-body">
                    <div class="mode-toggle">
                        <button :class="['mode-btn', { active: addMode === 'invite' }]" @click="addMode = 'invite'">
                            <v-icon size="16">mdi-email-outline</v-icon> {{ t('organization.hub.inviteByEmail') }}
                        </button>
                        <button :class="['mode-btn', { active: addMode === 'direct' }]" @click="addMode = 'direct'">
                            <v-icon size="16">mdi-account-plus-outline</v-icon> {{ t('organization.hub.createDirectly') }}
                        </button>
                    </div>

                    <div class="field-group mt-3">
                        <label>{{ t('organization.hub.email') }}</label>
                        <input v-model="af.email" class="hub-input" type="email" placeholder="name@example.com" />
                    </div>
                    <template v-if="addMode === 'direct'">
                        <div class="field-row">
                            <div class="field-group half">
                                <label>{{ t('organization.hub.firstName') }}</label>
                                <input v-model="af.first_name" class="hub-input" />
                            </div>
                            <div class="field-group half">
                                <label>{{ t('organization.hub.lastName') }}</label>
                                <input v-model="af.last_name" class="hub-input" />
                            </div>
                        </div>
                        <div class="field-group">
                            <label>{{ t('organization.hub.tempPassword') }}</label>
                            <input v-model="af.password" class="hub-input" type="text" :placeholder="t('organization.hub.minChars')" />
                        </div>
                    </template>
                    <div class="field-group">
                        <label>{{ t('organization.hub.role') }}</label>
                        <select v-model="af.organization_role_id" class="hub-select">
                            <option v-for="r in assignableRoles" :key="r.id" :value="r.id">{{ roleDisplayName(r, t) }}</option>
                        </select>
                    </div>
                </div>
                <div class="hub-dialog-actions">
                    <button class="dlg-btn cancel" @click="addDialog = false">{{ t('organization.hub.cancel') }}</button>
                    <button class="dlg-btn primary" :disabled="af.saving" @click="submitAdd">
                        {{ addMode === 'invite' ? t('organization.hub.sendInvite') : t('organization.hub.createEmployee') }}
                    </button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Change role -->
        <v-dialog v-model="roleAssignDialog" max-width="440">
            <v-card class="hub-dialog">
                <div class="hub-dialog-header">
                    <div class="hub-dialog-icon icon-blue"><v-icon color="white" size="22">mdi-shield-account</v-icon>
                    </div>
                    <h3>{{ t('organization.hub.changeRoleTitle') }}</h3>
                </div>
                <div class="hub-dialog-body">
                    <p class="target-name">{{ roleTarget?.name || roleTarget?.email }}</p>
                    <div class="role-picker">
                        <div v-for="r in assignableRoles" :key="r.id"
                            :class="['role-pick-row', { selected: roleTargetId === r.id }]"
                            @click="roleTargetId = r.id">
                            <div class="role-pick-icon" :class="roleClass(r.slug)">
                                <v-icon size="18" color="white">{{ roleIcon(r.slug) }}</v-icon>
                            </div>
                            <div>
                                <div class="role-pick-name">{{ roleDisplayName(r, t) }}</div>
                            </div>
                            <v-icon v-if="roleTargetId === r.id" size="20" color="#2ab252"
                                class="mr-auto">mdi-check-circle</v-icon>
                        </div>
                    </div>
                </div>
                <div class="hub-dialog-actions">
                    <button class="dlg-btn cancel" @click="roleAssignDialog = false">{{ t('organization.hub.cancel') }}</button>
                    <button class="dlg-btn primary" :disabled="af.saving" @click="submitRoleAssign">{{ t('organization.hub.save') }}</button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Remove member -->
        <v-dialog v-model="removeDialog" max-width="400">
            <v-card class="hub-dialog">
                <div class="hub-dialog-header">
                    <div class="hub-dialog-icon icon-red"><v-icon color="white" size="22">mdi-account-remove</v-icon>
                    </div>
                    <h3>{{ t('organization.hub.removeEmployeeTitle') }}</h3>
                </div>
                <div class="hub-dialog-body text-center">
                    <v-icon size="52" color="#fce8e6"
                        style="background:#fce8e6;border-radius:50%;">mdi-account-remove-outline</v-icon>
                    <p class="remove-msg">
                        <i18n-t keypath="organization.hub.removeMemberConfirm" tag="span">
                            <template #name><strong>{{ removeTarget?.name || removeTarget?.email }}</strong></template>
                        </i18n-t>
                    </p>
                </div>
                <div class="hub-dialog-actions">
                    <button class="dlg-btn cancel" @click="removeDialog = false">{{ t('organization.hub.cancel') }}</button>
                    <button class="dlg-btn danger" :disabled="af.saving" @click="submitRemove">{{ t('organization.hub.remove') }}</button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Create/edit role -->
        <v-dialog v-model="roleFormDialog" max-width="540">
            <v-card class="hub-dialog">
                <div class="hub-dialog-header">
                    <div class="hub-dialog-icon icon-green"><v-icon color="white" size="22">mdi-shield-key</v-icon>
                    </div>
                    <h3>{{ roleFormEditing ? t('organization.hub.editRole') : t('organization.hub.newRole') }}</h3>
                </div>
                <div class="hub-dialog-body">
                    <div class="field-group">
                        <label>{{ t('organization.hub.roleName') }}</label>
                        <input v-model="rf.name" class="hub-input" :placeholder="t('organization.hub.roleNamePlaceholder')" />
                    </div>
                    <p class="perms-heading">{{ t('organization.hub.permissions') }}</p>
                    <div class="perms-grid">
                        <label v-for="p in availablePermissions" :key="p" class="perm-toggle"
                            :class="{ checked: rf.permissions.includes(p) }">
                            <input type="checkbox" :value="p" v-model="rf.permissions" hidden />
                            <v-icon size="16" color="white" v-if="rf.permissions.includes(p)">mdi-check</v-icon>
                            <span>{{ permLabel(p) }}</span>
                        </label>
                    </div>
                </div>
                <div class="hub-dialog-actions">
                    <button class="dlg-btn cancel" @click="roleFormDialog = false">{{ t('organization.hub.cancel') }}</button>
                    <button class="dlg-btn primary" :disabled="rf.saving" @click="submitRoleForm">{{ t('organization.hub.saveRole') }}</button>
                </div>
            </v-card>
        </v-dialog>

        <!-- Delete role confirm -->
        <v-dialog v-model="deleteRoleDialog" max-width="400">
            <v-card class="hub-dialog">
                <div class="hub-dialog-header">
                    <div class="hub-dialog-icon icon-red"><v-icon color="white" size="22">mdi-delete</v-icon></div>
                    <h3>{{ t('organization.hub.deleteRoleTitle') }}</h3>
                </div>
                <div class="hub-dialog-body">
                    <p class="remove-msg">
                        <i18n-t keypath="organization.hub.deleteRoleConfirm" tag="span">
                            <template #name><strong>{{ deleteRoleTarget?.name }}</strong></template>
                        </i18n-t>
                    </p>
                </div>
                <div class="hub-dialog-actions">
                    <button class="dlg-btn cancel" @click="deleteRoleDialog = false">{{ t('organization.hub.cancel') }}</button>
                    <button class="dlg-btn danger" :disabled="rf.saving" @click="submitDeleteRole">{{ t('organization.hub.delete') }}</button>
                </div>
            </v-card>
        </v-dialog>

    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSnackbar } from '@/composables/useSnackbar'
import { getImgUrl } from '@/utils/urlHelper'
import { useAuthStore } from '@/stores/auth'
import { roleDisplayName } from '@/utils/roleName'
import {
    getMembers, inviteMember, createMember, updateMemberRole, removeMember,
    resendInvitation, revokeInvitation, getRoles, createRole, updateRole, deleteRole,
    getOrganizationProfile, updateOrganizationProfile,
} from '@/services/OrganizationService'

const { t } = useI18n()
const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

// ─── State ───
const tabLoading = ref({ members: false, roles: false, profile: false })
const loadedTabs = ref({ members: false, roles: false, profile: false })
const members = ref([])
const invitations = ref([])
const seatsUsed = ref(null)
const seatsMax = ref(null)
const roles = ref([])
const availablePermissions = ref([])
const orgLogo = ref(authStore.user.organization_logo || null)
const orgName = ref(authStore.user.organization_name || t('organization.hub.myOrganization'))

const activeTab = ref(null)
const tabs = computed(() => [
    {
        key: 'members', label: t('organization.hub.tabMembers'), icon: 'mdi-account-group',
        visible: authStore.planHasOrganization && authStore.canManageEmployees
    },
    {
        key: 'roles', label: t('organization.hub.tabRoles'), icon: 'mdi-shield-key',
        visible: authStore.planHasOrganization && authStore.canManageRoles
    },
    {
        key: 'profile', label: t('organization.hub.tabProfile'), icon: 'mdi-office-building-cog',
        visible: authStore.canViewProfile
    },
].filter(t => t.visible))

// ─── Member dialogs ───
const addDialog = ref(false)
const addMode = ref('invite')
const roleAssignDialog = ref(false)
const removeDialog = ref(false)
const roleTarget = ref(null)
const roleTargetId = ref(null)
const removeTarget = ref(null)
const af = ref({ email: '', first_name: '', last_name: '', password: '', organization_role_id: null, saving: false })

// ─── Role dialogs ───
const roleFormDialog = ref(false)
const roleFormEditing = ref(false)
const roleFormEditId = ref(null)
const deleteRoleDialog = ref(false)
const deleteRoleTarget = ref(null)
const rf = ref({ name: '', permissions: [], saving: false })

// ─── Org profile ───
const fileInput = ref(null)
const pf = ref({
    form: { name: '', invoice_name: '', address: '', header_email: '', header_website: '', header_phone: '', header_phone_mobile: '' },
    logoPreview: null,
    logoFile: null,
    removeLogoFlag: false,
    saving: false,
    canEdit: true,
})

// ─── Computed ───
const loading = computed(() => !!activeTab.value && !!tabLoading.value[activeTab.value])
const hasSeatData = computed(() => seatsUsed.value !== null && seatsMax.value !== null)
const seatPercent = computed(() => {
    if (!seatsMax.value) return 0
    return Math.min(100, Math.round(((seatsUsed.value || 0) / seatsMax.value) * 100))
})
const canAddMore = computed(() => (seatsUsed.value || 0) < (seatsMax.value || 0))
const assignableRoles = computed(() => roles.value.filter(r => r.slug !== 'org_manager'))

const setTabLoading = (tabKey, value) => {
    tabLoading.value = { ...tabLoading.value, [tabKey]: value }
}

const setTabLoaded = (tabKey, value) => {
    loadedTabs.value = { ...loadedTabs.value, [tabKey]: value }
}

const loadMembers = async (force = false) => {
    if (!authStore.planHasOrganization || !authStore.canManageEmployees ||
        (loadedTabs.value.members && !force)) return

    setTabLoading('members', true)
    try {
        const mRes = await getMembers()
        if (mRes?.status) {
            members.value = mRes.data.members || []
            invitations.value = mRes.data.invitations || []
            seatsUsed.value = mRes.data.seats_used ?? 0
            seatsMax.value = mRes.data.seats_max ?? 0
            setTabLoaded('members', true)
        }
    } catch (e) {
        showSnackbar(t('organization.hub.errors.loadMembers'), 'error')
    } finally {
        setTabLoading('members', false)
    }
}

const loadRoles = async (force = false) => {
    if (!authStore.planHasOrganization ||
        !(authStore.canManageRoles || authStore.canManageEmployees) ||
        (loadedTabs.value.roles && !force)) return

    setTabLoading('roles', true)
    try {
        const rRes = await getRoles()
        if (rRes?.status) {
            roles.value = rRes.data.roles || []
            availablePermissions.value = rRes.data.available_permissions || []
            setTabLoaded('roles', true)
        }
    } catch (e) {
        showSnackbar(t('organization.hub.errors.loadRoles'), 'error')
    } finally {
        setTabLoading('roles', false)
    }
}

const loadProfile = async (force = false) => {
    if (!authStore.canViewProfile || (loadedTabs.value.profile && !force)) return

    setTabLoading('profile', true)
    try {
        const pRes = await getOrganizationProfile()
        if (pRes?.status) {
            const d = pRes.data
            pf.value.form = {
                name: d.name || '', invoice_name: d.invoice_name || '', address: d.address || '',
                header_email: d.header_email || '', header_website: d.header_website || '',
                header_phone: d.header_phone || '', header_phone_mobile: d.header_phone_mobile || '',
            }
            pf.value.logoPreview = d.logo ? getImgUrl(d.logo) : null
            pf.value.canEdit = !!d.can_edit
            orgLogo.value = d.logo || null
            orgName.value = d.name || authStore.user.organization_name || t('organization.hub.myOrganization')
            setTabLoaded('profile', true)
        }
    } catch (e) {
        showSnackbar(t('organization.hub.errors.loadProfile'), 'error')
    } finally {
        setTabLoading('profile', false)
    }
}

const loadActiveTab = async (tabKey = activeTab.value, force = false) => {
    if (tabKey === 'members') return loadMembers(force)
    if (tabKey === 'roles') return loadRoles(force)
    if (tabKey === 'profile') return loadProfile(force)
}

// ─── Helpers ───
const initials = (str) => {
    if (!str) return '?'
    const parts = str.trim().split(/\s+/)
    return parts.length >= 2 ? (parts[0][0] + parts[1][0]).toUpperCase() : str.substring(0, 2).toUpperCase()
}

/** Returns the best display label for a member (real name or email) */
const memberDisplayName = (m) => {
    const name = (m.name || '').trim()
    if (name && name !== m.email) return name
    return m.email
}

/** True when the member has a real name different from their email */
const hasRealName = (m) => {
    const name = (m.name || '').trim()
    return !!(name && name !== m.email)
}

const roleClass = (slug) => {
    if (slug === 'org_manager') return 'role-owner'
    if (slug === 'project_manager') return 'role-manager'
    return 'role-employee'
}

const roleIcon = (slug) => {
    if (slug === 'org_manager') return 'mdi-crown'
    if (slug === 'project_manager') return 'mdi-briefcase-account'
    return 'mdi-account-hard-hat'
}

const permLabel = (p) => t('organization.permissions.' + p, p)

// ─── Member actions ───
const openAddDialog = async () => {
    await loadRoles()

    if (!assignableRoles.value.length) {
        return showSnackbar(t('organization.hub.errors.noAssignableRoles'), 'error')
    }

    af.value = {
        email: '', first_name: '', last_name: '', password: '',
        organization_role_id: assignableRoles.value[0]?.id || null,
        saving: false,
    }
    addMode.value = 'invite'
    addDialog.value = true
}

const submitAdd = async () => {
    if (!af.value.email) return showSnackbar(t('organization.hub.errors.emailRequired'), 'error')
    if (!af.value.organization_role_id) return showSnackbar(t('organization.hub.errors.roleRequired'), 'error')
    af.value.saving = true
    try {
        let res
        if (addMode.value === 'invite') {
            res = await inviteMember(af.value.email, af.value.organization_role_id)
        } else {
            if (!af.value.password || af.value.password.length < 6) {
                af.value.saving = false
                return showSnackbar(t('organization.hub.errors.passwordTooShort'), 'error')
            }
            res = await createMember({
                email: af.value.email, password: af.value.password,
                first_name: af.value.first_name, last_name: af.value.last_name,
                organization_role_id: af.value.organization_role_id,
            })
        }
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.done'), 'success')
            addDialog.value = false
            await loadMembers(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { af.value.saving = false }
}

const openRoleDialog = async (m) => {
    await loadRoles()

    if (!assignableRoles.value.length) {
        return showSnackbar(t('organization.hub.errors.noAssignableRoles'), 'error')
    }

    roleTarget.value = m
    roleTargetId.value = m.role?.id || null
    roleAssignDialog.value = true
}

const submitRoleAssign = async () => {
    if (!roleTargetId.value) return showSnackbar(t('organization.hub.errors.roleRequired'), 'error')
    af.value.saving = true
    try {
        const res = await updateMemberRole(roleTarget.value.id, roleTargetId.value)
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.updated'), 'success')
            roleAssignDialog.value = false
            await loadMembers(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { af.value.saving = false }
}

const confirmRemove = (m) => { removeTarget.value = m; removeDialog.value = true }

const submitRemove = async () => {
    af.value.saving = true
    try {
        const res = await removeMember(removeTarget.value.id)
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.removed'), 'success')
            removeDialog.value = false
            await loadMembers(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { af.value.saving = false }
}

const resend = async (inv) => {
    const res = await resendInvitation(inv.id)
    showSnackbar(res?.message || (res?.status ? t('organization.hub.sent') : t('organization.hub.error')), res?.status ? 'success' : 'error')
}

const revoke = async (inv) => {
    const res = await revokeInvitation(inv.id)
    if (res?.status) { showSnackbar(t('organization.hub.revoked'), 'success'); await loadMembers(true) }
    else showSnackbar(res?.message || t('organization.hub.error'), 'error')
}

// ─── Role actions ───
const openCreateRole = () => {
    roleFormEditing.value = false
    roleFormEditId.value = null
    rf.value = { name: '', permissions: [], saving: false }
    roleFormDialog.value = true
}

const openEditRole = (role) => {
    roleFormEditing.value = true
    roleFormEditId.value = role.id
    rf.value = { name: roleDisplayName(role, t), permissions: [...(role.permissions || [])], saving: false }
    roleFormDialog.value = true
}

const submitRoleForm = async () => {
    if (!rf.value.name.trim()) return showSnackbar(t('organization.hub.errors.roleNameRequired'), 'error')
    rf.value.saving = true
    try {
        const res = roleFormEditing.value
            ? await updateRole(roleFormEditId.value, { name: rf.value.name, permissions: rf.value.permissions })
            : await createRole(rf.value.name, rf.value.permissions)
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.saved'), 'success')
            roleFormDialog.value = false
            setTabLoaded('members', false)
            await loadRoles(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { rf.value.saving = false }
}

const confirmDeleteRole = (role) => { deleteRoleTarget.value = role; deleteRoleDialog.value = true }

const submitDeleteRole = async () => {
    rf.value.saving = true
    try {
        const res = await deleteRole(deleteRoleTarget.value.id)
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.deleted'), 'success')
            deleteRoleDialog.value = false
            setTabLoaded('members', false)
            await loadRoles(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { rf.value.saving = false }
}

// ─── Org profile actions ───
const onLogoFile = (e) => {
    const file = e.target.files?.[0]
    if (!file) return
    if (file.size > 2 * 1024 * 1024) return showSnackbar(t('organization.hub.errors.maxLogoSize'), 'error')
    pf.value.logoFile = file
    pf.value.removeLogoFlag = false
    pf.value.logoPreview = URL.createObjectURL(file)
}

const removeLogoFn = () => {
    pf.value.logoFile = null
    pf.value.logoPreview = null
    pf.value.removeLogoFlag = true
}

const savePf = async () => {
    pf.value.saving = true
    try {
        const fd = new FormData()
        Object.entries(pf.value.form).forEach(([k, v]) => fd.append(k, v ?? ''))
        if (pf.value.logoFile) fd.append('logo', pf.value.logoFile)
        if (pf.value.removeLogoFlag) fd.append('remove_logo', '1')
        const res = await updateOrganizationProfile(fd)
        if (res?.status) {
            showSnackbar(res.message || t('organization.hub.saved'), 'success')
            await authStore.me(true)
            await loadProfile(true)
        } else showSnackbar(res?.message || t('organization.hub.error'), 'error')
    } finally { pf.value.saving = false }
}

watch(tabs, () => {
    const activeTabVisible = tabs.value.some(tab => tab.key === activeTab.value)
    if (!activeTabVisible) {
        activeTab.value = tabs.value[0]?.key || null
    }
}, { immediate: true })

watch(activeTab, (tabKey) => {
    if (tabKey) {
        loadActiveTab(tabKey)
    }
}, { immediate: true })
</script>

<style scoped>
/* ─── Root ─── */
.org-hub {
    min-height: 100vh;
    background: #f5f7fa;
    font-family: 'Rubik', 'Assistant', Arial, sans-serif;
}

/* ─── Header ─── */
.hub-header {
    position: relative;
    background: linear-gradient(135deg, #1a6b2e 0%, #29b252 60%, #c0de22 100%);
    padding: 28px 20px 0;
    overflow: hidden;
}

.hub-header-bg {
    position: absolute;
    inset: 0;
    background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    pointer-events: none;
}

.hub-header-content {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 20px;
    position: relative;
}

.hub-org-logo {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.18);
    backdrop-filter: blur(8px);
    border: 2px solid rgba(255, 255, 255, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    flex-shrink: 0;
}

.hub-logo-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.hub-org-name {
    font-size: 20px;
    font-weight: 700;
    color: #fff;
    margin: 0 0 3px;
    line-height: 1.2;
}

.hub-seat-badge {
    font-size: 12px;
    color: rgba(255, 255, 255, 0.85);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 4px;
}

/* Tabs */
.hub-tabs {
    display: flex;
    gap: 2px;
    position: relative;
}

.hub-tab {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 11px 8px;
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.7);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    border-bottom: 3px solid transparent;
    transition: all 0.2s;
    white-space: nowrap;
}

.hub-tab.active {
    color: #fff;
    border-bottom-color: #fff;
    background: rgba(255, 255, 255, 0.08);
    border-radius: 8px 8px 0 0;
}

/* ─── Loading ─── */
.hub-loading {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

/* ─── Body ─── */
.hub-body {
    padding: 16px 14px 80px;
    max-width: 680px;
    margin: 0 auto;
}

.tab-pane {
    animation: fadeUp 0.2s ease;
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(8px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Seat gauge */
.seat-gauge {
    margin-bottom: 14px;
}

.seat-gauge-bar {
    height: 6px;
    background: #e0e5eb;
    border-radius: 10px;
    overflow: hidden;
    margin-bottom: 5px;
}

.seat-gauge-fill {
    height: 100%;
    background: linear-gradient(90deg, #29b252, #c0de22);
    border-radius: 10px;
    transition: width 0.4s ease;
}

.seat-gauge-label {
    font-size: 12px;
    color: #888;
}

/* Add FAB */
.add-fab {
    display: flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #29b252 0%, #c0de22 100%);
    color: #fff;
    border: none;
    border-radius: 14px;
    padding: 13px 20px;
    font-size: 14px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    box-shadow: 0 4px 16px rgba(41, 178, 82, 0.35);
    margin-bottom: 18px;
    width: 100%;
    justify-content: center;
    transition: transform 0.15s, box-shadow 0.15s;
}

.add-fab:active {
    transform: scale(0.97);
}

.add-fab.disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* Section title */
.list-section-title {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    color: #aaa;
    margin: 0 0 8px 2px;
}

.mt-4 {
    margin-top: 20px;
}

/* Member rows */
.member-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.member-row {
    display: flex;
    align-items: center;
    gap: 12px;
    background: #fff;
    border-radius: 16px;
    padding: 13px 14px;
    box-shadow: 0 1px 6px rgba(0, 0, 0, 0.06);
}

.invite-row {
    background: #fffef5;
}

.member-avatar-wrap {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: linear-gradient(135deg, #29b252, #c0de22);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.member-avatar-wrap.owner {
    background: linear-gradient(135deg, #f9a825, #ff6f00);
}

.invite-avatar {
    background: linear-gradient(135deg, #ff9800, #e65100);
}

.member-initials {
    font-size: 15px;
    font-weight: 700;
    color: #fff;
}

/* Info column — grows */
.member-info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

.member-name {
    font-size: 14.5px;
    font-weight: 700;
    color: #1d2939;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
}

.member-email {
    font-size: 11.5px;
    color: #9aa4b2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 100%;
    margin: 1px 0 4px;
}

.member-role-tag {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 20px;
}

.role-owner {
    background: #fff3e0;
    color: #e65100;
}

.role-manager {
    background: #e3f2fd;
    color: #1565c0;
}

.role-employee {
    background: #e8f5e9;
    color: #2e7d32;
}

/* Inline end: badge (owner) OR action buttons (others) */
.member-end {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}

.member-menu {
    display: flex;
    gap: 4px;
    flex-shrink: 0;
}

/* Badges */
.badge {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 20px;
    white-space: nowrap;
}

.badge-owner {
    background: #fff3e0;
    color: #e65100;
}

.badge-pending {
    background: #fff8e1;
    color: #f57f17;
}

.badge-system {
    background: #eceff1;
    color: #546e7a;
}

.icon-btn {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #f0f4f8;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s;
}

.icon-btn:hover {
    background: #e3edf7;
}

.icon-btn.danger:hover {
    background: #fce8e6;
}

/* Empty state */
.empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #aaa;
    font-size: 14px;
}

.empty-state p {
    margin-top: 12px;
}

/* ─── Role cards v2 ─── */
.role-cards {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.role-card2 {
    background: #fff;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 1px 4px rgba(16, 24, 40, 0.05), 0 8px 28px -10px rgba(16, 24, 40, 0.1);
    border: 1px solid rgba(16, 24, 40, 0.04);
    transition: box-shadow 0.2s ease, transform 0.2s ease;
}

.role-card2:hover {
    box-shadow: 0 4px 14px rgba(16, 24, 40, 0.08), 0 16px 40px -12px rgba(41, 178, 82, 0.18);
    transform: translateY(-1px);
}

/* Colour accent stripe on the inline start */
.rc-role-owner {
    border-inline-start: 4px solid #f97316;
}

.rc-role-manager {
    border-inline-start: 4px solid #3b82f6;
}

.rc-role-employee {
    border-inline-start: 4px solid #22c55e;
}

.rc-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 16px 14px;
}

.rc-icon {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.14);
}

.rci-role-owner {
    background: linear-gradient(135deg, #fb923c, #ea580c);
}

.rci-role-manager {
    background: linear-gradient(135deg, #60a5fa, #1d4ed8);
}

.rci-role-employee {
    background: linear-gradient(135deg, #4ade80, #15803d);
}

.rc-title-block {
    flex: 1;
    min-width: 0;
}

.rc-name {
    display: block;
    font-size: 16px;
    font-weight: 800;
    color: #1d2939;
    line-height: 1.2;
}

.rc-system-badge {
    display: inline-block;
    font-size: 10.5px;
    font-weight: 700;
    color: #667085;
    background: #f2f4f7;
    border-radius: 20px;
    padding: 2px 9px;
    margin-top: 4px;
    letter-spacing: 0.2px;
}

.rc-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.rc-btn-edit {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 7px 13px;
    background: #f0fdf4;
    color: #15803d;
    border: 1.5px solid #bbf7d0;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.15s, border-color 0.15s;
}

.rc-btn-edit:hover {
    background: #dcfce7;
    border-color: #86efac;
}

.rc-btn-del {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #fff1f2;
    color: #e53935;
    border: 1.5px solid #fecdd3;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-family: inherit;
    transition: background 0.15s;
}

.rc-btn-del:hover {
    background: #fce7e7;
}

.rc-divider {
    height: 1px;
    background: linear-gradient(90deg, transparent, #f0f2f5 20%, #f0f2f5 80%, transparent);
    margin: 0 16px;
}

/* Permission grid: 2 columns, all perms shown */
.rc-perms-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 2px;
    padding: 12px 14px 14px;
}

.rc-perm-row {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 7px 8px;
    border-radius: 9px;
    transition: background 0.12s;
}

.rc-perm-row.granted {
    background: #f0fdf4;
}

.rc-perm-check {
    flex-shrink: 0;
    display: flex;
    align-items: center;
}

.rc-perm-label {
    font-size: 12px;
    font-weight: 600;
    color: #9aa4b2;
    line-height: 1.2;
}

.rc-perm-row.granted .rc-perm-label {
    color: #15803d;
}

/* Keep old chip classes for the edit dialog */
.perm-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.perm-chip {
    font-size: 11px;
    font-weight: 600;
    background: #f0f4f8;
    color: #555;
    padding: 3px 10px;
    border-radius: 20px;
}

.perm-more {
    background: #e8f5e9;
    color: #2e7d32;
}

/* ─── Org profile ─── */
.profile-form-card {
    background: #fff;
    border-radius: 18px;
    padding: 20px;
    box-shadow: 0 1px 6px rgba(0, 0, 0, 0.06);
}

.logo-zone {
    position: relative;
    cursor: pointer;
    width: 110px;
    height: 90px;
    border-radius: 16px;
    border: 2px dashed #d0d5dd;
    overflow: hidden;
    margin: 0 auto 10px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.logo-zone-img {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.logo-zone-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.logo-zone-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 10px;
}

.logo-zone-placeholder span {
    font-size: 11px;
    color: #aaa;
    text-align: center;
}

.logo-zone-overlay {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 0;
    transition: opacity 0.2s;
}

.logo-zone:hover .logo-zone-overlay {
    opacity: 1;
}

.remove-logo-btn {
    display: flex;
    align-items: center;
    gap: 4px;
    justify-content: center;
    background: none;
    border: none;
    color: #e53935;
    font-size: 12px;
    cursor: pointer;
    font-family: inherit;
    margin: 0 auto 16px;
}

.form-section-label {
    font-size: 12px;
    font-weight: 700;
    color: #888;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    margin: 18px 0 12px;
    display: flex;
    align-items: center;
    gap: 5px;
    border-top: 1px solid #f0f2f5;
    padding-top: 14px;
}

.field-group {
    margin-bottom: 13px;
}

.field-group label {
    font-size: 12px;
    font-weight: 700;
    color: #666;
    display: block;
    margin-bottom: 5px;
}

.field-row {
    display: flex;
    gap: 10px;
}

.field-group.half {
    flex: 1;
}

.hub-input {
    width: 100%;
    padding: 11px 13px;
    border: 1.5px solid #e0e5eb;
    border-radius: 11px;
    font-size: 14px;
    font-family: inherit;
    background: #f8fafc;
    outline: none;
    transition: border-color 0.2s;
    box-sizing: border-box;
}


.hub-input:focus {
    border-color: #29b252;
    background: #fff;
}

.hub-select {
    width: 100%;
    padding: 11px 13px;
    border: 1.5px solid #e0e5eb;
    border-radius: 11px;
    font-size: 14px;
    font-family: inherit;
    background: #f8fafc;
    outline: none;
    cursor: pointer;
}

.save-btn {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, #29b252, #c0de22);
    color: #fff;
    border: none;
    border-radius: 13px;
    font-size: 15px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: 0 4px 16px rgba(41, 178, 82, 0.3);
    margin-top: 18px;
    transition: transform 0.15s;
}

.save-btn:active {
    transform: scale(0.98);
}

.save-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* ─── Dialogs ─── */
.hub-dialog {
    border-radius: 20px !important;
    overflow: hidden;
}

.hub-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 20px 22px 14px;
    border-bottom: 1px solid #f0f2f5;
}

.hub-dialog-header h3 {
    font-size: 17px;
    font-weight: 700;
    color: #222;
    margin: 0;
}

.hub-dialog-icon {
    width: 42px;
    height: 42px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-green {
    background: linear-gradient(135deg, #29b252, #c0de22);
}

.icon-blue {
    background: linear-gradient(135deg, #1976d2, #0d47a1);
}

.icon-red {
    background: linear-gradient(135deg, #f64e60, #c0392b);
}

.hub-dialog-body {
    padding: 16px 22px 8px;
}

.hub-dialog-actions {
    display: flex;
    gap: 10px;
    padding: 14px 22px 18px;
    justify-content: flex-end;
}

.dlg-btn {
    padding: 10px 22px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: all 0.15s;
}

.dlg-btn.cancel {
    background: #f0f2f5;
    color: #555;
    border: 1.5px solid #e0e4e8;
}

.dlg-btn.primary {
    background: linear-gradient(135deg, #29b252, #c0de22);
    color: #fff;
    box-shadow: 0 3px 10px rgba(42, 178, 82, 0.35);
}

.dlg-btn.danger {
    background: linear-gradient(135deg, #f64e60, #c0392b);
    color: #fff;
}

.dlg-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Mode toggle */
.mode-toggle {
    display: flex;
    gap: 6px;
    background: #f0f4f8;
    border-radius: 12px;
    padding: 4px;
}

.mode-btn {
    flex: 1;
    padding: 9px;
    border: none;
    border-radius: 9px;
    background: transparent;
    font-size: 13px;
    font-weight: 600;
    color: #777;
    cursor: pointer;
    font-family: inherit;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    transition: all 0.2s;
}

.mode-btn.active {
    background: #fff;
    color: #222;
    box-shadow: 0 1px 5px rgba(0, 0, 0, 0.1);
}

/* Target name in role assign */
.target-name {
    font-size: 15px;
    font-weight: 700;
    color: #333;
    margin-bottom: 14px;
}

.role-picker {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.role-pick-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    border-radius: 12px;
    border: 2px solid #f0f2f5;
    cursor: pointer;
    transition: border-color 0.2s, background 0.2s;
}

.role-pick-row.selected {
    border-color: #29b252;
    background: #f3fef6;
}

.role-pick-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.role-pick-name {
    font-size: 14px;
    font-weight: 700;
    color: #222;
}

.mr-auto {
    margin-inline-start: auto;
}

/* Remove msg */
.remove-msg {
    font-size: 14px;
    color: #444;
    text-align: center;
    margin: 12px 0;
}

/* Permissions grid in role form */
.perms-heading {
    font-size: 12px;
    font-weight: 700;
    color: #888;
    margin: 14px 0 10px;
}

.perms-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
}

.perm-toggle {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    border-radius: 10px;
    border: 1.5px solid #e0e5eb;
    background: #f8fafc;
    font-size: 12.5px;
    color: #555;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s;
}

.perm-toggle.checked {
    background: linear-gradient(135deg, #29b252, #c0de22);
    border-color: transparent;
    color: #fff;
    font-weight: 700;
}

/* ─── Responsive ─── */
@media (max-width: 480px) {
    .hub-header {
        padding: 22px 14px 0;
    }

    .hub-org-name {
        font-size: 17px;
    }

    .hub-tab span {
        font-size: 12px;
    }

    .hub-body {
        padding: 12px 10px 80px;
    }

    .perms-grid {
        grid-template-columns: 1fr;
    }

    .field-row {
        flex-direction: column;
        gap: 0;
    }

    .field-group.half {
        flex: unset;
    }
}
</style>
