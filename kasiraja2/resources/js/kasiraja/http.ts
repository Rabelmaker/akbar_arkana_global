import {uiEnglish} from './uiMessages';
import uiExtra from './uiEnglishExtra.json';
/** Same-origin requests with one recovery attempt only after a rejected CSRF check. */
let refreshing: Promise<string> | undefined;
let channel: BroadcastChannel | undefined;
try { channel = new BroadcastChannel('kasiraja-session'); channel.onmessage = e => { if (typeof e.data?.token === 'string') setToken(e.data.token, false); }; } catch {}
export function setToken(token: string, broadcast = true) {
 const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
 if (meta && meta.content !== token) { meta.content = token; if(broadcast) channel?.postMessage({token}); }
}
export function refreshSession() {
 return refreshing ??= fetch('/session/csrf', {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},referrerPolicy:'same-origin'})
 .then(async r => {if(!r.ok) throw new Error('Sesi tidak dapat diperbarui. Silakan masuk kembali.'); const d=await r.json();setToken(d.csrf_token);return d.csrf_token as string;}).finally(()=>{refreshing=undefined;});
}
export async function apiFetch(input: RequestInfo | URL, init: RequestInit = {}): Promise<Response> {
 const url = new URL(input instanceof Request ? input.url : String(input),location.origin);
 if(url.origin!==location.origin) return fetch(input,init);
 const method=(init.method ?? (input instanceof Request ? input.method : 'GET')).toUpperCase();
 const original=input instanceof Request ? input.clone() : input;
 const send=()=>{const headers=new Headers(input instanceof Request ? input.headers : undefined);new Headers(init.headers).forEach((v,k)=>headers.set(k,v));headers.set('Accept-Language',localStorage.getItem('kasiraja.locale')==='en'?'en':'id');
 if(!['GET','HEAD','OPTIONS'].includes(method)) headers.set('X-CSRF-TOKEN',document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content??'');
 return fetch(original instanceof Request?original.clone():original,{...init,headers,credentials:'same-origin',referrerPolicy:'same-origin'});};
 let response=await send();
 if(response.status===419){await refreshSession();response=await send();}
 if(response.headers.get('content-type')?.includes('application/json')) {const data=await response.clone().json().catch(()=>null);if(data?.csrf_token)setToken(data.csrf_token);if(response.status===401&&data?.message==='Unauthenticated.')data.message='Sesi Anda berakhir. Silakan masuk kembali.';if(!response.ok&&data&&localStorage.getItem('kasiraja.locale')==='en'){const translate=(s:string)=>uiEnglish[s]??(uiExtra as Record<string,string>)[s]??s;if(typeof data.message==='string')data.message=translate(data.message);if(data.errors)for(const key of Object.keys(data.errors))data.errors[key]=data.errors[key].map(translate);response=new Response(JSON.stringify(data),{status:response.status,statusText:response.statusText,headers:response.headers});}}
 return response;
}
