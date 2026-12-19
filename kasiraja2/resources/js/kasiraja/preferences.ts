import uiExtra from './uiEnglishExtra.json';
import {uiEnglish} from './uiMessages';
import { defineStore } from 'pinia';
import { nextTick, ref, watch } from 'vue';

type Theme = 'light' | 'dark';
type Locale = 'id' | 'en';

export const usePreferences = defineStore('preferences', () => {
    const catalog=ref<Record<string,string>>({});
    const catalogText=(text:string|null|undefined)=>locale.value==='en'?(catalog.value[text??'']??text??''):(text??'');
    const savedTheme = localStorage.getItem('kasiraja.theme');
    const theme = ref<Theme>(savedTheme === 'dark' ? 'dark' : 'light');
    const locale = ref<Locale>(localStorage.getItem('kasiraja.locale') === 'en' ? 'en' : 'id');

    function applyTheme() {
        const dark = theme.value === 'dark';
        const root = document.documentElement;
        root.classList.toggle('dark-style', dark);
        root.classList.toggle('light-style', !dark);
        root.style.colorScheme = dark ? 'dark' : 'light';
    }

    let changingTheme = false;
    async function toggleTheme() {
        if (changingTheme) return;
        const next = theme.value === 'light' ? 'dark' : 'light';
        const documentWithTransition = document as Document & { startViewTransition?: (update: () => Promise<void>) => { finished: Promise<void> } };
        if (documentWithTransition.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
            changingTheme = true;
            try {
                await documentWithTransition.startViewTransition(async () => { theme.value = next; await nextTick(); }).finished;
            } catch { theme.value = next; }
            finally { changingTheme = false; }
        } else { theme.value = next; }
    }
    watch(theme, (value) => {
        localStorage.setItem('kasiraja.theme', value);
        applyTheme();
    }, { immediate: true });
    watch(locale, (value) => {
        localStorage.setItem('kasiraja.locale', value);
        document.documentElement.lang = value;
    }, { immediate: true });

    return {uiText:(text:string)=>locale.value==='en'?(uiEnglish[text]??(uiExtra as Record<string,string>)[text]??text):text, catalog,catalogText, theme, locale, toggleTheme, t: (id: string, en: string) => locale.value === 'id' ? id : en };
});
