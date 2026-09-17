<template>
  <v-container fluid class="organizations-container adm-page">
    <div class="adm-header">
      <div class="adm-header-left">
        <div class="adm-title-icon">
          <v-icon size="20" color="white">mdi-domain</v-icon>
        </div>
        <div>
          <div class="adm-breadcrumb">
            <span>ניהול</span>
            <v-icon size="12" color="#98a2b3">mdi-chevron-left</v-icon>
            <span class="adm-breadcrumb-current">ארגונים</span>
          </div>
          <h1 class="adm-title">ניהול ארגונים</h1>
        </div>
      </div>
    </div>

    <div class="adm-toolbar">
      <div class="adm-search-box">
        <v-icon size="15" color="#98a2b3">mdi-magnify</v-icon>
        <input v-model="search" placeholder="חיפוש לפי ארגון, בעלים או אימייל..." class="adm-search-input" />
        <button v-if="search" class="adm-search-clear" @click="search = ''">
          <v-icon size="14">mdi-close</v-icon>
        </button>
      </div>
    </div>

    <v-progress-circular v-if="loading" indeterminate color="primary" class="my-8" />

    <div v-else class="adm-table-card">
      <v-data-table
        :headers="headers"
        :items="organizations"
        :search="search"
        class="adm-table"
        density="comfortable"
      >
        <template #item.owner="{ item }">
          <div v-if="item.owner" class="owner-cell">
            <strong>{{ item.owner.name || 'ללא שם' }}</strong>
            <span>{{ item.owner.email }}</span>
          </div>
          <span v-else class="text-grey">לא הוגדר</span>
        </template>

        <template #item.subscription="{ item }">
          <v-chip :color="item.subscription ? 'green' : 'grey'" size="small" variant="tonal">
            {{ item.subscription?.name || 'ללא מנוי' }}
          </v-chip>
        </template>

        <template #item.is_active="{ item }">
          <v-chip :color="Number(item.is_active) === 1 ? 'green' : 'grey'" size="small" variant="tonal">
            {{ Number(item.is_active) === 1 ? 'פעיל' : 'לא פעיל' }}
          </v-chip>
        </template>

        <template #item.report_border_color="{ item }">
          <v-btn-toggle
            :model-value="item.report_border_color"
            mandatory
            divided
            density="compact"
            class="color-toggle"
            :disabled="savingId === item.id"
            @update:model-value="(color) => updateColor(item, color)"
          >
            <v-btn value="blue" size="small">
              <span class="color-swatch swatch-blue" />
              כחול
            </v-btn>
            <v-btn value="red" size="small">
              <span class="color-swatch swatch-red" />
              אדום
            </v-btn>
          </v-btn-toggle>
        </template>

        <template #item.actions="{ item }">
          <v-tooltip v-if="item.owner" text="פתיחת בקרת בעל הארגון" location="top">
            <template #activator="{ props }">
              <v-btn
                v-bind="props"
                icon="mdi-account-cog-outline"
                variant="text"
                size="small"
                color="primary"
                @click="openOwner(item.owner.id)"
              />
            </template>
          </v-tooltip>
        </template>
      </v-data-table>
    </div>
  </v-container>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'

const router = useRouter()
const { showSnackbar } = useSnackbar()

const organizations = ref([])
const loading = ref(false)
const savingId = ref(null)
const search = ref('')

const headers = [
  { title: 'ID', value: 'id', width: '70px' },
  { title: 'שם הארגון', value: 'name' },
  { title: 'בעלים', value: 'owner' },
  { title: 'מספר משתמשים', value: 'members_count' },
  { title: 'מנוי', value: 'subscription' },
  { title: 'סטטוס', value: 'is_active' },
  { title: 'צבע גבולות בדוחות', value: 'report_border_color', sortable: false },
  { title: 'פעולות', value: 'actions', sortable: false },
]

const fetchOrganizations = async () => {
  loading.value = true
  try {
    const response = await fetchApi('/api/admin/organizations')
    if (response?.status) {
      organizations.value = response.data
    } else {
      showSnackbar(response?.message || 'שגיאה בטעינת הארגונים', 'error')
    }
  } catch (error) {
    console.error('Failed to fetch organizations:', error)
    showSnackbar('שגיאה בטעינת הארגונים', 'error')
  } finally {
    loading.value = false
  }
}

const updateColor = async (organization, color) => {
  if (!color || color === organization.report_border_color) return

  const previousColor = organization.report_border_color
  organization.report_border_color = color
  savingId.value = organization.id
  try {
    const response = await fetchApi(`/api/admin/organizations/${organization.id}/report-border-color`, {
      method: 'PUT',
      data: { report_border_color: color },
    })
    if (!response?.status) {
      organization.report_border_color = previousColor
      showSnackbar(response?.message || 'שגיאה בעדכון צבע הגבולות', 'error')
      return
    }
    showSnackbar('צבע גבולות הדוחות עודכן', 'success')
  } catch (error) {
    organization.report_border_color = previousColor
    console.error('Failed to update organization report border color:', error)
    showSnackbar('שגיאה בעדכון צבע הגבולות', 'error')
  } finally {
    savingId.value = null
  }
}

const openOwner = (ownerId) => {
  router.push({ name: 'AdminUserControl', params: { userId: ownerId } })
}

onMounted(fetchOrganizations)
</script>

<style scoped>
.organizations-container {
  padding: 0;
}

.owner-cell {
  display: flex;
  flex-direction: column;
  line-height: 1.5;
}

.owner-cell span {
  color: #667085;
  font-size: 12px;
}

.color-toggle {
  height: 34px;
}

.color-toggle :deep(.v-btn) {
  min-width: 74px;
  height: 34px;
  gap: 6px;
  letter-spacing: 0;
}

.color-swatch {
  width: 12px;
  height: 12px;
  border: 1px solid rgba(0, 0, 0, 0.12);
  border-radius: 50%;
}

.swatch-blue {
  background: #1976d2;
}

.swatch-red {
  background: #d32f2f;
}

:deep(.v-data-table) {
  direction: rtl;
}

:deep(.v-data-table th),
:deep(.v-data-table td) {
  text-align: right !important;
}
</style>