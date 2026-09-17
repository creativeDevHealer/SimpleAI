import { onBeforeUnmount, onMounted, ref } from "vue";

/** Reactive browser connectivity (true while the device reports a connection). */
export function useOnline() {
  const online = ref(typeof navigator === "undefined" ? true : navigator.onLine !== false);
  const up = () => {
    online.value = true;
  };
  const down = () => {
    online.value = false;
  };
  onMounted(() => {
    window.addEventListener("online", up);
    window.addEventListener("offline", down);
  });
  onBeforeUnmount(() => {
    window.removeEventListener("online", up);
    window.removeEventListener("offline", down);
  });
  return online;
}
