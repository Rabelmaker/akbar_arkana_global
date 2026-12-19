import { apiFetch } from './http';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
let pending:Promise<Echo<'reverb'>|undefined>|undefined;const users=new Map<string,number>();
async function client(){return pending??=(async()=>{const r=await apiFetch('/api/v1/realtime',{headers:{Accept:'application/json'}});if(!r.ok)return;const c=await r.json();if(!c.key)return;return new Echo({broadcaster:'reverb',client:new Pusher(c.key,{wsHost:c.host,wsPort:Number(c.port),wssPort:Number(c.port),forceTLS:c.scheme==='https',enabledTransports:['ws','wss'],cluster:'',channelAuthorization:{endpoint:'/broadcasting/auth',transport:'ajax',customHandler:(params,callback)=>{void apiFetch('/broadcasting/auth',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},body:JSON.stringify({socket_id:params.socketId,channel_name:params.channelName})}).then(async r=>{if(!r.ok)throw new Error('Otorisasi kanal gagal.');callback(null,await r.json());}).catch(e=>callback(e,null));}}})});})();}
export async function ordersRealtime(shop:number,changed:()=>void){
 const echo=await client();if(!echo)return ()=>{};
 const name='stores.'+shop+'.orders',channel=echo.private(name);users.set(name,(users.get(name)??0)+1);channel.listen('.order.changed',changed);const connection=(echo.connector as any).pusher.connection;connection.bind('connected',changed);
 return ()=>{channel.stopListening('.order.changed',changed);connection.unbind('connected',changed);const count=(users.get(name)??1)-1;if(count<=0){users.delete(name);echo.leave(name);}else users.set(name,count);};
}

export async function reservationsRealtime(shop:number,changed:(event?:{merchant_id:number;reservation_id:number})=>void){const echo=await client();if(!echo)return ()=>{};const name='stores.'+shop+'.reservations',channel=echo.private(name);users.set(name,(users.get(name)??0)+1);channel.listen('.reservation.changed',changed);return ()=>{channel.stopListening('.reservation.changed',changed);const count=(users.get(name)??1)-1;if(count<=0){users.delete(name);echo.leave(name);}else users.set(name,count);};}

export async function securityRealtime(changed:()=>void) {
 const echo=await client()
 if(!echo)return ()=>{}
 const channel=echo.private('platform.security')
 channel.listen('.security.alert',changed)
 return ()=>{channel.stopListening('.security.alert',changed);echo.leave('platform.security')}
}
