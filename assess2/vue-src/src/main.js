import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { fluent } from './i18n';
import { initSandboxRpc } from './sandboxRpc';

// window.imathasSandboxed is set by an inline script in index.php only when
// actually running sandboxed (self-redirected to $CFG['sandbox-domain']) -
// unset (and this a no-op) when running unsandboxed
if (window.imathasSandboxed) {
  initSandboxRpc();
}

createApp(App)
  .use(router)
  .use(fluent)
  .mount('#app');
