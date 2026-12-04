export function removeGuestOrder(url: string) {
 try { for (const key of Object.keys(localStorage)) {
  if (key.startsWith('kasiraja.guest-orders.') || key.startsWith('kasiraja.orders.merchant.')) { const rows=JSON.parse(localStorage.getItem(key)??'[]');if(Array.isArray(rows))localStorage.setItem(key,JSON.stringify(rows.filter(item=>item!==url))); }
  if(key.startsWith('kasiraja.customer-order.') && localStorage.getItem(key)===url)localStorage.removeItem(key);
 } } catch { /* Browser storage can be unavailable; never change the server order. */ }
}
