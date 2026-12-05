import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { usePreferences } from './kasiraja/preferences';
import TitleSwitch from './kasiraja/TitleSwitch.vue';
import NumberInput from './kasiraja/NumberInput.vue';
import App from './kasiraja/App.vue';
import { router } from './kasiraja/router';
import { materialize } from './kasiraja/materialize/plugin';
import '../scss/materialize-vue.scss';
import '../scss/alerts.scss';

const app = createApp(App).component('NumberInput', NumberInput).component('TitleSwitch', TitleSwitch).use(createPinia()).use(router).use(materialize);
app.config.globalProperties.$ui=(text:string)=>usePreferences().uiText(text);
app.config.globalProperties.$catalog = (text:string|null|undefined)=>usePreferences().catalogText(text);
app.config.globalProperties.$number = (value: string | number | null | undefined) => value === null || value === undefined || value === '' ? '–' : new Intl.NumberFormat(usePreferences().locale === 'en' ? 'en-ID' : 'id-ID', { maximumFractionDigits: 4 }).format(Number(value));
app.mount('#app');
