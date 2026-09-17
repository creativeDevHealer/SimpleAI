import { t } from '@/plugins/i18n'
import { defineStore } from "pinia";
import { fetchApi } from "@/plugins/axios";
import { Capacitor } from "@capacitor/core";
import networkService from "@/services/NetworkService";

// יצירת UUID פשוט ללא תלות חיצונית
const generateUUID = () => {
  return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, function (c) {
    const r = (Math.random() * 16) | 0;
    const v = c === "x" ? r : (r & 0x3) | 0x8;
    return v.toString(16);
  });
};

export const useInspectorStore = defineStore("inspector", {
  state: () => ({
    inspectors: [],
    currentInspector: null,
    loading: false,
  }),

  getters: {
    /**
     * קבלת כל הבודקים
     */
    allInspectors: (state) => state.inspectors,

    /**
     * קבלת בודק ברירת המחדל
     */
    defaultInspector: (state) => {
      return state.inspectors.find((i) => i.is_default === 1) || null;
    },

    /**
     * בדיקה אם ניתן להוסיף בודק (מקסימום 5)
     */
    canAddInspector: (state) => {
      return state.inspectors.length < 5;
    },

    /**
     * קבלת בודק לפי UUID
     */
    getInspectorByUuid: (state) => (uuid) => {
      return state.inspectors.find((i) => i.uuid === uuid) || null;
    },
  },

  actions: {
    /**
     * טעינת כל הבודקים של המשתמש
     */
    async loadInspectors() {
      // במצב אופליין (Native) - לא שולחים בקשה לשרת
      if (Capacitor.isNativePlatform() && !networkService.isConnected()) {
        console.log(
          "[inspectorStore] Offline - skipping API call, returning cached inspectors",
        );
        return { status: true, data: this.inspectors };
      }

      this.loading = true;
      try {
        const response = await fetchApi("api/inspectors", { method: "GET" });

        if (response.status) {
          this.inspectors = response.data || [];
          return { status: true, data: this.inspectors };
        } else {
          console.error("Failed to load inspectors:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error loading inspectors:", error);
        return { status: false, message: t('inspector.loadListError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * טעינת בודק בודד
     */
    async loadInspector(uuid) {
      this.loading = true;
      try {
        const response = await fetchApi(`api/inspectors/${uuid}`, {
          method: "GET",
        });

        if (response.status) {
          this.currentInspector = response.data;
          return { status: true, data: response.data };
        } else {
          console.error("Failed to load inspector:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error loading inspector:", error);
        return { status: false, message: t('inspector.loadError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * יצירת בודק חדש
     */
    async createInspector(inspectorData) {
      if (!this.canAddInspector) {
        return {
          status: false,
          message: t('inspector.limitReached'),
        };
      }

      this.loading = true;
      try {
        // יצירת UUID
        const uuid = generateUUID();
        const data = {
          uuid,
          ...inspectorData,
          created_at: new Date().toISOString(),
        };

        const response = await fetchApi("api/inspectors", {
          method: "POST",
          data,
        });

        if (response.status) {
          // הוספה לרשימה המקומית
          this.inspectors.push(response.data);
          return { status: true, data: response.data };
        } else {
          console.error("Failed to create inspector:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error creating inspector:", error);
        return { status: false, message: t('inspector.createError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * עדכון בודק
     */
    async updateInspector(uuid, inspectorData) {
      this.loading = true;
      try {
        const data = {
          ...inspectorData,
          updated_at: new Date().toISOString(),
        };

        const response = await fetchApi(`api/inspectors/${uuid}`, {
          method: "PUT",
          data,
        });

        if (response.status) {
          // עדכון ברשימה המקומית
          const index = this.inspectors.findIndex((i) => i.uuid === uuid);
          if (index !== -1) {
            this.inspectors[index] = response.data;
          }

          // עדכון הבודק הנוכחי אם זה אותו
          if (this.currentInspector?.uuid === uuid) {
            this.currentInspector = response.data;
          }

          return { status: true, data: response.data };
        } else {
          console.error("Failed to update inspector:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error updating inspector:", error);
        return { status: false, message: t('inspector.updateError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * מחיקת בודק
     */
    async deleteInspector(uuid) {
      this.loading = true;
      try {
        const response = await fetchApi(`api/inspectors/${uuid}`, {
          method: "DELETE",
        });

        if (response.status) {
          // הסרה מהרשימה המקומית
          this.inspectors = this.inspectors.filter((i) => i.uuid !== uuid);

          // ניקוי הבודק הנוכחי אם זה אותו
          if (this.currentInspector?.uuid === uuid) {
            this.currentInspector = null;
          }

          return { status: true };
        } else {
          console.error("Failed to delete inspector:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error deleting inspector:", error);
        return { status: false, message: t('inspector.deleteError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * הגדרת בודק כברירת מחדל
     */
    async setAsDefault(uuid) {
      this.loading = true;
      try {
        const response = await fetchApi(`api/inspectors/${uuid}/set-default`, {
          method: "POST",
        });

        if (response.status) {
          // עדכון כל הבודקים - רק אחד יהיה ברירת מחדל
          this.inspectors = this.inspectors.map((inspector) => ({
            ...inspector,
            is_default: inspector.uuid === uuid ? 1 : 0,
          }));

          return { status: true };
        } else {
          console.error("Failed to set default inspector:", response.message);
          return { status: false, message: response.message };
        }
      } catch (error) {
        console.error("Error setting default inspector:", error);
        return { status: false, message: t('inspector.setDefaultError') };
      } finally {
        this.loading = false;
      }
    },

    /**
     * ניקוי State
     */
    clearInspectors() {
      this.inspectors = [];
      this.currentInspector = null;
    },
  },
});
