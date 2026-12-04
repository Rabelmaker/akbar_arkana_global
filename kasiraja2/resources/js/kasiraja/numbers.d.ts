import '@vue/runtime-core';
declare module '@vue/runtime-core' {
    interface ComponentCustomProperties { $number(value: string | number | null | undefined): string; }
    interface GlobalComponents { TitleSwitch: typeof import('./TitleSwitch.vue')['default']; NumberInput: typeof import('./NumberInput.vue')['default']; }
}
export {};
