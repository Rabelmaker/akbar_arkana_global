import '@vue/runtime-core';
declare module '@vue/runtime-core' {
    interface ComponentCustomProperties { $uiOptions<T>(items:T[]|undefined):T[]; $ui(text:string):string; $catalog(text:string|null|undefined):string; $number(value: string | number | null | undefined): string; }
    interface GlobalComponents { TitleSwitch: typeof import('./TitleSwitch.vue')['default']; NumberInput: typeof import('./NumberInput.vue')['default']; }
}
export {};
