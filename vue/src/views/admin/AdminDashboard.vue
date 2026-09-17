<template>
  <div class="dashboard">
    <h1 class="title">לוח בקרה</h1>

    <div class="cards">
      <div class="card">
        <div class="card-icon">
          <v-icon size="32" color="primary">mdi-account-group</v-icon>
        </div>
        <div class="card-content">
          <div class="card-title">משתמשים</div>
          <div class="card-value">{{ stats.users }}</div>
        </div>
      </div>

      <div class="card">
        <div class="card-icon">
          <v-icon size="32" color="success">mdi-file-document-multiple</v-icon>
        </div>
        <div class="card-content">
          <div class="card-title">דוחות</div>
          <div class="card-value">{{ stats.reports }}</div>
        </div>
      </div>

      <div class="card">
        <div class="card-icon">
          <v-icon size="32" color="info">mdi-shape</v-icon>
        </div>
        <div class="card-content">
          <div class="card-title">קטגוריות</div>
          <div class="card-value">{{ stats.categories }}</div>
        </div>
      </div>

      <div class="card">
        <div class="card-icon">
          <v-icon size="32" color="warning">mdi-book-open-page-variant</v-icon>
        </div>
        <div class="card-content">
          <div class="card-title">תקנים</div>
          <div class="card-value">{{ stats.standards }}</div>
        </div>
      </div>
    </div>

    <div class="controls">
      <v-btn color="primary" variant="flat" @click="refresh" :disabled="loading">
        <v-icon left>mdi-refresh</v-icon>
        רענון
      </v-btn>
      <span v-if="loading" class="loading">טוען...</span>
      <span v-if="error" class="error">שגיאה: {{ error }}</span>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from "vue";
import { fetchApi } from "@/plugins/axios";

const stats = ref({
  users: 0,
  reports: 0,
  categories: 0,
  standards: 0,
});
const loading = ref(false);
const error = ref('');

// small helper to safely extract a numeric count from many possible API shapes
function extractCount(payload) {
  if (payload == null) return 0;
  if (typeof payload === 'number') return payload;
  if (Array.isArray(payload)) return payload.length;
  if (typeof payload === 'object') {
    if (typeof payload.total === 'number') return payload.total;
    if (typeof payload.count === 'number') return payload.count;
    if (Array.isArray(payload.data)) return payload.data.length;
    if (payload.meta && typeof payload.meta.total === 'number') return payload.meta.total;
    try {
      const vals = Object.values(payload);
      for (const v of vals) if (typeof v === 'number') return v;
    } catch (e) {
      // ignore
    }
  }
  return 0;
}

async function fetchStats() {
  loading.value = true;
  error.value = '';

  try {
    const [usersResp, reportsResp, categoriesResp, standardsResp] = await Promise.all([
      fetchApi('api/users', { method: 'GET' }),
      fetchApi('api/reports', { method: 'GET' }),
      fetchApi('api/admin/categories', { method: 'GET' }),
      fetchApi('api/admin/standards', { method: 'GET' }),
    ]);

    const usersPayload = (usersResp && usersResp.data !== undefined) ? usersResp.data : usersResp;
    const reportsPayload = (reportsResp && reportsResp.data !== undefined) ? reportsResp.data : reportsResp;
    const categoriesPayload = (categoriesResp && categoriesResp.data !== undefined) ? categoriesResp.data : categoriesResp;
    const standardsPayload = (standardsResp && standardsResp.data !== undefined) ? standardsResp.data : standardsResp;

    stats.value.users = extractCount(usersPayload);
    stats.value.reports = extractCount(reportsPayload);
    stats.value.categories = extractCount(categoriesPayload);
    stats.value.standards = extractCount(standardsPayload);
  } catch (err) {
    console.error('Failed to fetch dashboard stats', err);
    error.value = (err && err.message) ? err.message : String(err);
  } finally {
    loading.value = false;
  }
}

onMounted(() => {
  fetchStats();
});

function refresh() {
  fetchStats();
}
</script>

<style scoped>
.dashboard {
  padding: 24px;
}

.title {
  font-size: 24px;
  font-weight: 600;
  margin-bottom: 24px;
  color: #1f2937;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 20px;
}

.card {
  display: flex;
  align-items: center;
  gap: 16px;
  background: #ffffff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 20px;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.card:hover {
  transform: translateY(-3px);
  box-shadow: 0 6px 16px rgba(0, 0, 0, 0.1);
}

.card-icon {
  width: 56px;
  height: 56px;
  border-radius: 12px;
  background: #f3f4f6;
  display: flex;
  align-items: center;
  justify-content: center;
}

.card-content {
  flex: 1;
}

.card-title {
  font-size: 14px;
  color: #6b7280;
  margin-bottom: 4px;
}

.card-value {
  font-size: 28px;
  font-weight: 700;
  color: #111827;
}

.controls {
  margin-top: 24px;
  display: flex;
  align-items: center;
  gap: 12px;
}

.loading {
  color: #6b7280;
}

.error {
  color: #dc2626;
}
</style>
