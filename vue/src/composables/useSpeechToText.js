import { onBeforeUnmount, ref } from "vue";

/**
 * Dictation through the browser's speech recognition (Chrome, Edge, Safari).
 * Not every in-app WebView supports it — check `supported` and fall back to typing.
 */
export function useSpeechToText() {
  const Recognition = typeof window !== "undefined" ? window.SpeechRecognition || window.webkitSpeechRecognition : null;
  const supported = !!Recognition;
  const listening = ref(false);
  let recognition = null;

  function start(onText, lang = "en-US") {
    if (!supported || listening.value) return;
    recognition = new Recognition();
    recognition.lang = lang;
    recognition.continuous = true;
    recognition.interimResults = false;
    recognition.onresult = (event) => {
      for (let i = event.resultIndex; i < event.results.length; i++) {
        if (event.results[i].isFinal) onText(event.results[i][0].transcript.trim());
      }
    };
    recognition.onend = () => {
      listening.value = false;
    };
    recognition.onerror = () => {
      listening.value = false;
    };
    recognition.start();
    listening.value = true;
  }

  function stop() {
    recognition?.stop();
    listening.value = false;
  }

  onBeforeUnmount(stop);
  return { supported, listening, start, stop };
}
