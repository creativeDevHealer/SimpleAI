import { Capacitor } from "@capacitor/core";
import { Keyboard } from "@capacitor/keyboard";

export class KeyboardHandler {
  constructor() {
    this.isKeyboardVisible = false;
    this.keyboardHeight = 0;
    this.scrollTimeout = null;
    this.transformedElement = null;
    this.originalTransform = null;
    console.log("🔧 KeyboardHandler initialized");
  }

  initializeForIOS() {
    if (Capacitor.getPlatform() !== "ios") {
      return;
    }

    // ⭐ ביטול שינוי גובה אוטומטי של body ב-iOS בלבד
    // זה מונע מה-body לקבל גובה ומאפשר לנו שליטה מלאה
    try {
      Keyboard.setResizeMode({ mode: "none" });
      console.log("✅ iOS keyboard resize mode set to 'none'");
    } catch (e) {
      console.warn("⚠️ Could not set keyboard resize mode:", e);
    }

    // הוסף מאזין לסגירת מקלדת בלחיצה מחוץ לשדות
    this.setupTapToHideKeyboard();

    Keyboard.addListener("keyboardWillShow", (info) => {
      console.log("⌨️ Keyboard showing:", info.keyboardHeight);
      this.isKeyboardVisible = true;
      this.keyboardHeight = info.keyboardHeight;

      this.handleKeyboardShow();
    });

    Keyboard.addListener("keyboardWillHide", () => {
      console.log("⌨️ Keyboard hiding");
      this.isKeyboardVisible = false;
      this.keyboardHeight = 0;

      this.resetTransform();
    });

    document.addEventListener(
      "focusin",
      (e) => {
        if (
          this.isKeyboardVisible &&
          ["INPUT", "TEXTAREA"].includes(e.target.tagName)
        ) {
          this.handleKeyboardShow();
        }
      },
      true,
    );
  }

  // מציאת הקונטיינר שצריך להזיז
  findTargetContainer(inputElement) {
    // בדוק אם האינפוט נמצא בתוך פופאפ/דיאלוג
    const dialogContent = inputElement.closest(
      ".v-dialog, .v-overlay__content, .v-menu__content",
    );
    if (dialogContent) {
      console.log("🔍 Input is inside dialog/overlay");
      return dialogContent;
    }

    // אחרת, מחפש את .main-content או .page-container
    const mainContent = document.querySelector(".main-content");
    const pageContainer = document.querySelector(
      ".page-container, .page-bottom-padding, .admin-container, .guest-container",
    );

    return mainContent || pageContainer || document.body;
  }

  // הוספת האזנה לסגירת מקלדת בלחיצה על אזורים שאינם שדות קלט
  setupTapToHideKeyboard() {
    document.addEventListener(
      "touchstart",
      (e) => {
        if (!this.isKeyboardVisible) return;

        const target = e.target;

        // אם לחצו על שדה קלט, לא לסגור
        if (target.tagName === "INPUT" || target.tagName === "TEXTAREA") {
          return;
        }

        // אם לחצו בתוך v-text-field, לא לסגור
        if (target.closest(".v-field") || target.closest(".v-text-field")) {
          return;
        }

        // בכל מקרה אחר - סגור את המקלדת
        console.log("👆 Tap outside input, hiding keyboard");
        this.hideKeyboard();
      },
      { passive: true },
    );
  }

  // פונקציה לסגירת המקלדת
  hideKeyboard() {
    if (this.isKeyboardVisible && Capacitor.isNativePlatform()) {
      try {
        Keyboard.hide();
        console.log("⌨️ Keyboard hidden manually");
      } catch (e) {
        console.error("Error hiding keyboard:", e);
      }
    }
    // גם ב-web, עשה blur לאלמנט הפעיל
    if (
      document.activeElement &&
      typeof document.activeElement.blur === "function"
    ) {
      document.activeElement.blur();
    }
  }

  handleKeyboardShow() {
    if (this.scrollTimeout) clearTimeout(this.scrollTimeout);

    // דילאי קצר להמתין לעדכון viewport
    this.scrollTimeout = setTimeout(() => {
      const activeEl = document.activeElement;
      if (!activeEl || !["INPUT", "TEXTAREA"].includes(activeEl.tagName))
        return;

      const rect = activeEl.getBoundingClientRect();
      // ב-iOS עם resize:none, visualViewport.height לא משתנה כשהמקלדת עולה.
      // לכן אנחנו מחשבים את האזור הנראה כ: innerHeight - keyboardHeight
      const viewportHeight =
        this.keyboardHeight > 0
          ? window.innerHeight - this.keyboardHeight
          : window.visualViewport?.height || window.innerHeight;
      const fieldBottom = rect.bottom;
      const safetyMargin = 20;

      console.log("📊 Analysis:", {
        fieldBottom,
        viewportHeight,
        keyboardHeight: this.keyboardHeight,
      });

      // בדוק אם השדה מכוסה
      if (fieldBottom > viewportHeight - safetyMargin) {
        const overlap = fieldBottom - (viewportHeight - safetyMargin);
        const translateAmount = overlap;

        // מצא את הקונטיינר המתאים
        const targetElement = this.findTargetContainer(activeEl);
        console.log(
          "🎯 Target element:",
          targetElement.className || targetElement.tagName,
        );

        // שמור את ה-transform המקורי אם קיים
        if (!this.transformedElement) {
          this.originalTransform = targetElement.style.transform;
        }

        // החל transform
        const currentTransform = this.originalTransform || "";
        const newTransform = currentTransform
          ? `${currentTransform} translateY(-${translateAmount}px)`
          : `translateY(-${translateAmount}px)`;

        targetElement.style.transition =
          "transform 0.3s cubic-bezier(0.4, 0, 0.2, 1)";
        targetElement.style.transform = newTransform;

        this.transformedElement = targetElement;

        console.log("⬆️ Moving container up by:", translateAmount, "px");
      } else {
        console.log("✅ Field is visible");
      }
    }, 50);
  }

  resetTransform() {
    if (this.transformedElement) {
      this.transformedElement.style.transition =
        "transform 0.3s cubic-bezier(0.4, 0, 0.2, 1)";
      this.transformedElement.style.transform = this.originalTransform || "";

      console.log("⬇️ Reset transform");

      // ניקוי
      setTimeout(() => {
        if (this.transformedElement) {
          this.transformedElement.style.transition = "";
        }
        this.transformedElement = null;
        this.originalTransform = null;
      }, 300);
    }
  }

  destroy() {
    if (Capacitor.isNativePlatform()) {
      Keyboard.removeAllListeners();
    }
    this.resetTransform();
  }
}

export const keyboardHandler = new KeyboardHandler();
