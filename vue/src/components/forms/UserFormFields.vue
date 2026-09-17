<template>
    <v-form>
        <v-container class="pa-0">
            <v-row dense>
                <!-- First Name -->
                <v-col cols="12" sm="6">
                    <v-text-field v-model="localUser.first_name" label="First Name" outlined dense />
                </v-col>

                <!-- Last Name -->
                <v-col cols="12" sm="6">
                    <v-text-field v-model="localUser.last_name" label="Last Name" outlined dense />
                </v-col>


                <!-- Username -->
                <v-col cols="12" sm="6">
                    <v-text-field v-model="localUser.username" label="Username" outlined dense />
                </v-col>

                <!-- Email -->
                <v-col cols="12" sm="6">
                    <v-text-field v-model="localUser.email" label="Email" outlined dense />
                </v-col>

                <!-- Phone -->
                <v-col cols="12" sm="12">
                    <v-text-field v-model="localUser.phone" label="Phone" outlined dense />
                </v-col>

                <!-- Can Sale -->
                <v-col cols="12" sm="6">
                    <v-checkbox v-model="localUser.can_sale" label="Can Sell Tickets" dense />
                </v-col>

                <!-- Blocked -->
                <v-col cols="12" sm="6">
                    <v-checkbox v-model="localUser.is_blocked" label="Blocked" dense />
                </v-col>
            </v-row>
        </v-container>
    </v-form>
</template>

<script setup>
import { watch, reactive, toRefs } from 'vue'

const props = defineProps({
    user: {
        type: Object,
        default: () => ({})
    }
})

const emit = defineEmits(['update:user'])

// שמירת עותק מקומי של המשתמש
const localUser = reactive({ ...props.user })

// עדכון ההורה בכל שינוי
watch(
    localUser,
    (val) => {
        emit('update:user', val)
    },
    { deep: true }
)
</script>

<style scoped></style>
