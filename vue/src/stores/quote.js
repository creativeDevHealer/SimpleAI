import { defineStore } from "pinia";
import { QuoteApi, appendAuthToken, withAuthToken } from "@/services/QuoteService";
import { getToken } from "@/utils/tokenStorage";
import { useAuthStore } from "@/stores/auth";
import * as calc from "@/utils/quoteCalc";
import { DEFAULT_UNIT_SYSTEM, normalizeUnitSystem } from "@/utils/quoteUnits";

/**
 * The quote being worked on (simpleai.pdf chapters 2–4).
 *
 * Every screen saves as a draft: header and drawing edits autosave shortly
 * after the user stops typing or drawing. Without a connection they are kept
 * on the device (an "outbox") and sent as soon as the connection returns.
 */

const CACHE_PREFIX = "quote_cache_v1:";
const OUTBOX_KEY = "quote_outbox_v1";
const CATALOG_KEY = "quote_catalog_v1";
const DRAWING_DEBOUNCE = 1200;
const HEADER_DEBOUNCE = 800;
// The PDF appendix picture is taken after the drawing itself is saved, so it is
// never produced while the user is still drawing.
const SNAPSHOT_DEBOUNCE = 2500;

function readJson(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
  }
}

function writeJson(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch {
    /* storage full or blocked — the server copy still exists */
  }
}

const isOnline = () => (typeof navigator === "undefined" ? true : navigator.onLine !== false);

/** A request that never reached the server (as opposed to an API error). */
export function isNetworkFailure(res) {
  if (!res) return true;
  if (res.status !== false || res.error_code) return false;
  return !isOnline() || /network|timeout|failed to fetch/i.test(String(res.message || ""));
}

export function newUuid() {
  if (typeof crypto !== "undefined" && crypto.randomUUID) return crypto.randomUUID();
  return "xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx".replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === "x" ? r : (r & 0x3) | 0x8).toString(16);
  });
}

export function newElementId(prefix = "el") {
  return `${prefix}_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 7)}`;
}

export function emptyDrawing(unitSystem = DEFAULT_UNIT_SYSTEM) {
  return { version: 1, unitSystem: normalizeUnitSystem(unitSystem), elements: [], notes: [], meta: {} };
}

let drawingTimer = null;
let headerTimer = null;
let flushing = false;
let onlineListenerAttached = false;
// The drawing editor hands the store a function that rasterises its canvas.
// Only the editor can draw the quote's vector data, and it is only mounted on
// the drawing screen — everywhere else the stored snapshot simply stays as it is.
let snapshotTimer = null;
let snapshotProvider = null;
let snapshotting = false;

export const useQuoteStore = defineStore("quote", {
  state: () => ({
    uuid: null,
    quote: null,
    drawing: null,
    drawingRevision: 0,
    items: [],
    totals: null,
    priceList: null,
    priceListItems: [],
    elementTypes: [],
    attachments: [],
    // The token the attachment endpoint is called with. Kept out of the offline
    // cache on purpose: it belongs to this session, not to the quote.
    viewToken: null,
    permissions: {},
    drawingOutOfDate: false,

    loading: false,
    loadError: null,
    fromCache: false,
    saveState: "saved", // saved | pending | saving | offline | error
    lastSavedAt: null,
    pendingHeader: {},
    drawingDirty: false,
    drawingConflictResolved: false,
  }),

  getters: {
    /**
     * The attachments with a URL an `<img>` can actually load.
     *
     * A photo of a property or a page of an architect's plan is served by an
     * authenticated endpoint, never from the web root, and an image request
     * carries no Authorization header — so the token travels in the query
     * string, exactly as it does for the quote PDF. It is added here rather
     * than in `attachments` so the offline cache never holds a token, and so a
     * refreshed token reaches every image at once.
     */
    attachmentFiles: (s) =>
      s.attachments.map((a) => ({ ...a, url: appendAuthToken(a.url, s.viewToken) })),

    rules: (s) => calc.normalizeRules(s.priceList?.rules),
    // The quote row is the single source of truth for the unit system. The
    // drawing only ever carries a copy of it (its geometry is in metres), so it
    // is a fallback for an offline draft that has no quote row yet — never a
    // second setting that can disagree with the first.
    unitSystem: (s) => normalizeUnitSystem(s.quote?.unit_system, normalizeUnitSystem(s.drawing?.unitSystem)),
    locale: (s) => s.quote?.locale || "en",
    currency: (s) => s.quote?.currency || s.priceList?.currency || "USD",
    isLocalOnly: (s) => !!s.quote?.local_only,
    typeGeometry: (s) => {
      const map = { ...calc.DEFAULT_GEOMETRY };
      for (const t of s.elementTypes) map[t.code] = t.geometry;
      return map;
    },
    unpricedTypes: (s) => {
      const list = s.elementTypes.filter((t) => !t.is_priced).map((t) => t.code);
      return list.length ? list : ["room"];
    },
    typesByCode: (s) => Object.fromEntries(s.elementTypes.map((t) => [t.code, t])),
    itemsById: (s) => Object.fromEntries(s.priceListItems.map((i) => [String(i.id), i])),
    materialsByType: (s) => {
      const out = {};
      for (const item of s.priceListItems) {
        if (!item.is_active) continue;
        (out[item.element_type] ||= []).push(item);
      }
      return out;
    },
    visibleElementTypes: (s) => {
      const hidden = new Set(s.priceList?.hidden_element_types || []);
      return s.elementTypes.filter((t) => t.is_active && !hidden.has(t.code));
    },
    liveTotals(s) {
      return calc.totals(s.items, s.quote?.tax_rate || 0, this.rules);
    },
    canEdit: (s) => !!s.permissions?.can_edit,
    canApprove: (s) => !!s.permissions?.can_approve,
    canShare: (s) => !!s.permissions?.can_share,
    hasPendingChanges: (s) => s.drawingDirty || Object.keys(s.pendingHeader).length > 0 || s.saveState === "offline",
  },

  actions: {
    reset() {
      clearTimeout(drawingTimer);
      clearTimeout(headerTimer);
      clearTimeout(snapshotTimer);
      this.$reset();
    },

    /** Take a server payload (QuotesController::full) into the store. */
    apply(payload) {
      if (!payload) return;
      if (payload.quote) {
        this.quote = payload.quote;
        this.uuid = payload.quote.uuid;
      }
      if (payload.drawing) {
        this.drawing = payload.drawing.data || emptyDrawing(this.quote?.unit_system);
        this.drawingRevision = payload.drawing.revision || 0;
        this.syncDrawingUnits();
      }
      if (payload.items) this.items = payload.items;
      if (payload.totals) this.totals = payload.totals;
      if ("price_list" in payload) this.priceList = payload.price_list;
      if (payload.price_list_items) this.priceListItems = payload.price_list_items;
      if (payload.element_types) this.elementTypes = payload.element_types;
      if (payload.attachments) this.attachments = payload.attachments;
      if (payload.permissions) this.permissions = payload.permissions;
      if ("drawing_out_of_date" in payload) this.drawingOutOfDate = payload.drawing_out_of_date;
      this.fromCache = false;
      this.persistCache();
      if (this.priceList) {
        writeJson(CATALOG_KEY, {
          price_list: this.priceList,
          price_list_items: this.priceListItems,
          element_types: this.elementTypes,
          permissions: this.permissions,
        });
      }
    },

    persistCache() {
      if (!this.uuid || !this.quote) return;
      // Large images stay on the server; everything needed to keep working offline is cached.
      const { structure_image: _img, client_signature: _sig, ...quote } = this.quote;
      writeJson(CACHE_PREFIX + this.uuid, {
        quote,
        drawing: { data: this.drawing, revision: this.drawingRevision },
        items: this.items,
        totals: this.totals,
        price_list: this.priceList,
        price_list_items: this.priceListItems,
        element_types: this.elementTypes,
        attachments: this.attachments,
        permissions: this.permissions,
        drawing_out_of_date: this.drawingOutOfDate,
      });
    },

    attachOnlineListener() {
      if (onlineListenerAttached || typeof window === "undefined") return;
      onlineListenerAttached = true;
      window.addEventListener("online", () => this.flushOutbox());
    },

    /**
     * Open a quote. Re-opening the quote that is already loaded refreshes it
     * in the background (tab changes inside the quote stay instant).
     */
    async load(uuid, { background = true } = {}) {
      this.attachOnlineListener();
      const same = this.uuid === uuid && this.quote;
      if (!same) {
        this.reset();
        this.uuid = uuid;
      }
      this.loadError = null;
      await this.readViewToken();

      if (same && background) {
        if (!this.hasPendingChanges) this.refresh();
        return true;
      }

      this.loading = true;
      try {
        if (isOnline()) {
          await this.flushOutbox();
          const res = await QuoteApi.get(uuid);
          if (res?.status) {
            this.apply(res.data);
            this.restoreLocalDrawing();
            return true;
          }
          if (!isNetworkFailure(res)) {
            this.loadError = res?.message || "not_found";
            return false;
          }
        }
        return this.loadFromCache(uuid);
      } finally {
        this.loading = false;
      }
    },

    async refresh() {
      if (!this.uuid || !isOnline()) return;
      const res = await QuoteApi.get(this.uuid);
      if (res?.status && !this.hasPendingChanges) {
        this.apply(res.data);
      }
      // After the call, so a token the request itself refreshed is the one the
      // attachment images are loaded with.
      await this.readViewToken();
    },

    /** Reads the current token, which `attachmentFiles` puts on image URLs. */
    async readViewToken() {
      try {
        this.viewToken = (await getToken()) || null;
      } catch {
        this.viewToken = null;
      }
    },

    loadFromCache(uuid) {
      const cached = readJson(CACHE_PREFIX + uuid, null);
      if (!cached) {
        this.loadError = "offline_not_cached";
        return false;
      }
      this.apply(cached);
      this.fromCache = true;
      this.restoreLocalDrawing();
      return true;
    },

    /** A drawing saved offline and not yet uploaded wins over the server copy. */
    restoreLocalDrawing() {
      const entry = readJson(OUTBOX_KEY, {})[this.uuid];
      if (entry?.drawing?.drawing) {
        this.drawing = entry.drawing.drawing;
        this.saveState = "offline";
      }
      if (entry?.header) {
        this.quote = { ...this.quote, ...entry.header };
        this.saveState = "offline";
      }
    },

    // ── Offline outbox ────────────────────────────────────────────────────

    queue(uuid, kind, payload) {
      const box = readJson(OUTBOX_KEY, {});
      const entry = box[uuid] || {};
      if (kind === "header") entry.header = { ...(entry.header || {}), ...payload };
      else entry[kind] = payload;
      entry.updatedAt = Date.now();
      // Offline edits belong to the account that made them.
      entry.userId = useAuthStore().user?.id ?? entry.userId ?? null;
      box[uuid] = entry;
      writeJson(OUTBOX_KEY, box);
    },

    dequeue(uuid, kind) {
      const box = readJson(OUTBOX_KEY, {});
      if (!box[uuid]) return;
      delete box[uuid][kind];
      if (!box[uuid].create && !box[uuid].header && !box[uuid].drawing) delete box[uuid];
      writeJson(OUTBOX_KEY, box);
    },

    pendingUploads() {
      return Object.keys(readJson(OUTBOX_KEY, {})).length;
    },

    async flushOutbox() {
      if (flushing || !isOnline()) return;
      flushing = true;
      try {
        const box = readJson(OUTBOX_KEY, {});
        const currentUser = useAuthStore().user?.id ?? null;
        for (const [uuid, entry] of Object.entries(box)) {
          // Another account signed in on this device: keep its edits for when it returns.
          if (entry.userId && currentUser && entry.userId !== currentUser) continue;
          if (entry.create) {
            const res = await QuoteApi.create(entry.create);
            if (isNetworkFailure(res)) break;
            this.dequeue(uuid, "create");
            if (res?.status && this.uuid === uuid) this.apply(res.data);
          }
          if (entry.header) {
            const res = await QuoteApi.update(uuid, entry.header);
            if (isNetworkFailure(res)) break;
            this.dequeue(uuid, "header");
            if (res?.status && this.uuid === uuid) this.quote = { ...this.quote, ...res.data.quote };
          }
          if (entry.drawing) {
            // Offline work is the newest intent: it replaces the server drawing.
            const res = await QuoteApi.saveDrawing(uuid, entry.drawing.drawing, null, true);
            if (isNetworkFailure(res)) break;
            this.dequeue(uuid, "drawing");
            if (res?.status && this.uuid === uuid) {
              this.drawingRevision = res.data.revision;
              this.drawingOutOfDate = res.data.drawing_out_of_date;
              this.quote = { ...this.quote, ...res.data.quote };
            }
          }
        }
      } finally {
        flushing = false;
        if (this.uuid && !readJson(OUTBOX_KEY, {})[this.uuid] && this.saveState === "offline") {
          this.saveState = "saved";
          this.lastSavedAt = Date.now();
        }
      }
    },

    // ── Create ────────────────────────────────────────────────────────────

    async createQuote(data) {
      const uuid = newUuid();
      const payload = { ...data, uuid };

      if (isOnline()) {
        const res = await QuoteApi.create(payload);
        if (res?.status) {
          this.reset();
          this.apply(res.data);
          return { ok: true, uuid: res.data.quote.uuid };
        }
        if (!isNetworkFailure(res)) return { ok: false, message: res?.message };
      }

      // No connection: start a local draft from the last known price list.
      const catalog = readJson(CATALOG_KEY, null);
      if (!catalog) return { ok: false, code: "offline_no_catalog" };

      this.reset();
      const unitSystem = normalizeUnitSystem(data.unit_system, normalizeUnitSystem(catalog.price_list?.unit_system));
      this.uuid = uuid;
      this.quote = {
        ...data,
        uuid,
        status: "draft",
        revision: 1,
        locale: data.locale || "en",
        number_display: "—",
        currency: catalog.price_list?.currency || "USD",
        tax_label: catalog.price_list?.tax_label,
        tax_rate: catalog.price_list?.tax_rate || 0,
        unit_system: unitSystem,
        subtotal: 0,
        tax_amount: 0,
        total: 0,
        local_only: true,
      };
      this.drawing = emptyDrawing(unitSystem);
      this.priceList = catalog.price_list;
      this.priceListItems = catalog.price_list_items || [];
      this.elementTypes = catalog.element_types || [];
      this.permissions = catalog.permissions || { can_edit: true };
      this.queue(uuid, "create", payload);
      this.saveState = "offline";
      this.persistCache();
      return { ok: true, uuid, offline: true };
    },

    // ── Header (screen 0, recipient, terms…) ───────────────────────────────

    updateHeader(patch, { immediate = false } = {}) {
      if (!this.quote) return Promise.resolve(false);
      this.quote = { ...this.quote, ...patch };
      this.pendingHeader = { ...this.pendingHeader, ...patch };
      this.saveState = "pending";
      this.persistCache();
      clearTimeout(headerTimer);
      if (immediate) return this.saveHeaderNow();
      headerTimer = setTimeout(() => this.saveHeaderNow(), HEADER_DEBOUNCE);
      return Promise.resolve(true);
    },

    async saveHeaderNow() {
      clearTimeout(headerTimer);
      const patch = this.pendingHeader;
      if (!this.uuid || !Object.keys(patch).length) return true;
      this.pendingHeader = {};

      if (!isOnline() || this.isLocalOnly) {
        this.queue(this.uuid, "header", patch);
        this.saveState = "offline";
        return false;
      }
      this.saveState = "saving";
      const res = await QuoteApi.update(this.uuid, patch);
      if (res?.status) {
        this.quote = { ...this.quote, ...res.data.quote, ...this.pendingHeader };
        if (res.data.totals) this.totals = res.data.totals;
        this.markSaved();
        return true;
      }
      if (isNetworkFailure(res)) {
        this.queue(this.uuid, "header", patch);
        this.saveState = "offline";
        return false;
      }
      this.pendingHeader = { ...patch, ...this.pendingHeader };
      this.saveState = "error";
      return false;
    },

    // ── Drawing (screen 3.1) ──────────────────────────────────────────────

    setDrawing(data) {
      this.drawing = data;
      // A drawing can never carry a different unit system from its quote.
      this.syncDrawingUnits();
      this.drawingDirty = true;
      this.saveState = "pending";
      this.persistCache();
      clearTimeout(drawingTimer);
      drawingTimer = setTimeout(() => this.saveDrawingNow(), DRAWING_DEBOUNCE);
    },

    /**
     * Copy the quote's unit system onto the drawing. Geometry is stored in
     * metres whatever the setting is, so this only changes how lengths are shown
     * and typed: no coordinate is touched and no stored number is reinterpreted.
     */
    syncDrawingUnits() {
      if (!this.drawing) return;
      const system = this.unitSystem;
      if (this.drawing.unitSystem !== system) this.drawing = { ...this.drawing, unitSystem: system };
    },

    /**
     * Change the quote's unit system — the one setting that governs the whole
     * project. The drawing follows at once, and the server converts every
     * bill-of-quantities line (quantity and unit price together, so no total
     * moves) before the fresh quote is read back.
     */
    async setUnitSystem(value) {
      const next = normalizeUnitSystem(value, this.unitSystem);
      if (!this.quote || next === normalizeUnitSystem(this.quote.unit_system)) return { ok: true, changed: false };

      const ok = await this.updateHeader({ unit_system: next }, { immediate: true });
      this.syncDrawingUnits();
      this.persistCache();
      if (ok && isOnline() && !this.isLocalOnly) {
        // The converted lines and totals come from the server.
        const res = await QuoteApi.get(this.uuid);
        if (res?.status) this.apply(res.data);
      }
      return { ok: !!ok, changed: true, system: next, offline: !ok };
    },

    async saveDrawingNow() {
      clearTimeout(drawingTimer);
      if (!this.uuid || !this.drawingDirty) return true;
      const payload = this.drawing;
      this.drawingDirty = false;

      if (!isOnline() || this.isLocalOnly) {
        this.queue(this.uuid, "drawing", { drawing: payload });
        this.saveState = "offline";
        return false;
      }

      this.saveState = "saving";
      let res = await QuoteApi.saveDrawing(this.uuid, payload, this.drawingRevision);
      if (res?.error_code === "drawing_conflict") {
        // Another device saved in between — the drawing on this screen is kept.
        res = await QuoteApi.saveDrawing(this.uuid, payload, null, true);
        this.drawingConflictResolved = true;
      }
      if (res?.status) {
        this.drawingRevision = res.data.revision;
        this.quote = { ...this.quote, ...res.data.quote };
        this.drawingOutOfDate = res.data.drawing_out_of_date;
        this.dequeue(this.uuid, "drawing");
        this.markSaved();
        this.queueSnapshot();
        return true;
      }
      if (isNetworkFailure(res)) {
        this.queue(this.uuid, "drawing", { drawing: payload });
        this.saveState = "offline";
        return false;
      }
      this.drawingDirty = true;
      this.saveState = "error";
      return false;
    },

    // ── Drawing snapshot (the appendix of the quote PDF) ──────────────────

    /**
     * The drawing screen registers the function that rasterises its canvas, and
     * unregisters it when it leaves. Kept outside the state on purpose: it is a
     * callback, not data to make reactive or to cache.
     */
    setSnapshotProvider(fn) {
      clearTimeout(snapshotTimer);
      snapshotProvider = typeof fn === "function" ? fn : null;
    },

    queueSnapshot() {
      if (!snapshotProvider) return;
      clearTimeout(snapshotTimer);
      snapshotTimer = setTimeout(() => this.sendSnapshot(), SNAPSHOT_DEBOUNCE);
    },

    /**
     * Uploads a picture of the drawing for the PDF appendix. Best effort by
     * design: without it the quote PDF is produced exactly as before, so a
     * failure is never reported to the user or allowed to block a save.
     *
     * `block: false` waits for the picture to be taken — that part needs the
     * editor to still be on screen — but lets the upload finish on its own.
     */
    async sendSnapshot({ block = true } = {}) {
      clearTimeout(snapshotTimer);
      const provider = snapshotProvider;
      if (!provider || !this.uuid || this.isLocalOnly || snapshotting || !isOnline()) return false;

      snapshotting = true;

      // An emptied drawing must clear the stored picture, not leave the last
      // one behind: otherwise the quote PDF keeps an appendix showing a drawing
      // the customer no longer has. An empty payload tells the server to drop it.
      const hasElements = (this.drawing?.elements || []).length > 0;
      let image = "";
      if (hasElements) {
        try {
          image = await provider();
        } catch {
          image = null;
        }
        if (!image) {
          snapshotting = false;
          return false;
        }
      }

      const upload = QuoteApi.saveDrawingSnapshot(this.uuid, image)
        .then((res) => !!res?.status)
        .catch(() => false)
        .finally(() => {
          snapshotting = false;
        });
      return block ? upload : true;
    },

    async saveAll() {
      const [a, b] = await Promise.all([this.saveHeaderNow(), this.saveDrawingNow()]);
      // Leaving the drawing screen comes through here, so the appendix never
      // lags a change behind the drawing — without making the user wait for
      // the upload before the next screen opens.
      await this.sendSnapshot({ block: false });
      return a && b;
    },

    markSaved() {
      this.lastSavedAt = Date.now();
      this.saveState = this.drawingDirty || Object.keys(this.pendingHeader).length ? "pending" : "saved";
      this.persistCache();
    },

    validateLocal(drawing = null) {
      return calc.validate(drawing || this.drawing || emptyDrawing(), this.itemsById, this.typeGeometry, this.unpricedTypes, this.rules);
    },

    // ── Bill of quantities (screen 3.2) ───────────────────────────────────

    /**
     * Calculate the quantities. `overrideErrors` is the user's deliberate
     * approval of a drawing that still has errors (a wall that does not close):
     * it is only ever passed after the warning dialog, never by default.
     */
    async generateItems({ overrideErrors = false, reason = "" } = {}) {
      await this.saveDrawingNow();
      const res = await QuoteApi.generateItems(this.uuid, { override_errors: !!overrideErrors, reason });
      if (res?.status) {
        this.apply(res.data);
        return {
          ok: true,
          summary: res.data.summary,
          issues: res.data.issues || [],
          skipped: res.data.skipped || [],
          override: !!res.data.override,
        };
      }
      return {
        ok: false,
        code: res?.error_code,
        message: res?.message,
        issues: res?.data?.issues || [],
        canOverride: !!res?.data?.can_override,
        canApprove: res?.data?.can_approve !== false,
      };
    },

    applyItemResponse(data) {
      if (!data) return;
      if (data.item) {
        const idx = this.items.findIndex((i) => i.uuid === data.item.uuid);
        if (idx >= 0) this.items.splice(idx, 1, data.item);
        else this.items.push(data.item);
      }
      if (data.quote) this.quote = { ...this.quote, ...data.quote };
      if (data.totals) this.totals = data.totals;
      this.persistCache();
    },

    /** Edit a line; the total updates immediately and is confirmed by the server. */
    async updateItem(itemUuid, patch) {
      const idx = this.items.findIndex((i) => i.uuid === itemUuid);
      if (idx < 0) return { ok: false };
      const before = this.items[idx];

      if (!patch.reset_price && !("unit" in patch)) {
        const optimistic = { ...before };
        for (const [key, value] of Object.entries(patch)) {
          if (key === "qty") optimistic.geo_qty = Number(value) || 0;
          else optimistic[key] = value;
        }
        if ("unit_price" in patch) optimistic.price_source = Number(patch.unit_price) > 0 ? "manual" : "missing";
        this.items.splice(idx, 1, { ...optimistic, ...calc.line(optimistic, this.rules) });
      }

      const res = await QuoteApi.updateItem(this.uuid, itemUuid, patch);
      if (res?.status) {
        this.applyItemResponse(res.data);
        return { ok: true };
      }
      this.items.splice(idx, 1, before);
      return { ok: false, code: res?.error_code, message: res?.message };
    },

    async addItem(data) {
      const res = await QuoteApi.addItem(this.uuid, data);
      if (res?.status) this.applyItemResponse(res.data);
      return res?.status ? { ok: true, item: res.data.item } : { ok: false, message: res?.message };
    },

    async deleteItem(itemUuid) {
      const res = await QuoteApi.deleteItem(this.uuid, itemUuid);
      if (res?.status) {
        if (!res.data.item) this.items = this.items.filter((i) => i.uuid !== itemUuid);
        this.applyItemResponse(res.data);
      }
      return { ok: !!res?.status, message: res?.message };
    },

    async overrideQty(itemUuid, qty, reason) {
      const res = await QuoteApi.overrideQty(this.uuid, itemUuid, qty, reason);
      if (res?.status) this.applyItemResponse(res.data);
      return { ok: !!res?.status, code: res?.error_code, message: res?.message };
    },

    async changeMaterial(itemUuid, priceListItemId, updateDrawing) {
      const res = await QuoteApi.changeMaterial(this.uuid, itemUuid, priceListItemId, updateDrawing);
      if (res?.status) this.apply(res.data);
      return { ok: !!res?.status, code: res?.error_code, message: res?.message };
    },

    async savePrice(itemUuid, unitPrice) {
      const res = await QuoteApi.savePrice(this.uuid, itemUuid, unitPrice);
      if (res?.status) {
        this.applyItemResponse(res.data);
        await this.refresh();
      }
      return { ok: !!res?.status, code: res?.error_code, message: res?.message };
    },

    async switchPriceList(priceListUuid) {
      const res = await QuoteApi.switchPriceList(this.uuid, priceListUuid);
      if (res?.status) this.apply(res.data);
      return { ok: !!res?.status, message: res?.message, result: res?.data?.switch };
    },

    // ── Final quote (screen 3.4) ──────────────────────────────────────────

    async finalize() {
      await this.saveAll();
      const res = await QuoteApi.finalize(this.uuid);
      if (res?.status) this.apply(res.data);
      return { ok: !!res?.status, code: res?.error_code, message: res?.message };
    },

    async share() {
      await this.saveAll();
      const res = await QuoteApi.share(this.uuid);
      if (res?.status) this.quote = { ...this.quote, ...res.data.quote };
      return res?.status ? { ok: true, url: res.data.url } : { ok: false, code: res?.error_code, message: res?.message };
    },

    async sendEmail(email) {
      await this.saveAll();
      const res = await QuoteApi.sendEmail(this.uuid, email);
      if (res?.status) this.quote = { ...this.quote, ...res.data.quote };
      return res?.status ? { ok: true, ...res.data } : { ok: false, code: res?.error_code, message: res?.message };
    },

    async pdf(mode = "quote") {
      await this.saveAll();
      const res = await QuoteApi.pdf(this.uuid, mode);
      if (!res?.status) return { ok: false, code: res?.error_code, message: res?.message };
      // The PDF is stored privately and opened through the authenticated
      // viewer, so the link needs this user's token.
      return { ok: true, url: await withAuthToken(res.data.file_url), folderUuid: res.data.folder_uuid || null };
    },

    // ── Photos and plans (chapter 4) ──────────────────────────────────────

    async uploadAttachment(file, kind, meta, fileName) {
      const res = await QuoteApi.uploadAttachment(this.uuid, file, kind, meta, fileName);
      if (res?.status) this.attachments.push(res.data);
      return res?.status ? { ok: true, attachment: res.data } : { ok: false, message: res?.message };
    },

    async deleteAttachment(attachmentUuid) {
      const res = await QuoteApi.deleteAttachment(this.uuid, attachmentUuid);
      if (res?.status) {
        const removed = this.attachments.find((a) => a.uuid === attachmentUuid);
        this.attachments = this.attachments.filter(
          (a) => a.uuid !== attachmentUuid && !(removed?.kind === "plan_pdf" && a.meta?.source === attachmentUuid),
        );
      }
      return { ok: !!res?.status };
    },

    async planPages(attachmentUuid) {
      const res = await QuoteApi.planPages(this.uuid, attachmentUuid);
      if (res?.status) {
        this.attachments = this.attachments.filter((a) => !(a.kind === "plan_page" && a.meta?.source === attachmentUuid));
        this.attachments.push(...res.data.pages);
      }
      return res?.status ? { ok: true, pages: res.data.pages } : { ok: false, code: res?.error_code, message: res?.message };
    },

    async aiTakeoff(payload) {
      const res = await QuoteApi.aiTakeoff(this.uuid, payload);
      if (res?.status) this.apply(res.data);
      return res?.status ? { ok: true, ai: res.data.ai } : { ok: false, code: res?.error_code, message: res?.message };
    },
  },
});
