// Cart lives in the browser for convenience only. The server re-prices everything at checkout.
const Cart = {
  get() { try { return JSON.parse(localStorage.getItem('ql_cart') || '{}'); } catch (e) { return {}; } },
  save(c) { localStorage.setItem('ql_cart', JSON.stringify(c)); document.dispatchEvent(new Event('cartchange')); },
  set(id, qty, name, price) { const c = this.get(); if (qty <= 0) delete c[id]; else c[id] = {qty: Math.min(20, qty), name, price}; this.save(c); },
  clear() { this.save({}); },
  count() { return Object.values(this.get()).reduce((a, i) => a + i.qty, 0); },
  total() { return Object.values(this.get()).reduce((a, i) => a + i.qty * i.price, 0); },
  items() { return Object.entries(this.get()).map(([id, i]) => ({id: +id, qty: i.qty})); }
};
