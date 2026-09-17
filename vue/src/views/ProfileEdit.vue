<template>
    <v-container class="profile-edit-container">
        <v-card class="profile-edit-card" elevation="0">
            <v-form ref="formRef" @submit.prevent="handleSubmit">
                <div class="page-header">
                    <h1 class="page-title">{{ $t('profile.edit.title') }}</h1>
                </div>

                <!-- Logo Upload -->
                <div class="form-group">
                    <div class="field-label">
                        <v-icon size="small" class="me-2" color="secondary">mdi-image</v-icon>
                        {{ $t('profile.edit.logo') }}
                    </div>
                    <input ref="fileInput" type="file" accept="image/*" style="display: none"
                        @change="handleFileChange" />
                    <div class="logo-upload-section">
                        <div v-if="!logoPreview" class="upload-area" @click="triggerFileUpload">
                            <v-icon size="48" color="secondary">mdi-upload</v-icon>
                            <p class="upload-text">{{ $t('profile.edit.uploadLogo') }}</p>
                            <p class="upload-hint">{{ $t('profile.edit.logoHint') }}</p>
                        </div>
                        <div v-else class="uploaded-logo">
                            <img :src="logoPreview" alt="Logo Preview" class="logo-preview" />
                            <div class="logo-actions">
                                <v-btn size="small" variant="outlined" @click="triggerFileUpload">
                                    <v-icon start size="small">mdi-pencil</v-icon>
                                    {{ $t('profile.edit.changeLogo') }}
                                </v-btn>
                                <v-btn size="small" variant="outlined" color="error" @click="removeLogo">
                                    <v-icon start size="small">mdi-delete</v-icon>
                                    {{ $t('profile.edit.removeLogo') }}
                                </v-btn>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Contact Info -->
                <div class="form-group">
                    <div class="field-label">
                        <v-icon size="small" class="me-2" color="secondary">mdi-card-account-details</v-icon>
                        {{ $t('profile.edit.contactInfo') }}
                    </div>

                    <div v-if="!authStore.user?.organization_id" class="input-wrapper">
                        <v-text-field v-model="formData.phone_mobile" :label="$t('profile.edit.cellPhone')"
                            variant="outlined" density="comfortable" class="custom-field"></v-text-field>
                    </div>

                    <div class="input-wrapper">
                        <v-text-field v-model="formData.phone" :label="$t('profile.edit.phone')" variant="outlined"
                            density="comfortable" class="custom-field"></v-text-field>
                    </div>

                    <div v-if="!authStore.user?.organization_id" class="input-wrapper">
                        <v-text-field v-model="formData.website_url" :label="$t('profile.edit.website')"
                            variant="outlined" density="comfortable" type="url" class="custom-field"></v-text-field>
                    </div>

                    <div v-if="!authStore.user?.organization_id" class="input-wrapper">
                        <v-text-field v-model="formData.address" :label="$t('profile.edit.address')" variant="outlined"
                            density="comfortable" hide-details class="custom-field"></v-text-field>
                    </div>

                    <div class="input-wrapper">
                        <v-text-field v-model="formData.email" :label="$t('profile.edit.email')" variant="outlined"
                            density="comfortable" type="email" hide-details class="custom-field"></v-text-field>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="form-group">
                    <div class="field-label">
                        <v-icon size="small" class="me-2" color="secondary">mdi-lock</v-icon>
                        {{ $t('profile.edit.changePassword') }}
                    </div>

                    <div class="input-wrapper">
                        <v-text-field v-model="passwordData.current_password"
                            :label="$t('profile.edit.currentPassword')" variant="outlined" density="comfortable"
                            :type="showCurrentPassword ? 'text' : 'password'"
                            :append-inner-icon="showCurrentPassword ? 'mdi-eye-off' : 'mdi-eye'"
                            @click:append-inner="showCurrentPassword = !showCurrentPassword"
                            class="custom-field"></v-text-field>
                    </div>

                    <div class="input-wrapper">
                        <v-text-field v-model="passwordData.new_password" :label="$t('profile.edit.newPassword')"
                            variant="outlined" density="comfortable" :type="showNewPassword ? 'text' : 'password'"
                            :append-inner-icon="showNewPassword ? 'mdi-eye-off' : 'mdi-eye'"
                            @click:append-inner="showNewPassword = !showNewPassword" hide-details
                            class="custom-field"></v-text-field>
                    </div>

                    <div class="input-wrapper">
                        <v-text-field v-model="passwordData.confirm_password"
                            :label="$t('profile.edit.confirmPassword')" variant="outlined" density="comfortable"
                            :type="showConfirmPassword ? 'text' : 'password'"
                            :append-inner-icon="showConfirmPassword ? 'mdi-eye-off' : 'mdi-eye'"
                            @click:append-inner="showConfirmPassword = !showConfirmPassword" hide-details
                            class="custom-field"></v-text-field>
                    </div>

                    <div class="password-hint">
                        <v-icon size="16" color="info">mdi-information</v-icon>
                        <span>{{ $t('profile.edit.passwordHint') }}</span>
                    </div>
                </div>

                <!-- Delete Account Section -->
                <div class="delete-section">
                    <v-divider class="my-4"></v-divider>
                    <div class="delete-warning">
                        <v-icon color="error" class="me-2">mdi-alert-circle</v-icon>
                        <span class="delete-warning-text">{{ $t('profile.edit.dangerZone') }}</span>
                    </div>
                    <v-btn block size="large" color="error" variant="outlined" class="delete-account-btn"
                        :disabled="loading" @click="showDeleteDialog = true">
                        <v-icon start>mdi-delete-forever</v-icon>
                        {{ $t('profile.edit.deleteAccount') }}
                    </v-btn>
                </div>
            </v-form>
        </v-card>

        <!-- Sticky Action Buttons -->
        <div class="sticky-actions">
            <v-btn size="large" elevation="0" variant="outlined" class="back-btn" @click="goBack">
                <v-icon start>mdi-arrow-left</v-icon>
                {{ $t('common.back') }}
            </v-btn>
            <v-btn size="large" elevation="0" class="save-btn" :loading="loading" :disabled="loading"
                @click="handleSubmit">
                <v-icon start>mdi-content-save</v-icon>
                {{ $t('profile.edit.updateProfile') }}
            </v-btn>
        </div>

        <!-- Delete Confirmation Dialog -->
        <v-dialog v-model="showDeleteDialog" max-width="500">
            <v-card>
                <v-card-title class="text-h6 bg-error text-white">
                    <v-icon start color="white">mdi-alert</v-icon>
                    {{ $t('profile.edit.deleteDialog.title') }}
                </v-card-title>
                <v-card-text class="pa-4">
                    <p class="text-body-1 mb-4">{{ $t('profile.edit.deleteDialog.message') }}</p>
                    <v-alert type="warning" variant="tonal" density="compact">
                        {{ $t('profile.edit.deleteDialog.warning') }}
                    </v-alert>
                    <v-text-field v-model="deleteConfirmText" :label="$t('profile.edit.deleteDialog.confirmLabel')"
                        variant="outlined" class="mt-4" :hint="$t('profile.edit.deleteDialog.confirmHint')"
                        persistent-hint></v-text-field>
                </v-card-text>
                <v-card-actions class="pa-4">
                    <v-btn variant="text" @click="showDeleteDialog = false">
                        {{ $t('common.cancel') }}
                    </v-btn>
                    <v-spacer></v-spacer>
                    <v-btn color="error" variant="elevated" :disabled="deleteConfirmText !== 'DELETE'"
                        :loading="deleteLoading" @click="handleDeleteAccount">
                        {{ $t('profile.edit.deleteDialog.confirm') }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { fetchApi } from '@/plugins/axios'
import { useSnackbar } from '@/composables/useSnackbar'
import { getImgUrl } from '@/utils/urlHelper'

const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()

const formRef = ref(null)
const fileInput = ref(null)
const loading = ref(false)
const deleteLoading = ref(false)
const showDeleteDialog = ref(false)
const deleteConfirmText = ref('')

const showCurrentPassword = ref(false)
const showNewPassword = ref(false)
const showConfirmPassword = ref(false)

const logoPreview = ref('')
const logoFile = ref(null)
const removedLogo = ref(false)

const formData = reactive({
    phone_mobile: '',
    phone: '',
    website_url: '',
    address: '',
    email: ''
})

const passwordData = reactive({
    current_password: '',
    new_password: '',
    confirm_password: ''
})

// Validation rules
const rules = {
    required: value => !!value || t('profile.edit.validation.required'),
    email: value => {
        const pattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
        return pattern.test(value) || t('profile.edit.validation.email')
    },
    minLength: value => (value && value.length >= 6) || t('profile.edit.validation.minLength')
}

const matchPassword = computed(() => {
    return passwordData.new_password === passwordData.confirm_password ||
        t('profile.edit.validation.passwordMatch')
})

// Load user data
const loadUserData = () => {
    const user = authStore.user
    if (user) {
        formData.phone_mobile = user.phone_mobile || ''
        formData.phone = user.phone || ''
        formData.website_url = user.website_url || ''
        formData.address = user.organization?.address || user.organization_address || ''
        formData.email = user.email || ''

        // Load organization logo instead of user logo
        if (user.organization_logo) {
            logoPreview.value = getImgUrl(user.organization_logo)
        }
    }
}

// File upload handlers
const triggerFileUpload = () => {
    fileInput.value?.click()
}

const handleFileChange = (event) => {
    const file = event.target.files[0]
    if (file) {
        // Check file type
        if (!file.type.startsWith('image/')) {
            showSnackbar(t('profile.edit.invalidFileType'), 'error')
            return
        }

        // Check file size (max 2MB)
        if (file.size > 2 * 1024 * 1024) {
            showSnackbar(t('profile.edit.fileTooLarge'), 'error')
            return
        }

        logoFile.value = file
        removedLogo.value = false

        // Create preview
        const reader = new FileReader()
        reader.onload = (e) => {
            logoPreview.value = e.target.result
        }
        reader.readAsDataURL(file)
    }
}

const removeLogo = () => {
    logoPreview.value = ''
    logoFile.value = null
    removedLogo.value = true
    if (fileInput.value) {
        fileInput.value.value = ''
    }
}

// Handle form submission
const handleSubmit = async () => {
    const { valid } = await formRef.value.validate()
    if (!valid) {
        showSnackbar(t('profile.edit.validation.formInvalid'), 'error')
        return
    }

    loading.value = true

    try {
        const formDataToSend = new FormData()

        // Add logo file or removal flag
        if (logoFile.value) {
            formDataToSend.append('logo', logoFile.value)
        } else if (removedLogo.value) {
            formDataToSend.append('remove_logo', '1')
        }

        // Add contact info (send to backend with same field names)
        formDataToSend.append('phone_mobile', formData.phone_mobile || '')
        formDataToSend.append('phone', formData.phone || '')
        if (formData.website_url) {
            formDataToSend.append('website_url', formData.website_url)
        }
        formDataToSend.append('address', formData.address || '')
        if (formData.email) {
            formDataToSend.append('email', formData.email)
        }

        // Add password if changing
        if (passwordData.current_password && passwordData.new_password) {
            formDataToSend.append('current_password', passwordData.current_password)
            formDataToSend.append('new_password', passwordData.new_password)
        }

        const response = await fetchApi('api/profile/update', {
            method: 'POST',
            data: formDataToSend,
            headers: {
                'Content-Type': 'multipart/form-data'
            }
        })

        if (response.status) {
            showSnackbar(t('profile.edit.success'), 'success')

            // Update auth store with new data
            const updatedUser = response.data?.user || response.data
            authStore.updateUser(updatedUser)

            // Reset password fields
            passwordData.current_password = ''
            passwordData.new_password = ''
            passwordData.confirm_password = ''

            // Redirect to profile view
            setTimeout(() => {
                router.push('/profile')
            }, 100)
        } else {
            showSnackbar(response.message || t('profile.edit.error'), 'error')
        }
    } catch (error) {
        console.error('Error updating profile:', error)
        showSnackbar(t('profile.edit.error'), 'error')
    } finally {
        loading.value = false
    }
}

// Handle account deletion
const handleDeleteAccount = async () => {
    if (deleteConfirmText.value !== 'DELETE') {
        return
    }

    deleteLoading.value = true

    try {
        const response = await fetchApi('api/profile/delete', {
            method: 'POST'
        })

        if (response.status) {
            showSnackbar(t('profile.edit.deleteDialog.success'), 'success')

            // Logout and redirect
            setTimeout(() => {
                authStore.logout()
                router.push('/login')
            }, 1500)
        } else {
            showSnackbar(response.message || t('profile.edit.deleteDialog.error'), 'error')
        }
    } catch (error) {
        console.error('Error deleting account:', error)
        showSnackbar(t('profile.edit.deleteDialog.error'), 'error')
    } finally {
        deleteLoading.value = false
        showDeleteDialog.value = false
    }
}

const goBack = () => {
    router.push('/profile')
}

onMounted(() => {
    loadUserData()
})
</script>

<style scoped>
/* Container */
.profile-edit-container {
    max-width: 700px;
    margin: 0 auto;
    padding: 20px 32px;
    padding-bottom: calc(120px + var(--safe-area-bottom, 0px));
}

.profile-edit-card {
    width: 100%;
    margin: 0 auto;
    padding: 32px 32px;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* Header */
.page-header {
    text-align: center;
    margin-bottom: 28px;
    padding-bottom: 20px;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin-bottom: 8px;
}

.page-subtitle {
    font-size: 14px;
    color: #666;
    margin: 0;
}

/* Form Group */
.form-group {
    margin-bottom: 24px;
}

.field-label {
    display: flex;
    align-items: center;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 12px;
}

/* Input Wrapper */
.input-wrapper {
    margin-bottom: 12px;
}

/* Custom Field Styling */
.custom-field :deep(.v-field) {
    background-color: #f8f9fa;
    border-radius: 10px;
    transition: all 0.2s ease;
}

.custom-field :deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

.custom-field :deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.custom-field :deep(.v-field--error) {
    border-color: #dc3545;
}

.custom-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
}

/* Logo Upload */
.logo-upload-section {
    margin-top: 8px;
}

.upload-area {
    min-height: 140px;
    border: 2px dashed #e0e0e0;
    border-radius: 10px;
    background-color: #f8f9fa;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s ease;
    padding: 16px;
}

.upload-area:hover {
    border-color: #b0b0b0;
    background-color: #fff;
}

.upload-text {
    margin-top: 12px;
    font-size: 16px;
    font-weight: 500;
    color: #333;
    margin-bottom: 4px;
}

.upload-hint {
    font-size: 13px;
    color: #666;
    margin: 0;
    text-align: center;
    width: 200px;
}

.uploaded-logo {
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    padding: 16px;
    background-color: #fff;
}

.logo-preview {
    width: 100%;
    max-height: 150px;
    object-fit: contain;
    border-radius: 8px;
    margin-bottom: 12px;
    background-color: #f8f9fa;
    padding: 8px;
}

.logo-actions {
    display: flex;
    gap: 12px;
    justify-content: center;
}

/* Password Hint */
.password-hint {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px;
    background-color: #e3f2fd;
    border-radius: 8px;
    font-size: 12px;
    color: #1976d2;
    margin-top: 4px;
}

/* Delete Section */
.delete-section {
    margin-top: 0;
    padding-top: 10px;
}

.delete-warning {
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 12px;
}

.delete-warning-text {
    font-size: 14px;
    font-weight: 600;
    color: #dc3545;
}

.delete-account-btn {
    margin-bottom: 20px;
}

/* Sticky Action Buttons */
.sticky-actions {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: row;
    gap: 12px;
    padding: 12px 16px;
    padding-bottom: calc(12px + var(--safe-area-bottom, 0px));
    background: linear-gradient(to top, rgba(255, 255, 255, 1) 0%, rgba(255, 255, 255, 0.98) 90%, rgba(255, 255, 255, 0) 100%);
    box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.08);
    z-index: 100;
    margin: 0;
}

.back-btn,
.save-btn {
    flex: 1;
    height: 54px;
    text-transform: none;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.3px;
    border-radius: 12px;
    transition: all 0.2s ease;
}

.back-btn {
    border-color: #667eea;
    color: #667eea;
}

.back-btn:hover {
    background-color: rgba(102, 126, 234, 0.05);
}

.save-btn {
    background: var(--main-gradient);
    color: #fff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.save-btn:not(:disabled):active {
    opacity: 0.85;
}

.save-btn:disabled {
    opacity: 0.5;
    background: #e0e0e0;
}

/* Responsive */
@media (max-width: 768px) {
    .profile-edit-container {
        padding: 16px 16px;
        padding-bottom: calc(140px + var(--safe-area-bottom, 0px));
    }

    .profile-edit-card {
        padding: 24px 20px;
    }

    .page-title {
        font-size: 24px;
    }

    .page-subtitle {
        font-size: 13px;
    }

    .form-group {
        margin-bottom: 20px;
    }

    .back-btn,
    .save-btn {
        max-width: 100%;
        width: 100%;
    }
}

@media (max-width: 480px) {
    .profile-edit-card {
        padding: 20px 16px;
    }

    .page-header {
        margin-bottom: 0;
        padding-bottom: 16px;
    }

    .page-title {
        font-size: 22px;
    }

    .form-group {
        margin-bottom: 16px;
    }
}
</style>
