<template>
    <div class="admin-layout">
        <!-- Mobile Sidebar Overlay -->
        <v-overlay v-model="sidebarOpen" class="d-lg-none" :scrim="true" @click="sidebarOpen = false" />

        <!-- Sidebar -->
        <transition name="slide-sidebar">
            <AdminSidebar v-show="sidebarOpen || !isMobile" class="admin-sidebar"
                :class="{ 'sidebar-mobile': isMobile }" @close="sidebarOpen = false" />
        </transition>

        <!-- Main Content Area -->
        <div class="admin-main" :class="{ 'sidebar-visible': !isMobile }">
            <!-- Header -->
            <AdminHeader @toggle-sidebar="toggleSidebar" />

            <!-- Page Content -->
            <main class="admin-content">
                <router-view />
            </main>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import AdminHeader from '@/components/admin/AdminHeader.vue'
import AdminSidebar from '@/components/admin/AdminSidebar.vue'

const sidebarOpen = ref(false)
const windowWidth = ref(window.innerWidth)

const isMobile = computed(() => windowWidth.value < 1024)

const toggleSidebar = () => {
    sidebarOpen.value = !sidebarOpen.value
}

const handleResize = () => {
    windowWidth.value = window.innerWidth
    // Close sidebar when switching to desktop
    if (!isMobile.value) {
        sidebarOpen.value = false
    }
}

onMounted(() => {
    window.addEventListener('resize', handleResize)
})

onUnmounted(() => {
    window.removeEventListener('resize', handleResize)
})
</script>

<style scoped>
.admin-layout {
    display: flex;
    min-height: 100vh;
    background-color: #ffffff;
    direction: rtl;
}

.admin-sidebar {
    flex-shrink: 0;
    z-index: 100;
}

.sidebar-mobile {
    position: fixed;
    right: 0;
    top: 0;
    z-index: 1001;
}

.admin-main {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
    transition: margin-right 0.3s ease;
}

.admin-main.sidebar-visible {
    margin-right: 0;
}

.admin-content {
    flex: 1;
    padding: 28px 32px;
    overflow-y: auto;
    background-color: #ffffff;
}

/* Sidebar slide animation */
.slide-sidebar-enter-active,
.slide-sidebar-leave-active {
    transition: transform 0.3s ease;
}

.slide-sidebar-enter-from,
.slide-sidebar-leave-to {
    transform: translateX(-100%);
}

/* Mobile adjustments */
@media (max-width: 1023px) {
    .admin-content {
        padding: 16px;
    }
}

@media (max-width: 599px) {
    .admin-content {
        padding: 12px;
    }
}
</style>

<style>
/* ═══════════════════════════════════════════════
   ADMIN DESIGN SYSTEM — shared across all pages
   Token names match Subscriptions.vue for consistency
═══════════════════════════════════════════════ */
:root {
    /* Surface */
    --c-bg: #f6f7fb;
    --c-surface: #ffffff;
    --c-border: #e4e7ec;
    --c-border-strong: #d0d5dd;
    /* Text */
    --c-text1: #101828;
    --c-text2: #475467;
    --c-text3: #98a2b3;
    /* Brand */
    --c-primary: #4f46e5;
    --c-primary-soft: #eef2ff;
    /* Status */
    --c-success: #039855;
    --c-warning: #dc6803;
    --c-danger: #d92d20;
    /* Utility */
    --shadow-sm: 0 1px 3px rgba(16, 24, 40, .06);
    --shadow-md: 0 4px 16px rgba(16, 24, 40, .09);
    --r-sm: 10px;
    --r-md: 14px;
    --r-lg: 18px;
    --r-xl: 22px;
    /* Legacy aliases – keep backward compat */
    --admin-primary: var(--c-primary);
    --admin-border: var(--c-border);
    --admin-border-strong: var(--c-border-strong);
}

/* ── Page Shell ─────────────────────────────────── */
.adm-page {
    padding: 0 !important;
    max-width: none !important;
    direction: rtl;
}

/* ── Page Header ─────────────────────────────────── */
.adm-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-bottom: 20px;
    margin-bottom: 22px;
    border-bottom: 1.5px solid var(--c-border);
    gap: 16px;
}

.adm-header-left {
    display: flex;
    align-items: center;
    gap: 14px;
}

.adm-header-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

.adm-title-icon {
    width: 44px;
    height: 44px;
    border-radius: 13px;
    flex-shrink: 0;
    background: linear-gradient(135deg, #6366f1, #8b5cf6);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 6px 18px rgba(99, 102, 241, .28);
}

.adm-breadcrumb {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 4px;
    font-size: 11.5px;
    color: var(--c-text3);
    user-select: none;
}

.adm-breadcrumb-current {
    color: var(--c-primary);
    font-weight: 600;
}

.adm-title {
    font-size: 21px;
    font-weight: 700;
    color: var(--c-text1);
    margin: 0;
    line-height: 1.2;
}

/* ── Toolbar ─────────────────────────────────────── */
.adm-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 16px;
}

.adm-search-box {
    display: flex;
    align-items: center;
    gap: 8px;
    background: var(--c-surface);
    border: 1.5px solid var(--c-border);
    border-radius: var(--r-sm);
    padding: 0 12px;
    height: 38px;
    width: 300px;
    transition: border-color .15s ease, box-shadow .15s ease;
}

.adm-search-box:focus-within {
    border-color: var(--c-primary);
    box-shadow: 0 0 0 3px rgba(79, 70, 229, .1);
}

.adm-search-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 14px;
    color: var(--c-text1);
    background: transparent;
    font-family: inherit;
    direction: rtl;
}

.adm-search-input::placeholder {
    color: var(--c-text3);
}

.adm-search-clear {
    display: flex;
    align-items: center;
    background: none;
    border: none;
    padding: 0;
    cursor: pointer;
    color: var(--c-text3);
    line-height: 1;
}

/* ── Buttons ─────────────────────────────────────── */
.adm-btn-primary.v-btn {
    background: var(--c-primary) !important;
    color: #fff !important;
    border-radius: var(--r-sm) !important;
    font-weight: 600 !important;
    letter-spacing: 0 !important;
    text-transform: none !important;
    box-shadow: none !important;
    height: 38px !important;
    padding: 0 18px !important;
}

.adm-btn-primary.v-btn:hover {
    background: #4338ca !important;
}

.adm-btn-secondary.v-btn {
    background: var(--c-surface) !important;
    color: var(--c-text2) !important;
    border: 1.5px solid var(--c-border) !important;
    border-radius: var(--r-sm) !important;
    font-weight: 600 !important;
    letter-spacing: 0 !important;
    text-transform: none !important;
    box-shadow: none !important;
    height: 38px !important;
}

.adm-btn-secondary.v-btn:hover {
    border-color: var(--c-primary) !important;
    color: var(--c-primary) !important;
}

/* ── Table Card ──────────────────────────────────── */
.adm-table-card {
    background: var(--c-surface);
    border: 1px solid var(--c-border);
    border-radius: var(--r-lg);
    overflow: hidden;
}

/* ── Table ───────────────────────────────────────── */
.adm-table.v-data-table {
    background: transparent !important;
    direction: rtl;
}

.adm-table .v-table__wrapper thead th {
    background: #f9fafb !important;
    color: var(--c-text3) !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: .06em !important;
    border-bottom: 1px solid var(--c-border) !important;
    height: 44px !important;
    text-align: right !important;
    white-space: nowrap;
}

.adm-table .v-table__wrapper tbody tr {
    transition: background .1s ease;
}

.adm-table .v-table__wrapper tbody tr:not(:last-child)>td {
    border-bottom: 1px solid #f1f3f9 !important;
}

.adm-table .v-table__wrapper tbody tr:hover {
    background: #f9fafb !important;
}

.adm-table .v-table__wrapper tbody td {
    height: 54px !important;
    border-bottom: 0 !important;
    font-size: 13.5px !important;
    color: var(--c-text2) !important;
    text-align: right !important;
}

.adm-table .v-data-table-footer {
    border-top: 1px solid var(--c-border);
    background: #f9fafb;
    font-size: 13px !important;
}

/* ── Row Actions ──────────────────────────────────── */
.adm-link {
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    color: var(--c-primary);
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: opacity .12s ease;
}

.adm-link:hover {
    opacity: .7;
}

.adm-link-danger {
    color: var(--c-danger);
}

.adm-link+.adm-link {
    margin-right: 12px;
}

/* ── Settings Cards ───────────────────────────────── */
.adm-card {
    background: var(--c-surface);
    border: 1px solid var(--c-border) !important;
    border-radius: var(--r-lg) !important;
    overflow: hidden;
    box-shadow: var(--shadow-sm) !important;
}

.adm-card-header {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 14px 20px !important;
    border-bottom: 1px solid var(--c-border) !important;
    font-size: 14px !important;
    font-weight: 700 !important;
    color: var(--c-text1) !important;
    background: #f9fafb !important;
    min-height: auto !important;
}

/* ── Dialogs ──────────────────────────────────────── */
.modern-dialog-card {
    border-radius: var(--r-xl) !important;
    border: 1px solid var(--c-border) !important;
    box-shadow: 0 24px 64px rgba(16, 24, 40, .16) !important;
    overflow: hidden !important;
    direction: rtl;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 20px 24px 16px;
    border-bottom: 1px solid var(--c-border);
    background: #fff;
}

.modern-dialog-icon-wrap {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-primary {
    background: var(--c-primary) !important;
}

.icon-warning {
    background: var(--c-warning) !important;
}

.icon-danger {
    background: var(--c-danger) !important;
}

.modern-dialog-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--c-text1);
}

.modern-dialog-body {
    padding: 20px 24px 12px;
}

.modern-dialog-actions {
    display: flex;
    gap: 8px;
    padding: 14px 24px 18px;
    justify-content: flex-end;
    border-top: 1px solid var(--c-border);
    background: #f9fafb;
}

.dialog-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 20px;
    border-radius: var(--r-sm);
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    border: none;
    font-family: inherit;
    transition: background .12s ease;
}

.btn-cancel {
    background: #fff;
    color: var(--c-text2);
    border: 1.5px solid var(--c-border-strong) !important;
}

.btn-cancel:hover {
    background: #f9fafb;
}

.btn-primary {
    background: var(--c-primary);
    color: #fff;
}

.btn-primary:hover {
    background: #4338ca;
}

.btn-danger {
    background: var(--c-danger);
    color: #fff;
}

.btn-danger:hover {
    background: #b42318;
}

/* ── Vuetify field ─────────────────────────────────── */
.adm-field .v-field,
.modern-field .v-field {
    border-radius: var(--r-sm) !important;
}

/* ── Mobile ────────────────────────────────────────── */
@media (max-width: 760px) {
    .adm-header {
        flex-direction: column;
        align-items: flex-start;
    }

    .adm-header-right,
    .adm-toolbar {
        width: 100%;
    }

    .adm-search-box {
        width: 100%;
    }
}
</style>
