<template>
    <div class="search-box-wrapper" ref="searchWrapper">
        <div class="search-box">
            <input v-model="searchQuery" type="text" :placeholder="placeholder" class="search-input"
                @input="handleSearch" @focus="showResults = true" @keydown.enter.prevent="submitSearch" />
            <button class="search-btn">
                <v-icon size="20" color="#98a2b3">mdi-magnify</v-icon>
            </button>
        </div>

        <!-- Floating Results -->
        <transition name="fade-slide">
            <div v-if="showResults && searchQuery.length >= 3 && filteredResults.length > 0"
                class="search-results-dropdown">
                <div v-for="result in filteredResults" :key="result.uuid || result.id" class="result-item"
                    @click="selectResult(result)">
                    <div class="result-icon"><v-icon size="20" color="#2eaf55">mdi-file-document-outline</v-icon></div>
                    <div class="result-info">
                        <h4 class="result-title">{{ result.file_name || result.project_name || result.title ||
                            $t('report.folder.noTitle') }}</h4>
                        <p class="result-date">{{ formatDate(result.updated_at) }}</p>
                    </div>
                    <div class="result-arrow"><v-icon size="18" color="#98a2b3">mdi-chevron-right</v-icon></div>
                </div>
            </div>
        </transition>

        <!-- No Results Message -->
        <transition name="fade-slide">
            <div v-if="showResults && searchQuery.length >= 3 && filteredResults.length === 0"
                class="search-no-results">
                <p>{{ $t('search.noResults') }}</p>
            </div>
        </transition>

        <!-- Minimum Characters Message -->
        <transition name="fade-slide">
            <div v-if="showResults && searchQuery.length > 0 && searchQuery.length < 3" class="search-hint">
                <p>{{ $t('search.minCharacters', { count: 3 - searchQuery.length }) }}</p>
            </div>
        </transition>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    reports: {
        type: Array,
        required: true
    },
    placeholder: {
        type: String,
        default: 'Search reports...'
    }
})

const emit = defineEmits(['select', 'submit'])

const searchQuery = ref('')
const showResults = ref(false)
const searchWrapper = ref(null)

// Filtered results based on search query
const filteredResults = computed(() => {
    if (searchQuery.value.length < 3) {
        return []
    }

    const query = searchQuery.value.toLowerCase()
    return props.reports.filter(report => {
        // Search by file name (regular reports / work logs), project name (work logs), or title (response reports)
        const searchTarget = report.file_name || report.project_name || report.title || ''
        return searchTarget.toLowerCase().includes(query)
    }).slice(0, 10) // Limit to 10 results
})

const handleSearch = () => {
    if (searchQuery.value.length >= 3) {
        showResults.value = true
    }
}

const submitSearch = () => {
    const query = searchQuery.value.trim()
    if (query.length > 0 && query.length < 3) return

    showResults.value = false
    emit('submit', query)
}

const selectResult = (result) => {
    emit('select', result)
    searchQuery.value = ''
    showResults.value = false
}

const formatDate = (dateString) => {
    if (!dateString) return ''
    const date = new Date(dateString)
    return date.toLocaleDateString('he-IL', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit'
    })
}

// Close dropdown when clicking outside
const handleClickOutside = (event) => {
    if (searchWrapper.value && !searchWrapper.value.contains(event.target)) {
        showResults.value = false
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside)
})
</script>

<style scoped>
.search-box-wrapper {
    position: relative;
    margin-bottom: 10px;
}

.search-box {
    display: flex;
    align-items: center;
    background: #fff;
    border: 2px solid #e0e0e0;
    border-radius: 25px;
    padding: 8px 16px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    transition: all 0.3s ease;
}

.search-box:focus-within {
    border-color: #667eea;
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
}

.search-input {
    flex: 1;
    border: none;
    outline: none;
    font-size: 16px;
    padding: 8px;
    background: transparent;
}

.search-btn {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 20px;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Floating Dropdown */
.search-results-dropdown {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    right: 0;
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
    max-height: 400px;
    overflow-y: auto;
    overflow-x: hidden;
    z-index: 1000;
    border: 1px solid #e0e0e0;
}

.result-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    cursor: pointer;
    transition: all 0.2s ease;
    border-bottom: 1px solid #f5f5f5;
}

.result-item:last-child {
    border-bottom: none;
}

.result-item:hover {
    background: linear-gradient(135deg, rgba(102, 126, 234, 0.08) 0%, rgba(118, 75, 162, 0.08) 100%);
}

.result-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #e9f7ee;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.result-info {
    flex: 1;
    min-width: 0;
}

.result-title {
    font-size: 15px;
    font-weight: 600;
    color: #333;
    margin: 0 0 4px 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.result-date {
    font-size: 13px;
    color: #666;
    margin: 0;
}

.result-arrow {
    font-size: 18px;
    color: #999;
    flex-shrink: 0;
}

/* No Results */
.search-no-results {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    right: 0;
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
    padding: 24px;
    text-align: center;
    z-index: 1000;
    border: 1px solid #e0e0e0;
}

.search-no-results p {
    margin: 0;
    color: #999;
    font-size: 15px;
}

/* Search Hint */
.search-hint {
    position: absolute;
    top: calc(100% + 8px);
    left: 0;
    right: 0;
    background: #fff3cd;
    border-radius: 16px;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
    padding: 16px;
    text-align: center;
    z-index: 1000;
    border: 1px solid #ffc107;
}

.search-hint p {
    margin: 0;
    color: #856404;
    font-size: 14px;
}

/* Animations */
.fade-slide-enter-active,
.fade-slide-leave-active {
    transition: all 0.3s ease;
}

.fade-slide-enter-from {
    opacity: 0;
    transform: translateY(-10px);
}

.fade-slide-leave-to {
    opacity: 0;
    transform: translateY(-5px);
}

/* Scrollbar */
.search-results-dropdown::-webkit-scrollbar {
    width: 8px;
}

.search-results-dropdown::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 8px;
}

.search-results-dropdown::-webkit-scrollbar-thumb {
    background: #ccc;
    border-radius: 8px;
}

.search-results-dropdown::-webkit-scrollbar-thumb:hover {
    background: #999;
}
</style>
