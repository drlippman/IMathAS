import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { fluent } from './i18n';
import { initSandboxRpc } from './sandboxRpc';

// window.imathasSandboxed/window.wrapperOrigin are set by an inline script
// in index_frame.php only when actually running inside the sandboxed player
// iframe - unset (and this a no-op) when running unsandboxed
if (window.imathasSandboxed) {
  initSandboxRpc(window.wrapperOrigin);
}

createApp(App)
  .use(router)
  .use(fluent)
  .mount('#app');
