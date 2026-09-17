<script setup>
import { useI18n } from 'vue-i18n'
import { saveLanguage, updateDirection } from '../../utils/language'
import { useLocale } from 'vuetify'

const { locale } = useI18n()
const { current } = useLocale()  // Vuetify locale composable

async function changeLang(lang) {
    locale.value = lang             // i18n
    await saveLanguage(lang)        // שמירה
    updateDirection(lang)           // RTL/LTR
    current.value = lang            // שינוי locale ב-Vuetify בזמן ריצה
}
</script>

<template>
    <div class="lang-switcher">
        <button :class="['lang-btn', { active: locale === 'he' }]" @click="changeLang('he')">עב</button>
        <button :class="['lang-btn', { active: locale === 'en' }]" @click="changeLang('en')">EN</button>
    </div>
</template>

<style scoped>
.lang-switcher {
    position: fixed;
    bottom: 80px;
    left: 12px;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.lang-btn {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 2px solid #ccc;
    background: #fff;
    color: #555;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
    padding: 0;
    font-family: inherit;
}

.lang-btn:hover {
    border-color: #1976d2;
    color: #1976d2;
}

.lang-btn.active {
    background: #1976d2;
    border-color: #1976d2;
    color: #fff;
}
</style>
