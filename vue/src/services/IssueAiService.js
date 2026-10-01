import { fetchApi } from "@/plugins/axios";
import { currentLocale } from "@/plugins/i18n";

export async function generateIssueFromAi(description) {
  return fetchApi("api/issues/ai-generate", {
    method: "POST",
    // The generated text is written straight into the report, so it has to come
    // back in the language the user is working in.
    data: { description, locale: currentLocale() },
  });
}
