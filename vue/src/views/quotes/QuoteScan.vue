<template>
    <div class="qs" :class="{ 'qs--ar': step === 'ar' }" :style="{ paddingBottom: `${110 + bottomInset}px` }">
        <div v-if="!store.quote" class="qs-center"><v-progress-circular indeterminate color="primary" /></div>

        <!-- Step 1 — the measurement. Sizes come from AR or the drawing, never
             from the photos: the photos only identify what is there. -->
        <div v-if="store.quote" class="qs-measure" :class="{ 'qs-measure--done': measuredRooms.length }">
            <v-icon size="26" :color="measuredRooms.length ? '#16a34a' : '#d97706'">{{ measuredRooms.length ? 'mdi-check-circle' : 'mdi-ruler-square-compass' }}</v-icon>
            <div class="qs-measure-body">
                <strong>{{ measuredRooms.length ? $t('quotes.scan.measured', { rooms: measuredNames }) : $t('quotes.scan.measureFirst') }}</strong>
                <p>{{ measuredRooms.length ? $t('quotes.scan.measuredHint') : $t('quotes.scan.measureHint') }}</p>
                <div class="qs-measure-actions">
                    <v-btn v-if="arAvailable" size="small" :variant="measuredRooms.length ? 'tonal' : 'flat'" color="primary" prepend-icon="mdi-augmented-reality"
                        :loading="arBusy" @click="scanRoomWithAR">
                        {{ measuredRooms.length ? $t('quotes.scan.arAnother') : $t('quotes.scan.arStart') }}
                    </v-btn>
                    <v-btn size="small" variant="text" prepend-icon="mdi-pencil-ruler" @click="drawManually">
                        {{ measuredRooms.length ? $t('quotes.scan.checkDrawing') : $t('quotes.scan.drawRoom') }}
                    </v-btn>
                </div>
                <p v-if="arCheckNote && !measuredRooms.length" class="qs-measure-note">{{ $t('quotes.scan.arCheckNote', { reason: arCheckNote }) }}</p>
            </div>
        </div>

        <!-- 4.2 / scan screen 1 — choose the space -->
        <section v-if="store.quote && step === 'space'" class="qs-card">
            <div class="qs-hero"><v-icon size="64" color="#16a34a">mdi-home-search-outline</v-icon></div>
            <h1 class="qs-title">{{ $t('quotes.scan.spaceTitle') }}</h1>
            <p class="qs-sub">{{ $t('quotes.scan.spaceSubtitle') }}</p>
            <div class="qs-modes" role="radiogroup">
                <button v-for="m in modes" :key="m.key" type="button" class="qs-mode" :class="{ 'qs-mode--on': spaceMode === m.key }"
                    role="radio" :aria-checked="spaceMode === m.key" @click="spaceMode = m.key">
                    <v-icon size="26">{{ m.icon }}</v-icon>
                    <span><strong>{{ $t(`quotes.scan.modes.${m.key}.title`) }}</strong><small>{{ $t(`quotes.scan.modes.${m.key}.hint`) }}</small></span>
                    <v-icon v-if="spaceMode === m.key" color="primary">mdi-check-circle</v-icon>
                </button>
            </div>
            <div class="qs-tips">
                <v-icon color="#16a34a">mdi-lightbulb-on-outline</v-icon>
                <div><strong>{{ $t('quotes.scan.tipsTitle') }}</strong><p>{{ $t('quotes.scan.tips') }}</p></div>
            </div>
            <div class="qs-device"><v-icon size="16">mdi-cellphone-information</v-icon>{{ $t('quotes.scan.deviceStandard') }}</div>
            <v-btn class="qs-primary" size="large" rounded="lg" block :loading="arBusy" @click="beginCapture">
                {{ arAvailable && !measuredRooms.length ? $t('quotes.scan.startAr') : $t('quotes.scan.start') }}
            </v-btn>
            <button type="button" class="qs-skip" @click="router.push(`/quotes/${uuid}/drawing`)">{{ $t('quotes.scan.skipToManual') }}</button>
        </section>

        <!-- 4.2.1 / scan screen 2 — guided capture -->
        <section v-else-if="store.quote && step === 'capture'" class="qs-card">
            <div class="qs-capture-head">
                <h1 class="qs-title">{{ $t('quotes.scan.captureTitle') }}</h1>
                <div class="qs-progress">
                    <v-progress-circular :model-value="progress" :size="56" :width="6" color="primary">{{ progress }}%</v-progress-circular>
                </div>
            </div>
            <p class="qs-sub">{{ $t('quotes.scan.captureSubtitle') }}</p>

            <div class="qs-status">
                <div v-for="s in statusLines" :key="s.key" class="qs-status-line" :class="{ 'qs-status-line--done': s.done }">
                    <v-icon size="16">{{ s.done ? 'mdi-check-circle' : 'mdi-circle-outline' }}</v-icon>{{ s.text }}
                </div>
            </div>

            <div v-if="currentShot" class="qs-guide">
                <v-icon>mdi-account-voice</v-icon>
                <span>{{ $t(`quotes.scan.shots.${currentShot.key}.guide`) }}</span>
            </div>

            <div class="qs-shots">
                <div v-for="shot in shots" :key="shot.key" class="qs-shot" :class="{ 'qs-shot--current': currentShot?.key === shot.key }">
                    <div class="qs-shot-head">
                        <strong>{{ $t(`quotes.scan.shots.${shot.key}.title`) }}</strong>
                        <small v-if="!shot.required">{{ $t('quotes.scan.optional') }}</small>
                    </div>
                    <div class="qs-thumbs">
                        <div v-for="a in photosFor(shot.key)" :key="a.uuid" class="qs-thumb">
                            <img :src="a.url" alt="" />
                            <button type="button" class="qs-thumb-del" :aria-label="$t('common.delete')" @click="removeAttachment(a)"><v-icon size="14">mdi-close</v-icon></button>
                        </div>
                        <button type="button" class="qs-add" :disabled="uploading" @click="capture(shot.key)">
                            <v-progress-circular v-if="uploading === shot.key" indeterminate size="20" width="2" />
                            <v-icon v-else>mdi-camera-plus-outline</v-icon>
                        </button>
                    </div>
                </div>
            </div>

            <div class="qs-video">
                <div>
                    <strong>{{ $t('quotes.scan.videoTitle') }}</strong>
                    <p>{{ $t('quotes.scan.videoHint') }}</p>
                </div>
                <v-btn variant="tonal" prepend-icon="mdi-video-outline" :loading="uploading === 'video'" @click="captureVideo">{{ $t('quotes.scan.videoButton') }}</v-btn>
            </div>
            <div v-if="videoFrames.length" class="qs-thumbs qs-thumbs--video">
                <div v-for="a in videoFrames" :key="a.uuid" class="qs-thumb">
                    <img :src="a.url" alt="" />
                    <button type="button" class="qs-thumb-del" :aria-label="$t('common.delete')" @click="removeAttachment(a)"><v-icon size="14">mdi-close</v-icon></button>
                </div>
            </div>

            <div class="qs-capture-actions">
                <v-btn variant="text" prepend-icon="mdi-restart" :disabled="!scanImages.length" @click="restart">{{ $t('quotes.scan.restart') }}</v-btn>
                <v-btn variant="tonal" prepend-icon="mdi-stop" @click="step = 'space'">{{ $t('quotes.scan.stop') }}</v-btn>
                <v-btn class="qs-primary" prepend-icon="mdi-check" :disabled="!canFinish" @click="step = 'describe'">{{ $t('quotes.scan.finish') }}</v-btn>
            </div>
            <p v-if="!canFinish" class="qs-note">{{ $t('quotes.scan.needMore') }}</p>
        </section>


        <!-- Scan screen 3 — the user's description -->
        <section v-else-if="store.quote" class="qs-card">
            <h1 class="qs-title">{{ $t('quotes.scan.describeTitle') }}</h1>
            <p class="qs-sub">{{ $t('quotes.scan.describeSubtitle') }}</p>

            <div class="qs-prompts">
                <span v-for="p in prompts" :key="p" class="qs-prompt">“{{ p }}”</span>
            </div>

            <v-textarea v-model="description" rows="5" auto-grow variant="outlined" hide-details :placeholder="$t('quotes.scan.describePlaceholder')" class="qs-desc" />
            <div class="qs-desc-actions">
                <v-btn v-if="speech.supported" :color="speech.listening.value ? 'error' : undefined" variant="tonal"
                    :prepend-icon="speech.listening.value ? 'mdi-stop-circle-outline' : 'mdi-microphone-outline'" @click="toggleVoice">
                    {{ speech.listening.value ? $t('quotes.scan.stopRecording') : $t('quotes.scan.recordVoice') }}
                </v-btn>
                <span v-else class="qs-note">{{ $t('quotes.scan.voiceUnavailable') }}</span>
            </div>

            <div class="qs-lists">
                <div v-for="group in quickGroups" :key="group.code" class="qs-list">
                    <div class="qs-list-title">{{ group.title }}</div>
                    <div class="qs-chips">
                        <v-chip v-for="m in group.materials" :key="m.id" size="small" variant="outlined" @click="addPhrase(group.title, m)">{{ materialName(m) }}</v-chip>
                    </div>
                </div>
            </div>

            <v-alert v-if="!online" type="warning" variant="tonal" density="compact" class="mt-3">{{ $t('quotes.scan.needsConnection') }}</v-alert>
            <div class="qs-capture-actions">
                <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="step = 'capture'">{{ $t('common.back') }}</v-btn>
                <v-btn class="qs-primary" size="large" prepend-icon="mdi-creation" :loading="analysing" :disabled="!online || !measuredRooms.length" @click="analyse">{{ $t('quotes.scan.analyse') }}</v-btn>
            </div>
            <p v-if="analysing" class="qs-note">{{ $t('quotes.scan.analysing') }}</p>
            <p v-else-if="!measuredRooms.length" class="qs-note">{{ $t('quotes.scan.measureBeforeAnalyse') }}</p>
        </section>

        <QuoteBottomNav v-if="store.quote" :quote-uuid="uuid" active="drawing" :bottom-inset="bottomInset"
            :missing-count="store.liveTotals.missing_count" :out-of-date="store.drawingOutOfDate" />
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { Capacitor } from '@capacitor/core'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useQuoteStore } from '@/stores/quote'
import { useSnackbar } from '@/composables/useSnackbar'
import { useOnline } from '@/composables/useOnline'
import { useSpeechToText } from '@/composables/useSpeechToText'
import { QuoteApi } from '@/services/QuoteService'
import { cancelRoomScan, checkRoomScanSupport, forgetPendingScan, rememberScanFor, roomScanMeta, roomScanToElements, scanRoom, squareRoomScan, takeRestoredScan } from '@/utils/arScanner'
import { extractVideoFrames, pickFile, takePhoto } from '@/utils/mediaCapture'
import QuoteBottomNav from '@/components/quotes/QuoteBottomNav.vue'

/**
 * Chapter 4 — quote from photos / video.
 *
 * Measuring and identifying are separate, as the client specified:
 *   1. Measure the room — with AR (ARCore) where the device supports it, or
 *      by drawing it. That is where every size comes from.
 *   2. Photograph it (guided shots or a walk-through video) and describe it.
 *      The AI identifies the finishes, damp, outlets and switches, the
 *      electrical cabinet, doors and windows — and adds them to the measured
 *      room. It never estimates a size from a photo, which has no scale.
 */
defineProps({ bottomInset: { type: Number, default: 0 } })

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const store = useQuoteStore()
const { showSnackbar } = useSnackbar()
const online = useOnline()
const speech = useSpeechToText()
const setBackButton = inject('setBackButton', null)

const uuid = computed(() => String(route.params.quoteId))
const step = ref('space')
const spaceMode = ref('room')
const uploading = ref(null)
const analysing = ref(false)
const description = ref('')
const arSupport = ref(null)
const arBusy = ref(false)
// The client's default room height for AR scans: shown as a default, never as measured.
const AR_DEFAULT_ROOM_HEIGHT_M = 2.8

const modes = [
    { key: 'full', icon: 'mdi-floor-plan' },
    { key: 'room', icon: 'mdi-door-open' },
    { key: 'wall', icon: 'mdi-wall' },
]

const SHOTS = {
    full: [['wall_a', true], ['wall_b', true], ['wall_c', true], ['wall_d', true], ['floor', true], ['ceiling', false], ['openings', false], ['rooms', false]],
    room: [['wall_a', true], ['wall_b', true], ['wall_c', true], ['wall_d', true], ['floor', true], ['ceiling', false], ['openings', false]],
    wall: [['wall_a', true], ['openings', false], ['floor', false]],
}
const shots = computed(() => SHOTS[spaceMode.value].map(([key, required]) => ({ key, required })))

// `attachmentFiles`, not `attachments`: the photos are served by an
// authenticated endpoint, and that getter is the one whose URLs carry the token.
const scanImages = computed(() => store.attachmentFiles.filter((a) => a.kind === 'photo' || a.kind === 'video_frame'))
const videoFrames = computed(() => store.attachmentFiles.filter((a) => a.kind === 'video_frame'))
const photosFor = (key) => store.attachmentFiles.filter((a) => a.kind === 'photo' && a.meta?.step === key)
const doneShot = (key) => photosFor(key).length > 0 || videoFrames.value.length >= 4
// AR measurement is always offered in the Android app. The availability check
// is only advisory: on a first run Play Services for AR can be slow to answer,
// and hiding the button on a slow answer silently sent users down the photo
// path. The scan itself installs or updates ARCore when needed and says
// exactly why when the phone cannot do it.
const isAndroidApp = Capacitor.getPlatform() === 'android'
const arAvailable = computed(() => isAndroidApp || !!arSupport.value?.supported)
// Why the check said no, shown under the button so a report can name it.
const arCheckNote = computed(() => (isAndroidApp && arSupport.value && !arSupport.value.supported ? arSupport.value.reason : null))
// Rooms that have real measurements (AR or drawn) — what the photos attach to.
const measuredRooms = computed(() => (store.drawing?.elements || []).filter((e) => e.type === 'room' && (e.points || []).length >= 3))
const measuredNames = computed(() => measuredRooms.value.map((r) => r.label).filter(Boolean).join(', '))

const currentShot = computed(() => shots.value.find((s) => s.required && !doneShot(s.key)) || shots.value.find((s) => !doneShot(s.key)) || null)
const progress = computed(() => {
    const required = shots.value.filter((s) => s.required)
    if (!required.length) return 100
    return Math.round((required.filter((s) => doneShot(s.key)).length / required.length) * 100)
})
const canFinish = computed(() => scanImages.value.length >= (spaceMode.value === 'wall' ? 1 : 3))

const statusLines = computed(() => {
    const walls = shots.value.filter((s) => s.key.startsWith('wall_'))
    const wallsDone = walls.filter((s) => doneShot(s.key)).length
    const lines = [{ key: 'walls', done: wallsDone === walls.length, text: t('quotes.scan.statusWalls', { done: wallsDone, total: walls.length }) }]
    if (shots.value.some((s) => s.key === 'floor')) lines.push({ key: 'floor', done: doneShot('floor'), text: doneShot('floor') ? t('quotes.scan.statusFloorDone') : t('quotes.scan.statusFloor') })
    if (shots.value.some((s) => s.key === 'ceiling')) lines.push({ key: 'ceiling', done: doneShot('ceiling'), text: doneShot('ceiling') ? t('quotes.scan.statusCeilingDone') : t('quotes.scan.statusCeiling') })
    return lines
})

const prompts = computed(() => [t('quotes.scan.prompts.wall'), t('quotes.scan.prompts.floor'), t('quotes.scan.prompts.finish'), t('quotes.scan.prompts.differences')])

const materialName = (m) => (locale.value === 'he' && m.name_he ? m.name_he : m.name_en)
const quickGroups = computed(() => ['wall', 'floor', 'ceiling'].map((code) => {
    const type = store.typesByCode[code]
    return {
        code,
        title: type ? (locale.value === 'he' && type.name_he ? type.name_he : type.name_en) : code,
        materials: (store.materialsByType[code] || []).slice(0, 8),
    }
}).filter((g) => g.materials.length))

/**
 * "Start scan": in the app, the scan starts with the AR camera — measure the
 * room first, then photograph it. Once a room is measured (or on a device
 * without AR) it goes straight to the photos.
 */
async function beginCapture() {
    if (!online.value) {
        showSnackbar(t('quotes.scan.needsConnection'), 'warning')
        return
    }
    if (arAvailable.value && !measuredRooms.value.length) {
        const measured = await scanRoomWithAR()
        if (!measured) return
    }
    step.value = 'capture'
}

async function capture(shotKey) {
    try {
        const blob = await takePhoto()
        if (!blob) return
        uploading.value = shotKey
        const result = await store.uploadAttachment(blob, 'photo', { step: shotKey }, `${shotKey}.jpg`)
        if (!result.ok) showSnackbar(result.message || t('quotes.scan.uploadFailed'), 'error')
    } catch (e) {
        if (!/cancel/i.test(e?.message || '')) showSnackbar(t('common.cameraError'), 'error')
    } finally {
        uploading.value = null
    }
}

async function captureVideo() {
    const file = await pickFile('video/*', 'environment')
    if (!file) return
    uploading.value = 'video'
    try {
        const frames = await extractVideoFrames(file, { count: 8 })
        for (const [i, frame] of frames.entries()) {
            const result = await store.uploadAttachment(frame, 'video_frame', { step: 'video', label: `${i + 1}` }, `frame-${i + 1}.jpg`)
            if (!result.ok) throw new Error(result.message)
        }
        showSnackbar(t('quotes.scan.videoAdded', { n: frames.length }), 'success')
    } catch (e) {
        showSnackbar(e?.message === 'video_unreadable' ? t('quotes.scan.videoUnreadable') : (e?.message || t('quotes.scan.uploadFailed')), 'error')
    } finally {
        uploading.value = null
    }
}

/**
 * Measure the room with ARCore and put it straight into the drawing.
 *
 * The native scan has the user tap each floor corner and mark the doors and
 * windows; the result is real geometry in metres, so it becomes walls, floor,
 * ceiling and openings exactly like a hand-drawn room. The user stays here to
 * photograph the room next; the drawing is one tap away for adjustments.
 */
async function scanRoomWithAR() {
    if (!arAvailable.value) {
        showSnackbar(t('quotes.scan.arUnavailable'), 'warning')
        return false
    }
    arBusy.value = true
    rememberScanFor(uuid.value)
    try {
        await applyScanResult(await scanRoom({ wallHeightM: AR_DEFAULT_ROOM_HEIGHT_M }))
        return true
    } catch (e) {
        // Closing the scan is a choice, not a failure.
        if (e?.code === 'CANCELLED' || e?.message === 'CANCELLED') return false
        // The AR screen never opened: close whatever is pending so a late
        // answer cannot pop up later, and let the user draw the room instead.
        if (e?.code === 'AR_DID_NOT_OPEN') cancelRoomScan()
        showSnackbar(arErrorMessage(e), 'error')
        reportArFailure(e)
        return false
    } finally {
        forgetPendingScan()
        arBusy.value = false
    }
}

/** A finished scan into the drawing: walls, floor, doors, windows and outlets. */
async function applyScanResult(scan) {
    // Squared up only when the user asked for it in the scan.
    const result = squareRoomScan(scan)

    const drawing = store.drawing || { version: 1, unitSystem: store.unitSystem, elements: [], notes: [], meta: {} }
    const added = roomScanToElements(result, {
        types: store.elementTypes,
        elements: drawing.elements || [],
        defaultMaterial: (code) => store.materialsByType[code]?.[0]?.id ?? null,
        labels: {
            room: t('quotes.drawing.roomDefault'),
            wall: t('quotes.drawing.wallDefault'),
            floor: t('quotes.drawing.floorDefault'),
            ceiling: t('quotes.drawing.ceilingDefault'),
            outlet: t('quotes.scan.arOutlet'),
            switch: t('quotes.scan.arSwitch'),
        },
    })
    if (!added.length) throw new Error(t('quotes.scan.arNoRoom'))

    store.setDrawing({
        ...drawing,
        elements: [...(drawing.elements || []), ...added],
        meta: { ...(drawing.meta || {}), ar_scans: [...(drawing.meta?.ar_scans || []), roomScanMeta(result)] },
    })
    await store.saveDrawingNow()

    const openings = (result.openings || []).length
    const points = (result.points || []).length
    showSnackbar(t('quotes.scan.arScanned', { corners: result.corners.length, openings, points }), 'success')
}

/** The plugin rejects with a code; turn the ones a user can act on into words. */
function arErrorMessage(e) {
    const code = e?.code || e?.message
    const known = {
        ARCORE_NOT_INSTALLED: 'arErrors.notInstalled',
        ARCORE_TOO_OLD: 'arErrors.tooOld',
        DEVICE_NOT_CAPABLE: 'arErrors.notCapable',
        CAMERA_UNAVAILABLE: 'arErrors.camera',
        PERMISSION_DENIED: 'arErrors.permission',
        TRACKING_FAILED: 'arErrors.tracking',
        AR_DID_NOT_OPEN: 'arErrors.didNotOpen',
    }
    return known[code] ? t(`quotes.scan.${known[code]}`) : t('quotes.scan.arFailed')
}

/**
 * Tell the server how far a failed scan got on this phone. AR problems only
 * show up on real devices, and this is the only way to see which step one
 * stopped at. Best effort: a failed report is never shown to the user.
 */
function reportArFailure(e) {
    QuoteApi.reportDiagnostic({
        kind: 'ar_scan',
        code: e?.code || '',
        stage: e?.stage || '',
        message: e?.message || String(e || ''),
        platform: Capacitor.getPlatform(),
        user_agent: navigator.userAgent,
    }).catch(() => {})
}

/** Draw (or check) the room by hand; the drawing screen offers the way back. */
function drawManually() {
    router.push({ path: `/quotes/${uuid.value}/drawing`, query: { from: 'scan' } })
}

async function removeAttachment(a) {
    await store.deleteAttachment(a.uuid)
}

async function restart() {
    if (!window.confirm(t('quotes.scan.confirmRestart'))) return
    for (const a of [...scanImages.value]) await store.deleteAttachment(a.uuid)
}

function addPhrase(group, m) {
    const phrase = `${group}: ${materialName(m)}`
    appendDescription(phrase)
}

function appendDescription(line) {
    description.value = description.value ? `${description.value.trim()}\n${line}` : line
}

function toggleVoice() {
    if (speech.listening.value) return speech.stop()
    speech.start((text) => {
        description.value = description.value ? `${description.value.trim()} ${text}` : text
    }, locale.value === 'he' ? 'he-IL' : 'en-US')
}

async function analyse() {
    speech.stop()
    analysing.value = true
    const arNotes = scanImages.value.map((a) => a.meta?.ar_summary).filter(Boolean)
    const combinedDescription = [description.value, ...arNotes.filter((note) => !description.value.includes(note))].filter(Boolean).join('\n')
    const result = await store.aiTakeoff({
        source: 'photos',
        space_mode: spaceMode.value,
        description: combinedDescription,
        attachment_uuids: scanImages.value.map((a) => a.uuid),
    })
    analysing.value = false
    if (!result.ok) {
        const key = {
            ai_not_configured: 'quotes.scan.aiNotConfigured',
            ai_no_rooms: 'quotes.scan.aiNoRooms',
            no_images: 'quotes.scan.needMore',
            no_measured_room: 'quotes.scan.measureBeforeAnalyse',
        }[result.code]
        showSnackbar(key ? t(key) : (result.message || t('quotes.scan.aiFailed')), 'error')
        return
    }
    router.push(`/quotes/${uuid.value}/scan-result`)
}

onMounted(async () => {
    setBackButton?.(true, () => router.push('/quotes'))
    const ok = await store.load(uuid.value)
    if (!ok) {
        showSnackbar(t('quotes.errors.notFound'), 'error')
        router.replace('/quotes')
        return
    }
    spaceMode.value = store.drawing?.meta?.space_mode || 'room'
    if (scanImages.value.length) step.value = 'capture'
    // A room saved in AR while Android had closed the app: apply it now.
    const restored = takeRestoredScan(uuid.value)
    if (restored) {
        try {
            await applyScanResult(restored)
            step.value = 'capture'
        } catch (e) {
            showSnackbar(arErrorMessage(e), 'error')
        }
    }
    arSupport.value = await checkRoomScanSupport()
})
onBeforeUnmount(() => {
    if (arBusy.value) cancelRoomScan()
    setBackButton?.(false, null)
})
</script>

<style scoped>
.qs {
    max-width: 640px;
    margin: 0 auto;
    padding: 16px 12px 0;
}

.qs--ar {
    max-width: none;
    min-height: calc(100vh - 120px);
    padding: 0 !important;
    background: transparent;
}

.qs-center {
    display: flex;
    justify-content: center;
    padding: 60px 0;
}

.qs-card {
    background: #fff;
    border-radius: 20px;
    padding: 22px 18px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
}

.qs-hero {
    display: flex;
    justify-content: center;
    padding: 6px 0 10px;
}

.qs-title {
    font-size: 22px;
    font-weight: 800;
    color: #111827;
    text-align: center;
}

.qs-sub {
    color: #6b7280;
    text-align: center;
    margin: 4px 0 16px;
}

.qs-modes {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.qs-mode {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border: 2px solid #e5e7eb;
    border-radius: 14px;
    background: #fff;
    text-align: start;
    color: #111827;
    cursor: pointer;
}

.qs-mode span {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.qs-mode small {
    color: #6b7280;
}

.qs-mode--on {
    border-color: #22c55e;
    background: #f0fdf4;
}

.qs-tips {
    display: flex;
    gap: 10px;
    margin: 14px 0 8px;
    padding: 12px;
    border-radius: 12px;
    background: #f0fdf4;
}

.qs-tips p {
    margin: 2px 0 0;
    font-size: 13px;
    color: #374151;
}

.qs-device {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    color: #6b7280;
    margin-bottom: 14px;
}

.qs-primary {
    background: var(--main-gradient) !important;
    color: #fff !important;
    font-weight: 700;
    text-transform: none;
}

.qs-skip {
    display: block;
    margin: 12px auto 0;
    background: none;
    border: none;
    color: #0369a1;
    text-decoration: underline;
    cursor: pointer;
    font-size: 14px;
}

.qs-capture-head {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 16px;
}

.qs-status {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    justify-content: center;
    margin-bottom: 10px;
}

.qs-status-line {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 10px;
    border-radius: 12px;
    background: #f3f4f6;
    font-size: 12.5px;
    color: #4b5563;
}

.qs-status-line--done {
    background: #dcfce7;
    color: #166534;
}

.qs-guide {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    border-radius: 12px;
    background: #1f2937;
    color: #fff;
    font-size: 14px;
    margin-bottom: 12px;
}

.qs-shots {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.qs-shot {
    border: 1.5px solid #e5e7eb;
    border-radius: 12px;
    padding: 10px;
}

.qs-shot--current {
    border-color: #22c55e;
    box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.15);
}

.qs-shot-head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-bottom: 6px;
}

.qs-shot-head small {
    color: #9ca3af;
}

.qs-thumbs {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.qs-thumbs--video {
    margin-top: 8px;
}

.qs-thumb {
    position: relative;
    width: 64px;
    height: 64px;
    border-radius: 8px;
    overflow: hidden;
}

.qs-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.qs-thumb-del {
    position: absolute;
    top: 2px;
    inset-inline-end: 2px;
    width: 20px;
    height: 20px;
    padding: 0;
    border: none;
    border-radius: 50%;
    background: rgba(0, 0, 0, 0.6);
    color: #fff;
    display: grid;
    place-items: center;
    cursor: pointer;
}

.qs-add {
    width: 64px;
    height: 64px;
    border: 2px dashed #cbd5e1;
    border-radius: 8px;
    background: #f8fafc;
    color: #16a34a;
    display: grid;
    place-items: center;
    cursor: pointer;
    padding: 0;
}

.qs-video {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 12px;
    padding: 12px;
    border-radius: 12px;
    background: #f8fafc;
}

.qs-video p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: #6b7280;
}

.qs-video .v-btn {
    text-transform: none;
    flex-shrink: 0;
}

.qs-measure {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 12px;
    padding: 12px 14px;
    border: 1px solid #fde68a;
    border-radius: 14px;
    background: #fffbeb;
}

.qs-measure--done {
    border-color: #bbf7d0;
    background: #f0fdf4;
}

.qs-measure-body {
    flex: 1;
    min-width: 0;
}

.qs-measure-body strong {
    color: #111827;
}

.qs-measure-body p {
    margin: 2px 0 0;
    font-size: 12.5px;
    color: #4b5563;
}

.qs-measure-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}

.qs-measure-actions .v-btn {
    text-transform: none;
}

.qs-measure-body .qs-measure-note {
    margin-top: 6px;
    font-size: 11.5px;
    color: #92400e;
}

.qs-capture-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 16px;
}

.qs-capture-actions .v-btn {
    text-transform: none;
}

.qs-note {
    font-size: 12.5px;
    color: #6b7280;
    margin: 8px 0 0;
    text-align: end;
}

.qs-prompts {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 10px;
}

.qs-prompt {
    padding: 4px 10px;
    border-radius: 12px;
    background: #f0fdf4;
    color: #166534;
    font-size: 12.5px;
}

.qs-desc-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 10px 0;
}

.qs-desc-actions .v-btn {
    text-transform: none;
}

.qs-lists {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.qs-list-title {
    font-size: 12.5px;
    font-weight: 700;
    color: #374151;
    margin-bottom: 4px;
}

.qs-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}
</style>
