<template>
  <v-app class="app-with-background" :style="appStyle">
    <!-- Impersonation Banner (always on top) -->
    <ImpersonationBanner />

    <AppHeader v-if="!hideHeader" :userName="userName" :topInset="impersonationTopInset" :bottomInset="bottomInset"
      :showBackButton="showBackButton" :onBack="backButtonHandler" />

    <BackgroundSyncBar :show="showBackgroundSyncBar" :top="backgroundSyncBarTop" :syncSteps="syncSteps"
      :syncDetail="syncDetail" />

    <div v-if="showOfflineStrip" class="offline-status-strip" :style="offlineStripStyle">
      {{ $t('header.offline_status') }}
    </div>

    <transition name="fade" mode="out-in">
      <RouterView v-slot="{ Component, route }">
        <div ref="pageWrapper" :class="[pageClass]" :style="pageStyle">
          <component :is="Component" :topInset="topInset" :headerInset="headerInset" :bottomInset="bottomInset" />
        </div>
      </RouterView>
    </transition>

    <!-- <LanguageSwitcher /> -->

    <!-- Bottom Navigation -->
    <BottomNavigation v-if="!hideBottomNavigation" :bottomInset="bottomInset" />

    <!-- Safe Area Footer for pages without bottom navigation -->
    <div v-if="hideBottomNavigation && bottomInset > 0" class="safe-area-footer"
      :style="{ height: `${bottomInset}px` }"></div>

    <!-- Global Snackbar with safe area support -->
    <GlobalSnackbar :topInset="topInset" :bottomInset="bottomInset" />

    <!-- Sync Overlay for online/offline transitions -->
    <SyncOverlay :show="showSyncOverlay" :isOnline="isOnline" :syncSteps="syncSteps" :syncDetail="syncDetail"
      :reportTitle="syncReportTitle" @continue-background="continueSyncInBackground" />

    <!-- Debug: Network toggle (DEV only) -->
    <DebugNetworkToggle />
  </v-app>
</template>


<script setup>
import { useI18n } from 'vue-i18n'
const { t } = useI18n()
import { computed, onMounted, ref, watch, nextTick, provide, onBeforeUnmount } from "vue";
import { useRoute, useRouter } from "vue-router";
import { App } from '@capacitor/app';
import { SafeArea } from "capacitor-plugin-safe-area";
import { StatusBar, Style } from "@capacitor/status-bar";
import { Capacitor } from '@capacitor/core';
import { SplashScreen } from '@capacitor/splash-screen';
import { SocialLogin } from '@capgo/capacitor-social-login';
import { appConfig } from '@/config/env';
import { useAuthStore } from '@/stores/auth';
import { useReportStore } from '@/stores/report';
import { useSyncStatus } from '@/composables/useSyncStatus';
import { useSocketEvents } from '@/composables/useSocketEvents';
import { listenForRestoredScan } from '@/utils/arScanner';

import GlobalSnackbar from './components/common/GlobalSnackbar.vue'
import SyncOverlay from './components/common/SyncOverlay.vue'
import BackgroundSyncBar from './components/common/BackgroundSyncBar.vue'
import DebugNetworkToggle from './components/common/DebugNetworkToggle.vue'
import LanguageSwitcher from './components/common/LanguageSwitcher.vue'
import AppHeader from './components/common/AppHeader.vue'
import BottomNavigation from './components/common/BottomNavigation.vue'
import ImpersonationBanner from './components/common/ImpersonationBanner.vue'
import backgroundImage from '@/assets/main_background.jpg'


const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const reportStore = useReportStore();

// Sync status management
const { showSyncOverlay, isOnline, isSyncInBackground, syncSteps, syncDetail, syncReportTitle, initialize: initializeSyncStatus, manualSync, handleLoginSync, continueSyncInBackground } = useSyncStatus();

// WebSocket event listeners (global - categories_updated, etc.)
useSocketEvents();

// Safe area insets for mobile
const topInset = ref(0);
const headerInset = ref(83);
const bottomInset = ref(0);
const footerInset = ref(0);

// Back button state
const showBackButton = ref(false);
const backButtonHandler = ref(null);

// Impersonation banner offset (banner height ~40px)
const impersonationBannerHeight = computed(() => authStore.isImpersonating ? 40 : 0);
const impersonationTopInset = computed(() => topInset.value + impersonationBannerHeight.value);

// Provide method for child components to control back button
provide('setBackButton', (show, handler) => {
  showBackButton.value = show;
  backButtonHandler.value = handler;
});

// Status bar style functions
const setStatusBarStyleLight = async () => {
  await StatusBar.setStyle({ style: Style.Dark });
  await StatusBar.setBackgroundColor({ color: "#FFFFFF" });
};

const setStatusBarStyleDark = async () => {
  await StatusBar.setStyle({ style: Style.Light });
  await StatusBar.setBackgroundColor({ color: "#000000" });
};

const updateStatusBar = async () => {
  if (!Capacitor.isNativePlatform()) {
    return;
  }

  await setStatusBarStyleLight();
};

// Calculate safe area insets for mobile devices
const calculateSafeAreaInsets = async () => {
  if (Capacitor.isNativePlatform()) {
    try {
      // Get safe area insets from SafeArea plugin
      const safeAreaData = await SafeArea.getSafeAreaInsets();

      topInset.value = safeAreaData.insets.top;
      bottomInset.value = safeAreaData.insets.bottom;
      headerInset.value = topInset.value;
      footerInset.value = bottomInset.value;

      // Update status bar with color
      await updateStatusBar();

      console.log('Safe area insets:', safeAreaData.insets);
    } catch (error) {
      console.error('Error getting safe area insets:', error);
    }
  }
};// Handle deep links for Apple Sign-In callback
onMounted(async () => {
  // Hide splash screen when app is ready (with a small delay to ensure it displays)
  if (Capacitor.isNativePlatform()) {
    try {
      // Wait 2.5 seconds to ensure splash is visible, then hide
      setTimeout(async () => {
        await SplashScreen.hide();
        console.log('Splash screen hidden');
      }, 2500);
    } catch (error) {
      console.error('Error hiding splash screen:', error);
    }
  }

  // Calculate safe area insets on mount
  calculateSafeAreaInsets();

  // Initialize SocialLogin plugin for mobile
  if (Capacitor.isNativePlatform()) {
    try {
      await SocialLogin.initialize({
        google: {
          webClientId: '1007629425056-ikg9ic38tj1ii0efd0rvrcd9ig3uk168.apps.googleusercontent.com',
          iOSClientId: '1007629425056-5unvksum05qp6eaa7pkgm9jcdnh4pr79.apps.googleusercontent.com',
          iOSServerClientId: '1007629425056-ikg9ic38tj1ii0efd0rvrcd9ig3uk168.apps.googleusercontent.com',
        },
        apple: {
          clientId: appConfig.apple.clientIdAndroid, // Services ID עם Return URLs — אנדרואיד OAuth
          redirectUrl: appConfig.apple.callbackURL,  // Backend callback (per environment)
        }
      });
      console.log('SocialLogin initialized successfully');
    } catch (error) {
      console.error('Error initializing SocialLogin:', error);
    }
  }

  // Initialize sync status monitoring
  try {
    await initializeSyncStatus();
    console.log('Sync status monitoring initialized');
  } catch (error) {
    console.error('Error initializing sync status:', error);
  }

  // Initialize report store (for offline support and sync)
  try {
    await reportStore.initialize();
    console.log('Report store initialized');
  } catch (error) {
    console.error('Error initializing report store:', error);
  }

  // האזנה לאירוע סנכרון לאחר התחברות (Slim Sync)
  const handleInitialSync = async (event) => {
    const { source } = event.detail || {};
    console.log(`[App] Login sync requested from: ${source}`);

    // סנכרון רלוונטי רק באפליקציית מובייל ולמשתמשים שאינם אדמין
    if (!Capacitor.isNativePlatform() || authStore.isAdmin) {
      console.log('[App] Skipping login sync - web platform or admin user');
      return;
    }

    // המתנה קצרה כדי שהניווט יסתיים
    setTimeout(async () => {
      await handleLoginSync();
    }, 500);
  };

  window.addEventListener('auth:initial-sync-needed', handleInitialSync);

  // ניקוי ה-event listener
  onBeforeUnmount(() => {
    window.removeEventListener('auth:initial-sync-needed', handleInitialSync);
  });

  // An AR room scan saved while Android had closed the app behind the AR
  // screen: open that quote's scan screen, which applies it.
  listenForRestoredScan((quoteId) => {
    router.push(`/quotes/${quoteId}/scan`);
  });

  App.addListener('appUrlOpen', async (data) => {
    console.log('Deep link received:', data.url);

    // Handle Apple auth callback: com.simpleai.app://auth/apple/callback
    if (data.url.includes('auth/apple/callback')) {
      try {
        const url = new URL(data.url);
        const token = url.searchParams.get('token');
        const userStr = url.searchParams.get('user');
        const state = url.searchParams.get('state');
        const error = url.searchParams.get('error');

        if (error) {
          console.error('Apple auth error:', error);
          return;
        }

        if (token && userStr) {
          const user = JSON.parse(decodeURIComponent(userStr));

          await authStore.applyLoginData({ ...user, token });

          // Navigate to home or admin
          const targetRoute = authStore.isAdmin ? '/admin' : '/';
          await router.push(targetRoute);
        }
      } catch (error) {
        console.error('Error handling Apple callback:', error);
      }
    }
  });
});

const hideHeader = computed(() => {
  return route.meta.hideHeader;
});

const hideBottomNavigation = computed(() => {
  return route.meta.hideBottomNavigation;
});

// Computed property for user name (display name or email)
const userName = computed(() => {
  const name = authStore.user?.name;
  const email = authStore.user?.email;
  return (name && name.trim() !== '') ? name : (email || t('common.user'));
});


const pageClass = computed(() => {
  if (
    route.name === "Login" ||
    route.name === "Register" ||
    route.name === "ForgotPassword" ||
    route.name === "VerifyResetCode" ||
    route.name === "ResetPassword"
  ) {
    return "guest-container";
  } else if (route.path.startsWith("/admin")) {
    return "admin-container";
  } else {
    return "page-container";
  }
});

const pageBackground = computed(() => route.meta.pageBackground || null);
const OFFLINE_STRIP_HEIGHT = 28;
const BACKGROUND_SYNC_BAR_HEIGHT = 68;

const showOfflineStrip = computed(() => !hideHeader.value && !isOnline.value);
const showBackgroundSyncBar = computed(() => !hideHeader.value && isSyncInBackground.value);
const backgroundSyncBarTop = computed(() => 64 + topInset.value + impersonationBannerHeight.value);

const offlineStripStyle = computed(() => ({
  top: `${64 + topInset.value + impersonationBannerHeight.value}px`
}));

const pageStyle = computed(() => ({
  paddingTop: route.meta.heroPage
    ? '0px'
    : hideHeader.value
      ? `${topInset.value + impersonationBannerHeight.value}px`
      : `${64 + topInset.value + impersonationBannerHeight.value + (showOfflineStrip.value ? OFFLINE_STRIP_HEIGHT : 0) + (showBackgroundSyncBar.value ? BACKGROUND_SYNC_BAR_HEIGHT : 0)}px`,

  paddingBottom: hideBottomNavigation.value ? `${bottomInset.value}px` : `${70 + bottomInset.value}px`,
  ...(pageBackground.value ? { background: pageBackground.value } : {})
}));

// App style with CSS variables for safe area insets
const appStyle = computed(() => ({
  backgroundImage: `url(${backgroundImage})`,
  '--safe-area-top': `${topInset.value}px`,
  '--safe-area-bottom': `${bottomInset.value}px`,
}));



</script>

<style scoped>
.app-with-background {
  background-size: cover;
  background-position: center;
  background-repeat: no-repeat;
  background-attachment: fixed;
}

.page-container {
  min-height: 100vh;
  box-sizing: border-box;
}

.guest-container {
  min-height: 100vh;
  box-sizing: border-box;
  display: flex;
}

.admin-container {
  padding-top: 0 !important;
}

.offline-status-strip {
  position: fixed;
  left: 0;
  right: 0;
  height: 28px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(90deg, #f6b26b 0%, #f4a261 100%);
  color: #ffffff;
  font-size: 13px;
  font-weight: 700;
  z-index: 1002;
  letter-spacing: 0.1px;
}

/* Safe area footer for pages without bottom navigation */
.safe-area-footer {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  background: white;
  z-index: 999;
  pointer-events: none;
}
</style>

<style>
/* Paint the page canvas with the app background as well, so any space the page
   scrolls past the app (browser add-ons, zoom, tall content) never shows as a
   white band. English app only — the Hebrew admin panel runs RTL. */
html[dir="ltr"] {
  background: #f7f4ef url('@/assets/main_background.jpg') center / cover no-repeat fixed;
}

/* Global: Hide Vuetify input details to prevent layout shift */
.v-input__details {
  display: none !important;
  min-height: 0 !important;
  padding: 0 !important;
}

/* Global dialog styles with Safe Area support */
.dialog .v-dialog>.v-overlay__content {
  max-height: calc(100% - 48px - var(--safe-area-top, 0px) - var(--safe-area-bottom, 0px)) !important;
  width: calc(100% - 48px) !important;
  max-width: calc(100% - 48px) !important;
  margin: calc(24px + var(--safe-area-top, 0px)) 24px calc(24px + var(--safe-area-bottom, 0px)) 24px !important;
}

/* Ensure dialogs don't get clipped on mobile */
.v-dialog {
  overflow: visible !important;
}

/* Additional safety for bottom sheets and full-screen dialogs */
.v-dialog.v-dialog--fullscreen>.v-overlay__content {
  max-height: calc(100vh - var(--safe-area-top, 0px) - var(--safe-area-bottom, 0px)) !important;
  margin: var(--safe-area-top, 0px) 0 var(--safe-area-bottom, 0px) 0 !important;
}
</style>
