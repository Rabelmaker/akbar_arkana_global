import {parse} from '@vue/compiler-sfc';import {baseParse,parserOptions} from '@vue/compiler-dom';import fs from 'node:fs';import path from 'node:path';
const keys=new Set();function process(file){let source=fs.readFileSync(file,'utf8');const d=parse(source).descriptor,t=d.template;if(!t)return;const edits=[];const ast=baseParse(t.content,parserOptions);const offset=t.loc.start.offset;
function walk(n){if(n.type===2&&/[A-Za-z]/.test(n.content.trim())){const text=n.content.trim();keys.add(text);if(!text.includes('$ui'))edits.push([offset+n.loc.start.offset,offset+n.loc.end.offset, n.content.replace(text,'{{$ui('+JSON.stringify(text)+')}}')]);}
if(n.type===1){for(const prop of n.props??[]){if(prop.type===6&&['label','title','subtitle','placeholder','hint','aria-label','text','cancel-text','confirm-text'].includes(prop.name)&&prop.value&&/[A-Za-z]/.test(prop.value.content)){const text=prop.value.content;keys.add(text);edits.push([offset+prop.loc.start.offset,offset+prop.loc.end.offset,':'+prop.name+'="$ui('+JSON.stringify(text).replaceAll('&','&amp;').replaceAll('"','&quot;')+')"']);}}}
for(const c of n.children??[])walk(c);}
walk(ast);for(const [a,b,s] of edits.sort((a,b)=>b[0]-a[0]))source=source.slice(0,a)+s+source.slice(b);fs.writeFileSync(file,source);}
for(const dir of ['resources/js/kasiraja','resources/js/kasiraja/materialize'])for(const name of fs.readdirSync(dir)){if(name.endsWith('.vue'))process(path.join(dir,name));}
fs.writeFileSync('.cache/ui-phrases.json',JSON.stringify([...keys].sort(),null,2));console.log(keys.size);
