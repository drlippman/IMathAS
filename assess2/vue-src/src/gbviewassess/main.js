import { createApp } from 'vue';
// import router from '../router';
import DummyRouter from '../components/DummyRouter.vue';
import GBViewAssess from './GBViewAssess.vue';
import { fluent } from '../i18n';
import { initSandboxRpc } from '../sandboxRpc';

// Vue.config.productionTip = false;

// Vue.use(VueResource)

// window.imathasSandboxed is set by an inline script in gbviewassess.php
// only when actually running sandboxed (self-redirected to
// $CFG['sandbox-domain']) - unset (and this a no-op) when running unsandboxed
if (window.imathasSandboxed) {
  initSandboxRpc();
}

const app = createApp(GBViewAssess)
  .use(fluent);

app.component('RouterLink', DummyRouter);
app.mount('#app');
