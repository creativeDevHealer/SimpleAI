<template>
    <div class="pdf-cropper">
        <!-- תמונת העמוד עם Cropper -->
        <div class="cropper-container">
            <img ref="cropImageEl" :src="getImgUrl(imageUrl)" alt="Crop page" class="crop-source" />
        </div>

        <!-- כפתור גזירה -->
        <div class="crop-actions">
            <v-btn variant="flat" color="primary" @click="doCrop" :disabled="!cropperReady">
                <v-icon start>mdi-crop</v-icon>
                {{ $t('responseReport.claims.cropBtn') }}
            </v-btn>
            <v-btn variant="outlined" @click="$emit('cancel')">
                {{ $t('common.cancel', 'ביטול') }}
            </v-btn>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'
import { getImgUrl } from '@/utils/urlHelper'

const props = defineProps({
    imageUrl: { type: String, required: true },
})

const emit = defineEmits(['crop-complete', 'cancel'])

const cropImageEl = ref(null)
const cropperReady = ref(false)
let cropperInstance = null

const initCropper = () => {
    if (cropperInstance) {
        cropperInstance.destroy()
        cropperInstance = null
    }
    if (!cropImageEl.value) return

    cropperInstance = new Cropper(cropImageEl.value, {
        viewMode: 1,
        dragMode: 'crop',
        autoCrop: false,
        responsive: true,
        background: false,
        ready() {
            cropperReady.value = true
        },
    })
}

const doCrop = () => {
    if (!cropperInstance) return
    const canvas = cropperInstance.getCroppedCanvas({
        maxWidth: 1920,
        maxHeight: 1920,
    })
    if (canvas) {
        const imageBase64 = canvas.toDataURL('image/jpeg', 0.9)
        emit('crop-complete', { imageBase64 })
    }
}

watch(() => props.imageUrl, () => {
    cropperReady.value = false
    // Wait for new image to load before re-initializing
    setTimeout(initCropper, 100)
})

onMounted(() => {
    // Small delay to ensure image is rendered
    setTimeout(initCropper, 200)
})

onBeforeUnmount(() => {
    if (cropperInstance) {
        cropperInstance.destroy()
        cropperInstance = null
    }
})
</script>

<style scoped>
.pdf-cropper {
    border: 1px solid #e0e0e0;
    border-radius: 12px;
    overflow: hidden;
    background: #333;
}

.cropper-container {
    max-height: 60vh;
    overflow: hidden;
}

.crop-source {
    display: block;
    max-width: 100%;
}

.crop-actions {
    display: flex;
    justify-content: center;
    gap: 12px;
    padding: 12px;
    background: #fff;
    border-top: 1px solid #e0e0e0;
}
</style>
