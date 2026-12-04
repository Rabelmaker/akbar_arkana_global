import {useMerchantContext} from './merchantContext';
export function useStoreAccess(){const context=useMerchantContext();return {can:(permission:string)=>{const list=context.context?.permissions??[];return list.includes(permission);}};}
