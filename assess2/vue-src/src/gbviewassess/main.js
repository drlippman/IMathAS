import { createApp } from 'vue';
// import router from '../router';
import DummyRouter from '../components/DummyRouter.vue';
import GBViewAssess from './GBViewAssess.vue';
import { fluent } from '../i18n';

// Vue.config.productionTip = false;

// Vue.use(VueResource)

// gbviewassess.php always runs on the main domain (questions render in a
// sandboxed frame), so unlike the player it never uses the sandbox RPC
// conduit: sandboxAjax() takes its direct path here.

const app = createApp(GBViewAssess)
  .use(fluent);

app.component('RouterLink', DummyRouter);
app.mount('#app');
