import databaseService from './DatabaseService';

/**
 * CRUDService - מנגנון CRUD מלא עם Prepared Statements ו-Transactions
 * 
 * מספק פונקציות גנריות לכל הטבלאות:
 * - Insert (יצירה)
 * - Select (קריאה)
 * - Update (עדכון)
 * - Delete (מחיקה רכה/קשה)
 * - Batch operations
 */
class CRUDService {
  constructor() {
    this.db = databaseService;
  }

  /**
   * הוספת רשומה חדשה לטבלה
   * @param {string} tableName - שם הטבלה
   * @param {object} data - נתוני הרשומה
   * @param {boolean} generateUUID - האם ליצור UUID אוטומטי
   */
  async insert(tableName, data, generateUUID = true) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.insertFallback(tableName, data);
    }

    try {
      // הוספת UUID אם נדרש
      if (generateUUID && !data.uuid) {
        data.uuid = this.db.generateUUID();
      }

      // הוספת timestamps
      const now = this.db.getCurrentTimestamp();
      if (!data.created_at) data.created_at = now;
      if (!data.updated_at) data.updated_at = now;
      if (data.synced === undefined) data.synced = 0;

      // בניית שאילתה
      const columns = Object.keys(data);
      const placeholders = columns.map(() => '?').join(', ');
      const query = `INSERT INTO ${tableName} (${columns.join(', ')}) VALUES (${placeholders})`;
      const values = Object.values(data);

      // הרצת השאילתה עם Prepared Statement
      const result = await this.db.db.run(query, values);
      
      console.log(`Inserted record into ${tableName}:`, data.uuid || result.changes?.lastId);
      
      // הוספה לתור סנכרון
      await this.addToSyncQueue(tableName, data.uuid || result.changes?.lastId, 'INSERT', data);

      return {
        success: true,
        uuid: data.uuid || result.changes?.lastId,
        data: data
      };
    } catch (error) {
      console.error(`Error inserting into ${tableName}:`, error);
      throw new Error(`Insert failed: ${error.message}`);
    }
  }

  /**
   * קריאת רשומות מהטבלה
   * @param {string} tableName - שם הטבלה
   * @param {object} options - אפשרויות סינון, מיון ו-pagination
   */
  async select(tableName, options = {}) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.selectFallback(tableName, options);
    }

    try {
      const {
        where = {},
        orderBy = 'created_at',
        order = 'DESC',
        limit = null,
        offset = 0,
        includeDeleted = false
      } = options;

      // בניית WHERE clause
      let whereClause = '';
      const whereValues = [];
      
      if (!includeDeleted) {
        whereClause = 'WHERE deleted_at IS NULL';
      }

      // הוספת תנאים נוספים
      const whereConditions = Object.entries(where);
      if (whereConditions.length > 0) {
        const conditions = whereConditions.map(([key, value]) => {
          whereValues.push(value);
          return `${key} = ?`;
        });
        
        if (whereClause) {
          whereClause += ' AND ' + conditions.join(' AND ');
        } else {
          whereClause = 'WHERE ' + conditions.join(' AND ');
        }
      }

      // בניית השאילתה המלאה
      let query = `SELECT * FROM ${tableName} ${whereClause} ORDER BY ${orderBy} ${order}`;
      
      if (limit) {
        query += ` LIMIT ${limit} OFFSET ${offset}`;
      }

      // הרצת השאילתה
      const result = await this.db.db.query(query, whereValues);
      
      console.log(`Selected ${result.values?.length || 0} records from ${tableName}`);
      
      return {
        success: true,
        data: result.values || [],
        count: result.values?.length || 0
      };
    } catch (error) {
      console.error(`Error selecting from ${tableName}:`, error);
      throw new Error(`Select failed: ${error.message}`);
    }
  }

  /**
   * קריאת רשומה בודדת לפי UUID
   */
  async selectOne(tableName, uuid) {
    const result = await this.select(tableName, {
      where: { uuid },
      limit: 1
    });

    return {
      success: true,
      data: result.data?.[0] || null
    };
  }

  /**
   * עדכון רשומה
   * @param {string} tableName - שם הטבלה
   * @param {string} uuid - מזהה הרשומה
   * @param {object} data - נתונים לעדכון
   */
  async update(tableName, uuid, data) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.updateFallback(tableName, uuid, data);
    }

    try {
      // עדכון timestamp
      data.updated_at = this.db.getCurrentTimestamp();
      data.synced = 0; // סימון שטרם סונכרן

      // בניית SET clause
      const updates = Object.entries(data)
        .filter(([key]) => key !== 'uuid' && key !== 'created_at') // לא לעדכן UUID ו-created_at
        .map(([key]) => `${key} = ?`);
      
      const values = Object.entries(data)
        .filter(([key]) => key !== 'uuid' && key !== 'created_at')
        .map(([, value]) => value);
      
      values.push(uuid); // UUID בסוף ל-WHERE clause

      const query = `UPDATE ${tableName} SET ${updates.join(', ')} WHERE uuid = ?`;
      
      const result = await this.db.db.run(query, values);
      
      if (result.changes?.changes === 0) {
        throw new Error('Record not found');
      }

      console.log(`Updated record in ${tableName}:`, uuid);
      
      // הוספה לתור סנכרון
      await this.addToSyncQueue(tableName, uuid, 'UPDATE', data);

      return {
        success: true,
        uuid: uuid,
        changes: result.changes?.changes || 0
      };
    } catch (error) {
      console.error(`Error updating ${tableName}:`, error);
      throw new Error(`Update failed: ${error.message}`);
    }
  }

  /**
   * מחיקה רכה (Soft Delete) - סימון בלבד
   */
  async softDelete(tableName, uuid) {
    return await this.update(tableName, uuid, {
      deleted_at: this.db.getCurrentTimestamp()
    });
  }

  /**
   * מחיקה קשה (Hard Delete) - מחיקה פיזית
   */
  async hardDelete(tableName, uuid) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.deleteFallback(tableName, uuid);
    }

    try {
      const query = `DELETE FROM ${tableName} WHERE uuid = ?`;
      const result = await this.db.db.run(query, [uuid]);
      
      if (result.changes?.changes === 0) {
        throw new Error('Record not found');
      }

      console.log(`Hard deleted record from ${tableName}:`, uuid);
      
      // הוספה לתור סנכרון
      await this.addToSyncQueue(tableName, uuid, 'DELETE');

      return {
        success: true,
        uuid: uuid,
        changes: result.changes?.changes || 0
      };
    } catch (error) {
      console.error(`Error deleting from ${tableName}:`, error);
      throw new Error(`Delete failed: ${error.message}`);
    }
  }

  /**
   * Batch Insert - הכנסת רשומות מרובות ב-Transaction
   */
  async batchInsert(tableName, records) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.batchInsertFallback(tableName, records);
    }

    try {
      // התחלת Transaction
      await this.db.db.execute('BEGIN TRANSACTION');
      
      const results = [];
      for (const record of records) {
        try {
          const result = await this.insert(tableName, record);
          results.push(result);
        } catch (error) {
          console.error('Error in batch insert record:', error);
          // ניתן להחליט אם להמשיך או לעצור
        }
      }
      
      // Commit
      await this.db.db.execute('COMMIT');
      
      console.log(`Batch inserted ${results.length} records into ${tableName}`);
      
      return {
        success: true,
        inserted: results.length,
        records: results
      };
    } catch (error) {
      // Rollback במקרה של שגיאה
      await this.db.db.execute('ROLLBACK');
      console.error(`Error in batch insert to ${tableName}:`, error);
      throw new Error(`Batch insert failed: ${error.message}`);
    }
  }

  /**
   * Batch Update - עדכון רשומות מרובות ב-Transaction
   */
  async batchUpdate(tableName, records) {
    await this.db.ensureInitialized();
    
    if (this.db.platform === 'web') {
      return this.batchUpdateFallback(tableName, records);
    }

    try {
      await this.db.db.execute('BEGIN TRANSACTION');
      
      const results = [];
      for (const record of records) {
        if (!record.uuid) {
          console.error('Record missing UUID:', record);
          continue;
        }
        
        try {
          const { uuid, ...data } = record;
          const result = await this.update(tableName, uuid, data);
          results.push(result);
        } catch (error) {
          console.error('Error in batch update record:', error);
        }
      }
      
      await this.db.db.execute('COMMIT');
      
      console.log(`Batch updated ${results.length} records in ${tableName}`);
      
      return {
        success: true,
        updated: results.length,
        records: results
      };
    } catch (error) {
      await this.db.db.execute('ROLLBACK');
      console.error(`Error in batch update to ${tableName}:`, error);
      throw new Error(`Batch update failed: ${error.message}`);
    }
  }

  /**
   * הוספת פעולה לתור סנכרון
   */
  async addToSyncQueue(tableName, recordUuid, operation, data = null) {
    if (this.db.platform === 'web') return;

    try {
      const query = `
        INSERT INTO sync_queue (table_name, record_uuid, operation, data, created_at)
        VALUES (?, ?, ?, ?, ?)
      `;
      
      await this.db.db.run(query, [
        tableName,
        recordUuid,
        operation,
        data ? JSON.stringify(data) : null,
        this.db.getCurrentTimestamp()
      ]);
    } catch (error) {
      console.error('Error adding to sync queue:', error);
    }
  }

  /**
   * Fallback methods for web platform (using localStorage)
   */
  insertFallback(tableName, data) {
    const key = `${tableName}_${data.uuid || Date.now()}`;
    localStorage.setItem(key, JSON.stringify(data));
    return { success: true, uuid: data.uuid, data };
  }

  selectFallback(tableName, options = {}) {
    const keys = Object.keys(localStorage).filter(k => k.startsWith(tableName));
    const data = keys.map(k => JSON.parse(localStorage.getItem(k)));
    return { success: true, data, count: data.length };
  }

  updateFallback(tableName, uuid, data) {
    const key = `${tableName}_${uuid}`;
    const existing = JSON.parse(localStorage.getItem(key) || '{}');
    const updated = { ...existing, ...data };
    localStorage.setItem(key, JSON.stringify(updated));
    return { success: true, uuid };
  }

  deleteFallback(tableName, uuid) {
    const key = `${tableName}_${uuid}`;
    localStorage.removeItem(key);
    return { success: true, uuid };
  }

  batchInsertFallback(tableName, records) {
    records.forEach(record => this.insertFallback(tableName, record));
    return { success: true, inserted: records.length };
  }

  batchUpdateFallback(tableName, records) {
    records.forEach(record => this.updateFallback(tableName, record.uuid, record));
    return { success: true, updated: records.length };
  }
}

// יצירת instance יחיד
const crudService = new CRUDService();

export default crudService;
