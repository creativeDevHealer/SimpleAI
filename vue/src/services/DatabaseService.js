import { t } from '@/plugins/i18n'
import {
  CapacitorSQLite,
  SQLiteConnection,
  SQLiteDBConnection,
} from "@capacitor-community/sqlite";
import { Capacitor } from "@capacitor/core";

/**
 * DatabaseService - שירות מרכזי לניהול SQLite מקומי
 *
 * מאפיינים:
 * - Offline First - עובד ללא חיבור אינטרנט
 * - Prepared Statements למניעת SQL Injection
 * - Transactions לביצועים מיטביים
 * - Versioning & Migrations
 * - Sync Mechanism עם שרת
 */
class DatabaseService {
  constructor() {
    this.sqlite = null;
    this.db = null;
    this.dbName = "simpleai_db";
    this.dbVersion = 34; // v34: capture location on issue images
    this.isInitialized = false;
    this.platform = Capacitor.getPlatform();
    this._initPromise = null; // Lock to prevent race conditions
    this._writeQueue = Promise.resolve(); // Serializes all write operations to prevent SQLITE_BUSY (rc: 5)
  }

  /**
   * מריץ פקודת write דרך תור סידורי למניעת database is locked
   * @param {Function} fn - async function that performs the write
   */
  _enqueue(fn) {
    const next = this._writeQueue.then(() => fn());
    this._writeQueue = next.catch(() => {}); // מניעת rejection שבוקע לתור הבא
    return next;
  }

  /**
   * db.run מאובטח דרך התור - משמש לכל writes מחוץ ל-DatabaseService
   */
  safeRun(sql, params) {
    return this._enqueue(() => this.db.run(sql, params));
  }

  /**
   * מריץ מספר פקודות write כ-transaction native יחיד דרך תור הכתיבות.
   */
  safeTransaction(tasks) {
    return this._enqueue(() => this.db.executeTransaction(tasks));
  }

  /**
   * db.query מאובטח (reads בדרך כלל בטוחים, אבל עוברים דרך התור ב-journal mode)
   */
  safeQuery(sql, params) {
    return this.db.query(sql, params);
  }

  /**
   * אתחול החיבור ל-Database
   */
  async initialize() {
    if (this.isInitialized) {
      console.log("Database already initialized");
      return;
    }

    // Prevent concurrent initialization - reuse the same promise
    if (this._initPromise) {
      console.log("[DB Init] Waiting for existing initialization...");
      return this._initPromise;
    }

    this._initPromise = this._doInitialize();
    try {
      await this._initPromise;
    } finally {
      this._initPromise = null;
    }
  }

  /**
   * Internal initialization logic
   */
  async _doInitialize() {
    try {
      console.log(`Initializing database on platform: ${this.platform}`);

      // רק על מובייל - לא עובד על web
      if (this.platform !== "web") {
        try {
          this.sqlite = new SQLiteConnection(CapacitorSQLite);

          // בדיקה אם DB כבר קיים
          const ret = await this.sqlite.checkConnectionsConsistency();
          const isConn = (await this.sqlite.isConnection(this.dbName, false))
            .result;

          if (ret.result && isConn) {
            this.db = await this.sqlite.retrieveConnection(this.dbName, false);
          } else {
            this.db = await this.sqlite.createConnection(
              this.dbName,
              false,
              "no-encryption",
              this.dbVersion,
              false,
            );
          }

          await this.db.open();
          // WAL mode: מאפשר reads מקביים לwrites ומפחית SQLITE_BUSY משמעותית
          // מוחבאים ב-try נפרד כדי שכשל ב-PRAGMA לא יעצור את יצירת הטבלאות
          try {
            await this.db.execute("PRAGMA journal_mode=WAL;");
            console.log("[DB Init] ✅ WAL mode enabled");
          } catch (e) {
            console.warn(
              "[DB Init] PRAGMA journal_mode=WAL failed (non-fatal):",
              e.message,
            );
          }
          try {
            await this.db.execute("PRAGMA busy_timeout=5000;");
          } catch (e) {
            console.warn(
              "[DB Init] PRAGMA busy_timeout failed (non-fatal):",
              e.message,
            );
          }
          console.log("[DB Init] ✅ DB opened");

          // הדפסת נתיב ה-DB על iOS לצורכי דיבאג
          if (this.platform === "ios") {
            try {
              const urlResult = await CapacitorSQLite.getUrl({
                database: this.dbName,
                readonly: false,
              });
              console.log("[DB Init] 📂 iOS DB path:", urlResult.url);
            } catch (e) {
              console.warn("[DB Init] Could not get iOS DB path:", e.message);
            }
          }

          await this.createTables();
          console.log("[DB Init] ✅ Tables created/verified");
          await this.runMigrations();
          console.log("[DB Init] ✅ Migrations done");
          await this.validateSchema();
          console.log("[DB Init] ✅ Schema validated");

          this.isInitialized = true;
          console.log("Database initialized successfully");
        } catch (sqliteError) {
          console.warn(
            "SQLite initialization failed, using web fallback:",
            sqliteError.message,
          );
          // Fallback to web mode (localStorage)
          this.platform = "web";
          this.isInitialized = true;
        }
      } else {
        console.warn(
          "SQLite not available on web platform - using fallback storage",
        );
        // אפשרות להשתמש ב-LocalStorage או IndexedDB כ-fallback
        this.isInitialized = true;
      }
    } catch (error) {
      console.error("Error initializing database:", error);
      // אל תזרוק שגיאה - פשוט עבור ל-fallback
      console.warn("Falling back to web storage mode");
      this.platform = "web";
      this.isInitialized = true;
    }
  }

  /**
   * אימות ותיקון schema קריטי - רץ בכל אתחול
   * מבטיח שטבלאות קריטיות תמיד במבנה הנכון
   */
  async validateSchema() {
    if (this.platform === "web") return;

    console.log("[DB] Validating schema...");

    try {
      // --- users table ---
      const usersInfo = await this.db.query("PRAGMA table_info(users)");
      const usersColumns = (usersInfo.values || []).map(
        (col) => col.name ?? col[1],
      );

      if (!usersColumns.includes("id")) {
        console.warn("[DB] ⚠️ users table missing 'id' column - recreating...");
        await this.db.execute("DROP TABLE IF EXISTS users");
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY,
            uuid TEXT,
            organization_id INTEGER,
            email TEXT UNIQUE NOT NULL,
            username TEXT,
            password_hash TEXT,
            role TEXT,
            first_name TEXT,
            last_name TEXT,
            company_name TEXT,
            website_url TEXT,
            phone_mobile TEXT,
            phone TEXT,
            profile_image_url TEXT,
            language TEXT,
            status TEXT,
            last_login TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        console.log("[DB] ✅ users table recreated with correct schema");
      }

      // --- reports table: show_inspector_details ---
      const reportsInfo = await this.db.query("PRAGMA table_info(reports)");
      const reportsCols = (reportsInfo.values || []).map(
        (col) => col.name ?? col[1],
      );

      if (!reportsCols.includes("show_inspector_details")) {
        await this.db.execute(
          "ALTER TABLE reports ADD COLUMN show_inspector_details INTEGER DEFAULT 1",
        );
        console.log("[DB] ✅ Added show_inspector_details to reports");
      }

      // --- reports table: is_downloaded (slim sync / on-demand download) ---
      if (!reportsCols.includes("is_downloaded")) {
        await this.db.execute(
          "ALTER TABLE reports ADD COLUMN is_downloaded INTEGER DEFAULT 0",
        );
        // Backfill: any report that already has issues on this device is considered downloaded
        await this.db.execute(
          "UPDATE reports SET is_downloaded = 1 WHERE uuid IN (SELECT DISTINCT report_uuid FROM issues)",
        );
        console.log("[DB] ✅ Added is_downloaded to reports (with backfill)");
      }

      // --- tags table: ensure exists with all required columns ---
      const tagsInfo = await this.db.query("PRAGMA table_info(tags)");
      const tagsCols = (tagsInfo.values || []).map((col) => col.name ?? col[1]);

      if (tagsCols.length === 0) {
        console.warn("[DB] ⚠️ tags table missing - recreating...");
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            issue_name TEXT,
            category_name TEXT,
            area_name TEXT,
            defect_text TEXT,
            recommendation_text TEXT,
            custom_standard_text TEXT,
            is_active INTEGER DEFAULT 1,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_tags_synced ON tags(synced)",
        );
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_tags_active ON tags(is_active)",
        );
        console.log("[DB] ✅ tags table recreated with correct schema");
      } else {
        // וידוא עמודות חסרות (issue_name, category_name, area_name)
        if (!tagsCols.includes("issue_name")) {
          await this.db.execute("ALTER TABLE tags ADD COLUMN issue_name TEXT");
          console.log("[DB] ✅ Added issue_name to tags");
        }
        if (!tagsCols.includes("category_name")) {
          await this.db.execute(
            "ALTER TABLE tags ADD COLUMN category_name TEXT",
          );
          console.log("[DB] ✅ Added category_name to tags");
        }
        if (!tagsCols.includes("area_name")) {
          await this.db.execute("ALTER TABLE tags ADD COLUMN area_name TEXT");
          console.log("[DB] ✅ Added area_name to tags");
        }
      }

      // --- organizations table: ensure address column exists ---
      const orgsInfo = await this.db.query("PRAGMA table_info(organizations)");
      const orgsCols = (orgsInfo.values || []).map((col) => col.name ?? col[1]);
      if (orgsCols.length > 0 && !orgsCols.includes("address")) {
        await this.db.execute(
          "ALTER TABLE organizations ADD COLUMN address TEXT",
        );
        console.log("[DB] ✅ Added address to organizations");
      }

      // --- areas table: ensure exists ---
      const areasInfo = await this.db.query("PRAGMA table_info(areas)");
      const areasCols = (areasInfo.values || []).map(
        (col) => col.name ?? col[1],
      );
      if (areasCols.length === 0) {
        console.warn("[DB] ⚠️ areas table missing - creating...");
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS areas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            icon TEXT,
            color TEXT,
            is_active INTEGER DEFAULT 1,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_areas_synced ON areas(synced)",
        );
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_areas_active ON areas(is_active)",
        );
        console.log("[DB] ✅ areas table created");
      }

      console.log("[DB] ✅ Schema validation complete");
    } catch (error) {
      console.error("[DB] ❌ Schema validation error:", error);
    }
  }

  /**
   * יצירת הטבלאות הבסיסיות
   */
  async createTables() {
    if (this.platform === "web") return;

    const queries = [
      // טבלת Reports
      `CREATE TABLE IF NOT EXISTS reports (
        uuid TEXT PRIMARY KEY NOT NULL,
        user_id TEXT,
        organization_id TEXT,
        title TEXT NOT NULL,
        file_name TEXT NOT NULL,
        client_name TEXT,
        claim_number TEXT,
        phone TEXT,
        purpose TEXT,
        address TEXT,
        visit_date TEXT,
        revisit_date TEXT,
        editor_name TEXT,
        inspector_name TEXT,
        include_testimony INTEGER DEFAULT 0,
        testimony_text TEXT,
        structure_description TEXT,
        structure_image TEXT,
        documents_reviewed TEXT,
        notes TEXT,
        conclusions TEXT,
        client_signature TEXT,
        status TEXT DEFAULT 'draft',
        has_current_user_pdf INTEGER DEFAULT 0,
        current_user_pdf_record_uuid TEXT,
        current_user_pdf_share_url TEXT,
        synced INTEGER DEFAULT 0,
        is_downloaded INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת Users (cache מקומי - מתעדכן רק בהתחברות)
      `CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY,
        uuid TEXT,
        organization_id INTEGER,
        email TEXT UNIQUE NOT NULL,
        username TEXT,
        password_hash TEXT,
        role TEXT,
        first_name TEXT,
        last_name TEXT,
        company_name TEXT,
        website_url TEXT,
        phone_mobile TEXT,
        phone TEXT,
        profile_image_url TEXT,
        language TEXT,
        status TEXT,
        last_login TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת Organizations (cache מקומי - מתעדכן רק בהתחברות)
      `CREATE TABLE IF NOT EXISTS organizations (
        id INTEGER PRIMARY KEY,
        name TEXT NOT NULL,
        description TEXT,
        address TEXT,
        logo_base64 TEXT,
        is_active INTEGER DEFAULT 1,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )`,

      // טבלת Settings
      `CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY NOT NULL,
        value TEXT,
        synced INTEGER DEFAULT 0,
        updated_at TEXT NOT NULL
      )`,

      // טבלת Folders - תיקיות ברמת משתמש (לא מסונכרנות לשרת)
      `CREATE TABLE IF NOT EXISTS folders (
        uuid TEXT PRIMARY KEY NOT NULL,
        user_id TEXT NOT NULL,
        name TEXT NOT NULL,
        icon TEXT NOT NULL DEFAULT 'folder',
        is_default INTEGER DEFAULT 0,
        parent_uuid TEXT,
        sort_order INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת קישור בין דוחות לתיקיות
      `CREATE TABLE IF NOT EXISTS report_folders (
        report_uuid TEXT NOT NULL,
        folder_uuid TEXT NOT NULL,
        created_at TEXT NOT NULL,
        PRIMARY KEY (report_uuid, folder_uuid)
      )`,

      `CREATE TABLE IF NOT EXISTS organization_folders (
        uuid TEXT PRIMARY KEY NOT NULL,
        organization_id TEXT NOT NULL,
        name TEXT NOT NULL,
        icon TEXT NOT NULL DEFAULT 'folder',
        parent_uuid TEXT,
        sort_order INTEGER DEFAULT 0,
        is_default INTEGER DEFAULT 0,
        created_by TEXT,
        updated_by TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      `CREATE TABLE IF NOT EXISTS folder_assignments (
        organization_id TEXT NOT NULL,
        user_id TEXT NOT NULL,
        document_type TEXT NOT NULL,
        document_uuid TEXT NOT NULL,
        folder_uuid TEXT,
        updated_at TEXT NOT NULL,
        PRIMARY KEY (organization_id, user_id, document_type, document_uuid)
      )`,

      `CREATE TABLE IF NOT EXISTS folder_pending_operations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        operation_uuid TEXT UNIQUE NOT NULL,
        organization_id TEXT NOT NULL,
        action TEXT NOT NULL,
        payload TEXT NOT NULL,
        status TEXT DEFAULT 'pending',
        attempts INTEGER DEFAULT 0,
        last_error TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )`,

      `CREATE TABLE IF NOT EXISTS folder_sync_state (
        organization_id TEXT NOT NULL,
        user_id TEXT NOT NULL,
        status TEXT DEFAULT 'pending',
        latest_revision INTEGER DEFAULT 0,
        min_revision INTEGER DEFAULT 0,
        initialized_at TEXT,
        updated_at TEXT NOT NULL,
        PRIMARY KEY (organization_id, user_id)
      )`,

      // טבלת Sync Queue - עבור פעולות שממתינות לסנכרון
      `CREATE TABLE IF NOT EXISTS sync_queue (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        table_name TEXT NOT NULL,
        record_uuid TEXT NOT NULL,
        operation TEXT NOT NULL,
        data TEXT,
        attempts INTEGER DEFAULT 0,
        created_at TEXT NOT NULL
      )`,

      // טבלת קטגוריות גלובליות (לבחירה - ניהול אדמין)
      `CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        icon TEXT,
        color TEXT,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת "הקטגוריות שלי" - קטגוריות אישיות של המשתמש (לא מסונכרנות)
      `CREATE TABLE IF NOT EXISTS my_categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        user_id TEXT NOT NULL,
        name TEXT NOT NULL,
        description TEXT,
        icon TEXT,
        color TEXT,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תקנים גלובליים (מהאדמין - לשימוש אופליין)
      `CREATE TABLE IF NOT EXISTS global_standards (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        description TEXT,
        standard_image TEXT NOT NULL,
        category_uuid TEXT,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת קטגוריות תקנים (מהאדמין - לשימוש אירגון התקנים)
      `CREATE TABLE IF NOT EXISTS standard_categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תגיות (מהאדמין - לשימוש מילוי מהיר של תקלות)
      `CREATE TABLE IF NOT EXISTS tags (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        issue_name TEXT,
        category_name TEXT,
        area_name TEXT,
        defect_text TEXT,
        recommendation_text TEXT,
        custom_standard_text TEXT,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת אזורים גלובאליים (לבחירה - ניהול אדמין)
      `CREATE TABLE IF NOT EXISTS areas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        icon TEXT,
        color TEXT,
        is_active INTEGER DEFAULT 1,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת קטגוריות משויכות לדוח
      `CREATE TABLE IF NOT EXISTS report_categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        report_uuid TEXT NOT NULL,
        name TEXT NOT NULL,
        icon TEXT,
        color TEXT,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תקלות דוחות
      `CREATE TABLE IF NOT EXISTS issues (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        report_uuid TEXT NOT NULL,
        category_uuid TEXT NOT NULL,
        issue_number TEXT,
        name TEXT NOT NULL,
        recommendation TEXT,
        location TEXT,
        custom_standard TEXT,
        has_cost INTEGER DEFAULT 0,
        price_per_unit REAL DEFAULT 0,
        quantity REAL DEFAULT 1,
        unit TEXT DEFAULT 'יחידה',
        status TEXT DEFAULT 'not-handled',
        control_status TEXT DEFAULT 'not-display',
        assigned_user_id INTEGER,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת ליקויים בתקלות דוחות
      `CREATE TABLE IF NOT EXISTS defects (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        issue_uuid TEXT NOT NULL,
        defect_number TEXT,
        description TEXT NOT NULL,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תקנים של תקלות דוחות
      `CREATE TABLE IF NOT EXISTS issue_standards (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        issue_uuid TEXT NOT NULL,
        standard_uuid TEXT,
        standard_image TEXT,
        image_path TEXT,
        description TEXT,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תמונות של תקלות דוחות
      `CREATE TABLE IF NOT EXISTS issue_images (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        issue_uuid TEXT NOT NULL,
        image_path TEXT,
        image_type TEXT DEFAULT 'photo',
        type TEXT DEFAULT 'issue_image',
        description TEXT,
        is_edited INTEGER DEFAULT 0,
        original_path TEXT,
        captured_lat REAL,
        captured_lng REAL,
        captured_at TEXT,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת דוחות תגובה
      `CREATE TABLE IF NOT EXISTS response_reports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        user_id TEXT NOT NULL,
        title TEXT NOT NULL,
        file_name TEXT,
        client_name TEXT,
        phone TEXT,
        purpose TEXT,
        address TEXT,
        visit_date TEXT,
        revisit_date TEXT,
        editor_name TEXT,
        inspector_name TEXT,
        show_inspector_details INTEGER DEFAULT 0,
        include_testimony INTEGER DEFAULT 0,
        testimony_text TEXT,
        structure_description TEXT,
        structure_image TEXT,
        documents_reviewed TEXT,
        notes TEXT,
        client_signature TEXT,
        original_pdf_path TEXT,
        mode TEXT DEFAULT 'ai',
        status TEXT DEFAULT 'draft',
        claims_count INTEGER DEFAULT 0,
        numbering_enabled INTEGER DEFAULT 1,
        folder_uuid TEXT,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת טענות דוחות תגובה
      `CREATE TABLE IF NOT EXISTS response_claims (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        response_report_id INTEGER,
        response_report_uuid TEXT NOT NULL,
        type TEXT DEFAULT 'text',
        content_text TEXT,
        content_image_path TEXT,
        response_text TEXT,
        custom_standard TEXT,
        display_order INTEGER DEFAULT 0,
        status TEXT DEFAULT 'pending',
        has_cost INTEGER DEFAULT 0,
        price_per_unit REAL DEFAULT 0,
        quantity REAL DEFAULT 1,
        unit TEXT DEFAULT 'יחידה',
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תקנים לטענות דוחות תגובה
      `CREATE TABLE IF NOT EXISTS response_claim_standards (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        claim_uuid TEXT NOT NULL,
        standard_uuid TEXT,
        standard_image TEXT,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת תמונות תגובה לטענות
      `CREATE TABLE IF NOT EXISTS response_claim_images (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        uuid TEXT UNIQUE NOT NULL,
        response_claim_id INTEGER,
        response_claim_uuid TEXT NOT NULL,
        image_path TEXT NOT NULL,
        caption TEXT,
        display_order INTEGER DEFAULT 0,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת יומני עבודה
      `CREATE TABLE IF NOT EXISTS work_logs (
        uuid TEXT PRIMARY KEY NOT NULL,
        user_id TEXT,
        organization_id TEXT,
        project_name TEXT,
        file_name TEXT,
        log_date TEXT,
        serial_number TEXT,
        address TEXT,
        weather TEXT,
        work_hours TEXT,
        project_manager TEXT,
        site_manager TEXT,
        additional_roles TEXT,
        author_name TEXT,
        receiver_signature TEXT,
        equipment_materials TEXT,
        status TEXT DEFAULT 'draft',
        folder_uuid TEXT,
        synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        deleted_at TEXT
      )`,

      // טבלת עובדים ביומן עבודה
      `CREATE TABLE IF NOT EXISTS work_log_workers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        work_log_uuid TEXT NOT NULL,
        contractor_name TEXT,
        workers_count INTEGER,
        work_location TEXT,
        work_description TEXT,
        sort_order INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )`,

      // טבלת הערות ביומן עבודה
      `CREATE TABLE IF NOT EXISTS work_log_notes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        work_log_uuid TEXT NOT NULL,
        note_type TEXT,
        description TEXT,
        image_path TEXT,
        sort_order INTEGER DEFAULT 0,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )`,

      // אינדקסים לשיפור ביצועים
      `CREATE INDEX IF NOT EXISTS idx_reports_synced ON reports(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_reports_user ON reports(user_id)`,
      `CREATE INDEX IF NOT EXISTS idx_reports_status ON reports(status)`,
      `CREATE INDEX IF NOT EXISTS idx_users_email ON users(email)`,
      `CREATE INDEX IF NOT EXISTS idx_folders_user ON folders(user_id)`,
      `CREATE INDEX IF NOT EXISTS idx_folders_default ON folders(is_default)`,
      `CREATE INDEX IF NOT EXISTS idx_report_folders_report ON report_folders(report_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_report_folders_folder ON report_folders(folder_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_organization_folders_parent ON organization_folders(organization_id, parent_uuid, sort_order)`,
      `CREATE INDEX IF NOT EXISTS idx_organization_folders_active ON organization_folders(organization_id, deleted_at)`,
      `CREATE INDEX IF NOT EXISTS idx_folder_assignments_folder ON folder_assignments(organization_id, user_id, folder_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_folder_pending_operations_status ON folder_pending_operations(organization_id, status, id)`,
      `CREATE INDEX IF NOT EXISTS idx_sync_queue_synced ON sync_queue(table_name, record_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_categories_synced ON categories(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_categories_active ON categories(is_active)`,
      `CREATE INDEX IF NOT EXISTS idx_my_categories_user ON my_categories(user_id)`,
      `CREATE INDEX IF NOT EXISTS idx_my_categories_active ON my_categories(is_active)`,
      `CREATE INDEX IF NOT EXISTS idx_global_standards_synced ON global_standards(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_global_standards_category ON global_standards(category_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_global_standards_active ON global_standards(is_active)`,
      `CREATE INDEX IF NOT EXISTS idx_tags_synced ON tags(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_tags_active ON tags(is_active)`,
      `CREATE INDEX IF NOT EXISTS idx_issues_report ON issues(report_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_issues_category ON issues(category_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_issues_synced ON issues(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_defects_issue ON defects(issue_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_defects_synced ON defects(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_standards_issue ON issue_standards(issue_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_standards_synced ON issue_standards(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_images_issue ON issue_images(issue_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_images_synced ON issue_images(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_response_reports_user ON response_reports(user_id)`,
      `CREATE INDEX IF NOT EXISTS idx_response_reports_folder ON response_reports(folder_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_response_reports_synced ON response_reports(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claims_report ON response_claims(response_report_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claims_synced ON response_claims(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claim_images_claim ON response_claim_images(response_claim_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claim_images_synced ON response_claim_images(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claim_standards_claim ON response_claim_standards(claim_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_response_claim_standards_synced ON response_claim_standards(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_work_logs_user ON work_logs(user_id)`,
      `CREATE INDEX IF NOT EXISTS idx_work_logs_synced ON work_logs(synced)`,
      `CREATE INDEX IF NOT EXISTS idx_work_logs_status ON work_logs(status)`,
      `CREATE INDEX IF NOT EXISTS idx_work_log_workers_log ON work_log_workers(work_log_uuid)`,
      `CREATE INDEX IF NOT EXISTS idx_work_log_notes_log ON work_log_notes(work_log_uuid)`,
    ];

    try {
      for (const query of queries) {
        await this.db.execute(query);
      }
      console.log("Tables created successfully");
    } catch (error) {
      console.error("Error creating tables:", error);
      throw new Error(`Table creation failed: ${error.message}`);
    }
  }

  /**
   * הרצת Migrations בהתאם לגרסה
   */
  async runMigrations() {
    if (this.platform === "web") return;

    try {
      // קבלת גרסה נוכחית
      const versionQuery = `SELECT value FROM settings WHERE key = 'db_version'`;
      const result = await this.db.query(versionQuery);

      let currentVersion = 0;
      if (result.values && result.values.length > 0) {
        // Handle both object format {value: "8"} and array format ["8"]
        const row = result.values[0];
        const versionValue = row.value ?? row[0];
        currentVersion = parseInt(versionValue) || 0;
        console.log(
          `[DB] Raw version row:`,
          JSON.stringify(row),
          `-> parsed: ${currentVersion}`,
        );
      }

      console.log(
        `Current DB version: ${currentVersion}, Target version: ${this.dbVersion}`,
      );

      // הרצת migrations לפי הצורך
      if (currentVersion < this.dbVersion) {
        await this.runMigrationScripts(currentVersion, this.dbVersion);

        // עדכון גרסה
        await this.db.run(
          `INSERT OR REPLACE INTO settings (key, value, synced, updated_at) VALUES (?, ?, ?, ?)`,
          [
            "db_version",
            this.dbVersion.toString(),
            1,
            new Date().toISOString(),
          ],
        );
      }
    } catch (error) {
      console.error("Error running migrations:", error);
      // אם זו התקנה ראשונה, נשמור את הגרסה
      if (error.message.includes("no such table")) {
        await this.db.run(
          `INSERT INTO settings (key, value, synced, updated_at) VALUES (?, ?, ?, ?)`,
          [
            "db_version",
            this.dbVersion.toString(),
            1,
            new Date().toISOString(),
          ],
        );
      }
    }
  }

  /**
   * הרצת סקריפטים של migrations
   */
  async runMigrationScripts(fromVersion, toVersion) {
    console.log(
      `Running migrations from version ${fromVersion} to ${toVersion}`,
    );

    // Migration to version 2: Add description and color columns to my_categories
    if (fromVersion < 2) {
      console.log(
        "[Migration v2] Adding description and color to my_categories...",
      );
      try {
        // בדיקה אם העמודות כבר קיימות (למניעת שגיאה אם כן)
        const tableInfo = await this.db.query(
          "PRAGMA table_info(my_categories)",
        );
        const columns = (tableInfo.values || []).map((col) => col.name);

        if (!columns.includes("description")) {
          await this.db.execute(
            "ALTER TABLE my_categories ADD COLUMN description TEXT",
          );
          console.log("[Migration v2] Added description column");
        }

        if (!columns.includes("color")) {
          await this.db.execute(
            "ALTER TABLE my_categories ADD COLUMN color TEXT",
          );
          console.log("[Migration v2] Added color column");
        }

        if (!columns.includes("synced")) {
          await this.db.execute(
            "ALTER TABLE my_categories ADD COLUMN synced INTEGER DEFAULT 0",
          );
          console.log("[Migration v2] Added synced column");
        }

        console.log("[Migration v2] Completed successfully");
      } catch (error) {
        console.error("[Migration v2] Error:", error);
        // אם הטבלה לא קיימת, היא תיווצר עם העמודות החדשות
      }
    }

    // Migration to version 3: Add color column to categories and report_categories
    if (fromVersion < 3) {
      console.log(
        "[Migration v3] Adding color to categories and report_categories...",
      );
      try {
        // בדיקה והוספה לטבלת categories
        const categoriesInfo = await this.db.query(
          "PRAGMA table_info(categories)",
        );
        const categoriesColumns = (categoriesInfo.values || []).map(
          (col) => col.name,
        );

        if (!categoriesColumns.includes("color")) {
          await this.db.execute("ALTER TABLE categories ADD COLUMN color TEXT");
          console.log("[Migration v3] Added color column to categories");
        }

        // בדיקה והוספה לטבלת report_categories
        const reportCategoriesInfo = await this.db.query(
          "PRAGMA table_info(report_categories)",
        );
        const reportCategoriesColumns = (reportCategoriesInfo.values || []).map(
          (col) => col.name,
        );

        if (!reportCategoriesColumns.includes("color")) {
          await this.db.execute(
            "ALTER TABLE report_categories ADD COLUMN color TEXT",
          );
          console.log("[Migration v3] Added color column to report_categories");
        }

        console.log("[Migration v3] Completed successfully");
      } catch (error) {
        console.error("[Migration v3] Error:", error);
      }
    }

    // Migration to version 4: Add image_base64 column to global_standards
    if (fromVersion < 4) {
      console.log("[Migration v4] Adding image_base64 to global_standards...");
      try {
        // בדיקה אם העמודה כבר קיימת
        const tableInfo = await this.db.query(
          "PRAGMA table_info(global_standards)",
        );
        const columns = (tableInfo.values || []).map((col) => col.name);

        if (!columns.includes("image_base64")) {
          await this.db.execute(
            "ALTER TABLE global_standards ADD COLUMN image_base64 TEXT",
          );
          console.log(
            "[Migration v4] Added image_base64 column to global_standards",
          );
        }

        console.log("[Migration v4] Completed successfully");
      } catch (error) {
        console.error("[Migration v4] Error:", error);
      }
    }

    // Migration to version 5: Add standard_uuid column to issue_standards
    if (fromVersion < 5) {
      console.log("[Migration v5] Adding standard_uuid to issue_standards...");
      try {
        // בדיקה אם העמודה כבר קיימת
        const tableInfo = await this.db.query(
          "PRAGMA table_info(issue_standards)",
        );
        const columns = (tableInfo.values || []).map((col) => col.name);

        if (!columns.includes("standard_uuid")) {
          await this.db.execute(
            "ALTER TABLE issue_standards ADD COLUMN standard_uuid TEXT",
          );
          console.log(
            "[Migration v5] ✅ Added standard_uuid column to issue_standards",
          );
        } else {
          console.log("[Migration v5] ℹ️ standard_uuid column already exists");
        }

        console.log("[Migration v5] Completed successfully");
      } catch (error) {
        console.error("[Migration v5] ❌ Error:", error);
      }
    }

    // Migration to version 6: Add name and category_name columns to issue_standards
    if (fromVersion < 6) {
      console.log(
        "[Migration v6] Adding name and category_name to issue_standards...",
      );
      try {
        const tableInfo = await this.db.query(
          "PRAGMA table_info(issue_standards)",
        );
        const columns = (tableInfo.values || []).map((col) => col.name);

        // הוספת name
        if (!columns.includes("name")) {
          await this.db.execute(
            "ALTER TABLE issue_standards ADD COLUMN name TEXT",
          );
          console.log("[Migration v6] ✅ Added name column to issue_standards");
        }

        // הוספת category_name
        if (!columns.includes("category_name")) {
          await this.db.execute(
            "ALTER TABLE issue_standards ADD COLUMN category_name TEXT",
          );
          console.log(
            "[Migration v6] ✅ Added category_name column to issue_standards",
          );
        }

        console.log("[Migration v6] Completed successfully");
      } catch (error) {
        console.error("[Migration v6] ❌ Error:", error);
      }
    }

    // Migration to version 7: Add inspector_name column to reports
    if (fromVersion < 7) {
      console.log("[Migration v7] Adding inspector_name to reports...");
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(reports)");
        const columns = (tableInfo.values || []).map((col) => col.name);

        if (!columns.includes("inspector_name")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN inspector_name TEXT",
          );
          console.log(
            "[Migration v7] ✅ Added inspector_name column to reports",
          );
        } else {
          console.log("[Migration v7] ℹ️ inspector_name column already exists");
        }

        console.log("[Migration v7] Completed successfully");
      } catch (error) {
        console.error("[Migration v7] ❌ Error:", error);
      }
    }

    // Migration to version 8: Fix users and organizations tables structure
    if (fromVersion < 8) {
      console.log("[Migration v8] Fixing users and organizations tables...");
      try {
        // מחיקה ויצירה מחדש של טבלת users
        await this.db.execute("DROP TABLE IF EXISTS users");
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY,
            uuid TEXT,
            organization_id INTEGER,
            email TEXT UNIQUE NOT NULL,
            username TEXT,
            password_hash TEXT,
            role TEXT,
            first_name TEXT,
            last_name TEXT,
            company_name TEXT,
            website_url TEXT,
            phone_mobile TEXT,
            phone TEXT,
            profile_image_url TEXT,
            language TEXT,
            status TEXT,
            last_login TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        console.log(
          "[Migration v8] ✅ Recreated users table with id as PRIMARY KEY",
        );

        // וידוא שטבלת organizations קיימת עם המבנה הנכון
        await this.db.execute("DROP TABLE IF EXISTS organizations");
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS organizations (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            description TEXT,
            address TEXT,
            logo_base64 TEXT,
            is_active INTEGER DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        `);
        console.log("[Migration v8] ✅ Recreated organizations table");

        console.log("[Migration v8] Completed successfully");
      } catch (error) {
        console.error("[Migration v8] ❌ Error:", error);
      }
    }

    // Migration to version 9: Add tags table
    if (fromVersion < 9) {
      console.log("[Migration v9] Adding tags table...");
      try {
        // יצירת טבלת tags
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uuid TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL,
            defect_text TEXT,
            recommendation_text TEXT,
            custom_standard_text TEXT,
            is_active INTEGER DEFAULT 1,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        console.log("[Migration v9] ✅ Created tags table");

        // יצירת אינדקסים
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_tags_synced ON tags(synced)",
        );
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_tags_active ON tags(is_active)",
        );
        console.log("[Migration v9] ✅ Created tags indexes");

        console.log("[Migration v9] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v9] ❌ Error:", error);
      }
    }

    // Migration to version 10: Add category_name to tags table
    if (fromVersion < 10) {
      console.log("[Migration v10] Adding category_name to tags table...");
      try {
        // בדיקה אם העמודה כבר קיימת
        const result = await this.db.query("PRAGMA table_info(tags)");
        const hasColumn = result.values.some(
          (col) => col[1] === "category_name",
        );

        if (!hasColumn) {
          await this.db.execute(
            "ALTER TABLE tags ADD COLUMN category_name TEXT",
          );
          console.log("[Migration v10] ✅ Added category_name column to tags");
        } else {
          console.log("[Migration v10] ℹ️ Column category_name already exists");
        }

        console.log("[Migration v10] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v10] ❌ Error:", error);
      }
    }

    // Migration to version 11: Add issue_name column to tags
    if (fromVersion < 11) {
      try {
        console.log("[Migration v11] 🚀 Adding issue_name column to tags...");

        const result = await this.db.query("PRAGMA table_info(tags)");
        const hasColumn = result.values.some((col) => col[1] === "issue_name");

        if (!hasColumn) {
          await this.db.execute("ALTER TABLE tags ADD COLUMN issue_name TEXT");
          console.log("[Migration v11] ✅ Added issue_name column to tags");
        } else {
          console.log("[Migration v11] ℹ️ Column issue_name already exists");
        }

        console.log("[Migration v11] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v11] ❌ Error:", error);
      }
    }

    // Migration to version 12: Guarantee users table has id column
    if (fromVersion < 12) {
      console.log("[Migration v12] 🔍 Verifying users table schema...");
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(users)");
        const columns = (tableInfo.values || []).map((col) => col.name);
        const hasId = columns.includes("id");

        if (!hasId) {
          console.log(
            "[Migration v12] ⚠️ users table missing id column - recreating...",
          );
          await this.db.execute("DROP TABLE IF EXISTS users");
          await this.db.execute(`
            CREATE TABLE IF NOT EXISTS users (
              id INTEGER PRIMARY KEY,
              uuid TEXT,
              organization_id INTEGER,
              email TEXT UNIQUE NOT NULL,
              username TEXT,
              password_hash TEXT,
              role TEXT,
              first_name TEXT,
              last_name TEXT,
              company_name TEXT,
              website_url TEXT,
              phone_mobile TEXT,
              phone TEXT,
              profile_image_url TEXT,
              language TEXT,
              status TEXT,
              last_login TEXT,
              created_at TEXT NOT NULL,
              updated_at TEXT NOT NULL,
              deleted_at TEXT
            )
          `);
          console.log(
            "[Migration v12] ✅ Recreated users table with id column",
          );
        } else {
          console.log("[Migration v12] ✅ users table schema OK");
        }

        // Also ensure show_inspector_details column exists in reports
        const reportsInfo = await this.db.query("PRAGMA table_info(reports)");
        const reportCols = (reportsInfo.values || []).map((col) => col.name);
        if (!reportCols.includes("show_inspector_details")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN show_inspector_details INTEGER DEFAULT 1",
          );
          console.log(
            "[Migration v12] ✅ Added show_inspector_details to reports",
          );
        }

        console.log("[Migration v12] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v12] ❌ Error:", error);
      }
    }

    // Migration to version 13: Convert base64 images to physical files
    if (fromVersion < 13) {
      console.log(
        "[Migration v13] 🚀 Migrating base64 images to physical files...",
      );
      try {
        const { default: fileStorageService } = await import(
          "@/services/FileStorageService"
        );

        // אתחול FileStorageService (יצירת תיקיות)
        await fileStorageService.initialize();

        let totalMigrated = 0;
        const BATCH_SIZE = 50;

        // --- issue_images: image_base64 → file ---
        let offset = 0;
        while (true) {
          const batch = await this.db.query(
            `SELECT uuid, image_base64, original_path FROM issue_images 
             WHERE image_base64 IS NOT NULL AND image_base64 != '' AND image_base64 LIKE 'data:%'
             LIMIT ? OFFSET ?`,
            [BATCH_SIZE, offset],
          );

          const rows = batch.values || [];
          if (rows.length === 0) break;

          for (const row of rows) {
            try {
              // שמירת תמונה לקובץ
              const localPath = await fileStorageService.saveImage(
                row.image_base64,
                "issues",
                `${row.uuid}.jpg`,
              );
              if (localPath) {
                await this.db.run(
                  `UPDATE issue_images SET image_path = ?, image_base64 = NULL WHERE uuid = ?`,
                  [localPath, row.uuid],
                );
                totalMigrated++;
              }

              // שמירת original אם הוא base64
              if (row.original_path && row.original_path.startsWith("data:")) {
                const origPath = await fileStorageService.saveImage(
                  row.original_path,
                  "issues",
                  `original_${row.uuid}.jpg`,
                );
                if (origPath) {
                  await this.db.run(
                    `UPDATE issue_images SET original_path = ? WHERE uuid = ?`,
                    [origPath, row.uuid],
                  );
                }
              }
            } catch (e) {
              console.warn(
                `[Migration v13] Failed to migrate issue_image ${row.uuid}:`,
                e.message,
              );
            }
          }

          offset += rows.length;
          console.log(
            `[Migration v13] issue_images: processed ${offset} rows...`,
          );
        }

        // --- issue_standards: standard_image (base64) → file ---
        offset = 0;
        while (true) {
          const batch = await this.db.query(
            `SELECT uuid, standard_image FROM issue_standards 
             WHERE standard_image IS NOT NULL AND standard_image LIKE 'data:%'
             LIMIT ? OFFSET ?`,
            [BATCH_SIZE, offset],
          );

          const rows = batch.values || [];
          if (rows.length === 0) break;

          for (const row of rows) {
            try {
              const localPath = await fileStorageService.saveImage(
                row.standard_image,
                "standards",
                `${row.uuid}.jpg`,
              );
              if (localPath) {
                await this.db.run(
                  `UPDATE issue_standards SET standard_image = ? WHERE uuid = ?`,
                  [localPath, row.uuid],
                );
                totalMigrated++;
              }
            } catch (e) {
              console.warn(
                `[Migration v13] Failed to migrate issue_standard ${row.uuid}:`,
                e.message,
              );
            }
          }

          offset += rows.length;
          console.log(
            `[Migration v13] issue_standards: processed ${offset} rows...`,
          );
        }

        // --- global_standards: image_base64 → file ---
        offset = 0;
        while (true) {
          const batch = await this.db.query(
            `SELECT uuid, image_base64 FROM global_standards 
             WHERE image_base64 IS NOT NULL AND image_base64 != '' AND image_base64 LIKE 'data:%'
             LIMIT ? OFFSET ?`,
            [BATCH_SIZE, offset],
          );

          const rows = batch.values || [];
          if (rows.length === 0) break;

          for (const row of rows) {
            try {
              const localPath = await fileStorageService.saveImage(
                row.image_base64,
                "global-standards",
                `${row.uuid}.jpg`,
              );
              if (localPath) {
                await this.db.run(
                  `UPDATE global_standards SET image_base64 = NULL, standard_image = ? WHERE uuid = ?`,
                  [localPath, row.uuid],
                );
                totalMigrated++;
              }
            } catch (e) {
              console.warn(
                `[Migration v13] Failed to migrate global_standard ${row.uuid}:`,
                e.message,
              );
            }
          }

          offset += rows.length;
          console.log(
            `[Migration v13] global_standards: processed ${offset} rows...`,
          );
        }

        console.log(
          `[Migration v13] ✅ Completed. Migrated ${totalMigrated} images to files.`,
        );
      } catch (error) {
        console.error("[Migration v13] ❌ Error:", error);
      }
    }

    // Migration to version 14: Drop image_base64 columns (no longer needed after v13)
    if (fromVersion < 14) {
      console.log("[Migration v14] 🚀 Removing image_base64 columns...");
      try {
        // SQLite 3.35.0+ supports ALTER TABLE DROP COLUMN
        // For older versions, we use the table rebuild approach

        // Check if column exists before trying to drop
        // Note: PRAGMA table_info returns col.name or col[1] depending on SQLite driver
        const checkColumn = async (table, column) => {
          const result = await this.db.query(`PRAGMA table_info(${table})`);
          const columns = result.values || [];
          return columns.some((col) => (col.name ?? col[1]) === column);
        };

        // --- Drop from issue_images ---
        if (await checkColumn("issue_images", "image_base64")) {
          try {
            await this.db.execute(
              `ALTER TABLE issue_images DROP COLUMN image_base64`,
            );
            console.log(
              "[Migration v14] ✅ Dropped image_base64 from issue_images",
            );
          } catch (e) {
            // If DROP COLUMN not supported, use rebuild approach
            console.log(
              "[Migration v14] Using rebuild approach for issue_images...",
            );
            await this.db.execute(`
              CREATE TABLE issue_images_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT UNIQUE NOT NULL,
                issue_uuid TEXT NOT NULL,
                image_path TEXT,
                image_type TEXT DEFAULT 'photo',
                type TEXT DEFAULT 'issue_image',
                description TEXT,
                is_edited INTEGER DEFAULT 0,
                original_path TEXT,
                display_order INTEGER DEFAULT 0,
                synced INTEGER DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                deleted_at TEXT
              )
            `);
            await this.db.execute(`
              INSERT INTO issue_images_new 
              SELECT id, uuid, issue_uuid, image_path, image_type, type, description, 
                     is_edited, original_path, display_order, synced, created_at, updated_at, deleted_at
              FROM issue_images
            `);
            await this.db.execute(`DROP TABLE issue_images`);
            await this.db.execute(
              `ALTER TABLE issue_images_new RENAME TO issue_images`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_images_issue ON issue_images(issue_uuid)`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_images_synced ON issue_images(synced)`,
            );
            console.log(
              "[Migration v14] ✅ Rebuilt issue_images without image_base64",
            );
          }
        }

        // --- Drop from issue_standards ---
        if (await checkColumn("issue_standards", "image_base64")) {
          try {
            await this.db.execute(
              `ALTER TABLE issue_standards DROP COLUMN image_base64`,
            );
            console.log(
              "[Migration v14] ✅ Dropped image_base64 from issue_standards",
            );
          } catch (e) {
            console.log(
              "[Migration v14] Using rebuild approach for issue_standards...",
            );
            await this.db.execute(`
              CREATE TABLE issue_standards_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT UNIQUE NOT NULL,
                issue_uuid TEXT NOT NULL,
                standard_uuid TEXT,
                standard_image TEXT,
                image_path TEXT,
                description TEXT,
                display_order INTEGER DEFAULT 0,
                synced INTEGER DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                deleted_at TEXT
              )
            `);
            await this.db.execute(`
              INSERT INTO issue_standards_new 
              SELECT id, uuid, issue_uuid, standard_uuid, standard_image, image_path, 
                     description, display_order, synced, created_at, updated_at, deleted_at
              FROM issue_standards
            `);
            await this.db.execute(`DROP TABLE issue_standards`);
            await this.db.execute(
              `ALTER TABLE issue_standards_new RENAME TO issue_standards`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_standards_issue ON issue_standards(issue_uuid)`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_standards_synced ON issue_standards(synced)`,
            );
            console.log(
              "[Migration v14] ✅ Rebuilt issue_standards without image_base64",
            );
          }
        }

        // --- Drop from global_standards ---
        if (await checkColumn("global_standards", "image_base64")) {
          try {
            await this.db.execute(
              `ALTER TABLE global_standards DROP COLUMN image_base64`,
            );
            console.log(
              "[Migration v14] ✅ Dropped image_base64 from global_standards",
            );
          } catch (e) {
            console.log(
              "[Migration v14] Using rebuild approach for global_standards...",
            );
            await this.db.execute(`
              CREATE TABLE global_standards_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT UNIQUE NOT NULL,
                name TEXT NOT NULL,
                description TEXT,
                standard_image TEXT NOT NULL,
                category_uuid TEXT,
                is_active INTEGER DEFAULT 1,
                synced INTEGER DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                deleted_at TEXT
              )
            `);
            await this.db.execute(`
              INSERT INTO global_standards_new 
              SELECT id, uuid, name, description, standard_image, category_uuid, 
                     is_active, synced, created_at, updated_at, deleted_at
              FROM global_standards
            `);
            await this.db.execute(`DROP TABLE global_standards`);
            await this.db.execute(
              `ALTER TABLE global_standards_new RENAME TO global_standards`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_global_standards_synced ON global_standards(synced)`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_global_standards_category ON global_standards(category_uuid)`,
            );
            await this.db.execute(
              `CREATE INDEX IF NOT EXISTS idx_global_standards_active ON global_standards(is_active)`,
            );
            console.log(
              "[Migration v14] ✅ Rebuilt global_standards without image_base64",
            );
          }
        }

        console.log("[Migration v14] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v14] ❌ Error:", error);
      }
    }

    // Migration to version 16: Add base info fields to response_reports
    if (fromVersion < 16) {
      console.log(
        "[Migration v16] Adding base info fields to response_reports...",
      );
      try {
        const tableInfo = await this.db.query(
          "PRAGMA table_info(response_reports)",
        );
        const columns = (tableInfo.values || []).map(
          (col) => col.name ?? col[1],
        );

        const newColumns = [
          { name: "file_name", def: "TEXT" },
          { name: "client_name", def: "TEXT" },
          { name: "phone", def: "TEXT" },
          { name: "purpose", def: "TEXT" },
          { name: "address", def: "TEXT" },
          { name: "visit_date", def: "TEXT" },
          { name: "editor_name", def: "TEXT" },
          { name: "inspector_name", def: "TEXT" },
          { name: "show_inspector_details", def: "INTEGER DEFAULT 0" },
          { name: "include_testimony", def: "INTEGER DEFAULT 0" },
          { name: "testimony_text", def: "TEXT" },
          { name: "structure_description", def: "TEXT" },
          { name: "documents_reviewed", def: "TEXT" },
          { name: "notes", def: "TEXT" },
          { name: "client_signature", def: "TEXT" },
        ];

        for (const col of newColumns) {
          if (!columns.includes(col.name)) {
            await this.db.execute(
              `ALTER TABLE response_reports ADD COLUMN ${col.name} ${col.def}`,
            );
            console.log(`[Migration v16] Added ${col.name} column`);
          }
        }

        console.log("[Migration v16] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v16] ❌ Error:", error);
      }
    }

    // Migration to version 17: Add work_logs, work_log_workers, work_log_notes tables
    if (fromVersion < 17) {
      console.log("[Migration v17] Adding work log tables...");
      try {
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS work_logs (
            uuid TEXT PRIMARY KEY NOT NULL,
            user_id TEXT,
            organization_id TEXT,
            project_name TEXT,
            file_name TEXT,
            log_date TEXT,
            serial_number TEXT,
            address TEXT,
            weather TEXT,
            work_hours TEXT,
            project_manager TEXT,
            site_manager TEXT,
            additional_roles TEXT,
            author_name TEXT,
            receiver_signature TEXT,
            equipment_materials TEXT,
            status TEXT DEFAULT 'draft',
            folder_uuid TEXT,
            synced INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )
        `);
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS work_log_workers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_log_uuid TEXT NOT NULL,
            contractor_name TEXT,
            workers_count INTEGER,
            work_location TEXT,
            work_description TEXT,
            sort_order INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        `);
        await this.db.execute(`
          CREATE TABLE IF NOT EXISTS work_log_notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            work_log_uuid TEXT NOT NULL,
            note_type TEXT,
            description TEXT,
            image_path TEXT,
            sort_order INTEGER DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )
        `);
        await this.db.execute(
          `CREATE INDEX IF NOT EXISTS idx_work_logs_user ON work_logs(user_id)`,
        );
        await this.db.execute(
          `CREATE INDEX IF NOT EXISTS idx_work_logs_synced ON work_logs(synced)`,
        );
        await this.db.execute(
          `CREATE INDEX IF NOT EXISTS idx_work_logs_status ON work_logs(status)`,
        );
        await this.db.execute(
          `CREATE INDEX IF NOT EXISTS idx_work_log_workers_log ON work_log_workers(work_log_uuid)`,
        );
        await this.db.execute(
          `CREATE INDEX IF NOT EXISTS idx_work_log_notes_log ON work_log_notes(work_log_uuid)`,
        );
        console.log("[Migration v17] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v17] ❌ Error:", error);
      }
    }

    // Migration to version 18: Add additional_roles to work_logs
    if (fromVersion < 18) {
      console.log("[Migration v18] Adding additional_roles to work_logs...");
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(work_logs)");
        const columns = (tableInfo.values || []).map(
          (col) => col.name ?? col[1],
        );
        if (!columns.includes("additional_roles")) {
          await this.db.execute(
            "ALTER TABLE work_logs ADD COLUMN additional_roles TEXT",
          );
          console.log("[Migration v18] Added additional_roles column");
        }
        console.log("[Migration v18] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v18] ❌ Error:", error);
      }
    }

    // Migration to version 19: Add is_downloaded to reports (slim sync / on-demand download)
    if (fromVersion < 19) {
      console.log("[Migration v19] Adding is_downloaded to reports...");
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(reports)");
        const columns = (tableInfo.values || []).map(
          (col) => col.name ?? col[1],
        );
        if (!columns.includes("is_downloaded")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN is_downloaded INTEGER DEFAULT 0",
          );
          console.log("[Migration v19] Added is_downloaded column");
          // Backfill: existing reports that already hold issues locally are "downloaded"
          await this.db.execute(
            "UPDATE reports SET is_downloaded = 1 WHERE uuid IN (SELECT DISTINCT report_uuid FROM issues)",
          );
          console.log(
            "[Migration v19] Backfilled is_downloaded from existing issues",
          );
        }
        console.log("[Migration v19] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v19] ❌ Error:", error);
      }
    }

    // Migration to version 20: Add is_downloaded to work_logs + response_reports (always=1)
    if (fromVersion < 20) {
      console.log(
        "[Migration v20] Adding is_downloaded to work_logs + response_reports...",
      );
      try {
        // work_logs
        const wlInfo = await this.db.query("PRAGMA table_info(work_logs)");
        const wlCols = (wlInfo.values || []).map((c) => c.name ?? c[1]);
        if (!wlCols.includes("is_downloaded")) {
          await this.db.execute(
            "ALTER TABLE work_logs ADD COLUMN is_downloaded INTEGER DEFAULT 1",
          );
        }
        await this.db.execute("UPDATE work_logs SET is_downloaded = 1");

        // response_reports
        const rrInfo = await this.db.query(
          "PRAGMA table_info(response_reports)",
        );
        const rrCols = (rrInfo.values || []).map((c) => c.name ?? c[1]);
        if (!rrCols.includes("is_downloaded")) {
          await this.db.execute(
            "ALTER TABLE response_reports ADD COLUMN is_downloaded INTEGER DEFAULT 1",
          );
        }
        await this.db.execute("UPDATE response_reports SET is_downloaded = 1");

        console.log("[Migration v20] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v20] ❌ Error:", error);
      }
    }

    if (fromVersion < 21) {
      console.log(
        "[Migration v21] Adding display_order to report_categories + issues...",
      );
      try {
        // report_categories
        const rcInfo = await this.db.query(
          "PRAGMA table_info(report_categories)",
        );
        const rcCols = (rcInfo.values || []).map((c) => c.name ?? c[1]);
        if (!rcCols.includes("display_order")) {
          await this.db.execute(
            "ALTER TABLE report_categories ADD COLUMN display_order INTEGER DEFAULT 0",
          );
          // Backfill: 0-based sequential order per report, by creation order (id)
          await this.db.execute(
            `UPDATE report_categories SET display_order = (
               SELECT COUNT(*) FROM report_categories c2
               WHERE c2.report_uuid = report_categories.report_uuid
                 AND c2.id < report_categories.id
             )`,
          );
        }

        // issues
        const isInfo = await this.db.query("PRAGMA table_info(issues)");
        const isCols = (isInfo.values || []).map((c) => c.name ?? c[1]);
        if (!isCols.includes("display_order")) {
          await this.db.execute(
            "ALTER TABLE issues ADD COLUMN display_order INTEGER DEFAULT 0",
          );
          // Backfill: 0-based sequential order per category, by creation order (id)
          await this.db.execute(
            `UPDATE issues SET display_order = (
               SELECT COUNT(*) FROM issues i2
               WHERE i2.category_uuid = issues.category_uuid
                 AND i2.id < issues.id
             )`,
          );
        }

        // Indexes for ordered reads
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_categories_order ON report_categories(report_uuid, display_order)",
        );
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_issues_order ON issues(category_uuid, display_order)",
        );

        console.log("[Migration v21] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v21] ❌ Error:", error);
      }
    }

    if (fromVersion < 22) {
      console.log(
        "[Migration v22] Adding local folder hierarchy and unified assignments...",
      );
      try {
        const foldersInfo = await this.db.query("PRAGMA table_info(folders)");
        const folderColumns = (foldersInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        const migrationTasks = [];

        if (!folderColumns.includes("parent_uuid")) {
          migrationTasks.push({
            statement: "ALTER TABLE folders ADD COLUMN parent_uuid TEXT",
            values: [],
          });
        }

        migrationTasks.push(
          {
            statement:
              "CREATE INDEX IF NOT EXISTS idx_folders_user_parent ON folders(user_id, parent_uuid)",
            values: [],
          },
          {
            statement: `DELETE FROM report_folders
              WHERE rowid NOT IN (
                SELECT MIN(rowid) FROM report_folders GROUP BY report_uuid
              )`,
            values: [],
          },
          {
            statement:
              "CREATE UNIQUE INDEX IF NOT EXISTS idx_report_folders_unique_report ON report_folders(report_uuid)",
            values: [],
          },
        );

        const legacyTables = [
          "response_reports",
          "work_logs",
          "supervision_reports",
          "meeting_summary_reports",
        ];

        for (const tableName of legacyTables) {
          const tableResult = await this.db.query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?",
            [tableName],
          );
          if (!tableResult.values?.length) continue;

          const tableInfo = await this.db.query(
            `PRAGMA table_info(${tableName})`,
          );
          const tableColumns = (tableInfo.values || []).map(
            (column) => column.name ?? column[1],
          );
          if (!tableColumns.includes("folder_uuid")) continue;

          migrationTasks.push({
            statement: `INSERT OR IGNORE INTO report_folders
                (report_uuid, folder_uuid, created_at)
              SELECT report.uuid, report.folder_uuid,
                     COALESCE(report.updated_at, report.created_at, datetime('now'))
              FROM ${tableName} report
              INNER JOIN folders folder ON folder.uuid = report.folder_uuid
              WHERE report.folder_uuid IS NOT NULL`,
            values: [],
          });
        }

        await this.safeTransaction(migrationTasks);
        console.log("[Migration v22] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v22] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 23) {
      console.log("[Migration v23] Adding persistent folder ordering...");
      try {
        const foldersInfo = await this.db.query("PRAGMA table_info(folders)");
        const folderColumns = (foldersInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        if (!folderColumns.includes("sort_order")) {
          await this.db.execute(
            "ALTER TABLE folders ADD COLUMN sort_order INTEGER DEFAULT 0",
          );
        }
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_folders_user_parent_order ON folders(user_id, parent_uuid, sort_order)",
        );
        console.log("[Migration v23] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v23] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 24) {
      console.log(
        "[Migration v24] Adding location column to response_claims...",
      );
      try {
        const rcInfo = await this.db.query(
          "PRAGMA table_info(response_claims)",
        );
        const rcCols = (rcInfo.values || []).map((c) => c.name ?? c[1]);
        if (!rcCols.includes("location")) {
          await this.db.execute(
            "ALTER TABLE response_claims ADD COLUMN location TEXT",
          );
        }
        console.log("[Migration v24] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v24] ❌ Error:", error);
      }
    }

    if (fromVersion < 25) {
      console.log(
        "[Migration v25] Adding structure_image column to reports...",
      );
      try {
        const rInfo = await this.db.query("PRAGMA table_info(reports)");
        const rCols = (rInfo.values || []).map((c) => c.name ?? c[1]);
        if (!rCols.includes("structure_image")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN structure_image TEXT",
          );
        }
        console.log("[Migration v25] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v25] ❌ Error:", error);
      }
    }

    if (fromVersion < 26) {
      console.log(
        "[Migration v26] Adding structure_image column to response_reports...",
      );
      try {
        const rrInfo = await this.db.query(
          "PRAGMA table_info(response_reports)",
        );
        const rrCols = (rrInfo.values || []).map((c) => c.name ?? c[1]);
        if (!rrCols.includes("structure_image")) {
          await this.db.execute(
            "ALTER TABLE response_reports ADD COLUMN structure_image TEXT",
          );
        }
        console.log("[Migration v26] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v26] ❌ Error:", error);
      }
    }

    if (fromVersion < 27) {
      console.log(
        "[Migration v27] Adding control status and assignee to issues...",
      );
      try {
        const issuesInfo = await this.db.query("PRAGMA table_info(issues)");
        const issueColumns = (issuesInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        if (!issueColumns.includes("control_status")) {
          await this.db.execute(
            "ALTER TABLE issues ADD COLUMN control_status TEXT DEFAULT 'not-display'",
          );
        }
        if (!issueColumns.includes("assigned_user_id")) {
          await this.db.execute(
            "ALTER TABLE issues ADD COLUMN assigned_user_id INTEGER",
          );
        }
        await this.db.execute(
          "CREATE INDEX IF NOT EXISTS idx_issues_assignee_report ON issues(assigned_user_id, report_uuid, deleted_at)",
        );
        console.log("[Migration v27] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v27] ❌ Error:", error);
      }
    }

    if (fromVersion < 28) {
      console.log(
        "[Migration v28] Adding current-user PDF metadata to reports...",
      );
      try {
        const reportsInfo = await this.db.query("PRAGMA table_info(reports)");
        const reportColumns = (reportsInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        if (!reportColumns.includes("has_current_user_pdf")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN has_current_user_pdf INTEGER DEFAULT 0",
          );
        }
        if (!reportColumns.includes("current_user_pdf_record_uuid")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN current_user_pdf_record_uuid TEXT",
          );
        }
        if (!reportColumns.includes("current_user_pdf_share_url")) {
          await this.db.execute(
            "ALTER TABLE reports ADD COLUMN current_user_pdf_share_url TEXT",
          );
        }
        console.log("[Migration v28] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v28] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 29) {
      console.log("[Migration v29] Adding revisit date to reports...");
      try {
        for (const table of ["reports", "response_reports"]) {
          const tableInfo = await this.db.query(`PRAGMA table_info(${table})`);
          const columns = (tableInfo.values || []).map(
            (column) => column.name ?? column[1],
          );
          if (!columns.includes("revisit_date")) {
            await this.db.execute(
              `ALTER TABLE ${table} ADD COLUMN revisit_date TEXT`,
            );
          }
        }
        console.log("[Migration v29] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v29] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 30) {
      console.log("[Migration v30] Adding organization folder sync tables...");
      try {
        const queries = [
          `CREATE TABLE IF NOT EXISTS organization_folders (
            uuid TEXT PRIMARY KEY NOT NULL,
            organization_id TEXT NOT NULL,
            name TEXT NOT NULL,
            parent_uuid TEXT,
            sort_order INTEGER DEFAULT 0,
            is_default INTEGER DEFAULT 0,
            created_by TEXT,
            updated_by TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT
          )`,
          `CREATE TABLE IF NOT EXISTS folder_assignments (
            organization_id TEXT NOT NULL,
            document_type TEXT NOT NULL,
            document_uuid TEXT NOT NULL,
            folder_uuid TEXT,
            updated_at TEXT NOT NULL,
            PRIMARY KEY (organization_id, document_type, document_uuid)
          )`,
          `CREATE TABLE IF NOT EXISTS folder_pending_operations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            operation_uuid TEXT UNIQUE NOT NULL,
            organization_id TEXT NOT NULL,
            action TEXT NOT NULL,
            payload TEXT NOT NULL,
            status TEXT DEFAULT 'pending',
            attempts INTEGER DEFAULT 0,
            last_error TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
          )`,
          `CREATE TABLE IF NOT EXISTS folder_sync_state (
            organization_id TEXT PRIMARY KEY NOT NULL,
            status TEXT DEFAULT 'pending',
            latest_revision INTEGER DEFAULT 0,
            min_revision INTEGER DEFAULT 0,
            initialized_at TEXT,
            updated_at TEXT NOT NULL
          )`,
          "CREATE INDEX IF NOT EXISTS idx_organization_folders_parent ON organization_folders(organization_id, parent_uuid, sort_order)",
          "CREATE INDEX IF NOT EXISTS idx_organization_folders_active ON organization_folders(organization_id, deleted_at)",
          "CREATE INDEX IF NOT EXISTS idx_folder_assignments_folder ON folder_assignments(organization_id, folder_uuid)",
          "CREATE INDEX IF NOT EXISTS idx_folder_pending_operations_status ON folder_pending_operations(organization_id, status, id)",
        ];

        for (const query of queries) {
          await this.db.execute(query);
        }
        console.log("[Migration v30] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v30] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 31) {
      console.log("[Migration v31] Scoping folder snapshots by user...");
      try {
        const queries = [
          "DROP TABLE IF EXISTS folder_assignments_v30",
          "ALTER TABLE folder_assignments RENAME TO folder_assignments_v30",
          `CREATE TABLE folder_assignments (
            organization_id TEXT NOT NULL,
            user_id TEXT NOT NULL,
            document_type TEXT NOT NULL,
            document_uuid TEXT NOT NULL,
            folder_uuid TEXT,
            updated_at TEXT NOT NULL,
            PRIMARY KEY (organization_id, user_id, document_type, document_uuid)
          )`,
          "DROP TABLE folder_assignments_v30",
          "DROP TABLE IF EXISTS folder_sync_state_v30",
          "ALTER TABLE folder_sync_state RENAME TO folder_sync_state_v30",
          `CREATE TABLE folder_sync_state (
            organization_id TEXT NOT NULL,
            user_id TEXT NOT NULL,
            status TEXT DEFAULT 'pending',
            latest_revision INTEGER DEFAULT 0,
            min_revision INTEGER DEFAULT 0,
            initialized_at TEXT,
            updated_at TEXT NOT NULL,
            PRIMARY KEY (organization_id, user_id)
          )`,
          "DROP TABLE folder_sync_state_v30",
          "CREATE INDEX IF NOT EXISTS idx_folder_assignments_folder ON folder_assignments(organization_id, user_id, folder_uuid)",
        ];

        await this.db.executeTransaction(
          queries.map((statement) => ({ statement, values: [] })),
        );
        console.log("[Migration v31] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v31] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 32) {
      console.log("[Migration v32] Adding selectable folder icons...");
      try {
        for (const table of ["folders", "organization_folders"]) {
          const tableInfo = await this.db.query(`PRAGMA table_info(${table})`);
          const columns = (tableInfo.values || []).map(
            (column) => column.name ?? column[1],
          );
          if (!columns.includes("icon")) {
            await this.db.execute(
              `ALTER TABLE ${table} ADD COLUMN icon TEXT NOT NULL DEFAULT 'folder'`,
            );
          }
        }
        console.log("[Migration v32] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v32] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 33) {
      console.log(
        "[Migration v33] Adding claim number and conclusions to reports...",
      );
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(reports)");
        const columns = (tableInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        for (const column of ["claim_number", "conclusions"]) {
          if (!columns.includes(column)) {
            await this.db.execute(
              `ALTER TABLE reports ADD COLUMN ${column} TEXT`,
            );
          }
        }
        console.log("[Migration v33] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v33] ❌ Error:", error);
        throw error;
      }
    }

    if (fromVersion < 34) {
      console.log("[Migration v34] Adding capture location to issue images...");
      try {
        const tableInfo = await this.db.query("PRAGMA table_info(issue_images)");
        const columns = (tableInfo.values || []).map(
          (column) => column.name ?? column[1],
        );
        const newColumns = [
          { name: "captured_lat", def: "REAL" },
          { name: "captured_lng", def: "REAL" },
          { name: "captured_at", def: "TEXT" },
        ];
        for (const column of newColumns) {
          if (!columns.includes(column.name)) {
            await this.db.execute(
              `ALTER TABLE issue_images ADD COLUMN ${column.name} ${column.def}`,
            );
          }
        }
        console.log("[Migration v34] ✅ Completed successfully");
      } catch (error) {
        console.error("[Migration v34] ❌ Error:", error);
        throw error;
      }
    }
  }

  /**
   * סגירת החיבור ל-Database
   */
  async close() {
    if (this.platform === "web" || !this.db) return;

    try {
      await this.sqlite.closeConnection(this.dbName, false);
      this.isInitialized = false;
      console.log("Database connection closed");
    } catch (error) {
      console.error("Error closing database:", error);
    }
  }

  /**
   * בדיקה אם ה-DB מאותחל
   */
  async ensureInitialized() {
    if (!this.isInitialized) {
      await this.initialize();
    }
  }

  /**
   * יצירת UUID ייחודי
   */
  generateUUID() {
    return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(
      /[xy]/g,
      function (c) {
        const r = (Math.random() * 16) | 0;
        const v = c === "x" ? r : (r & 0x3) | 0x8;
        return v.toString(16);
      },
    );
  }

  /**
   * קבלת timestamp נוכחי בפורמט ISO - זמן ירושלים
   */
  getCurrentTimestamp() {
    // קבלת התאריך הנוכחי בזמן ירושלים
    const now = new Date();

    // המרה לזמן ירושלים (Asia/Jerusalem)
    const jerusalemTime = new Date(
      now.toLocaleString("en-US", { timeZone: "Asia/Jerusalem" }),
    );

    // המרה לפורמט ISO (YYYY-MM-DD HH:mm:ss)
    const year = jerusalemTime.getFullYear();
    const month = String(jerusalemTime.getMonth() + 1).padStart(2, "0");
    const day = String(jerusalemTime.getDate()).padStart(2, "0");
    const hours = String(jerusalemTime.getHours()).padStart(2, "0");
    const minutes = String(jerusalemTime.getMinutes()).padStart(2, "0");
    const seconds = String(jerusalemTime.getSeconds()).padStart(2, "0");

    return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
  }
}

// יצירת instance יחיד (Singleton)
const databaseService = new DatabaseService();

export default databaseService;
