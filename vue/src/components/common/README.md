# Common Components - תיעוד קומפוננטות משותפות

## ModeSelector.vue - בורר מצבים

קומפוננטה גמישה לבחירה בין מספר מצבי עבודה באמצעות כפתורים.

### דוגמאות שימוש

#### שימוש בסיסי

```vue
<script setup>
import { ref } from "vue";
import ModeSelector from "@/components/common/ModeSelector.vue";

const selectedMode = ref("edit");

const modes = [
  { value: "edit", label: "עריכה", icon: "mdi-pencil" },
  { value: "move", label: "הזזה", icon: "mdi-hand-back-right" },
];
</script>

<template>
  <ModeSelector v-model="selectedMode" :options="modes" label="מצב עבודה" />
</template>
```

#### בלי תווית (Label)

```vue
<ModeSelector v-model="mode" :options="modeOptions" />
```

#### עם Boolean Values

```vue
<script setup>
const isDrawing = ref(true);

const drawModes = [
  { value: true, label: "ציור", icon: "mdi-brush" },
  { value: false, label: "צפייה", icon: "mdi-eye" },
];
</script>

<template>
  <ModeSelector v-model="isDrawing" :options="drawModes" />
</template>
```

#### עם מספרים

```vue
<script setup>
const quality = ref(1);

const qualityLevels = [
  { value: 1, label: "נמוך", icon: "mdi-quality-low" },
  { value: 2, label: "בינוני", icon: "mdi-quality-medium" },
  { value: 3, label: "גבוה", icon: "mdi-quality-high" },
];
</script>

<template>
  <ModeSelector v-model="quality" :options="qualityLevels" label="איכות" />
</template>
```

### Props

| Prop         | Type                  | Required | Default | Description                                 |
| ------------ | --------------------- | -------- | ------- | ------------------------------------------- |
| `modelValue` | String/Number/Boolean | ✅ Yes   | -       | הערך הנוכחי שנבחר                           |
| `options`    | Array                 | ✅ Yes   | -       | מערך אופציות (חייב להכיל `value` ו-`label`) |
| `label`      | String                | ❌ No    | `''`    | כותרת מעל הבורר                             |
| `iconSize`   | String/Number         | ❌ No    | `20`    | גודל האייקונים                              |

### Options Structure

כל אופציה במערך `options` חייבת להכיל:

```js
{
  value: any,      // הערך שיוחזר (string/number/boolean)
  label: string,   // הטקסט שיוצג
  icon?: string    // אייקון אופציונלי (Vuetify icon)
}
```

### Events

| Event               | Payload | Description                 |
| ------------------- | ------- | --------------------------- |
| `update:modelValue` | `any`   | נפלט כאשר משתמש בוחר אופציה |

### Styling

הקומפוננטה משתמשת ב-Scoped Styles עם תמיכה ב-Responsive:

- **Desktop**: מציג גם אייקון וגם טקסט
- **Mobile** (< 600px): מציג רק אייקון (פרט לאופציה הפעילה)

---

## ActionButton.vue - כפתור פעולה

קומפוננטה גמישה לכפתורי פעולה המבוססת על Vuetify `v-btn` עם props נוחים.

### דוגמאות שימוש

#### שימוש בסיסי

```vue
<ActionButton
  label="שמור"
  icon="mdi-check"
  color="success"
  @click="handleSave"
/>
```

#### כפתור מלא (Block)

```vue
<ActionButton
  label="הוסף דוח"
  icon="mdi-plus"
  color="primary"
  block
  @click="addReport"
/>
```

#### עם Loading State

```vue
<script setup>
const isLoading = ref(false);

const handleSubmit = async () => {
  isLoading.value = true;
  await submitForm();
  isLoading.value = false;
};
</script>

<template>
  <ActionButton
    label="שלח"
    icon="mdi-send"
    :loading="isLoading"
    @click="handleSubmit"
  />
</template>
```

#### כפתור ביטול

```vue
<ActionButton
  label="ביטול"
  icon="mdi-close"
  color="error"
  variant="tonal"
  @click="cancel"
/>
```

#### עם Slot לתוכן מותאם אישית

```vue
<ActionButton color="primary" @click="action">
  <v-icon start>mdi-star</v-icon>
  <span>תוכן מותאם</span>
  <v-badge content="5" inline />
</ActionButton>
```

#### אייקון בצד ימין

```vue
<ActionButton
  label="הבא"
  icon="mdi-arrow-left"
  icon-position="end"
  @click="next"
/>
```

### Props

| Prop           | Type    | Default      | Options                                                  | Description             |
| -------------- | ------- | ------------ | -------------------------------------------------------- | ----------------------- |
| `label`        | String  | `''`         | -                                                        | טקסט הכפתור             |
| `icon`         | String  | `''`         | -                                                        | אייקון Vuetify (mdi-\*) |
| `iconPosition` | String  | `'start'`    | `start`, `end`                                           | מיקום האייקון           |
| `color`        | String  | `'primary'`  | Vuetify colors                                           | צבע הכפתור              |
| `variant`      | String  | `'elevated'` | `elevated`, `flat`, `tonal`, `outlined`, `text`, `plain` | סגנון הכפתור            |
| `size`         | String  | `'large'`    | `x-small`, `small`, `default`, `large`, `x-large`        | גודל הכפתור             |
| `disabled`     | Boolean | `false`      | -                                                        | כפתור מושבת             |
| `loading`      | Boolean | `false`      | -                                                        | מצב טעינה (Spinner)     |
| `block`        | Boolean | `false`      | -                                                        | תופס 100% רוחב          |
| `customClass`  | String  | `''`         | -                                                        | class CSS נוספים        |

### Events

| Event   | Payload      | Description           |
| ------- | ------------ | --------------------- |
| `click` | `MouseEvent` | נפלט בלחיצה על הכפתור |

### Color Options

צבעים נפוצים מ-Vuetify:

- `primary` - כחול (ראשי)
- `success` - ירוק (הצלחה)
- `error` - אדום (שגיאה)
- `warning` - צהוב (אזהרה)
- `info` - תכלת (מידע)
- `secondary` - משני

### Variant Options

- **elevated**: כפתור מוגבה עם צל (ברירת מחדל)
- **flat**: שטוח ללא צל
- **tonal**: עם רקע בהיר של הצבע
- **outlined**: מסגרת בלבד
- **text**: טקסט בלבד ללא רקע
- **plain**: מינימלי ביותר

### דוגמה משולבת - שורת כפתורים

```vue
<div class="action-buttons-row">
  <ActionButton
    label="ביטול"
    icon="mdi-close"
    color="error"
    variant="tonal"
    @click="cancel"
  />
  <ActionButton
    label="שמור"
    icon="mdi-check"
    color="success"
    :loading="isSaving"
    @click="save"
  />
</div>

<style scoped>
.action-buttons-row {
  display: flex;
  gap: 12px;
}

.action-buttons-row .action-btn {
  flex: 1;
}
</style>
```

---

## ColorPicker.vue - בורר צבעים

קומפוננטה מותאמת אישית לבחירת צבעים עם עיצוב נקי ומודרני.

### דוגמאות שימוש

#### שימוש בסיסי

```vue
<script setup>
import { ref } from "vue";
import ColorPicker from "@/components/common/ColorPicker.vue";

const selectedColor = ref("#ff0000");
</script>

<template>
  <ColorPicker v-model="selectedColor" label="בחר צבע" />
</template>
```

#### בלי תווית

```vue
<ColorPicker v-model="color" />
```

#### במצב ציור/טקסט

```vue
<script setup>
const drawingColor = ref("#ff0000");
const textColor = ref("#000000");
</script>

<template>
  <div class="controls-row">
    <ColorPicker v-model="drawingColor" label="צבע ציור" />
    <ColorPicker v-model="textColor" label="צבע טקסט" />
  </div>
</template>
```

### Props

| Prop         | Type   | Required | Default | Description                              |
| ------------ | ------ | -------- | ------- | ---------------------------------------- |
| `modelValue` | String | ✅ Yes   | -       | הצבע הנוכחי בפורמט HEX (למשל: `#ff0000`) |
| `label`      | String | ❌ No    | `''`    | כותרת מעל בורר הצבעים                    |

### Events

| Event               | Payload  | Description                  |
| ------------------- | -------- | ---------------------------- |
| `update:modelValue` | `string` | נפלט כאשר משתמש בוחר צבע חדש |

### תכונות עיצוב

- **עיגול צבעוני**: עיגול גדול ונקי המציג את הצבע הנבחר
- **אפקט Hover**: הגדלה והצללה בעת ריחוף
- **אפקט Ripple**: אנימציה חלקה בלחיצה
- **הצגת ערך**: קוד HEX של הצבע מוצג לצד העיגול
- **Responsive**: מתאים למסכים קטנים

### עיצוב מובנה

הקומפוננטה כולל:

- עיגול צבעוני בגודל 48px (42px במובייל)
- מסגרת לבנה סביב העיגול
- הצללה רכה
- רקע אפור בהיר עם מעבר לרקע לבן ב-hover
- מסגרת כחולה ב-hover
- אנימציית ripple בלחיצה

### דוגמה מלאה - עורך תמונות

```vue
<script setup>
import { ref } from "vue";
import ColorPicker from "@/components/common/ColorPicker.vue";

const drawingColor = ref("#ff0000");
const brushSize = ref(5);
</script>

<template>
  <div class="draw-controls">
    <div class="control-group">
      <ColorPicker v-model="drawingColor" label="צבע" />
    </div>
    <div class="control-group">
      <label>עובי קו: {{ brushSize }}px</label>
      <v-slider v-model="brushSize" :min="1" :max="50" />
    </div>
  </div>
</template>

<style scoped>
.draw-controls {
  display: flex;
  gap: 16px;
}

.control-group {
  flex: 1;
}
</style>
```

---

## Best Practices

### ModeSelector

- השתמש ב-`Boolean` למצבים דו-ערכיים (on/off)
- השתמש ב-`String` למצבים מורכבים יותר
- הוסף אייקונים לחוויית משתמש טובה יותר
- שמור על מספר אופציות סביר (2-4)

### ActionButton

- השתמש ב-`variant="tonal"` לכפתורי ביטול
- השתמש ב-`loading` במקום `disabled` בעת שמירה
- השתמש ב-`block` במובייל לכפתורים מרכזיים
- הוסף אייקונים לבהירות (mdi-check, mdi-close וכו')

### Accessibility

שתי הקומפוננטות תומכות ב:

- **RTL**: עברית ואנגלית
- **Keyboard Navigation**: ניתן לנווט עם Tab/Enter
- **Screen Readers**: תגיות ARIA אוטומטיות מ-Vuetify
