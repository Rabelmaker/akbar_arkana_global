import {chromium} from '@playwright/test'
import {readFile,mkdir} from 'node:fs/promises'
const items=[]
for(const [folder,file] of [['modal-audit','store-inventory.json'],['platform-modal-audit','inventory.json']]){const d=JSON.parse(await readFile('docs/screenshots/rejify/'+folder+'/'+file,'utf8'));for(const c of d.cases){try{items.push({...c,img:'data:image/png;base64,'+(await readFile('docs/screenshots/rejify/'+folder+'/'+c.key+'-390-light.png')).toString('base64')})}catch{}}}
for(const key of JSON.parse(await readFile('docs/screenshots/rejify/modal-audit/deep-inventory.json','utf8'))){items.push({path:'admin nested',trigger:key,img:'data:image/png;base64,'+(await readFile('docs/screenshots/rejify/modal-audit/deep-'+key+'-390-light.png')).toString('base64')})}
await mkdir('docs/screenshots/rejify/review',{recursive:true});const b=await chromium.launch({channel:'chrome'}),p=await b.newPage({viewport:{width:960,height:1320}})
for(let n=0;n<items.length;n+=6){await p.setContent('<body style="margin:0;background:#d8dde2;display:grid;grid-template-columns:repeat(3,320px);font:13px Arial">'+items.slice(n,n+6).map((c,j)=>`<div style="height:660px;overflow:hidden;text-align:center"><p>${n+j+1}. ${c.path}: ${c.trigger}</p><img style="width:244px;height:600px" src="${c.img}"></div>`).join('')+'</body>');await p.screenshot({path:`docs/screenshots/rejify/review/review-${1+n/6}.png`})}
console.log('REVIEW',items.length,'dialogs',Math.ceil(items.length/6),'sheets');await b.close()
