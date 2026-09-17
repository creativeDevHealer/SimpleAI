<template>
    <div class="issue-accordion">
        <div class="accordion-header" @click="toggle">
            <slot name="header"></slot>
            <v-icon class="chevron-icon" :class="{ 'rotated': isOpen }">
                mdi-chevron-down
            </v-icon>
        </div>
        <transition name="accordion" @enter="enter" @after-enter="afterEnter" @leave="leave">
            <div v-show="isOpen" class="accordion-content">
                <div class="accordion-content-inner">
                    <slot name="content"></slot>
                </div>
            </div>
        </transition>
    </div>
</template>

<script setup>
import { ref } from 'vue'

const props = defineProps({
    initialOpen: {
        type: Boolean,
        default: false
    }
})

const isOpen = ref(props.initialOpen)

const toggle = () => {
    isOpen.value = !isOpen.value
}

// Smooth height transition
const enter = (element) => {
    const height = element.scrollHeight
    element.style.height = '0'
    // Force reflow
    element.offsetHeight
    element.style.height = height + 'px'
}

const afterEnter = (element) => {
    element.style.height = 'auto'
    // Allow drag-and-drop to extend beyond accordion bounds when fully open
    element.style.overflow = 'visible'
}

const leave = (element) => {
    // Restore clipping before height collapses
    element.style.overflow = 'hidden'
    const height = element.scrollHeight
    element.style.height = height + 'px'
    // Force reflow
    element.offsetHeight
    element.style.height = '0'
}
</script>

<style scoped>
.issue-accordion {
    margin-bottom: 4px;
}

.accordion-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 16px;
    background: var(--secondary-color);
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.3s ease;
    user-select: none;
}

.accordion-header:hover {
    /* transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4); */
}

.chevron-icon {
    color: #fff;
    transition: transform 0.3s ease;
    flex-shrink: 0;
    margin-inline-end: 10px;
}

.chevron-icon.rotated {
    transform: rotate(180deg);
}

.accordion-content {
    overflow: hidden;
    transition: height 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.accordion-content-inner {
    padding-top: 5px;
}

/* Transition classes */
.accordion-enter-active,
.accordion-leave-active {
    transition: height 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
</style>
