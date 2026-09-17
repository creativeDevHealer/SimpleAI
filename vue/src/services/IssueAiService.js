import { fetchApi } from "@/plugins/axios";

export async function generateIssueFromAi(description) {
  return fetchApi("api/issues/ai-generate", {
    method: "POST",
    data: { description },
  });
}
