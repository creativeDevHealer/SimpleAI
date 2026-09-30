import { defineStore } from "pinia";
import { QuoteApi } from "@/services/QuoteService";

/**
 * The list of price quotes, as My Reports and the folder views need it.
 *
 * A quote is a document like every other report type: it is listed under My
 * Reports, filed in a folder and moved between folders. The quote screens
 * themselves use the single-quote store in `quote.js`.
 */
export const useQuotesStore = defineStore("quotes", {
  state: () => ({
    quotes: [],
    isLoading: false,
  }),

  actions: {
    async loadQuotes() {
      this.isLoading = true;
      try {
        const res = await QuoteApi.list();
        if (res?.status) this.quotes = res.data || [];
        return res;
      } catch (error) {
        console.error("Failed to load quotes:", error);
        return { status: false, message: error.message };
      } finally {
        this.isLoading = false;
      }
    },

    async deleteQuote(uuid) {
      const res = await QuoteApi.remove(uuid);
      if (res?.status) {
        this.quotes = this.quotes.filter((quote) => quote.uuid !== uuid);
      }
      return res;
    },

    async duplicateQuote(uuid) {
      const res = await QuoteApi.duplicate(uuid);
      if (res?.status) await this.loadQuotes();
      return res;
    },
  },
});
