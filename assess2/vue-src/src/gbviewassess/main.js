import { createApp } from 'vue';
// import router from '../router';
import DummyRouter from '../components/DummyRouter.vue';
import GBViewAssess from './GBViewAssess.vue';
import { fluent } from '../i18n';
import { initSandboxRpc } from '../sandboxRpc';

// Vue.config.productionTip = false;

// Vue.use(VueResource)

// window.imathasSandboxed/window.wrapperOrigin are set by an inline script
// in gbviewassess_frame.php only when actually running inside the sandboxed
// player iframe - unset (and this a no-op) when running unsandboxed
if (window.imathasSandboxed) {
  initSandboxRpc(window.wrapperOrigin);
}

const app = createApp(GBViewAssess)
  .use(fluent);

app.component('RouterLink', DummyRouter);
app.mount('#app');
