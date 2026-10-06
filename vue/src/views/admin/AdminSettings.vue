<template>
    <v-container fluid class="adm-page admin-settings-page">
        <div class="adm-header">
            <div class="adm-header-left">
                <div class="adm-title-icon">
                    <v-icon size="20" color="white">mdi-cog-outline</v-icon>
                </div>
                <div>
                    <div class="adm-breadcrumb">
                        <span>ניהול</span>
                        <v-icon size="12" color="#98a2b3">mdi-chevron-left</v-icon>
                        <span class="adm-breadcrumb-current">הגדרות</span>
                    </div>
                    <h1 class="adm-title">הגדרות מערכת</h1>
                </div>
            </div>
        </div>

        <v-row class="admin-settings-grid">
            <!-- אזור 1: פרומפט ומפתח API -->
            <v-col cols="12" lg="6">
                <v-card class="mb-4 adm-card" outlined>
                    <v-card-title class="adm-card-header">
                        <v-icon size="18">mdi-robot</v-icon>
                        הגדרות AI ו-API
                    </v-card-title>
                    <v-card-text class="pa-4">
                        <v-form ref="aiForm" validate-on="submit">
                            <v-textarea v-model="aiPrompt" label="פרומפט AI"
                                placeholder="הכנס את הפרומפט שישפיע על התנהגות סוכן ה-AI..." rows="4" variant="outlined"
                                density="compact" persistent-placeholder class="mb-3" hide-details></v-textarea>

                            <v-text-field v-model="apiKey" label="מפתח API של GPT" placeholder="sk-..."
                                variant="outlined" density="compact" persistent-placeholder
                                :type="showApiKey ? 'text' : 'password'"
                                :append-inner-icon="showApiKey ? 'mdi-eye-off' : 'mdi-eye'"
                                @click:append-inner="showApiKey = !showApiKey" hide-details></v-text-field>

                            <BrandButton :gradient="true" size="large" @click="saveAIConfig" :loading="loadingAI"
                                prepend-icon="mdi-content-save" class="save-btn mt-2">
                                שמור
                            </BrandButton>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>

            <!-- אזור 2: פרומפט חילוץ טענות -->
            <v-col cols="12" lg="6">
                <v-card class="mb-4 adm-card" outlined>
                    <v-card-title class="adm-card-header">
                        <v-icon size="18">mdi-file-find</v-icon>
                        פרומפט חילוץ טענות מדוחות
                    </v-card-title>
                    <v-card-text class="pa-4">
                        <v-form ref="responsePromptForm" validate-on="submit">
                            <v-textarea v-model="responseReportPrompt" label="פרומפט לחילוץ טענות עם AI"
                                placeholder="תפקידך להיות מנוע חילוץ טקסט מדויק מתוך דוחות הנדסיים..." rows="10"
                                variant="outlined" density="compact" persistent-placeholder class="mb-3"
                                hide-details></v-textarea>

                            <BrandButton :gradient="true" size="large" @click="saveResponsePrompt"
                                :loading="loadingResponsePrompt" prepend-icon="mdi-content-save" class="save-btn mt-2">
                                שמור
                            </BrandButton>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>

            <!-- אזור 3: פרומפט חילוץ כמויות מתוכנית -->
            <v-col cols="12" lg="6">
                <v-card class="mb-4 adm-card" outlined>
                    <v-card-title class="adm-card-header">
                        <v-icon size="18">mdi-ruler-square</v-icon>
                        פרומפט חילוץ כמויות מתוכנית
                    </v-card-title>
                    <v-card-text class="pa-4">
                        <v-form ref="takeoffPromptForm" validate-on="submit">
                            <v-textarea v-model="quoteTakeoffPrompt" label="פרומפט לחילוץ כמויות מתוכנית PDF או מצילום"
                                placeholder="השאר ריק כדי להשתמש בפרומפט ברירת המחדל של המערכת" rows="10"
                                variant="outlined" density="compact" persistent-placeholder class="mb-3"
                                hide-details></v-textarea>

                            <BrandButton :gradient="true" size="large" @click="saveQuoteTakeoffPrompt"
                                :loading="loadingTakeoffPrompt" prepend-icon="mdi-content-save" class="save-btn mt-2">
                                שמור
                            </BrandButton>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>

            <!-- אזור 4: מדיניות אתר -->
            <v-col cols="12" lg="6">
                <v-card class="mb-4 adm-card" outlined>
                    <v-card-title class="adm-card-header">
                        <v-icon size="18">mdi-file-document</v-icon>
                        מדיניות פרטיות
                    </v-card-title>
                    <v-card-text class="pa-4">
                        <v-form ref="policyForm" validate-on="submit">

                            <!-- עורך HTML -->
                            <HtmlEditor v-model="sitePolicy" label="תוכן מדיניות הפרטיות (HTML)" placeholder="<h1>מדיניות פרטיות</h1>
<p>תוכן המדיניות...</p>

<h2>כותרת משנית</h2>
<ul>
    <li>פריט ראשון</li>
    <li>פריט שני</li>
</ul>" :rows="12" />

                            <BrandButton :gradient="true" size="large" @click="saveSitePolicy" :loading="loadingPolicy"
                                prepend-icon="mdi-content-save" class="save-btn mt-3">
                                שמור
                            </BrandButton>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>

            <!-- אזור 4: החלפת סיסמה ושם משתמש -->
            <v-col cols="12">
                <v-card class="mb-4 adm-card" outlined>
                    <v-card-title class="adm-card-header">
                        <v-icon size="18">mdi-account-key</v-icon>
                        פרטי כניסה לאדמין
                    </v-card-title>
                    <v-card-text class="pa-4">
                        <v-form ref="credentialsForm" validate-on="submit">
                            <v-row dense>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="adminUsername" label="שם משתמש"
                                        placeholder="admin@example.com" variant="outlined" density="compact"
                                        persistent-placeholder prepend-inner-icon="mdi-account"
                                        hide-details></v-text-field>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="currentPassword" label="סיסמה נוכחית"
                                        placeholder="הכנס את הסיסמה הנוכחית" variant="outlined" density="compact"
                                        persistent-placeholder type="password" prepend-inner-icon="mdi-lock"
                                        hide-details></v-text-field>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="newPassword" label="סיסמה חדשה (אופציונלי)"
                                        placeholder="הכנס סיסמה חדשה" variant="outlined" density="compact"
                                        persistent-placeholder :type="showNewPassword ? 'text' : 'password'"
                                        :append-inner-icon="showNewPassword ? 'mdi-eye-off' : 'mdi-eye'"
                                        @click:append-inner="showNewPassword = !showNewPassword"
                                        prepend-inner-icon="mdi-lock-reset" hide-details></v-text-field>
                                </v-col>
                                <v-col cols="12" md="6">
                                    <v-text-field v-model="confirmPassword" label="אימות סיסמה"
                                        placeholder="הכנס שוב את הסיסמה החדשה" variant="outlined" density="compact"
                                        persistent-placeholder :type="showConfirmPassword ? 'text' : 'password'"
                                        :append-inner-icon="showConfirmPassword ? 'mdi-eye-off' : 'mdi-eye'"
                                        @click:append-inner="showConfirmPassword = !showConfirmPassword"
                                        prepend-inner-icon="mdi-lock-check" hide-details></v-text-field>
                                </v-col>
                            </v-row>

                            <BrandButton :gradient="true" size="large" @click="saveCredentials"
                                :loading="loadingCredentials" prepend-icon="mdi-content-save" class="save-btn mt-2">
                                עדכן פרטי כניסה
                            </BrandButton>
                        </v-form>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>
    </v-container>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { useAuthStore } from '@/stores/auth'
import BrandButton from '@/components/BrandButton.vue'
import HtmlEditor from '@/components/HtmlEditor.vue'

const { showSnackbar } = useSnackbar()
const authStore = useAuthStore()

// Form refs
const aiForm = ref(null)
const responsePromptForm = ref(null)
const policyForm = ref(null)
const credentialsForm = ref(null)

// אזור 1: AI Configuration
const aiPrompt = ref('')
const apiKey = ref('')
const showApiKey = ref(false)
const loadingAI = ref(false)

// אזור 2: Response Report Prompt
const responseReportPrompt = ref('')
const loadingResponsePrompt = ref(false)
const quoteTakeoffPrompt = ref('')
const loadingTakeoffPrompt = ref(false)

// אזור 3: Site Policy
const sitePolicy = ref('')
const loadingPolicy = ref(false)

// אזור 4: Admin Credentials
const adminUsername = ref('')
const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const showNewPassword = ref(false)
const showConfirmPassword = ref(false)
const loadingCredentials = ref(false)

// Validation rules
const rules = {
    required: (v) => !!v || 'שדה חובה',
    minLength: (v) => (v && v.length >= 3) || 'לפחות 3 תווים',
    minPassword: (v) => !v || v.length >= 6 || 'הסיסמה חייבת להיות לפחות 6 תווים',
    passwordMatch: (v) => !newPassword.value || v === newPassword.value || 'הסיסמאות לא תואמות'
}

// טעינת הגדרות בעת טעינת הדף
onMounted(async () => {
    await loadSettings()
})

const loadSettings = async () => {
    try {
        const response = await fetchApi('api/admin/settings')
        if (response.status) {
            const { settings } = response.data

            // טעינת הגדרות AI
            aiPrompt.value = settings.ai_prompt || ''
            apiKey.value = settings.api_key || ''

            // טעינת פרומפט חילוץ טענות
            responseReportPrompt.value = settings.response_report_prompt || ''
            quoteTakeoffPrompt.value = settings.quote_takeoff_prompt || ''

            // טעינת מדיניות אתר
            sitePolicy.value = settings.site_policy || ''

            // טעינת שם משתמש אדמין
            adminUsername.value = settings.admin_username || authStore.user?.email || ''
        }
    } catch (error) {
        console.error('Error loading settings:', error)
        showSnackbar('שגיאה בטעינת ההגדרות', 'error')
    }
}

const saveAIConfig = async () => {
    const { valid } = await aiForm.value.validate()
    if (!valid) return

    loadingAI.value = true
    try {
        const response = await fetchApi('api/admin/settings/ai', {
            method: 'POST',
            data: {
                ai_prompt: aiPrompt.value,
                api_key: apiKey.value
            }
        })

        if (response.status) {
            showSnackbar('הגדרות AI נשמרו בהצלחה', 'success')
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת ההגדרות', 'error')
        }
    } catch (error) {
        console.error('Error saving AI config:', error)
        showSnackbar('שגיאה בשמירת ההגדרות', 'error')
    } finally {
        loadingAI.value = false
    }
}

const saveResponsePrompt = async () => {
    const { valid } = await responsePromptForm.value.validate()
    if (!valid) return

    loadingResponsePrompt.value = true
    try {
        const response = await fetchApi('api/admin/settings/response-prompt', {
            method: 'POST',
            data: {
                response_report_prompt: responseReportPrompt.value
            }
        })

        if (response.status) {
            showSnackbar('פרומפט חילוץ טענות נשמר בהצלחה', 'success')
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת ההגדרות', 'error')
        }
    } catch (error) {
        console.error('Error saving response prompt:', error)
        showSnackbar('שגיאה בשמירת ההגדרות', 'error')
    } finally {
        loadingResponsePrompt.value = false
    }
}

const saveQuoteTakeoffPrompt = async () => {
    loadingTakeoffPrompt.value = true
    try {
        const response = await fetchApi('api/admin/settings/takeoff-prompt', {
            method: 'POST',
            data: {
                quote_takeoff_prompt: quoteTakeoffPrompt.value
            }
        })

        if (response.status) {
            showSnackbar('פרומפט חילוץ הכמויות נשמר בהצלחה', 'success')
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת ההגדרות', 'error')
        }
    } catch (error) {
        console.error('Error saving takeoff prompt:', error)
        showSnackbar('שגיאה בשמירת ההגדרות', 'error')
    } finally {
        loadingTakeoffPrompt.value = false
    }
}

const saveSitePolicy = async () => {
    const { valid } = await policyForm.value.validate()
    if (!valid) return

    loadingPolicy.value = true
    try {
        const response = await fetchApi('api/admin/settings/policy', {
            method: 'POST',
            data: {
                site_policy: sitePolicy.value
            }
        })

        if (response.status) {
            showSnackbar('מדיניות האתר נשמרה בהצלחה', 'success')
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת ההגדרות', 'error')
        }
    } catch (error) {
        console.error('Error saving site policy:', error)
        showSnackbar('שגיאה בשמירת ההגדרות', 'error')
    } finally {
        loadingPolicy.value = false
    }
}

// הוספת HTML tag סביב הטקסט הנבחר
const saveCredentials = async () => {
    const { valid } = await credentialsForm.value.validate()
    if (!valid) return

    loadingCredentials.value = true
    try {
        const response = await fetchApi('api/admin/settings/credentials', {
            method: 'POST',
            data: {
                username: adminUsername.value,
                current_password: currentPassword.value,
                new_password: newPassword.value
            }
        })

        if (response.status) {
            showSnackbar('פרטי הכניסה עודכנו בהצלחה', 'success')

            // ניקוי שדות הסיסמה
            currentPassword.value = ''
            newPassword.value = ''
            confirmPassword.value = ''

            // עדכון שם המשתמש ב-store אם השתנה
            if (authStore.user) {
                authStore.user.email = adminUsername.value
            }
        } else {
            showSnackbar(response.message || 'שגיאה בשמירת ההגדרות', 'error')
        }
    } catch (error) {
        console.error('Error saving credentials:', error)
        showSnackbar('שגיאה בשמירת ההגדרות', 'error')
    } finally {
        loadingCredentials.value = false
    }
}
</script>

<style scoped>
.admin-settings-page {
    padding: 0;
}

.admin-settings-grid {
    margin: 0 -8px;
}

.save-btn {
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0;
    height: 40px;
    border-radius: var(--r-sm);
    font-size: 14px;
    background: var(--c-primary) !important;
    box-shadow: none !important;
}
</style>
