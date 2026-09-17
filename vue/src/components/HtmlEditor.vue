<template>
    <div class="html-editor">
        <!-- כותרת העורך -->
        <div class="editor-label mb-2">{{ label }}</div>

        <!-- מיתוג מצב: ויז'ואל / קוד HTML -->
        <div class="d-flex align-center mb-2">
            <v-btn-toggle v-model="activeMode" mandatory density="compact" variant="outlined" color="primary">
                <v-btn value="visual" size="small">
                    <v-icon size="16" start>mdi-eye</v-icon>
                    {{ t('htmlEditor.visual') }}
                </v-btn>
                <v-btn value="source" size="small">
                    <v-icon size="16" start>mdi-code-tags</v-icon>
                    {{ t('htmlEditor.htmlCode') }}
                </v-btn>
            </v-btn-toggle>
        </div>

        <!-- סרגל כלים (מצב ויז'ואל בלבד) -->
        <div v-if="activeMode === 'visual'" class="editor-toolbar mb-2">
            <div class="d-flex flex-wrap gap-1">
                <v-btn size="small" variant="outlined" @click="formatBlock('h1')" :title="t('htmlEditor.h1')">
                    <v-icon size="18">mdi-format-header-1</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="formatBlock('h2')" :title="t('htmlEditor.h2')">
                    <v-icon size="18">mdi-format-header-2</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="formatBlock('h3')" :title="t('htmlEditor.h3')">
                    <v-icon size="18">mdi-format-header-3</v-icon>
                </v-btn>
                <v-divider vertical class="mx-1"></v-divider>
                <v-btn size="small" variant="outlined" @click="execCommand('bold')" :title="t('htmlEditor.bold')">
                    <v-icon size="18">mdi-format-bold</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="execCommand('italic')" :title="t('htmlEditor.italic')">
                    <v-icon size="18">mdi-format-italic</v-icon>
                </v-btn>
                <v-divider vertical class="mx-1"></v-divider>
                <v-btn size="small" variant="outlined" @click="formatBlock('p')" :title="t('htmlEditor.paragraph')">
                    <v-icon size="18">mdi-format-paragraph</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="execCommand('insertUnorderedList')" :title="t('htmlEditor.list')">
                    <v-icon size="18">mdi-format-list-bulleted</v-icon>
                </v-btn>
                <v-divider vertical class="mx-1"></v-divider>
                <v-btn size="small" variant="outlined" @click="createLink" :title="t('htmlEditor.link')">
                    <v-icon size="18">mdi-link</v-icon>
                </v-btn>
                <v-divider vertical class="mx-1"></v-divider>
                <v-btn size="small" variant="outlined" @click="alignText('right')" :title="t('htmlEditor.alignRight')">
                    <v-icon size="18">mdi-format-align-right</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="alignText('center')" :title="t('htmlEditor.alignCenter')">
                    <v-icon size="18">mdi-format-align-center</v-icon>
                </v-btn>
                <v-btn size="small" variant="outlined" @click="alignText('left')" :title="t('htmlEditor.alignLeft')">
                    <v-icon size="18">mdi-format-align-left</v-icon>
                </v-btn>
            </div>
        </div>

        <!-- אזור עריכה ויז'ואל — ללא v-html כדי לא לאפס את הסמן -->
        <div v-show="activeMode === 'visual'" ref="editorContent" class="wysiwyg-editor" contenteditable="true"
            @input="onInput" @paste="onPaste" @keydown="onKeyDown"></div>

        <!-- עריכת קוד HTML ישיר -->
        <textarea v-if="activeMode === 'source'" v-model="sourceCode" class="source-editor" @input="onSourceInput"
            dir="ltr" spellcheck="false"></textarea>
    </div>
</template>

<script setup>
import { ref, watch, onMounted, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    label: {
        type: String,
        default: 'HTML content'
    },
    placeholder: {
        type: String,
        default: '<h1>Heading</h1>\n<p>Content...</p>'
    },
    rows: {
        type: [Number, String],
        default: 12
    }
})

const emit = defineEmits(['update:modelValue'])

const editorContent = ref(null)
const activeMode = ref('visual')
const sourceCode = ref('')

// דגל למניעת איפוס innerHTML בזמן עריכה
let isUpdatingFromEditor = false

// אתחול תוכן בטעינה
onMounted(() => {
    const val = props.modelValue || ''
    if (editorContent.value) {
        editorContent.value.innerHTML = val
    }
    sourceCode.value = val
})

// סנכרון עם עדכון חיצוני בלבד (לא מהעורך עצמו)
watch(() => props.modelValue, (newValue) => {
    if (isUpdatingFromEditor) return
    const val = newValue || ''
    if (editorContent.value && editorContent.value.innerHTML !== val) {
        editorContent.value.innerHTML = val
    }
    sourceCode.value = val
})

// מעבר בין מצבים: סנכרון תוכן
watch(activeMode, (newMode) => {
    if (newMode === 'source') {
        sourceCode.value = editorContent.value?.innerHTML || ''
    } else {
        nextTick(() => {
            if (editorContent.value) {
                editorContent.value.innerHTML = sourceCode.value || ''
            }
        })
    }
})

// עדכון modelValue מהעורך הויז'ואלי
const updateContent = () => {
    isUpdatingFromEditor = true
    const content = editorContent.value?.innerHTML || ''
    emit('update:modelValue', content)
    nextTick(() => {
        isUpdatingFromEditor = false
    })
}

// עדכון modelValue מתיבת הקוד
const onSourceInput = () => {
    isUpdatingFromEditor = true
    emit('update:modelValue', sourceCode.value)
    nextTick(() => {
        isUpdatingFromEditor = false
    })
}

// פונקציה להפעלת פקודות עריכה
const execCommand = (command, value = null) => {
    document.execCommand(command, false, value)
    editorContent.value?.focus()
    updateContent()
}

// פורמט בלוקים (כותרות, פסקאות)
const formatBlock = (tag) => {
    document.execCommand('formatBlock', false, tag)
    editorContent.value?.focus()
    updateContent()
}

// יצירת קישור
const createLink = () => {
    const url = prompt(t('htmlEditor.enterUrl'), 'https://')
    if (url) {
        document.execCommand('createLink', false, url)
        editorContent.value?.focus()
        updateContent()
    }
}

// יישור טקסט
const alignText = (alignment) => {
    let command = 'justifyRight'
    if (alignment === 'center') command = 'justifyCenter'
    else if (alignment === 'left') command = 'justifyLeft'
    document.execCommand(command, false, null)
    editorContent.value?.focus()
    updateContent()
}

// עדכון תוכן ל-parent
const onInput = () => {
    updateContent()
}

// טיפול ב-paste
const onPaste = (event) => {
    event.preventDefault()
    const html = event.clipboardData?.getData('text/html')
    const text = event.clipboardData?.getData('text/plain')
    if (html) {
        document.execCommand('insertHTML', false, html)
    } else if (text) {
        document.execCommand('insertText', false, text)
    }
    updateContent()
}

// Shift+Enter = שורה חדשה (<br>) בלבד, ללא כפילות
const onKeyDown = (event) => {
    if (event.key === 'Enter' && event.shiftKey) {
        event.preventDefault()
        insertLineBreak()
    }
}

// הוספת <br> מדויק באמצעות Selection API
const insertLineBreak = () => {
    const sel = window.getSelection()
    if (!sel?.rangeCount) return

    const range = sel.getRangeAt(0)
    range.deleteContents()

    const br = document.createElement('br')
    range.insertNode(br)

    // הזזת הסמן אחרי ה-br
    range.setStartAfter(br)
    range.collapse(true)
    sel.removeAllRanges()
    sel.addRange(range)

    updateContent()
}
</script>

<style scoped>
.html-editor {
    width: 100%;
}

.editor-label {
    font-size: 14px;
    font-weight: 500;
    color: #616161;
}

.editor-toolbar {
    padding: 8px;
    background-color: #f5f5f5;
    border-radius: 4px;
    border: 1px solid #e0e0e0;
}

.wysiwyg-editor {
    padding: 16px;
    background-color: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    min-height: 300px;
    max-height: 500px;
    overflow-y: auto;
    text-align: start;
    font-size: 15px;
    line-height: 1.8;
    color: #333;
    outline: none;
    cursor: text;
}

.wysiwyg-editor:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.1);
}

.wysiwyg-editor:empty:before {
    content: attr(placeholder);
    color: #999;
    pointer-events: none;
}

/* סגנונות לתוכן בעורך */
.wysiwyg-editor :deep(h1) {
    font-size: 2em;
    font-weight: bold;
    margin: 0.67em 0;
    color: #1a1a1a;
}

.wysiwyg-editor :deep(h2) {
    font-size: 1.5em;
    font-weight: bold;
    margin: 0.75em 0;
    color: #2a2a2a;
}

.wysiwyg-editor :deep(h3) {
    font-size: 1.17em;
    font-weight: bold;
    margin: 0.83em 0;
    color: #3a3a3a;
}

.wysiwyg-editor :deep(p) {
    margin: 1em 0;
    line-height: 1.6;
}

.wysiwyg-editor :deep(strong),
.wysiwyg-editor :deep(b) {
    font-weight: bold;
}

.wysiwyg-editor :deep(em),
.wysiwyg-editor :deep(i) {
    font-style: italic;
}

.wysiwyg-editor :deep(ul) {
    margin: 1em 0;
    padding-inline-start: 2em;
    list-style-type: disc;
}

.wysiwyg-editor :deep(ol) {
    margin: 1em 0;
    padding-inline-start: 2em;
    list-style-type: decimal;
}

.wysiwyg-editor :deep(li) {
    margin: 0.5em 0;
    line-height: 1.6;
}

.wysiwyg-editor :deep(a) {
    color: #1976d2;
    text-decoration: none;
}

.wysiwyg-editor :deep(a:hover) {
    text-decoration: underline;
}

.wysiwyg-editor :deep(div[style*="text-align"]) {
    margin: 0.5em 0;
}

.wysiwyg-editor :deep(br) {
    display: block;
    content: "";
    margin: 0.5em 0;
}

.source-editor {
    width: 100%;
    min-height: 300px;
    max-height: 500px;
    padding: 16px;
    background-color: #1e1e1e;
    color: #d4d4d4;
    font-family: 'Courier New', Consolas, monospace;
    font-size: 13px;
    line-height: 1.6;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    resize: vertical;
    outline: none;
    box-sizing: border-box;
    direction: ltr;
    text-align: end;
}

.source-editor:focus {
    border-color: #667eea;
    box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.1);
}
</style>
