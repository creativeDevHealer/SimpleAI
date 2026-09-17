import { Capacitor } from "@capacitor/core";
import { Network } from "@capacitor/network";

/**
 * NetworkService - ניהול מצב חיבור לרשת
 *
 * תפקידים:
 * - זיהוי מצב חיבור (Online/Offline)
 * - האזנה לשינויים במצב הרשת
 * - הפעלת פעולות סנכרון כשהרשת חוזרת
 */
class NetworkService {
  constructor() {
    this.isOnline = true;
    this.listeners = [];
    this.initialized = false;
  }

  /**
   * אתחול השירות
   */
  async initialize() {
    if (this.initialized) return;

    try {
      if (Capacitor.isNativePlatform()) {
        // מובייל - שימוש ב-Capacitor Network API
        const status = await Network.getStatus();
        this.isOnline = status.connected;

        // האזנה לשינויים במצב הרשת
        Network.addListener("networkStatusChange", (status) => {
          const wasOnline = this.isOnline;
          this.isOnline = status.connected;

          console.log(
            `Network status changed: ${
              status.connected ? "Online" : "Offline"
            }`,
          );

          // קריאה ל-listeners
          this.notifyListeners(status.connected, wasOnline);
        });
      } else {
        // Web - שימוש ב-Navigator API
        this.isOnline = navigator.onLine;

        window.addEventListener("online", () => {
          const wasOnline = this.isOnline;
          this.isOnline = true;
          console.log("Network status changed: Online");
          this.notifyListeners(true, wasOnline);
        });

        window.addEventListener("offline", () => {
          const wasOnline = this.isOnline;
          this.isOnline = false;
          console.log("Network status changed: Offline");
          this.notifyListeners(false, wasOnline);
        });
      }

      this.initialized = true;
      console.log(
        `NetworkService initialized. Status: ${
          this.isOnline ? "Online" : "Offline"
        }`,
      );
    } catch (error) {
      console.error("Error initializing NetworkService:", error);
    }
  }

  /**
   * קבלת מצב הרשת הנוכחי
   */
  getStatus() {
    return this.isOnline;
  }

  /**
   * בדיקה אם יש חיבור לרשת
   */
  isConnected() {
    return this.isOnline;
  }

  /**
   * רישום listener לשינויים במצב הרשת
   * @param {Function} callback - פונקציה שתקבל (isOnline, wasOnline)
   */
  addListener(callback) {
    if (typeof callback === "function") {
      this.listeners.push(callback);
    }
  }

  /**
   * הסרת listener
   */
  removeListener(callback) {
    const index = this.listeners.indexOf(callback);
    if (index > -1) {
      this.listeners.splice(index, 1);
    }
  }

  /**
   * סימולציית מצב רשת לדיבאג (DEV בלבד)
   * מאפשר לדמות מעבר בין online/offline ידנית בסימולטור
   */
  simulate(forcedOnline) {
    const wasOnline = this.isOnline;
    if (forcedOnline === wasOnline) return;
    this.isOnline = forcedOnline;
    console.log(
      `[NetworkService] 🔧 Simulated: ${forcedOnline ? "Online" : "Offline"}`,
    );
    this.notifyListeners(forcedOnline, wasOnline);
  }

  /**
   * הודעה לכל ה-listeners על שינוי במצב הרשת
   */
  notifyListeners(isOnline, wasOnline) {
    this.listeners.forEach((callback) => {
      try {
        callback(isOnline, wasOnline);
      } catch (error) {
        console.error("Error in network listener:", error);
      }
    });
  }

  /**
   * המתנה עד שהרשת תהיה זמינה
   */
  async waitForConnection(timeout = 30000) {
    if (this.isOnline) return true;

    return new Promise((resolve) => {
      const timeoutId = setTimeout(() => {
        this.removeListener(listener);
        resolve(false);
      }, timeout);

      const listener = (isOnline) => {
        if (isOnline) {
          clearTimeout(timeoutId);
          this.removeListener(listener);
          resolve(true);
        }
      };

      this.addListener(listener);
    });
  }

  /**
   * ניקוי משאבים
   */
  async cleanup() {
    this.listeners = [];
    this.initialized = false;
  }
}

// יצירת instance יחיד (Singleton)
const networkService = new NetworkService();

export default networkService;
