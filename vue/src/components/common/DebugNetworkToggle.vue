<template>
    <div v-if="isDevEnv" class="debug-network-toggle" :class="{ offline: isSimulatedOffline }">
        <button @click="toggle">
            {{ isSimulatedOffline ? "📵 Offline (sim)" : "📶 Online (sim)" }}
        </button>
    </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import { Capacitor } from "@capacitor/core";
import networkService from "@/services/NetworkService";
import { getBaseUrl } from "@/config/baseUrl";

// מוצג רק על iOS ורק כש-BASE URL הוא של DEV
const isDevEnv =
    Capacitor.getPlatform() === "ios" &&
    getBaseUrl().includes("dev.");

const isSimulatedOffline = ref(false);

function toggle() {
    isSimulatedOffline.value = !isSimulatedOffline.value;
    networkService.simulate(!isSimulatedOffline.value);
}

// עדכון הכפתור אם מצב הרשת השתנה מבחוץ
function onNetworkChange(online) {
    isSimulatedOffline.value = !online;
}

onMounted(() => {
    if (isDevEnv) {
        networkService.addListener(onNetworkChange);
    }
});

onBeforeUnmount(() => {
    networkService.removeListener(onNetworkChange);
});
</script>

<style scoped>
.debug-network-toggle {
    position: fixed;
    bottom: 80px;
    left: 12px;
    z-index: 9999;
    opacity: 0.85;
}

.debug-network-toggle button {
    background: #4caf50;
    color: white;
    border: none;
    border-radius: 20px;
    padding: 6px 14px;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
    white-space: nowrap;
}

.debug-network-toggle.offline button {
    background: #f44336;
}
</style>
