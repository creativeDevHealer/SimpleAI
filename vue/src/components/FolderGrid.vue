<template>
    <TransitionGroup name="folder-grid" tag="div" class="folder-grid"
        :class="{ 'folder-grid--file-over': boardFileDragActive }" @dragenter="onBoardDragEnter"
        @dragover="onBoardDragOver" @dragleave="onBoardDragLeave" @drop="onBoardFileDrop">
        <div v-for="folder in orderedFolders" :key="folder.uuid" class="folder-tile" :class="{
            'folder-tile--offline': folder.isOffline,
            'folder-tile--pointer-dragging': draggingFolderUuid === folder.uuid,
            'folder-tile--file-over': fileDropFolderUuid === folder.uuid,
        }" :data-folder-uuid="folder.uuid" @dragenter.stop.prevent="onFolderDragEnter($event, folder)"
            @dragover.stop.prevent="onFolderDragOver($event, folder)"
            @dragleave.stop="onFolderDragLeave($event, folder)" @drop.stop.prevent="onFolderFileDrop($event, folder)">
            <button class="folder-main" type="button" :aria-label="folder.name" @click="openFolder(folder)"
                @contextmenu.prevent="openActions(folder)" @pointerdown="startLongPress($event, folder)"
                @pointermove="trackLongPress" @pointerup="cancelLongPress" @pointercancel="cancelLongPress"
                @pointerleave="cancelLongPress">
                <span class="folder-icon-wrap">
                    <v-icon class="folder-icon" size="66">{{ getFolderIcon(folder) }}</v-icon>
                    <span v-if="folder.isOffline" class="folder-offline-dot" />
                </span>
                <span class="folder-name">{{ folder.name }}</span>
                <span class="folder-count">{{ countForFolder(folder.uuid) }} {{ reportsLabel }}</span>
            </button>
            <button v-if="draggable && isManageable(folder)" class="folder-drag-handle" type="button"
                :title="$t('report.folder.hierarchy.reorder')" :aria-label="$t('report.folder.hierarchy.reorder')"
                :aria-pressed="draggingFolderUuid === folder.uuid" @click.stop
                @pointerdown.stop.prevent="startFolderDrag($event, folder)"
                @keydown="moveFolderByKeyboard($event, folder)">
                <v-icon size="17">mdi-drag</v-icon>
            </button>
        </div>
    </TransitionGroup>

    <v-dialog v-model="showActions" max-width="360">
        <v-card class="modern-dialog-card folder-actions-card">
            <div class="modern-dialog-header">
                <div class="modern-dialog-icon-wrap icon-folder">
                    <v-icon size="25" color="white">mdi-folder-cog-outline</v-icon>
                </div>
                <h3 class="modern-dialog-title">{{ selectedFolder?.name }}</h3>
                <button class="dialog-close" type="button" :aria-label="$t('common.close')" @click="closeActions">
                    <v-icon size="20">mdi-close</v-icon>
                </button>
            </div>
            <div class="folder-action-list">
                <button v-if="canExport(selectedFolder)" type="button" class="folder-action-row"
                    @click="chooseAction('export-excel')">
                    <span class="folder-action-icon folder-action-icon--excel">
                        <v-icon size="21">mdi-microsoft-excel</v-icon>
                    </span>
                    <span>{{ $t('report.folder.excelExport.title') }}</span>
                </button>
                <button v-if="manageable" type="button" class="folder-action-row" @click="chooseAction('move')">
                    <span class="folder-action-icon folder-action-icon--move">
                        <v-icon size="21">mdi-folder-move-outline</v-icon>
                    </span>
                    <span>{{ $t('report.folder.hierarchy.move') }}</span>
                </button>
                <button v-if="manageable" type="button" class="folder-action-row" @click="chooseAction('edit')">
                    <span class="folder-action-icon folder-action-icon--edit">
                        <v-icon size="21">mdi-pencil-outline</v-icon>
                    </span>
                    <span>{{ $t('report.folder.hierarchy.editAction') }}</span>
                </button>
                <button v-if="manageable" type="button" class="folder-action-row" @click="openIconPicker">
                    <span class="folder-action-icon folder-action-icon--appearance">
                        <v-icon size="21">mdi-shape-outline</v-icon>
                    </span>
                    <span>{{ $t('report.folder.hierarchy.changeIcon') }}</span>
                </button>
                <button v-if="manageable" type="button" class="folder-action-row folder-action-row--danger"
                    @click="chooseAction('delete')">
                    <span class="folder-action-icon folder-action-icon--delete">
                        <v-icon size="21">mdi-delete-outline</v-icon>
                    </span>
                    <span>{{ $t('report.folder.hierarchy.deleteActionShort') }}</span>
                </button>
            </div>
        </v-card>
    </v-dialog>

    <v-dialog v-model="showIconPicker" max-width="360">
        <v-card class="modern-dialog-card folder-actions-card">
            <div class="modern-dialog-header">
                <div class="modern-dialog-icon-wrap icon-folder">
                    <v-icon size="25" color="white">{{ getFolderIcon(iconFolder) }}</v-icon>
                </div>
                <h3 class="modern-dialog-title">{{ $t('report.folder.hierarchy.iconTitle') }}</h3>
                <button class="dialog-close" type="button" :aria-label="$t('common.close')" @click="closeIconPicker">
                    <v-icon size="20">mdi-close</v-icon>
                </button>
            </div>
            <div class="folder-icon-options">
                <button v-for="option in FOLDER_ICON_OPTIONS" :key="option.value" type="button"
                    class="folder-icon-option" :class="{ 'folder-icon-option--selected': folderIconValue(iconFolder) === option.value }"
                    :aria-pressed="folderIconValue(iconFolder) === option.value" @click="selectFolderIcon(option.value)">
                    <v-icon size="36">{{ option.mdi }}</v-icon>
                    <span>{{ $t(`report.folder.hierarchy.icons.${option.value}`) }}</span>
                    <v-icon v-if="folderIconValue(iconFolder) === option.value" class="folder-icon-check" size="17">
                        mdi-check-circle
                    </v-icon>
                </button>
            </div>
        </v-card>
    </v-dialog>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'

const FOLDER_ICON_OPTIONS = [
    { value: 'folder', mdi: 'mdi-folder' },
    { value: 'building', mdi: 'mdi-office-building' },
    { value: 'home', mdi: 'mdi-home' },
]
const FOLDER_ICONS = Object.fromEntries(FOLDER_ICON_OPTIONS.map(option => [option.value, option.mdi]))

const props = defineProps({
    folders: {
        type: Array,
        default: () => [],
    },
    countForFolder: {
        type: Function,
        required: true,
    },
    reportsLabel: {
        type: String,
        required: true,
    },
    draggable: {
        type: Boolean,
        default: true,
    },
    manageable: {
        type: Boolean,
        default: true,
    },
    uploadable: {
        type: Boolean,
        default: false,
    },
    canExport: {
        type: Function,
        default: () => false,
    },
})

const emit = defineEmits(['open', 'file-drop', 'board-file-drop', 'export-excel', 'move', 'edit', 'icon', 'delete', 'reorder'])

const orderedFolders = ref([])
const selectedFolder = ref(null)
const showActions = ref(false)
const iconFolder = ref(null)
const showIconPicker = ref(false)
const longPressStart = ref(null)
const suppressedFolderUuid = ref(null)
const draggingFolderUuid = ref(null)
const fileDropFolderUuid = ref(null)
const boardFileDragActive = ref(false)
let longPressTimer = null
let suppressClickTimer = null
let folderDragSession = null
let folderDragPreview = null

watch(() => props.folders, (folders) => {
    if (folderDragSession) return
    orderedFolders.value = [...folders]
}, { immediate: true, deep: true })

const isManageable = (folder) => folder?.is_default !== 1 && !folder?.is_special
const hasActions = (folder) => isManageable(folder) && (props.manageable || props.canExport(folder))
const folderIconValue = (folder) => FOLDER_ICONS[folder?.icon] ? folder.icon : 'folder'
const getFolderIcon = (folder) => FOLDER_ICONS[folderIconValue(folder)]

const hasDraggedFiles = (event) => props.uploadable && event.dataTransfer?.types?.includes('Files')

const firstDroppedFile = (event) => event.dataTransfer?.files?.[0] || null

const onBoardDragEnter = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    boardFileDragActive.value = true
}

const onBoardDragOver = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    event.dataTransfer.dropEffect = 'copy'
    boardFileDragActive.value = true
}

const onBoardDragLeave = (event) => {
    if (event.currentTarget.contains(event.relatedTarget)) return
    boardFileDragActive.value = false
}

const onBoardFileDrop = (event) => {
    if (!hasDraggedFiles(event)) return
    event.preventDefault()
    boardFileDragActive.value = false
    fileDropFolderUuid.value = null
    const file = firstDroppedFile(event)
    if (file) emit('board-file-drop', file)
}

const onFolderDragEnter = (event, folder) => {
    if (!hasDraggedFiles(event) || !isManageable(folder)) return
    fileDropFolderUuid.value = folder.uuid
    boardFileDragActive.value = false
}

const onFolderDragOver = (event, folder) => {
    if (!hasDraggedFiles(event) || !isManageable(folder)) return
    event.dataTransfer.dropEffect = 'copy'
    fileDropFolderUuid.value = folder.uuid
}

const onFolderDragLeave = (event, folder) => {
    if (event.currentTarget.contains(event.relatedTarget)) return
    if (fileDropFolderUuid.value === folder.uuid) fileDropFolderUuid.value = null
}

const onFolderFileDrop = (event, folder) => {
    if (!hasDraggedFiles(event) || !isManageable(folder)) return
    fileDropFolderUuid.value = null
    boardFileDragActive.value = false
    const file = firstDroppedFile(event)
    if (file) emit('file-drop', { folder, file })
}

const clearLongPressTimer = () => {
    if (longPressTimer) window.clearTimeout(longPressTimer)
    longPressTimer = null
    longPressStart.value = null
}

const startLongPress = (event, folder) => {
    if (event.pointerType !== 'touch' || !hasActions(folder)) return
    clearLongPressTimer()
    longPressStart.value = { x: event.clientX, y: event.clientY }
    longPressTimer = window.setTimeout(() => {
        suppressedFolderUuid.value = folder.uuid
        if (suppressClickTimer) window.clearTimeout(suppressClickTimer)
        suppressClickTimer = window.setTimeout(() => {
            suppressedFolderUuid.value = null
            suppressClickTimer = null
        }, 800)
        openActions(folder)
        navigator.vibrate?.(18)
        clearLongPressTimer()
    }, 520)
}

const trackLongPress = (event) => {
    if (!longPressStart.value) return
    const distance = Math.hypot(
        event.clientX - longPressStart.value.x,
        event.clientY - longPressStart.value.y,
    )
    if (distance > 9) clearLongPressTimer()
}

const cancelLongPress = () => clearLongPressTimer()

const openFolder = (folder) => {
    if (suppressedFolderUuid.value === folder.uuid) {
        suppressedFolderUuid.value = null
        return
    }
    emit('open', folder)
}

const openActions = (folder) => {
    if (!hasActions(folder)) return
    selectedFolder.value = folder
    showActions.value = true
}

const closeActions = () => {
    showActions.value = false
    selectedFolder.value = null
}

const chooseAction = (action) => {
    if (!selectedFolder.value) return
    emit(action, selectedFolder.value)
    closeActions()
}

const openIconPicker = () => {
    if (!selectedFolder.value) return
    iconFolder.value = selectedFolder.value
    showActions.value = false
    selectedFolder.value = null
    showIconPicker.value = true
}

const closeIconPicker = () => {
    showIconPicker.value = false
    iconFolder.value = null
}

const selectFolderIcon = (icon) => {
    if (!iconFolder.value || !FOLDER_ICONS[icon]) return
    emit('icon', iconFolder.value, icon)
    closeIconPicker()
}

const positionDragPreview = (clientX, clientY) => {
    if (!folderDragPreview || !folderDragSession) return
    const left = clientX - folderDragSession.offsetX
    const top = clientY - folderDragSession.offsetY
    folderDragPreview.style.transform = `translate3d(${left}px, ${top}px, 0)`
}

const reorderDraggedFolder = (targetIndex) => {
    if (!folderDragSession) return
    const currentIndex = orderedFolders.value.findIndex(folder => folder.uuid === folderDragSession.folderUuid)
    if (currentIndex < 0 || targetIndex < 0 || currentIndex === targetIndex) return
    const nextOrder = [...orderedFolders.value]
    const [draggedFolder] = nextOrder.splice(currentIndex, 1)
    nextOrder.splice(targetIndex, 0, draggedFolder)
    orderedFolders.value = nextOrder
    folderDragSession.hasMoved = true
}

const autoScrollDuringDrag = (clientY) => {
    const edgeSize = 72
    if (clientY < edgeSize) window.scrollBy(0, -10)
    else if (clientY > window.innerHeight - edgeSize) window.scrollBy(0, 10)
}

const onFolderDragMove = (event) => {
    if (!folderDragSession || event.pointerId !== folderDragSession.pointerId) return
    event.preventDefault()
    positionDragPreview(event.clientX, event.clientY)
    autoScrollDuringDrag(event.clientY)
    const draggedCenterX = event.clientX - folderDragSession.offsetX +
        folderDragSession.width / 2 + window.scrollX
    const draggedCenterY = event.clientY - folderDragSession.offsetY +
        folderDragSession.height / 2 + window.scrollY
    const targetSlot = folderDragSession.slots.reduce((closest, slot, index) => {
        const distance = Math.hypot(draggedCenterX - slot.centerX, draggedCenterY - slot.centerY)
        return distance < closest.distance ? { index, distance } : closest
    }, { index: -1, distance: Number.POSITIVE_INFINITY })
    reorderDraggedFolder(targetSlot.index)
}

const removeDragListeners = () => {
    window.removeEventListener('pointermove', onFolderDragMove)
    window.removeEventListener('pointerup', finishFolderDrag)
    window.removeEventListener('pointercancel', cancelFolderDrag)
}

const removeDragPreview = (animateToTile = false) => {
    if (!folderDragPreview) return
    const preview = folderDragPreview
    folderDragPreview = null
    const targetTile = folderDragSession
        ? document.querySelector(`[data-folder-uuid="${CSS.escape(folderDragSession.folderUuid)}"]`)
        : null
    if (!animateToTile || !targetTile) {
        preview.remove()
        return
    }
    const targetRect = targetTile.getBoundingClientRect()
    preview.classList.add('folder-tile--dropping')
    preview.style.transform = `translate3d(${targetRect.left}px, ${targetRect.top}px, 0)`
    preview.style.opacity = '0.25'
    window.setTimeout(() => preview.remove(), 110)
}

const finishFolderDrag = (event) => {
    if (!folderDragSession || event.pointerId !== folderDragSession.pointerId) return
    const shouldSave = folderDragSession.hasMoved
    removeDragListeners()
    removeDragPreview(true)
    draggingFolderUuid.value = null
    folderDragSession = null
    if (shouldSave) emit('reorder', [...orderedFolders.value])
}

const cancelFolderDrag = (event) => {
    if (!folderDragSession || (event && event.pointerId !== folderDragSession.pointerId)) return
    const originalOrder = folderDragSession.originalOrder
    const foldersByUuid = new Map(orderedFolders.value.map(folder => [folder.uuid, folder]))
    orderedFolders.value = originalOrder.map(uuid => foldersByUuid.get(uuid)).filter(Boolean)
    removeDragListeners()
    removeDragPreview()
    draggingFolderUuid.value = null
    folderDragSession = null
}

const startFolderDrag = (event, folder) => {
    if (!props.draggable || !props.manageable || !isManageable(folder) || (event.button !== undefined && event.button !== 0)) return
    const tile = event.currentTarget.closest('.folder-tile')
    if (!tile) return
    const tileRect = tile.getBoundingClientRect()
    const slots = [...tile.parentElement.children].map((item) => {
        const rect = item.getBoundingClientRect()
        return {
            centerX: rect.left + window.scrollX + rect.width / 2,
            centerY: rect.top + window.scrollY + rect.height / 2,
        }
    })
    folderDragSession = {
        pointerId: event.pointerId,
        folderUuid: folder.uuid,
        offsetX: event.clientX - tileRect.left,
        offsetY: event.clientY - tileRect.top,
        width: tileRect.width,
        height: tileRect.height,
        originalOrder: orderedFolders.value.map(item => item.uuid),
        slots,
        hasMoved: false,
    }
    draggingFolderUuid.value = folder.uuid
    folderDragPreview = tile.cloneNode(true)
    folderDragPreview.classList.add('folder-tile--drag-preview')
    folderDragPreview.classList.remove('folder-tile--pointer-dragging')
    folderDragPreview.removeAttribute('data-folder-uuid')
    folderDragPreview.setAttribute('aria-hidden', 'true')
    folderDragPreview.style.width = `${tileRect.width}px`
    folderDragPreview.style.height = `${tileRect.height}px`
    document.body.appendChild(folderDragPreview)
    positionDragPreview(event.clientX, event.clientY)
    window.addEventListener('pointermove', onFolderDragMove, { passive: false })
    window.addEventListener('pointerup', finishFolderDrag)
    window.addEventListener('pointercancel', cancelFolderDrag)
    if (event.pointerType === 'touch') navigator.vibrate?.(12)
}

const moveFolderByKeyboard = (event, folder) => {
    const currentIndex = orderedFolders.value.findIndex(item => item.uuid === folder.uuid)
    if (currentIndex < 0) return
    const grid = event.currentTarget.closest('.folder-grid')
    const columnCount = grid
        ? getComputedStyle(grid).gridTemplateColumns.split(' ').filter(Boolean).length
        : 1
    const offsets = {
        ArrowRight: -1,
        ArrowLeft: 1,
        ArrowUp: -columnCount,
        ArrowDown: columnCount,
    }
    if (!(event.key in offsets)) return
    event.preventDefault()
    const targetIndex = Math.max(0, Math.min(orderedFolders.value.length - 1, currentIndex + offsets[event.key]))
    if (targetIndex === currentIndex) return
    const nextOrder = [...orderedFolders.value]
    const [movedFolder] = nextOrder.splice(currentIndex, 1)
    nextOrder.splice(targetIndex, 0, movedFolder)
    orderedFolders.value = nextOrder
    emit('reorder', [...nextOrder])
}

onBeforeUnmount(() => {
    clearLongPressTimer()
    if (suppressClickTimer) window.clearTimeout(suppressClickTimer)
    cancelFolderDrag()
    fileDropFolderUuid.value = null
    boardFileDragActive.value = false
})
</script>

<style scoped>
.folder-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(104px, 1fr));
    gap: 14px 10px;
    min-height: 112px;
    border: 2px dashed transparent;
    border-radius: 8px;
    transition: border-color 0.16s ease, background-color 0.16s ease;
}

.folder-grid--file-over {
    border-color: #2eaf55;
    background: rgba(46, 175, 85, 0.06);
}

.folder-tile {
    position: relative;
    min-width: 0;
    border-radius: 8px;
    transition: background-color 0.16s ease, transform 0.16s ease, opacity 0.16s ease;
}

.folder-grid-move {
    transition: transform 110ms cubic-bezier(0.2, 0.8, 0.2, 1);
}

.folder-tile:hover,
.folder-tile:focus-within {
    background: rgba(46, 175, 85, 0.07);
}

.folder-tile--file-over {
    background: rgba(46, 175, 85, 0.14);
    box-shadow: inset 0 0 0 2px #2eaf55;
    transform: translateY(-2px);
}

.folder-main {
    display: flex;
    width: 100%;
    min-height: 112px;
    padding: 7px 5px 9px;
    flex-direction: column;
    align-items: center;
    justify-content: flex-start;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: inherit;
    font-family: inherit;
    text-align: center;
    cursor: pointer;
    touch-action: manipulation;
    -webkit-tap-highlight-color: transparent;
}

.folder-icon-wrap {
    position: relative;
    display: grid;
    height: 66px;
    place-items: center;
}

.folder-icon {
    color: #f2b72d;
    filter: drop-shadow(0 3px 2px rgba(123, 87, 7, 0.16));
}

.folder-name {
    display: -webkit-box;
    max-width: 100%;
    margin-top: 1px;
    overflow: hidden;
    color: #243047;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
}

.folder-count {
    margin-top: 3px;
    color: #8a94a6;
    font-size: 11px;
    line-height: 1.2;
}

.folder-offline-dot {
    position: absolute;
    inset-inline-end: 2px;
    bottom: 5px;
    width: 10px;
    height: 10px;
    border: 2px solid #fff;
    border-radius: 50%;
    background: #f59e0b;
}

.folder-drag-handle {
    position: absolute;
    top: 4px;
    inset-inline-start: 4px;
    display: grid;
    width: 28px;
    height: 28px;
    padding: 0;
    place-items: center;
    border: 0;
    border-radius: 7px;
    background: rgba(255, 255, 255, 0.88);
    color: #8b95a5;
    cursor: grab;
    opacity: 0;
    box-shadow: 0 1px 5px rgba(15, 23, 42, 0.12);
    transition: opacity 0.16s ease, color 0.16s ease;
    touch-action: none;
}

.folder-tile:hover .folder-drag-handle,
.folder-tile:focus-within .folder-drag-handle {
    opacity: 1;
}

.folder-drag-handle:active {
    color: #278d47;
    cursor: grabbing;
}

.folder-tile--pointer-dragging {
    background: rgba(46, 175, 85, 0.1);
    pointer-events: none;
    opacity: 0.32;
}

:global(.folder-tile--drag-preview) {
    position: fixed !important;
    top: 0;
    left: 0;
    z-index: 10000;
    margin: 0;
    background: #fff;
    pointer-events: none;
    opacity: 0.96;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.18);
    transform-origin: top left;
    transition: none !important;
    will-change: transform;
}

:global(.folder-tile--drag-preview.folder-tile--dropping) {
    transition: transform 90ms ease-out, opacity 90ms ease-out !important;
}

:global(.folder-tile--drag-preview .folder-drag-handle) {
    display: none;
}

.modern-dialog-card {
    overflow: hidden;
    border-radius: 16px !important;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 18px 18px 14px;
    border-bottom: 1px solid #edf0f3;
}

.modern-dialog-icon-wrap {
    display: grid;
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    place-items: center;
    border-radius: 10px;
}

.icon-folder {
    background: #e6a91e;
}

.modern-dialog-title {
    min-width: 0;
    margin: 0;
    overflow: hidden;
    color: #1f2937;
    font-size: 16px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dialog-close {
    display: grid;
    width: 36px;
    height: 36px;
    margin-inline-start: auto;
    place-items: center;
    border: 0;
    border-radius: 8px;
    background: #f3f5f7;
    color: #667085;
    cursor: pointer;
}

.folder-action-list {
    display: grid;
    gap: 4px;
    padding: 10px;
}

.folder-action-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    padding: 8px 10px;
    border: 0;
    border-radius: 9px;
    background: transparent;
    color: #344054;
    font-family: inherit;
    font-size: 14px;
    font-weight: 650;
    text-align: start;
    cursor: pointer;
}

.folder-action-row:hover {
    background: #f6f8f9;
}

.folder-action-icon {
    display: grid;
    width: 36px;
    height: 36px;
    place-items: center;
    border-radius: 9px;
}

.folder-action-icon--move {
    background: #edf7f0;
    color: #278d47;
}

.folder-action-icon--excel {
    background: #e8f5ed;
    color: #168443;
}

.folder-action-icon--edit {
    background: #eef4ff;
    color: #3569b8;
}

.folder-action-icon--appearance {
    background: #f3f0ff;
    color: #7454b3;
}

.folder-icon-options {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    padding: 18px;
}

.folder-icon-option {
    position: relative;
    display: grid;
    min-width: 0;
    height: 96px;
    padding: 10px 4px;
    place-items: center;
    border: 1px solid #e2e7ec;
    border-radius: 8px;
    background: #fff;
    color: #657184;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.folder-icon-option--selected {
    border-color: #e6a91e;
    background: #fff9e9;
    color: #b47b00;
    box-shadow: inset 0 0 0 1px #e6a91e;
}

.folder-icon-check {
    position: absolute;
    top: 6px;
    inset-inline-end: 6px;
    color: #26964b;
}

.folder-action-row--danger {
    color: #bd3946;
}

.folder-action-icon--delete {
    background: #fff0f1;
    color: #bd3946;
}

@media (hover: none),
(max-width: 600px) {
    .folder-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px 4px;
    }

    .folder-main {
        min-height: 108px;
        padding-inline: 2px;
    }

    .folder-drag-handle {
        width: 34px;
        height: 34px;
        opacity: 1;
        box-shadow: none;
    }
}
</style>