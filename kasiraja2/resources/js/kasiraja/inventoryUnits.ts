import {usePreferences} from './preferences';
import definitions from '../../data/inventory-units.json';
const aliases:Record<string,string>={gram:'g',kilogram:'kg',milligram:'mg',miligram:'mg',liter:'l',litre:'l',milliliter:'ml',mililiter:'ml',buah:'pcs',pak:'pack',dozen:'lusin',pair:'pasang',tonne:'ton'};
export const canonicalUnit=(s:string)=>aliases[s.trim().toLowerCase()]??s.trim().toLowerCase();
export function unitOptions(extra:(string|undefined)[]=[]){const codes=[...definitions.map(d=>d.code),...extra].filter(Boolean).map(v=>canonicalUnit(v??''));return [...new Set(codes)].map(code=>{const d=definitions.find(d=>d.code===code);const ui=usePreferences().uiText;return {title:d?ui(d.name)+' ('+code+')':code,value:code};});}

export function purchaseUnitOptions(base:string|undefined,saved:string[]=[]){
 if(!base)return unitOptions(saved);
 const code=canonicalUnit(base),target=definitions.find(d=>d.code===code),known=saved.map(canonicalUnit);
 return unitOptions([code,...saved]).filter(o=>{const d=definitions.find(d=>d.code===o.value);return o.value===code||known.includes(o.value)||Boolean(target?.factor&&d?.factor&&d.group===target.group);});
}
