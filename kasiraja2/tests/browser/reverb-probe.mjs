// Run locally only. A fresh channel receives a synthetic security payload.
import { spawn } from 'node:child_process'
import { createInterface } from 'node:readline'
import assert from 'node:assert/strict'
const child=spawn('herd php tests/browser/reverb-probe.php',{shell:true,stdio:['pipe','pipe','inherit']})
child.on('exit',code=>console.log('Herd CLI',code))
const timer=setTimeout(()=>{child.stdin.end();console.error('Reverb probe timed out');process.exit(1)},15000)
const lines=createInterface({input:child.stdout})
let subscribe, received=false
for await(const line of lines){
 if(line.startsWith('{"auth":')){subscribe(JSON.parse(line).auth);continue}
 if(!line.startsWith('{"channel":'))continue
 const {port,key,channel}=JSON.parse(line)
 console.log('Connecting');const ws=new WebSocket('ws://127.0.0.1:'+Number(port)+'/app/'+encodeURIComponent(key)+'?protocol=7&client=js&version=8.4.0',{headers:{Origin:'http://kasiraja2.test'}})
 ws.onerror=()=>console.log('WebSocket failed');ws.onmessage=({data})=>{
 const message=JSON.parse(data);console.log(message.event);if(message.event==='pusher:error'){console.log(message.data?.code);child.stdin.end();ws.close();clearTimeout(timer);process.exitCode=1}
 if(message.event==='pusher:connection_established'){
   subscribe=auth=>ws.send(JSON.stringify({event:'pusher:subscribe',data:{channel,auth}}))
   child.stdin.write(JSON.parse(message.data).socket_id+'\n')
 }
 if(message.event==='pusher_internal:subscription_succeeded'&&message.channel===channel)child.stdin.end('subscribed\n')
 if(message.event==='security.alert'&&message.channel===channel){
 assert.deepEqual(JSON.parse(message.data),{event_id:123456})
 received=true;clearTimeout(timer);ws.close()
 console.log('PASS local Reverb synthetic security payload')
 }
 }
}
assert.ok(received,'Private event missing')
