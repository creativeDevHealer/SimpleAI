<template>
    <div class="signature-pad-container">
        <label v-if="label" class="signature-label">{{ label }}</label>
        <div class="signature-wrapper" :class="{ 'has-signature': hasSignature, 'error': error }">
            <canvas ref="canvas" class="signature-canvas" @mousedown="startDrawing" @mousemove="draw"
                @mouseup="stopDrawing" @mouseleave="stopDrawing" @touchstart.prevent="startDrawing"
                @touchmove.prevent="draw" @touchend.prevent="stopDrawing"></canvas>

            <div v-if="!hasSignature" class="signature-placeholder">
                <v-icon size="40" color="grey-lighten-1">mdi-draw</v-icon>
                <p class="placeholder-text">{{ placeholder }}</p>
            </div>
        </div>

        <div class="signature-actions">
            <v-btn v-if="hasSignature" variant="outlined" size="small" color="error" @click="clear"
                prepend-icon="mdi-eraser">
                {{ clearText }}
            </v-btn>
            <span v-if="error" class="error-text">{{ errorMessage }}</span>
        </div>
    </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, watch, nextTick } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    label: {
        type: String,
        default: ''
    },
    placeholder: {
        type: String,
        default: 'Sign here'
    },
    clearText: {
        type: String,
        default: 'Clear signature'
    },
    error: {
        type: Boolean,
        default: false
    },
    errorMessage: {
        type: String,
        default: ''
    },
    width: {
        type: Number,
        default: 600
    },
    height: {
        type: Number,
        default: 100
    }
});

const emit = defineEmits(['update:modelValue', 'change']);

const canvas = ref(null);
const ctx = ref(null);
const isDrawing = ref(false);
const hasSignature = ref(false);
const isInitialized = ref(false);
const signatureLoaded = ref(false);
const resizeObserver = ref(null);

onMounted(() => {
    // Use ResizeObserver to detect when canvas becomes visible
    resizeObserver.value = new ResizeObserver((entries) => {
        for (const entry of entries) {
            if (entry.contentRect.width > 0) {
                // Canvas became visible
                if (!isInitialized.value) {
                    initCanvas();
                }
                // Load signature if we have a value and haven't loaded yet
                if (props.modelValue && isInitialized.value && !signatureLoaded.value) {
                    nextTick(() => {
                        setTimeout(() => {
                            loadSignature(props.modelValue);
                        }, 100);
                    });
                }
            }
        }
    });

    if (canvas.value?.parentElement) {
        resizeObserver.value.observe(canvas.value.parentElement);
    }

    // Try immediate init if visible
    initCanvas();
    if (props.modelValue && isInitialized.value) {
        // Wait for canvas to be fully ready
        nextTick(() => {
            setTimeout(() => {
                loadSignature(props.modelValue);
            }, 100);
        });
    }
});

watch(() => props.modelValue, (newValue, oldValue) => {
    // If value changed externally, update canvas
    if (newValue && newValue !== oldValue) {
        // Make sure canvas is initialized first
        if (!isInitialized.value) {
            initCanvas();
        }
        // Wait for canvas to be ready
        nextTick(() => {
            setTimeout(() => {
                loadSignature(newValue);
            }, 50);
        });
    } else if (!newValue && hasSignature.value) {
        clear();
        signatureLoaded.value = false;
    }
});

onUnmounted(() => {
    if (resizeObserver.value) {
        resizeObserver.value.disconnect();
    }
});

const initCanvas = () => {
    const canvasElement = canvas.value;
    if (!canvasElement) return;

    // Set canvas size based on container
    const container = canvasElement.parentElement;
    const rect = container.getBoundingClientRect();

    // Skip if container has no size (hidden)
    if (rect.width === 0) return;

    // Set display size
    canvasElement.style.width = '100%';
    canvasElement.style.height = `${props.height}px`;

    // Set actual size in memory (scaled for retina displays)
    const scale = window.devicePixelRatio || 1;
    canvasElement.width = rect.width * scale;
    canvasElement.height = props.height * scale;

    // Get context and scale it
    ctx.value = canvasElement.getContext('2d');
    ctx.value.scale(scale, scale);

    // Set drawing styles
    ctx.value.strokeStyle = '#000';
    ctx.value.lineWidth = 2;
    ctx.value.lineCap = 'round';
    ctx.value.lineJoin = 'round';

    isInitialized.value = true;
};

const getCoordinates = (event) => {
    const canvasElement = canvas.value;
    const rect = canvasElement.getBoundingClientRect();

    if (event.touches && event.touches[0]) {
        return {
            x: event.touches[0].clientX - rect.left,
            y: event.touches[0].clientY - rect.top
        };
    }

    return {
        x: event.clientX - rect.left,
        y: event.clientY - rect.top
    };
};

const startDrawing = (event) => {
    isDrawing.value = true;
    hasSignature.value = true;
    const coords = getCoordinates(event);
    ctx.value.beginPath();
    ctx.value.moveTo(coords.x, coords.y);
};

const draw = (event) => {
    if (!isDrawing.value) return;

    const coords = getCoordinates(event);
    ctx.value.lineTo(coords.x, coords.y);
    ctx.value.stroke();
};

const stopDrawing = () => {
    if (!isDrawing.value) return;

    isDrawing.value = false;
    ctx.value.closePath();

    // Emit the signature as base64
    const signatureData = canvas.value.toDataURL('image/png');
    emit('update:modelValue', signatureData);
    emit('change', signatureData);
};

const clear = () => {
    const canvasElement = canvas.value;
    ctx.value.clearRect(0, 0, canvasElement.width, canvasElement.height);
    hasSignature.value = false;
    emit('update:modelValue', '');
    emit('change', '');
};

const loadSignature = (signatureData) => {
    if (!signatureData || !ctx.value || !canvas.value) return;

    const img = new Image();
    img.onload = () => {
        const canvasElement = canvas.value;
        const container = canvasElement.parentElement;
        const rect = container.getBoundingClientRect();

        // Clear canvas first
        ctx.value.clearRect(0, 0, canvasElement.width, canvasElement.height);

        // Calculate scale to fit image within canvas while maintaining aspect ratio
        const canvasWidth = rect.width;
        const canvasHeight = props.height;
        const imgWidth = img.width;
        const imgHeight = img.height;

        let drawWidth = canvasWidth;
        let drawHeight = canvasHeight;
        let offsetX = 0;
        let offsetY = 0;

        // Scale to fit
        const scaleX = canvasWidth / imgWidth;
        const scaleY = canvasHeight / imgHeight;
        const scale = Math.min(scaleX, scaleY, 1); // Don't upscale

        drawWidth = imgWidth * scale;
        drawHeight = imgHeight * scale;
        offsetX = (canvasWidth - drawWidth) / 2;
        offsetY = (canvasHeight - drawHeight) / 2;

        ctx.value.drawImage(img, offsetX, offsetY, drawWidth, drawHeight);
        hasSignature.value = true;
        signatureLoaded.value = true;
    };
    img.onerror = () => {
        console.error('Failed to load signature image');
    };
    img.src = signatureData;
};

// Expose methods for parent component
defineExpose({
    clear,
    getSignature: () => canvas.value?.toDataURL('image/png')
});
</script>

<style scoped>
.signature-pad-container {
    width: 100%;
}

.signature-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    text-align: start;
}

.signature-wrapper {
    position: relative;
    width: 100%;
    /* min-height: 100px; */
    border: 2px dashed #e0e0e0;
    border-radius: 10px;
    background-color: #f8f9fa;
    overflow: hidden;
    transition: all 0.3s ease;
    cursor: crosshair;
}

.signature-wrapper:hover {
    border-color: #b0b0b0;
    background-color: #fff;
}

.signature-wrapper.has-signature {
    border-style: solid;
    border-color: #84fab0;
    background-color: #fff;
}

.signature-wrapper.error {
    border-color: #dc3545;
    border-style: solid;
}

.signature-canvas {
    display: block;
    width: 100%;
    /* height: 200px; */
    touch-action: none;
}

.signature-placeholder {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    text-align: center;
    pointer-events: none;
    opacity: 0.5;
}

.signature-wrapper.has-signature .signature-placeholder {
    display: none;
}

.placeholder-text {
    margin-top: 8px;
    font-size: 14px;
    color: #9e9e9e;
    font-weight: 500;
}

.signature-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 12px;
}

.error-text {
    color: #dc3545;
    font-size: 12px;
    font-weight: 500;
}

/* Responsive */
@media (max-width: 768px) {
    .signature-wrapper {
        /* min-height: 180px; */
    }

    .signature-canvas {
        /* height: 180px; */
    }
}

@media (max-width: 480px) {
    .signature-wrapper {
        /* min-height: 150px; */
    }

    .signature-canvas {
        /* height: 150px; */
    }

    .placeholder-text {
        font-size: 13px;
    }
}
</style>
