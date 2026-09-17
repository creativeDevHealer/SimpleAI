import { io } from "socket.io-client";
import { ref } from "vue";
import { Capacitor } from "@capacitor/core";
import { App } from "@capacitor/app";
import {
  getSocketUrl,
  isNativeApp as checkIsNativeApp,
} from "@/config/baseUrl";
import { getToken } from "@/utils/tokenStorage";

export const baseURL = getSocketUrl();
const isNativeApp = checkIsNativeApp();

// Single global socket instance
export const socket = ref(null);
export const isSocketReady = ref(false);
export const isReconnecting = ref(false);

// Store the current user_id to rejoin on reconnect
let currentUserId = null;

export async function initializeSocket() {
  const token = await getToken();
  if (!token) {
    console.warn("⚠️ [socket.js] No token found, cannot connect to WebSocket");
    return null;
  }

  if (socket.value) {
    if (socket.value.auth?.token !== token) {
      console.log("🔄 [socket.js] Updating refreshed authentication token");
      socket.value.auth = { ...socket.value.auth, token };
      socket.value.disconnect().connect();
    }
    console.log("🔌 [socket.js] Socket already initialized");
    return socket.value;
  }

  // שימוש ב-getToken() במקום localStorage ישיר —
  // עובד גם ב-Android (Capacitor Preferences) וגם ב-Web (localStorage)
  // השתמש ב-baseURL שחושב כמו ב-axios plugin
  // הסר סלאש סופי כדי למנוע '//' כאשר socket.io מתחבר ל'/socket.io/'
  const socketUrl = baseURL.replace(/\/$/, "");

  console.log(
    "🔌 [socket.js] Initializing WebSocket connection to:",
    socketUrl,
  );
  socket.value = io(socketUrl, {
    auth: { token },

    // Reconnection settings
    reconnection: true, // אפשר התחברות מחדש אוטומטית
    reconnectionAttempts: Infinity, // ניסיונות בלתי מוגבלים
    reconnectionDelay: 1000, // התחל עם 1 שנייה
    reconnectionDelayMax: 5000, // מקסימום 5 שניות בין ניסיונות

    // Transport & Timeout settings
    timeout: 20000, // timeout ל-connection
    transports: ["websocket", "polling"], // נסה WebSocket ואז polling כגיבוי
    upgrade: true, // אפשר upgrade מ-polling ל-websocket

    // Ping/Pong to keep connection alive (especially for mobile)
    pingInterval: 25000, // שלח ping כל 25 שניות
    pingTimeout: 60000, // חכה 60 שניות לתשובת pong (ארוך למובייל)

    // Force new connection on reconnect (למנוע session ישנים)
    forceNew: false, // השתמש באותו socket instance
    multiplex: true, // אפשר ריבוי חיבורים באותו transport
  });

  socket.value.on("connect", () => {
    console.log(
      "✅ [socket.js] Connected to WebSocket server - Socket ID:",
      socket.value.id,
    );
    console.log(
      "📱 [socket.js] Device reconnected and ready to receive messages",
    );
    isSocketReady.value = true;
    isReconnecting.value = false;

    // אם יש user_id שמור, הצטרף לחדר מחדש
    if (currentUserId) {
      console.log("🔄 [socket.js] Rejoining room for user:", currentUserId);
      socket.value.emit("join_room", currentUserId);
    } else {
      console.warn(
        "⚠️ [socket.js] No currentUserId saved - cannot rejoin room automatically",
      );
    }
  });

  socket.value.on("disconnect", (reason) => {
    console.log(
      "❌ [socket.js] Disconnected from WebSocket server. Reason:",
      reason,
    );
    isSocketReady.value = false;

    // אם הניתוק הוא לא בגלל logout מצד הלקוח
    if (reason !== "io client disconnect") {
      isReconnecting.value = true;
    }
  });

  socket.value.on("reconnect_attempt", (attemptNumber) => {
    console.log(`🔄 [socket.js] Reconnection attempt #${attemptNumber}`);
    isReconnecting.value = true;
  });

  socket.value.on("reconnect", (attemptNumber) => {
    console.log(`✅ [socket.js] Reconnected after ${attemptNumber} attempts`);
    isReconnecting.value = false;
    isSocketReady.value = true;
  });

  socket.value.on("reconnect_error", (error) => {
    console.error("❌ [socket.js] Reconnection error:", error.message);
  });

  socket.value.on("reconnect_failed", () => {
    console.error("❌ [socket.js] Reconnection failed after all attempts");
    isReconnecting.value = false;
  });

  socket.value.on("connect_error", (error) => {
    console.error("❌ [socket.js] WebSocket connection error:", error);
    isSocketReady.value = false;
  });

  // מאזין ל-refresh_client מהשרת
  socket.value.on("refresh_client", (data) => {
    console.log("🔄 [socket.js] Received refresh_client trigger:", data);
    // שיפור: מוסיף cache-buster ל-URL כדי להכריח טעינה מהשרת
    const currentUrl = window.location.href;
    const newUrl = currentUrl.split("?")[0];
    window.location.href = newUrl;
  });

  return socket.value;
}

// Handle app state changes (mobile only)
if (isNativeApp) {
  App.addListener("appStateChange", ({ isActive }) => {
    console.log(`📱 [socket.js] App state changed - isActive: ${isActive}`);

    if (isActive) {
      // App came to foreground - reconnect if needed
      console.log("✅ [socket.js] App returned to foreground");
      if (socket.value && !socket.value.connected) {
        console.log(
          "🔄 [socket.js] Socket disconnected, attempting reconnect...",
        );
        socket.value.connect();
      } else if (socket.value && socket.value.connected && currentUserId) {
        // Sometimes socket thinks it's connected but isn't - rejoin room
        console.log(
          "🔄 [socket.js] Ensuring room membership after app resume...",
        );
        socket.value.emit("join_room", currentUserId);
      }
    } else {
      // App went to background
      console.log(
        "⏸️ [socket.js] App moved to background - socket will disconnect naturally",
      );
    }
  });
}

export async function getSocket() {
  if (!socket.value) {
    console.log("🔌 [socket.js] Socket not initialized, initializing now...");
    return await initializeSocket();
  }
  return socket.value;
}

// שמור את ה-user_id למטרות reconnection
export function setCurrentUserId(userId) {
  console.log("💾 [socket.js] Saving user ID for reconnection:", userId);
  currentUserId = userId;
}

// נקה את ה-socket (למשל בעת logout)
export function disconnectSocket() {
  if (socket.value) {
    console.log("🔌 Disconnecting WebSocket...");
    currentUserId = null;
    socket.value.disconnect();
    socket.value = null;
    isSocketReady.value = false;
    isReconnecting.value = false;
  }
}
