import {usePreferences} from './preferences';
import { ref } from 'vue';
export const alertOpen = ref(false);
let queue:Promise<unknown>=Promise.resolve();
function show(options: import('sweetalert2').SweetAlertOptions){const result=queue.then(()=>display(options));queue=result.catch(()=>{});return result;}
async function display(options: import('sweetalert2').SweetAlertOptions) {
    const { default: Swal } = await import('sweetalert2');
    alertOpen.value = true;
    try {
        const style = getComputedStyle(document.querySelector('.v-application') ?? document.documentElement);
        return await Swal.fire({ allowOutsideClick: false, allowEscapeKey: false, heightAuto: false, scrollbarPadding: false, buttonsStyling: false, 
            background: `rgb(${style.getPropertyValue('--v-theme-surface') || '255,255,255'})`, color: `rgb(${style.getPropertyValue('--v-theme-on-surface') || '28,29,29'})`,
            customClass: { popup: 'kasiraja-swal', confirmButton: 'kasiraja-swal-confirm', cancelButton: 'kasiraja-swal-cancel' }, ...options, title: typeof options.title==='string'?usePreferences().uiText(options.title):options.title,text:options.text?usePreferences().uiText(options.text):options.text,confirmButtonText:usePreferences().uiText(options.confirmButtonText??'OK'),cancelButtonText:usePreferences().uiText(options.cancelButtonText??'Batal') });
    } finally { alertOpen.value = false; }
}
export const notify = (kind: 'success' | 'error' | 'warning' | 'info', text: string) => show({ icon: kind, title: ({success:'Berhasil',error:'Gagal',warning:'Perhatian',info:'Informasi'})[kind], text });
export async function confirmDelete(text: string) { return (await show({ icon: 'warning', title: 'Konfirmasi hapus', text, showCancelButton: true, confirmButtonText: 'Ya, hapus', focusCancel: true })).isConfirmed; }

export async function confirmAction(title: string, text: string, label = 'Ya, lanjutkan') { return (await show({ icon: 'question', title, text, showCancelButton: true, confirmButtonText: label, focusCancel: true })).isConfirmed; }
