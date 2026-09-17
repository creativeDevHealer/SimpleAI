<template>
  <v-container fluid class="users-table-container adm-page">

    <!-- Page Header -->
    <div class="adm-header">
      <div class="adm-header-left">
        <div class="adm-title-icon">
          <v-icon size="20" color="white">mdi-account-group-outline</v-icon>
        </div>
        <div>
          <div class="adm-breadcrumb">
            <span>ניהול</span>
            <v-icon size="12" color="#98a2b3">mdi-chevron-left</v-icon>
            <span class="adm-breadcrumb-current">משתמשים</span>
          </div>
          <h1 class="adm-title">ניהול משתמשים</h1>
        </div>
      </div>
    </div>

    <!-- Toolbar -->
    <div class="adm-toolbar">
      <div class="adm-search-box">
        <v-icon size="15" color="#98a2b3">mdi-magnify</v-icon>
        <input v-model="search" placeholder="חיפוש לפי שם, אימייל..." class="adm-search-input" />
        <button v-if="search" class="adm-search-clear" @click="search = ''">
          <v-icon size="14">mdi-close</v-icon>
        </button>
      </div>
    </div>

    <!-- Loading -->
    <v-progress-circular v-if="loading" indeterminate color="primary" class="my-8" />

    <!-- Users Data Table -->
    <div v-else class="adm-table-card">
    <v-data-table :headers="headers" :items="users" :search="search"
      class="adm-table" density="comfortable" disable-sort>
      <!-- Name (clickable → user control page; falls back to email or ID when name is empty) -->
      <template #item.name="{ item }">
        <span class="text-primary cursor-pointer font-weight-medium" @click.stop="openUserControl(item)">
          <span v-if="item.name">{{ item.name }}</span>
          <span v-else-if="item.email" class="text-grey-darken-1">{{ item.email }}</span>
          <span v-else class="text-grey">#{{ item.id }}</span>
        </span>
      </template>

      <!-- Reports Count -->
      <template #item.reports_count="{ item }">
        <span>{{ item.reports_count || 0 }}</span>
      </template>

      <!-- Subscription -->
      <template #item.subscription="{ item }">
        <v-chip v-if="item.payment_failed" color="red" size="small" variant="tonal">
          תשלום נכשל
        </v-chip>
        <v-chip v-else-if="item.subscription_name === 'ללא מנוי'" color="grey" size="small" variant="tonal">
          {{ item.subscription_name }}
        </v-chip>
        <v-chip v-else color="green" size="small" variant="tonal">
          {{ item.subscription_name }}
        </v-chip>
      </template>

      <!-- Free Subscription Checkbox -->
      <template #item.is_free="{ item }">
        <v-checkbox :model-value="Number(item.is_free) === 1" @update:model-value="(val) => toggleFree(item, val)"
          color="green" hide-details density="compact" />
      </template>

      <!-- Status Chip -->
      <template #item.status="{ item }">
        <v-chip :color="getStatusColor(item.status)" size="small">
          {{ getStatusText(item.status) }}
        </v-chip>
      </template>

      <!-- Admin Notes -->
      <template #item.admin_notes="{ item }">
        <v-textarea :model-value="item.admin_notes || ''" @update:model-value="(val) => onNoteInput(item, val)" rows="1"
          auto-grow hide-details variant="plain" density="compact" placeholder="הוסף הערה..."
          style="min-width: 180px; font-size: 13px;" />
      </template>

      <!-- Actions -->
      <template #item.actions="{ item }">
        <v-tooltip text="בקרת משתמש" location="top">
          <template #activator="{ props }">
            <v-btn v-bind="props" icon="mdi-shield-account-outline" variant="text" size="small" color="primary"
              class="ml-1" @click.stop="openUserControl(item)" />
          </template>
        </v-tooltip>
        <span class="adm-link" @click.stop="onImpersonate(item)">
          <v-icon size="15">mdi-account-switch</v-icon>
          התחבר
        </span>
        <span class="adm-link" @click.stop="onEdit(item)">עריכה</span>
        <span class="adm-link adm-link-danger" @click.stop="onDelete(item)">מחיקה</span>
      </template>
    </v-data-table>
    </div>

  </v-container>

  <!-- Edit User Popup -->
  <BasePopup v-model="showPopup" :title="popupTitle" width="500">
    <template #default>
      <v-form ref="editForm" v-model="isFormValid" @submit.prevent="saveEdit">
        <v-text-field v-model="form.name" label="שם מלא" variant="outlined" hide-details class="mb-3 admin-ui-field" />

        <v-text-field v-model="form.email" label="אימייל" type="email" variant="outlined" hide-details class="mb-3 admin-ui-field" disabled />

        <v-text-field v-model="form.phone_mobile" label="פלאפון" variant="outlined" hide-details class="mb-3 admin-ui-field" />

        <v-select v-model="form.status" :items="statusOptions" item-title="text" item-value="value" label="סטטוס"
          variant="outlined" hide-details class="mb-3 admin-ui-field" />

        <div class="d-flex justify-end mt-4">
          <v-btn text class="mr-2" @click="showPopup = false">ביטול</v-btn>
          <v-btn color="primary" type="submit" :loading="saving">שמירה</v-btn>
        </div>
      </v-form>
    </template>
  </BasePopup>


  <!-- Delete Dialog -->
  <v-dialog v-model="showDeletePopup" max-width="520">
    <v-card class="modern-dialog-card">
      <div class="modern-dialog-header">
        <div class="modern-dialog-icon-wrap icon-danger">
          <v-icon size="24" color="white">mdi-account-remove-outline</v-icon>
        </div>
        <div>
          <h3 class="modern-dialog-title">מחיקת משתמש</h3>
          <p class="delete-dialog-user">{{ userToDelete?.name || userToDelete?.email }}</p>
        </div>
      </div>

      <div class="modern-dialog-body">
        <v-btn-toggle v-model="deletionMode" mandatory divided class="delete-mode-toggle">
          <v-btn value="soft">
            <v-icon start size="18">mdi-account-off-outline</v-icon>
            מחיקה רכה
          </v-btn>
          <v-btn value="hard" color="error">
            <v-icon start size="18">mdi-delete-forever-outline</v-icon>
            מחיקה לצמיתות
          </v-btn>
        </v-btn-toggle>

        <div v-if="deletionMode === 'soft'" class="deletion-notice notice-soft">
          <v-icon size="20">mdi-information-outline</v-icon>
          <p>המשתמש ייחסם, הדוחות שלו יוסתרו והמידע יישמר במערכת לצורך שחזור והיסטוריה.</p>
        </div>

        <template v-else>
          <div class="deletion-notice notice-hard">
            <v-icon size="20">mdi-alert-outline</v-icon>
            <p>המשתמש, הדוחות, התמונות, החשבוניות, התשלומים וכל המידע המשויך אליו יימחקו ללא אפשרות שחזור.</p>
          </div>
          <v-text-field v-model="deleteAdminPassword" label="סיסמת אדמין לאישור" type="password"
            variant="outlined" hide-details class="modern-field" autocomplete="current-password"
            @keyup.enter="confirmDelete" />
        </template>
        <v-select v-if="requiresReplacementOwner" v-model="replacementOwnerId" :items="replacementOwnerOptions"
          item-title="title" item-value="value" label="בעלים חלופי לארגון" variant="outlined" hide-details
          class="modern-field mt-3" prepend-inner-icon="mdi-account-star-outline" />
      </div>

      <div class="modern-dialog-actions">
        <button class="dialog-btn btn-cancel" :disabled="deleting" @click="cancelDelete">ביטול</button>
        <button class="dialog-btn btn-danger" :disabled="deleting || (requiresReplacementOwner && !replacementOwnerId) || (deletionMode === 'hard' && !deleteAdminPassword)"
          @click="confirmDelete">
          <v-progress-circular v-if="deleting" indeterminate size="17" width="2" />
          <v-icon v-else size="18">{{ deletionMode === 'hard' ? 'mdi-delete-forever-outline' : 'mdi-account-off-outline' }}</v-icon>
          {{ deletionMode === 'hard' ? 'מחיקה לצמיתות' : 'מחיקה רכה' }}
        </button>
      </div>
    </v-card>
  </v-dialog>


  <!-- Impersonate Password Dialog -->
  <BasePopup v-model="showImpersonatePopup" title="התחברות כמשתמש" width="450" persistent>
    <div class="pa-4">
      <div class="d-flex align-center mb-4">
        <v-icon color="warning" class="ml-2">mdi-shield-alert</v-icon>
        <p class="mb-0">
          התחברות כמשתמש: <strong>{{ userToImpersonate?.name || userToImpersonate?.email }}</strong>
        </p>
      </div>
      <p class="text-caption text-grey mb-4">
        לצורך אבטחה, יש להזין את סיסמת האדמין שלך.
      </p>

      <v-text-field v-model="adminPassword" label="סיסמת אדמין" type="password" variant="outlined" hide-details
        class="mb-4" @keyup.enter="confirmImpersonate" autofocus />

      <div class="d-flex justify-end">
        <v-btn text class="mr-2" @click="cancelImpersonate">ביטול</v-btn>
        <v-btn color="warning" @click="confirmImpersonate" :loading="impersonating" :disabled="!adminPassword">
          <v-icon start>mdi-account-switch</v-icon>
          התחבר כמשתמש
        </v-btn>
      </div>
    </div>
  </BasePopup>

</template>

<script setup>
import { computed, ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import BasePopup from '@/components/BasePopup.vue'

const { showSnackbar } = useSnackbar()
const router = useRouter()
const authStore = useAuthStore()

// State
const loading = ref(false)
const saving = ref(false)
const deleting = ref(false)
const impersonating = ref(false)
const users = ref([])
const search = ref('')

// Form state
const showPopup = ref(false)
const showDeletePopup = ref(false)
const showImpersonatePopup = ref(false)
const popupTitle = ref('')
const editForm = ref(null)
const isFormValid = ref(false)
const userToDelete = ref(null)
const deletionMode = ref('soft')
const deleteAdminPassword = ref('')
const replacementOwnerId = ref(null)
const userToImpersonate = ref(null)
const adminPassword = ref('')
const selectedUser = ref(null)

const form = ref({
  name: '',
  email: '',
  phone_mobile: '',
  status: ''
})

// Table headers
const headers = [
  { title: 'ID', value: 'id', width: '80px', align: 'start' },
  { title: 'שם', value: 'name', align: 'start' },
  { title: 'אימייל', value: 'email', align: 'start' },
  { title: 'טלפון נייד', value: 'phone_mobile', align: 'start' },
  { title: 'טלפון', value: 'phone', align: 'start' },
  { title: 'דוחות שהופקו', value: 'reports_count', align: 'start' },
  { title: 'מנוי', value: 'subscription', align: 'start' },
  { title: 'מנוי חינם', value: 'is_free', align: 'start' },
  { title: 'סטטוס', value: 'status', align: 'start' },
  { title: 'הערות', value: 'admin_notes', sortable: false, align: 'start' },
  { title: 'פעולות', value: 'actions', sortable: false, align: 'start' },
]

// Options
const statusOptions = [
  { value: 'active', text: 'פעיל' },
  { value: 'pending', text: 'ממתין' },
  { value: 'blocked', text: 'חסום' },
]

// Helper functions
const getStatusColor = (status) => {
  switch (status) {
    case 'active': return 'green'
    case 'pending': return 'orange'
    case 'blocked': return 'red'
    default: return 'grey'
  }
}

const getStatusText = (status) => {
  switch (status) {
    case 'active': return 'פעיל'
    case 'pending': return 'ממתין'
    case 'blocked': return 'חסום'
    default: return status
  }
}

// Fetch Users
const fetchUsers = async () => {
  loading.value = true
  try {
    const res = await fetchApi('/api/users', { method: 'GET' })
    if (res?.status === true) {
      users.value = res.data
    }
  } catch (err) {
    console.error('Failed to fetch users:', err)
    showSnackbar('שגיאה בטעינת המשתמשים', 'error')
  } finally {
    loading.value = false
  }
}

onMounted(() => fetchUsers())

// Navigate to the per-user control page
const openUserControl = (user) => {
  router.push({ name: 'AdminUserControl', params: { userId: user.id } })
}

// Admin notes — auto-save with debounce
const noteTimers = {}

const onNoteInput = (user, val) => {
  // Update local state immediately so textarea stays in sync
  user.admin_notes = val

  clearTimeout(noteTimers[user.id])
  noteTimers[user.id] = setTimeout(async () => {
    try {
      await fetchApi(`/api/users/admin/${user.id}`, {
        method: 'PUT',
        data: { admin_notes: val }
      })
    } catch (err) {
      console.error('Failed to save admin note:', err)
    }
  }, 800)
}

// Toggle free subscription
const toggleFree = async (user, isFree) => {
  try {
    const res = await fetchApi(`/api/users/admin/${user.id}`, {
      method: 'PUT',
      data: {
        is_free: isFree
      }
    })
    if (res?.status === true) {
      showSnackbar(isFree ? 'מנוי חינם הופעל' : 'מנוי חינם בוטל', 'success')
      await fetchUsers()
    } else {
      showSnackbar(res?.message || 'שגיאה בעדכון', 'error')
    }
  } catch (err) {
    console.error('Failed to toggle free subscription:', err)
    showSnackbar('שגיאה בעדכון', 'error')
  }
}

// Edit user
const onEdit = (user) => {
  selectedUser.value = user
  form.value = {
    name: user.name,
    email: user.email,
    phone_mobile: user.phone_mobile || '',
    status: user.status
  }
  popupTitle.value = `עריכת משתמש: ${user.name}`
  showPopup.value = true
}

// Save edit
const saveEdit = async () => {
  saving.value = true
  try {
    const res = await fetchApi(`/api/users/admin/${selectedUser.value.id}`, {
      method: 'PUT',
      data: {
        name: form.value.name,
        phone_mobile: form.value.phone_mobile,
        status: form.value.status
      }
    })
    if (res?.status === true) {
      showSnackbar('המשתמש עודכן בהצלחה', 'success')
      showPopup.value = false
      await fetchUsers()
    } else {
      showSnackbar(res?.message || 'שגיאה בעדכון המשתמש', 'error')
    }
  } catch (err) {
    console.error('Failed to update user:', err)
    showSnackbar('שגיאה בעדכון המשתמש', 'error')
  } finally {
    saving.value = false
  }
}

// Delete user
const onDelete = (user) => {
  userToDelete.value = user
  deletionMode.value = 'soft'
  deleteAdminPassword.value = ''
  replacementOwnerId.value = null
  showDeletePopup.value = true
}

const cancelDelete = () => {
  showDeletePopup.value = false
  userToDelete.value = null
  deleteAdminPassword.value = ''
  replacementOwnerId.value = null
}

const replacementOwnerOptions = computed(() => users.value
  .filter((user) => user.id !== userToDelete.value?.id && user.organization_id === userToDelete.value?.organization_id)
  .map((user) => ({
    title: user.name || user.email || `#${user.id}`,
    value: user.id
  })))

const requiresReplacementOwner = computed(() =>
  Number(userToDelete.value?.organization_owner_id) === Number(userToDelete.value?.id)
  && replacementOwnerOptions.value.length > 0
)

const confirmDelete = async () => {
  if (deleting.value || !userToDelete.value) return

  if (requiresReplacementOwner.value && !replacementOwnerId.value) {
    showSnackbar('יש לבחור בעלים חלופי לארגון', 'error')
    return
  }

  if (deletionMode.value === 'hard' && !deleteAdminPassword.value) {
    showSnackbar('יש להזין סיסמת אדמין', 'error')
    return
  }

  deleting.value = true
  try {
    const res = await fetchApi(`/api/users/${userToDelete.value.id}`, {
      method: 'DELETE',
      data: {
        mode: deletionMode.value,
        admin_password: deletionMode.value === 'hard' ? deleteAdminPassword.value : undefined,
        replacement_owner_id: requiresReplacementOwner.value ? replacementOwnerId.value : undefined
      }
    })
    if (res?.status === true) {
      showSnackbar(res.message || 'המשתמש נמחק בהצלחה', 'success')
      cancelDelete()
      await fetchUsers()
    } else {
      showSnackbar(res?.message || 'שגיאה במחיקת המשתמש', 'error')
    }
  } catch (err) {
    console.error('Failed to delete user:', err)
    showSnackbar('שגיאה במחיקת המשתמש', 'error')
  } finally {
    deleting.value = false
  }
}

// Impersonate user
const onImpersonate = (user) => {
  userToImpersonate.value = user
  adminPassword.value = ''
  showImpersonatePopup.value = true
}

const cancelImpersonate = () => {
  showImpersonatePopup.value = false
  adminPassword.value = ''
  userToImpersonate.value = null
}

const confirmImpersonate = async () => {
  if (!adminPassword.value) {
    showSnackbar('יש להזין סיסמת אדמין', 'error')
    return
  }

  impersonating.value = true
  try {
    const res = await fetchApi(`/api/users/admin/${userToImpersonate.value.id}/impersonate`, {
      method: 'POST',
      data: {
        admin_password: adminPassword.value
      }
    })

    if (res?.status === true) {
      showImpersonatePopup.value = false
      adminPassword.value = ''

      // Use auth store to handle the impersonation switch
      await authStore.startImpersonation(res.data)

      showSnackbar(`מחובר כמשתמש: ${res.data.name || res.data.email}`, 'success')

      // Navigate to home page as the impersonated user
      router.push('/')
    } else {
      showSnackbar(res?.message || 'שגיאה בהתחברות כמשתמש', 'error')
    }
  } catch (err) {
    console.error('Failed to impersonate user:', err)
    showSnackbar('שגיאה בהתחברות כמשתמש', 'error')
  } finally {
    impersonating.value = false
  }
}
</script>

<style scoped>
.users-table-container {
  padding: 0;
}

.cursor-pointer {
  cursor: pointer;
}

.text-red {
  color: red;
}

/* Force RTL table alignment */
:deep(.v-data-table) {
  direction: rtl;
}

:deep(.v-data-table th),
:deep(.v-data-table td) {
  text-align: right !important;
}

:deep(.v-data-table th:first-child),
:deep(.v-data-table td:first-child) {
  padding-right: 16px;
}

.modern-dialog-card {
  border-radius: 20px !important;
  overflow: hidden;
  direction: rtl;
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

.icon-danger {
  background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
}

.modern-dialog-title {
  margin: 0;
  color: #222;
  font-size: 17px;
  font-weight: 700;
}

.delete-dialog-user {
  margin: 3px 0 0;
  color: #667085;
  font-size: 13px;
}

.modern-dialog-body {
  padding: 20px 24px 8px;
}

.delete-mode-toggle {
  display: grid;
  grid-template-columns: 1fr 1fr;
  width: 100%;
  height: 44px;
  margin-bottom: 18px;
}

.delete-mode-toggle :deep(.v-btn) {
  height: 44px;
  letter-spacing: 0;
}

.deletion-notice {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 13px 14px;
  margin-bottom: 16px;
  border: 1px solid;
  border-radius: 8px;
  font-size: 13px;
  line-height: 1.6;
}

.deletion-notice p {
  margin: 0;
}

.notice-soft {
  color: #175cd3;
  background: #eff8ff;
  border-color: #b2ddff;
}

.notice-hard {
  color: #b42318;
  background: #fff4ed;
  border-color: #fecdca;
}

.modern-field :deep(.v-field) {
  border-radius: 10px;
  background: #f8f9fa;
  font-size: 14px;
}

.modern-dialog-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding: 16px 24px 20px;
}

.dialog-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 10px 22px;
  border: none;
  border-radius: 10px;
  cursor: pointer;
  font-family: inherit;
  font-size: 14px;
  font-weight: 600;
  transition: all 0.2s ease;
}

.btn-cancel {
  color: #555;
  background: #f0f2f5;
  border: 1.5px solid #e0e4e8;
}

.btn-danger {
  color: white;
  background: linear-gradient(135deg, #f64e60 0%, #c0392b 100%);
  box-shadow: 0 3px 10px rgba(246, 78, 96, 0.35);
}

.dialog-btn:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}
</style>
