/**
 * ProfileService - ניהול נתוני פרופיל משתמש וארגון
 *
 * שמירה וטעינה של:
 * - נתוני משתמש
 * - נתוני ארגון (כולל לוגו ב-base64)
 *
 * לוגיקה:
 * - בהתחברות: שמירה ב-SQLite (Native) או localStorage (Web)
 * - בטעינת פרופיל: נסה מהשרת, אם אופליין -> מהמכשיר
 */

import { Capacitor } from "@capacitor/core";
import DatabaseService from "./DatabaseService";
import { fetchApi } from "@/plugins/axios";

class ProfileService {
  constructor() {
    this.platform = Capacitor.getPlatform();
    this.isNative = this.platform !== "web";
  }

  /**
   * שמירת נתוני משתמש וארגון במכשיר (נקרא אחרי התחברות)
   * @param {Object} userData - נתוני המשתמש מהשרת
   * @param {Object} organizationData - נתוני הארגון מהשרת (כולל logo_base64)
   * @param {string} password - סיסמא מוצפנת (SHA-256) לשמירה במכשיר לצורך התחברות אופליין
   */
  async saveUserAndOrganization(userData, organizationData, password = null) {
    try {
      if (this.isNative) {
        await DatabaseService.ensureInitialized();

        // Normalize field names so they match server, frontend, and local DB
        const cellPhoneValue =
          userData.cell_phone ??
          userData.phone_mobile ??
          userData.cellPhone ??
          null;
        const phoneValue = userData.phone ?? userData.phone_number ?? null;
        const websiteValue =
          userData.website_url ??
          userData.website ??
          userData.websiteUrl ??
          null;
        const profileImageValue =
          userData.profile_image_url ?? userData.profileImageUrl ?? null;

        // הצפנת סיסמא (SHA-256) אם קיימת
        let hashedPassword = null;
        if (password) {
          const encoder = new TextEncoder();
          const data = encoder.encode(password);
          const hashBuffer = await crypto.subtle.digest("SHA-256", data);
          const hashArray = Array.from(new Uint8Array(hashBuffer));
          hashedPassword = hashArray
            .map((b) => b.toString(16).padStart(2, "0"))
            .join("");
        }

        // שמירת משתמש (עם סיסמא מוצפנת)
        const userQuery = `
          INSERT OR REPLACE INTO users (
            id, uuid, organization_id, email, username, role,
            first_name, last_name, company_name, website_url,
            phone_mobile, phone, profile_image_url,
            language, status, last_login, password_hash,
            created_at, updated_at, deleted_at
          ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        `;

        await DatabaseService.db.run(userQuery, [
          userData.id,
          userData.uuid || null,
          userData.organization_id,
          userData.email,
          userData.username || userData.email,
          userData.role,
          userData.first_name || null,
          userData.last_name || null,
          userData.company_name || null,
          websiteValue,
          cellPhoneValue,
          phoneValue,
          profileImageValue,
          userData.language || "he",
          userData.status || "active",
          userData.last_login || null,
          hashedPassword,
          userData.created_at || new Date().toISOString(),
          userData.updated_at || new Date().toISOString(),
          userData.deleted_at || null,
        ]);

        // שמירת ארגון
        if (organizationData) {
          const orgQuery = `
            INSERT OR REPLACE INTO organizations (
              id, name, description, address, logo_base64, is_active, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
          `;

          await DatabaseService.db.run(orgQuery, [
            organizationData.id,
            organizationData.name,
            organizationData.description || null,
            organizationData.address || null,
            organizationData.logo_base64 || organizationData.logoBase64 || null,
            organizationData.is_active !== undefined
              ? organizationData.is_active
              : 1,
            organizationData.created_at || new Date().toISOString(),
            organizationData.updated_at || new Date().toISOString(),
          ]);
        }

        console.log("✅ User and organization saved to SQLite");
      } else {
        // Web: שמירה ב-localStorage (ללא סיסמא)
        localStorage.setItem("cached_user", JSON.stringify(userData));
        if (organizationData) {
          localStorage.setItem(
            "cached_organization",
            JSON.stringify(organizationData),
          );
        }
        console.log("✅ User and organization saved to localStorage");
      }
    } catch (error) {
      console.error("❌ Error saving user and organization:", error);
      throw error;
    }
  }

  /**
   * טעינת נתוני פרופיל מלאים (משתמש + ארגון)
   * @param {boolean} forceOnline - אם true, מנסה תמיד מהשרת
   * @returns {Object} { user, organization }
   */
  async loadProfile(forceOnline = false) {
    try {
      // אם אונליין ולא כפייה, נסה מהשרת
      if (navigator.onLine || forceOnline) {
        try {
          const response = await fetchApi("api/profile/view");
          if (response.status && response.data) {
            // שמור במכשיר לשימוש אופליין
            await this.saveUserAndOrganization(
              response.data.user,
              response.data.organization,
            );
            return response.data;
          }
        } catch (error) {
          console.warn(
            "Failed to load from server, falling back to local:",
            error,
          );
        }
      }

      // אופליין או שהשרת נכשל - טען מהמכשיר
      return await this.loadFromDevice();
    } catch (error) {
      console.error("❌ Error loading profile:", error);
      throw error;
    }
  }

  /**
   * טעינת נתונים מהמכשיר (SQLite או localStorage)
   */
  async loadFromDevice() {
    if (this.isNative) {
      await DatabaseService.ensureInitialized();

      // טעינת משתמש
      const userQuery = `SELECT * FROM users LIMIT 1`;
      const userResult = await DatabaseService.db.query(userQuery);
      const user =
        userResult.values && userResult.values.length > 0
          ? userResult.values[0]
          : null;

      if (!user) {
        throw new Error("No user found in local database");
      }

      // טעינת ארגון
      let organization = null;
      if (user.organization_id) {
        const orgQuery = `SELECT * FROM organizations WHERE id = ?`;
        const orgResult = await DatabaseService.db.query(orgQuery, [
          user.organization_id,
        ]);
        organization =
          orgResult.values && orgResult.values.length > 0
            ? orgResult.values[0]
            : null;
      }

      console.log("✅ Loaded profile from SQLite");
      // Alias DB columns to match frontend expectations
      if (user) {
        user.cell_phone = user.phone_mobile ?? null;
        user.website_url = user.website_url ?? null;
      }

      return { user, organization };
    } else {
      // Web: טעינה מ-localStorage
      const user = JSON.parse(localStorage.getItem("cached_user") || "null");
      const organization = JSON.parse(
        localStorage.getItem("cached_organization") || "null",
      );

      if (!user) {
        throw new Error("No user found in localStorage");
      }

      console.log("✅ Loaded profile from localStorage");
      return { user, organization };
    }
  }

  /**
   * מחיקת נתוני פרופיל מהמכשיר (בהתנתקות)
   */
  async clearProfile() {
    try {
      if (this.isNative) {
        await DatabaseService.ensureInitialized();
        await DatabaseService.db.run("DELETE FROM users");
        await DatabaseService.db.run("DELETE FROM organizations");
        console.log("✅ Profile cleared from SQLite");
      } else {
        localStorage.removeItem("cached_user");
        localStorage.removeItem("cached_organization");
        console.log("✅ Profile cleared from localStorage");
      }
    } catch (error) {
      console.error("❌ Error clearing profile:", error);
    }
  }
}

const profileService = new ProfileService();
export default profileService;
