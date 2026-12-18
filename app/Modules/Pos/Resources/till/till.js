// Till app: an offline-first point of sale.
//
// Everything a sale needs is kept in IndexedDB (db.js). A sale is saved on the device first, printed,
// and put in the outbox; a background loop sends the outbox to /api/pos/v1/push and pulls catalog
// changes from /api/pos/v1/pull. The internet can drop at any time: the cashier does not notice.
//
// Rules this file follows (POS design doc):
//  - records made here get a UUID; the server stores each UUID once, so resending is always safe;
//  - invoice numbers come from this till's own series (prefix + counter), so tills never clash;
//  - a sale keeps the name, price and tax it was sold at;
//  - stock is never checked before a sale (it can go below zero; the manager is told).

import { db } from './db.js';
import { gstLine, isInterState, money, toPaise } from './gst.js';

const API = '/api/pos/v1';
const PUSH_EVERY = 5_000;
const PULL_EVERY = 60_000;
const IDLE_LOCK = 10 * 60_000;
const T = JSON.parse(document.getElementById('till-text').textContent);
const t = (key, vars = {}) => Object.entries(vars).reduce((s, [k, v]) => s.replaceAll(':' + k, v), T[key] ?? key);

const state = {
    token: null,
    settings: null, // { store, register, pin_rounds }
    series: null, // { sale: {financial_year, prefix, last_number}, credit_note: {...} }
    staff: [],
    user: null,
    shift: null,
    cart: null,
    category: null,
    lastSync: null,
    pending: 0,
    syncing: false,
    cat: { variants: new Map(), barcodes: new Map(), categories: [], stock: new Map(), customers: [], taxes: new Map() },
};

// ---------------------------------------------------------------- helpers

const $ = (sel) => document.querySelector(sel);
const uuid = () => crypto.randomUUID();
const now = () => new Date().toISOString();

/** Build an element. Text always goes through textContent (no HTML injection from data). */
function h(tag, attrs = {}, ...children) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
        if (v === null || v === undefined || v === false) continue;
        if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
        else if (k === 'class') el.className = v;
        else if (k === 'text') el.textContent = v;
        else el.setAttribute(k, v === true ? '' : v);
    }
    for (const c of children.flat()) if (c !== null && c !== undefined && c !== false) el.append(c instanceof Node ? c : document.createTextNode(String(c)));
    return el;
}

function show(id) {
    document.querySelectorAll('.screen').forEach((s) => (s.hidden = s.id !== id));
}

function toast(message, kind = '') {
    const el = $('#toast');
    el.textContent = message;
    el.className = 'toast ' + kind;
    el.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => (el.hidden = true), 3500);
}

function modal(title, ...content) {
    $('#modal-title').textContent = title;
    $('#modal-body').replaceChildren(...content);
    $('#modal').hidden = false;
}
function closeModal() {
    $('#modal').hidden = true;
    $('#search')?.focus();
}

function can(permission) {
    return state.user?.permissions?.includes(permission);
}

function qtyText(q) {
    return String(Math.round(q * 1000) / 1000);
}

// ---------------------------------------------------------------- server

async function api(path, options = {}) {
    const res = await fetch(API + path, {
        ...options,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(state.token ? { Authorization: 'Bearer ' + state.token } : {}) },
    });
    const body = await res.json().catch(() => ({}));
    if (res.status === 401 && state.token) {
        if (body.wipe) await wipe();
        throw Object.assign(new Error(body.message || 'Unauthorised'), { status: 401 });
    }
    if (!res.ok) throw Object.assign(new Error(body.message || 'Request failed'), { status: res.status, body });
    return body;
}

async function wipe() {
    await db.wipe();
    state.token = null;
    alert(t('wiped'));
    location.reload();
}

/** Save what the server sends. Invoice counters only move forward (the device may be ahead of the server). */
async function saveSettings(payload) {
    state.settings = { store: payload.store, register: payload.register, pin_rounds: payload.pin_rounds };
    await db.kv('settings', state.settings);
    const local = (await db.kv('series')) ?? {};
    for (const kind of ['sale', 'credit_note']) {
        const server = payload.series[kind];
        const mine = local[kind];
        local[kind] = mine && mine.financial_year === server.financial_year && mine.last_number > server.last_number ? mine : server;
    }
    state.series = local;
    await db.kv('series', local);
}

async function saveData(data) {
    for (const [table, store] of [['categories', 'categories'], ['tax_rates', 'tax_rates'], ['products', 'products'], ['variants', 'variants'],
        ['barcodes', 'barcodes'], ['store_prices', 'store_prices'], ['stock', 'stock'], ['customers', 'customers']]) {
        await db.merge(store, data[table]);
    }
    if (data.staff) await db.replace('staff', data.staff);
}

async function pull(first = false) {
    let cursors = (await db.kv('cursors')) ?? {};
    for (let page = 0; page < 50; page++) {
        const query = new URLSearchParams();
        for (const [k, v] of Object.entries(cursors)) if (v) query.append(`cursors[${k}]`, v);
        const res = first && page === 0 ? await api('/bootstrap') : await api('/pull?' + query);
        if (res.series) await saveSettings(res);
        else if (res.store && state.settings) {
            state.settings.store = res.store;
            await db.kv('settings', state.settings);
        }
        await saveData(res.data);
        cursors = res.cursors;
        await db.kv('cursors', cursors);
        if (!res.has_more) break;
    }
    await markSynced();
    await loadCatalog();
}

async function push() {
    const items = (await db.all('outbox')).slice(0, 50);
    if (!items.length) return;
    const res = await api('/push', { method: 'POST', body: JSON.stringify({ batch_id: uuid(), records: items.map(({ type, data }) => ({ type, data })) }) });
    for (const [i, result] of res.results.entries()) {
        const item = items[i];
        if (result.status === 'retry') continue;
        await db.del('outbox', item.seq);
        const store = { sale: 'sales', return: 'returns', shift: 'shifts', void: 'sales' }[item.type];
        const id = item.type === 'void' ? item.data.sale_id : item.data.id;
        const record = store && (await db.get(store, id));
        if (record) {
            record.sync = result.status === 'error' ? { error: result.message } : 'sent';
            await db.put(store, record);
        }
        if (result.status === 'error') toast(t('problem', { message: result.message }), 'danger');
    }
    await markSynced();
}

async function markSynced() {
    state.lastSync = Date.now();
    await db.kv('last_sync', state.lastSync);
}

async function syncNow(force = false) {
    if (state.syncing || !state.token || !navigator.onLine) return renderSync();
    state.syncing = true;
    try {
        // A failed upload must not stop the till from getting new products and prices.
        try {
            await push();
        } catch (e) {
            if (e.status === 401) throw e;
            console.warn('push', e);
        }
        if (force || Date.now() - (state.lastPull ?? 0) > PULL_EVERY) {
            await pull();
            state.lastPull = Date.now();
        }
    } catch (e) {
        if (e.status !== 401) console.warn('sync', e);
    } finally {
        state.syncing = false;
        await renderSync();
    }
}

async function addToOutbox(type, data, handles) {
    handles.outbox.add({ type, data, at: now() });
}

// ---------------------------------------------------------------- catalog in memory (fast search, works offline)

async function loadCatalog() {
    const [variants, products, taxes, barcodes, prices, stock, categories, customers, staff] = await Promise.all(
        ['variants', 'products', 'tax_rates', 'barcodes', 'store_prices', 'stock', 'categories', 'customers', 'staff'].map((s) => db.all(s)));
    const productMap = new Map(products.map((p) => [p.id, p]));
    const priceMap = new Map(prices.map((p) => [p.variant_id, Number(p.price)]));
    state.cat.taxes = new Map(taxes.map((r) => [r.id, r]));
    state.cat.variants = new Map();
    for (const v of variants) {
        const p = productMap.get(v.product_id);
        if (!p || !p.is_active || !v.is_active) continue;
        const tax = state.cat.taxes.get(v.tax_rate_id ?? p.tax_rate_id) ?? { rate_bp: 0, cess_bp: 0 };
        state.cat.variants.set(v.id, {
            id: v.id, sku: v.sku, name: v.name ? `${p.name} · ${v.name}` : p.name, product: p, category_id: p.category_id,
            price: priceMap.get(v.id) ?? Number(v.price), mrp: v.mrp, inclusive: !!v.prices_include_tax,
            rate_bp: Number(tax.rate_bp), cess_bp: Number(tax.cess_bp), hsn: p.hsn_code, byWeight: !!p.sold_by_weight, search: `${p.name} ${v.name} ${v.sku}`.toLowerCase(),
        });
    }
    state.cat.barcodes = new Map(barcodes.map((b) => [b.barcode, b.variant_id]));
    state.cat.stock = new Map(stock.map((s) => [s.variant_id, Number(s.quantity)]));
    state.cat.categories = categories.filter((c) => c.is_active).sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name));
    state.cat.customers = customers;
    state.staff = staff;
    if (!$('#screen-sell').hidden) renderCatalog();
}

// ---------------------------------------------------------------- 1. activation

async function activate(event) {
    event.preventDefault();
    $('#activate-error').textContent = '';
    if (!navigator.onLine) return ($('#activate-error').textContent = t('need_net'));
    try {
        const res = await api('/activate', { method: 'POST', body: JSON.stringify({ code: $('#activate-code').value.trim().toUpperCase(), device_label: navigator.userAgent.slice(0, 120) }) });
        state.token = res.token;
        await db.kv('token', res.token);
        await saveSettings(res);
        toast(t('loading'));
        await pull(true);
        state.lastPull = Date.now();
        showLock();
        startSyncLoop();
    } catch (e) {
        $('#activate-error').textContent = e.status === 422 ? t('wrong_code') : e.message;
    }
}

// ---------------------------------------------------------------- 2. lock screen and PIN

function showLock() {
    state.user = null;
    $('#lock-store').textContent = `${state.settings.store.name} · ${state.settings.register.code}`;
    $('#pin-form').hidden = true;
    const list = $('#staff-list');
    list.hidden = false;
    list.replaceChildren(...(state.staff.length ? state.staff.map((s) => h('button', { class: 'btn staff', onclick: () => askPin(s), text: s.name })) : [h('p', { class: 'muted', text: t('no_staff') })]));
    show('screen-lock');
    renderSync();
}

function askPin(person) {
    $('#staff-list').hidden = true;
    $('#pin-form').hidden = false;
    $('#pin-form').dataset.id = person.id;
    $('#pin-name').textContent = person.name;
    $('#pin-error').textContent = '';
    $('#pin-input').value = '';
    $('#pin-input').focus();
}

async function pinHash(pin, salt, rounds) {
    const enc = new TextEncoder();
    const key = await crypto.subtle.importKey('raw', enc.encode(pin), 'PBKDF2', false, ['deriveBits']);
    const bits = await crypto.subtle.deriveBits({ name: 'PBKDF2', salt: enc.encode(salt), iterations: rounds, hash: 'SHA-256' }, key, 256);
    return btoa(String.fromCharCode(...new Uint8Array(bits)));
}

async function checkPin(event) {
    event.preventDefault();
    if (!crypto.subtle) return ($('#pin-error').textContent = t('needs_secure'));
    const person = state.staff.find((s) => s.id === Number($('#pin-form').dataset.id));
    const hash = await pinHash($('#pin-input').value, person.pin_salt, state.settings.pin_rounds ?? 100000);
    if (hash !== person.pin_hash) {
        $('#pin-input').value = '';
        return ($('#pin-error').textContent = t('wrong_pin'));
    }
    state.user = person;
    const shifts = await db.all('shifts');
    state.shift = shifts.find((s) => s.status === 'open') ?? null;
    if (!state.shift) {
        show('screen-shift');
        return $('#shift-float').focus();
    }
    startSelling();
}

// ---------------------------------------------------------------- 3. shift

async function openShift(event) {
    event.preventDefault();
    const shift = { id: uuid(), opened_by: state.user.id, opened_at: now(), opening_float: toPaise($('#shift-float').value) ?? 0, status: 'open' };
    await db.atomic(['shifts', 'outbox'], (s) => {
        s.shifts.put({ ...shift, sync: 'waiting' });
        addToOutbox('shift', shift, s);
    });
    state.shift = shift;
    startSelling();
    syncNow();
}

async function shiftSummary() {
    const sales = (await db.all('sales')).filter((s) => s.shift_id === state.shift.id);
    const returns = (await db.all('returns')).filter((r) => r.shift_id === state.shift.id);
    const byMethod = {};
    let count = 0;
    for (const s of sales.filter((x) => x.status !== 'voided')) {
        count++;
        for (const p of s.payments) byMethod[p.method] = (byMethod[p.method] ?? 0) + p.amount;
        byMethod.cash = (byMethod.cash ?? 0) - (s.change_given ?? 0);
    }
    const cashRefunds = returns.filter((r) => r.refund_method === 'cash').reduce((a, r) => a + r.total, 0);
    const expected = state.shift.opening_float + (byMethod.cash ?? 0) - cashRefunds;
    return { count, returns: returns.length, byMethod, cashRefunds, expected, total: sales.filter((x) => x.status !== 'voided').reduce((a, s) => a + s.total, 0) };
}

async function shiftPanel() {
    const sum = await shiftSummary();
    const counted = h('input', { class: 'input big', inputmode: 'decimal', id: 'counted' });
    const rows = [
        [t('float'), money(state.shift.opening_float)], [t('sales_count'), sum.count], [t('total'), money(sum.total)],
        ...Object.entries(sum.byMethod).map(([m, a]) => [t(m), money(a)]), [t('cash_refunds'), money(-sum.cashRefunds)], [t('expected'), money(sum.expected)],
    ];
    modal(t('shift'),
        h('dl', { class: 'summary' }, rows.flatMap(([k, v]) => [h('dt', { text: k }), h('dd', { text: String(v) })])),
        h('div', { class: 'row' }, h('button', { class: 'btn', onclick: () => printShift('x_report_title', sum), text: t('x_report') })),
        can('pos.shift.close') ? h('form', { class: 'stack', onsubmit: (e) => closeShift(e, sum) }, h('label', { for: 'counted', text: t('counted') }), counted,
            h('button', { class: 'btn primary', text: t('close_shift') })) : h('p', { class: 'muted', text: t('no_perm') }));
}

async function closeShift(event, sum) {
    event.preventDefault();
    const counted = toPaise($('#counted').value);
    if (counted === null) return;
    const closed = { ...state.shift, status: 'closed', closed_by: state.user.id, closed_at: now(), expected_cash: sum.expected, counted_cash: counted, difference: counted - sum.expected };
    delete closed.sync;
    await db.atomic(['shifts', 'outbox'], (s) => {
        s.shifts.put({ ...closed, sync: 'waiting' });
        addToOutbox('shift', closed, s);
    });
    state.shift = closed;
    printShift('z_report', { ...sum, counted, difference: counted - sum.expected });
    closeModal();
    state.shift = null;
    syncNow();
    showLock();
}

// ---------------------------------------------------------------- 4. selling

function newCart() {
    return { id: uuid(), lines: [], customer: null, gstin: '' };
}

function startSelling() {
    state.cart ??= newCart();
    $('#bar-store').textContent = state.settings.store.name;
    $('#bar-till').textContent = state.settings.register.code;
    $('#bar-user').textContent = state.user.name;
    show('screen-sell');
    renderCatalog();
    renderCart();
    renderHeld();
    checkOfflineLock();
    $('#search').focus();
}

function renderCatalog() {
    const chips = [h('button', { class: 'chip' + (state.category === null ? ' on' : ''), onclick: () => ((state.category = null), renderCatalog()), text: '★' })];
    for (const c of state.cat.categories) {
        const chip = h('button', { class: 'chip' + (state.category === c.id ? ' on' : ''), onclick: () => ((state.category = c.id), renderCatalog()), text: c.name });
        if (c.color) chip.style.borderColor = c.color; // CSSOM, not a style attribute (the CSP allows no inline styles)
        chips.push(chip);
    }
    $('#categories').replaceChildren(...chips);

    const term = $('#search').value.trim().toLowerCase();
    let list = [...state.cat.variants.values()];
    if (term) list = list.filter((v) => v.search.includes(term));
    else if (state.category !== null) list = list.filter((v) => v.category_id === state.category);
    list = list.slice(0, 120);
    $('#products').replaceChildren(...list.map((v) => {
        const stock = state.cat.stock.get(v.id);
        return h('button', { class: 'product', onclick: () => addVariant(v) },
            h('span', { class: 'name', text: v.name }),
            h('span', { class: 'price', text: money(v.price) }),
            v.product.track_stock && stock !== undefined ? h('span', { class: 'stock' + (stock <= 0 ? ' out' : ''), text: `${t('stock')}: ${qtyText(stock)}` }) : null);
    }));
}

/** Enter in the search box: a barcode or SKU adds the item at once (scanners type then press Enter). */
function onSearchKey(event) {
    if (event.key !== 'Enter') return;
    const code = $('#search').value.trim();
    if (!code) return;
    const id = state.cat.barcodes.get(code) ?? [...state.cat.variants.values()].find((v) => v.sku.toLowerCase() === code.toLowerCase())?.id;
    const variant = id && state.cat.variants.get(id);
    if (variant) {
        addVariant(variant);
        $('#search').value = '';
        renderCatalog();
    } else {
        const matches = [...state.cat.variants.values()].filter((v) => v.search.includes(code.toLowerCase()));
        if (matches.length === 1) {
            addVariant(matches[0]);
            $('#search').value = '';
            renderCatalog();
        } else if (!matches.length) toast(t('not_found', { code }), 'danger');
    }
}

/**
 * Out-of-stock check. Only when the store has "Allow negative stock" switched off and the product tracks stock.
 * The till's count can be out of date (another till may have sold, stock may have come in), so a manager
 * with "Point of sale: oversell" can still sell after confirming; others are stopped. The server always
 * accepts what the till sold: it already happened.
 */
function stockAllows(v, wantedQty, exceptLineId = null) {
    if (!v || !v.product.track_stock || state.settings?.store?.allow_negative_stock !== false) return true;
    const inOtherLines = state.cart.lines.filter((l) => l.variant_id === v.id && l.id !== exceptLineId).reduce((a, l) => a + l.quantity, 0);
    const onShelf = state.cat.stock.get(v.id) ?? 0;
    if (inOtherLines + wantedQty <= onShelf) return true;
    const stock = qtyText(Math.max(0, onShelf));
    if (can('pos.oversell')) return confirm(t('oversell_confirm', { name: v.name, stock }));
    toast(t('out_of_stock', { name: v.name, stock }), 'danger');
    return false;
}

function addVariant(v, qty = 1) {
    if (checkOfflineLock()) return;
    if (v.byWeight) return editLine(null, v);
    const line = state.cart.lines.find((l) => l.variant_id === v.id && l.unit_price === v.price && !l.discount);
    if (!stockAllows(v, (line?.quantity ?? 0) + qty, line?.id)) return;
    if (line) line.quantity = Math.round((line.quantity + qty) * 1000) / 1000;
    else state.cart.lines.push({ id: uuid(), variant_id: v.id, name: v.name, sku: v.sku, hsn_code: v.hsn, quantity: qty, unit_price: v.price, list_price: v.price, discount: 0, tax_rate_bp: v.rate_bp, cess_bp: v.cess_bp, inclusive: v.inclusive });
    renderCart();
}

/** Each line's GST, and the bill totals, exactly as they will be stored. */
function computeCart(cart) {
    const inter = isInterState(state.settings.store.state_code, cart.gstin);
    const lines = cart.lines.map((l, i) => {
        const amount = Math.round(l.quantity * l.unit_price) - l.discount;
        return { ...l, line_no: i + 1, ...gstLine(amount, l.tax_rate_bp, l.cess_bp, l.inclusive, inter) };
    });
    const sum = (k) => lines.reduce((a, l) => a + l[k], 0);
    const exact = sum('line_total');
    const total = Math.round(exact / 100) * 100;
    return {
        lines, subtotal: lines.reduce((a, l) => a + Math.round(l.quantity * l.unit_price), 0), discount_total: sum('discount'),
        taxable_total: sum('taxable_value'), cgst_total: sum('cgst'), sgst_total: sum('sgst'), igst_total: sum('igst'), cess_total: sum('cess'),
        round_off: total - exact, total, items: lines.reduce((a, l) => a + l.quantity, 0),
    };
}

function renderCart() {
    const c = computeCart(state.cart);
    $('#cart-customer').textContent = state.cart.customer?.name ?? t('walk_in');
    $('#cart-lines').replaceChildren(...(c.lines.length ? c.lines.map((l) => h('li', { class: 'line', onclick: () => editLine(l) },
        h('div', { class: 'grow' }, h('div', { class: 'name', text: l.name }),
            h('div', { class: 'muted small', text: `${qtyText(l.quantity)} × ${money(l.unit_price)}${l.discount ? ` − ${money(l.discount)}` : ''}` })),
        h('div', { class: 'qty' },
            h('button', { class: 'btn small', 'aria-label': '−', onclick: (e) => (e.stopPropagation(), changeQty(l.id, -1)), text: '−' }),
            h('button', { class: 'btn small', 'aria-label': '+', onclick: (e) => (e.stopPropagation(), changeQty(l.id, 1)), text: '+' })),
        h('div', { class: 'amount', text: money(l.line_total) }))) : [h('li', { class: 'muted empty', text: t('cart_empty') })]));
    const gst = c.cgst_total + c.sgst_total + c.igst_total + c.cess_total;
    $('#cart-totals').replaceChildren(h('dl', { class: 'summary' },
        h('dt', { text: t('items') }), h('dd', { text: qtyText(c.items) }),
        h('dt', { text: t('taxable') }), h('dd', { text: money(c.taxable_total) }),
        h('dt', { text: t('gst') }), h('dd', { text: money(gst) }),
        c.round_off ? [h('dt', { text: t('round_off') }), h('dd', { text: money(c.round_off) })] : null,
        h('dt', { class: 'big', text: t('total') }), h('dd', { class: 'big', text: money(c.total) })));
    $('#btn-pay').disabled = !c.lines.length;
    saveCartDraft();
}

function changeQty(lineId, delta) {
    const line = state.cart.lines.find((l) => l.id === lineId);
    if (delta > 0 && !stockAllows(state.cat.variants.get(line.variant_id), line.quantity + delta, line.id)) return;
    line.quantity = Math.round((line.quantity + delta) * 1000) / 1000;
    if (line.quantity <= 0) state.cart.lines = state.cart.lines.filter((l) => l.id !== lineId);
    renderCart();
}

/** Line editor: quantity, discount and price change (the last two need permission). */
function editLine(line, variant = null) {
    const isNew = !line;
    const v = variant ?? state.cat.variants.get(line.variant_id);
    const qty = h('input', { class: 'input big', inputmode: 'decimal', value: isNew ? '' : qtyText(line.quantity), id: 'edit-qty' });
    const price = h('input', { class: 'input', inputmode: 'decimal', value: ((isNew ? v.price : line.unit_price) / 100).toFixed(2), disabled: !can('pos.price_override'), id: 'edit-price' });
    const discount = h('input', { class: 'input', inputmode: 'decimal', value: isNew ? '0' : (line.discount / 100).toFixed(2), disabled: !can('pos.discount'), id: 'edit-discount' });
    modal(v?.name ?? line.name, h('form', {
        class: 'stack', onsubmit: (e) => {
            e.preventDefault();
            const q = parseFloat(qty.value.replace(',', '.'));
            if (!(q > 0)) return removeLine();
            const unit = toPaise(price.value) ?? v.price;
            const disc = Math.max(0, toPaise(discount.value) ?? 0);
            if (v.mrp && unit > v.mrp) return toast('MRP ' + money(v.mrp), 'danger');
            if ((isNew || q > line.quantity) && !stockAllows(v, q, line?.id)) return;
            if (isNew) state.cart.lines.push({ id: uuid(), variant_id: v.id, name: v.name, sku: v.sku, hsn_code: v.hsn, quantity: q, unit_price: unit, list_price: v.price, discount: disc, tax_rate_bp: v.rate_bp, cess_bp: v.cess_bp, inclusive: v.inclusive });
            else Object.assign(line, { quantity: Math.round(q * 1000) / 1000, unit_price: unit, discount: Math.min(disc, Math.round(q * unit)) });
            closeModal();
            renderCart();
        },
    }, h('label', { for: 'edit-qty', text: t('qty') }), qty, h('label', { for: 'edit-price', text: t('price') }), price,
        h('label', { for: 'edit-discount', text: t('discount') }), discount,
        h('div', { class: 'row' }, isNew ? null : h('button', { type: 'button', class: 'btn danger', onclick: removeLine, text: t('remove') }), h('button', { class: 'btn primary grow', text: t('save') }))));
    qty.focus();
    function removeLine() {
        if (line) state.cart.lines = state.cart.lines.filter((l) => l.id !== line.id);
        closeModal();
        renderCart();
    }
}

function customerPanel() {
    const input = h('input', { class: 'input', placeholder: t('search_customer'), 'aria-label': t('search_customer') });
    const list = h('div', { class: 'list' });
    const gstin = h('input', { class: 'input', value: state.cart.gstin, maxlength: 15, placeholder: '07ABCDE1234F1Z5', 'aria-label': t('customer_gstin') });
    const draw = () => {
        const q = input.value.trim().toLowerCase();
        const found = q ? state.cat.customers.filter((c) => `${c.name} ${c.phone ?? ''} ${c.email ?? ''}`.toLowerCase().includes(q)).slice(0, 30) : [];
        list.replaceChildren(h('button', { class: 'btn', onclick: () => pick(null), text: t('no_customer') }),
            ...found.map((c) => h('button', { class: 'btn', onclick: () => pick(c) }, c.name, h('span', { class: 'muted small', text: ' ' + (c.phone ?? c.email ?? '') }))));
    };
    const pick = (c) => {
        state.cart.customer = c ? { id: c.id, name: c.name } : null;
        state.cart.gstin = gstin.value.trim().toUpperCase();
        closeModal();
        renderCart();
    };
    input.addEventListener('input', draw);
    gstin.addEventListener('change', () => {
        state.cart.gstin = gstin.value.trim().toUpperCase();
        renderCart();
    });
    modal(t('customer'), input, list, h('label', { text: t('customer_gstin') }), gstin);
    draw();
    input.focus();
}

// ---------------------------------------------------------------- payment

function payPanel() {
    if (checkOfflineLock()) return;
    const c = computeCart(state.cart);
    if (!c.lines.length) return;
    const payments = [];
    let method = 'cash';
    const amount = h('input', { class: 'input big', inputmode: 'decimal', id: 'pay-amount' });
    const ref = h('input', { class: 'input', placeholder: t('reference'), 'aria-label': t('reference') });
    const list = h('ul', { class: 'payments' });
    const due = h('div', { class: 'due' });
    const complete = h('button', { class: 'btn primary big', disabled: true, onclick: () => completeSale(c, payments), text: t('complete') });
    const methods = h('div', { class: 'chips' });
    const paid = () => payments.reduce((a, p) => a + p.amount, 0);
    const draw = () => {
        const left = c.total - paid();
        amount.value = left > 0 ? (left / 100).toFixed(2) : '';
        due.replaceChildren(h('span', { text: left > 0 ? t('due') : t('change') }), h('strong', { text: money(Math.abs(left)) }));
        list.replaceChildren(...payments.map((p, i) => h('li', {}, `${t(p.method)} ${p.reference ? '· ' + p.reference : ''}`, h('strong', { text: money(p.amount) }),
            h('button', { class: 'btn small', onclick: () => (payments.splice(i, 1), draw()), text: '✕' }))));
        methods.replaceChildren(...['cash', 'card', 'upi', 'other'].map((m) => h('button', { class: 'chip' + (m === method ? ' on' : ''), onclick: () => ((method = m), (ref.hidden = m === 'cash'), draw()), text: t(m) })));
        ref.hidden = method === 'cash';
        complete.disabled = left > 0 || payments.length === 0;
        if (left <= 0 && payments.length) complete.focus();
        else amount.focus();
    };
    const add = (e) => {
        e.preventDefault();
        const value = toPaise(amount.value);
        if (!(value > 0)) return;
        // Only cash can be more than what is due (the rest is change).
        const left = c.total - paid();
        payments.push({ id: uuid(), method, amount: method === 'cash' ? value : Math.min(value, left), reference: method === 'cash' ? null : ref.value.trim() || null, received_at: now() });
        ref.value = '';
        draw();
    };
    modal(`${t('pay')} · ${money(c.total)}`, due, methods,
        h('form', { class: 'row', onsubmit: add }, amount, h('button', { class: 'btn', text: t('add_payment') })), ref, list, complete);
    draw();
}

function nextNumber(kind) {
    const s = state.series[kind];
    const fy = financialYear(new Date());
    if (s.financial_year !== fy.label) {
        // A new financial year (1 April): numbering restarts; the server makes the same series.
        const code = `${state.settings.store.code}-${state.settings.register.code}-${fy.short}-`;
        Object.assign(s, { financial_year: fy.label, prefix: (kind === 'credit_note' ? 'CN-' : '') + code, last_number: 0 });
    }
    s.last_number += 1;
    return s.prefix + String(s.last_number).padStart(6, '0');
}

function financialYear(d) {
    const start = d.getMonth() >= 3 ? d.getFullYear() : d.getFullYear() - 1;
    const end = (start + 1) % 100;
    return { label: `${start}-${String(end).padStart(2, '0')}`, short: `${String(start).slice(2)}${String(end).padStart(2, '0')}` };
}

async function completeSale(c, payments) {
    const paid = payments.reduce((a, p) => a + p.amount, 0);
    const sale = {
        id: state.cart.id, shift_id: state.shift.id, invoice_no: nextNumber('sale'), customer_id: state.cart.customer?.id ?? null,
        customer_gstin: state.cart.gstin || null, cashier_id: state.user.id, sold_at: now(), note: null,
        subtotal: c.subtotal, discount_total: c.discount_total, taxable_total: c.taxable_total, cgst_total: c.cgst_total, sgst_total: c.sgst_total,
        igst_total: c.igst_total, cess_total: c.cess_total, round_off: c.round_off, total: c.total, paid_total: paid, change_given: paid - c.total,
        lines: c.lines.map(({ inclusive, ...l }) => l), payments,
    };
    await db.atomic(['sales', 'outbox', 'stock', 'kv'], (s) => {
        s.sales.put({ ...sale, status: 'completed', sync: 'waiting', customer_name: state.cart.customer?.name ?? null, cashier_name: state.user.name });
        addToOutbox('sale', sale, s);
        for (const l of sale.lines) {
            const qty = (state.cat.stock.get(l.variant_id) ?? 0) - l.quantity;
            state.cat.stock.set(l.variant_id, qty);
            s.stock.put({ variant_id: l.variant_id, quantity: qty, updated_at: null });
        }
        s.kv.put({ key: 'series', value: state.series });
    });
    closeModal();
    printSale(sale);
    toast(t('sale_done', { invoice: sale.invoice_no }), 'success');
    state.cart = newCart();
    renderCart();
    renderCatalog();
    syncNow();
}

// ---------------------------------------------------------------- held bills, recent sales, returns, voids

async function holdCart() {
    if (!state.cart.lines.length) return;
    await db.put('held', { ...state.cart, held_at: now(), by: state.user.name });
    state.cart = newCart();
    renderCart();
    renderHeld();
    toast(t('held_saved'));
}

async function renderHeld() {
    const n = (await db.all('held')).length;
    $('#held-count').hidden = !n;
    $('#held-count').textContent = n;
}

async function heldPanel() {
    const held = await db.all('held');
    modal(t('held'), h('div', { class: 'list' }, held.map((c) => h('div', { class: 'row between' },
        h('span', {}, `${new Date(c.held_at).toLocaleTimeString()} · ${c.by} · ${computeCart(c).lines.length} · ${money(computeCart(c).total)}`),
        h('button', {
            class: 'btn', onclick: async () => {
                if (state.cart.lines.length) await holdCart();
                await db.del('held', c.id);
                state.cart = { ...c };
                closeModal();
                renderCart();
                renderHeld();
            }, text: t('resume'),
        })))));
}

async function salesPanel() {
    const sales = (await db.all('sales')).sort((a, b) => b.sold_at.localeCompare(a.sold_at)).slice(0, 100);
    modal(t('sales'), h('div', { class: 'list' }, sales.map((s) => h('div', { class: 'sale-row' },
        h('div', { class: 'grow' }, h('div', { class: 'strong', text: `${s.invoice_no} · ${money(s.total)}` }),
            h('div', { class: 'muted small', text: `${new Date(s.sold_at).toLocaleString()} · ${t(s.status)} · ${syncLabel(s.sync)}` })),
        h('button', { class: 'btn small', onclick: () => printSale(s), text: t('reprint') }),
        can('pos.refund') && ['completed', 'partly_returned'].includes(s.status) ? h('button', { class: 'btn small', onclick: () => returnPanel(s), text: t('return') }) : null,
        can('pos.void') && s.status === 'completed' ? h('button', { class: 'btn small danger', onclick: () => voidSale(s), text: t('void') }) : null))));
}

function syncLabel(sync) {
    if (sync === 'sent') return t('sent');
    if (sync?.error) return t('problem', { message: sync.error });
    return t('waiting');
}

function returnPanel(sale) {
    const inputs = sale.lines.map((l) => {
        const left = Math.round((l.quantity - (l.returned_qty ?? 0)) * 1000) / 1000;
        return { line: l, left, qty: h('input', { class: 'input small', inputmode: 'decimal', value: '0', 'aria-label': l.name }), restock: h('input', { type: 'checkbox', checked: true, 'aria-label': t('restock') }) };
    }).filter((x) => x.left > 0);
    const reason = h('input', { class: 'input', placeholder: t('reason'), 'aria-label': t('reason'), required: true });
    const method = h('select', { class: 'input', 'aria-label': t('refund_by') }, ['cash', 'card', 'upi', 'store_credit'].map((m) => h('option', { value: m, text: t(m) })));
    modal(t('return_title', { invoice: sale.invoice_no }), h('form', {
        class: 'stack', onsubmit: async (e) => {
            e.preventDefault();
            const chosen = inputs.map((x) => ({ ...x, q: Math.min(parseFloat(x.qty.value.replace(',', '.')) || 0, x.left) })).filter((x) => x.q > 0);
            if (!chosen.length) return toast(t('nothing_to_return'), 'danger');
            await makeReturn(sale, chosen, reason.value.trim(), method.value);
        },
    }, h('table', { class: 'table' }, inputs.map((x) => h('tr', {}, h('td', { text: `${x.line.name} (${qtyText(x.left)})` }), h('td', {}, x.qty), h('td', {}, h('label', { class: 'small' }, x.restock, ' ', t('restock')))))),
        reason, h('label', { text: t('refund_by') }), method, h('button', { class: 'btn primary', text: t('make_return') })));
}

async function makeReturn(sale, chosen, reason, method) {
    // Each returned line refunds its share of what was charged, GST included.
    const lines = chosen.map(({ line, q, restock }) => {
        const share = (k) => Math.round((line[k] * q) / line.quantity);
        return { id: uuid(), sale_line_id: line.id, quantity: q, restock: restock.checked, taxable_value: share('taxable_value'), cgst: share('cgst'), sgst: share('sgst'), igst: share('igst'), cess: share('cess'), amount: share('line_total') };
    });
    const sum = (k) => lines.reduce((a, l) => a + l[k], 0);
    const record = {
        id: uuid(), original_sale_id: sale.id, credit_note_no: nextNumber('credit_note'), shift_id: state.shift.id, cashier_id: state.user.id,
        reason, refund_method: method, returned_at: now(), taxable_total: sum('taxable_value'), cgst_total: sum('cgst'), sgst_total: sum('sgst'),
        igst_total: sum('igst'), cess_total: sum('cess'), total: sum('amount'), lines,
    };
    for (const l of lines) {
        const sl = sale.lines.find((x) => x.id === l.sale_line_id);
        sl.returned_qty = Math.round(((sl.returned_qty ?? 0) + l.quantity) * 1000) / 1000;
    }
    sale.status = sale.lines.every((l) => (l.returned_qty ?? 0) >= l.quantity) ? 'returned' : 'partly_returned';
    await db.atomic(['returns', 'sales', 'outbox', 'stock', 'kv'], (s) => {
        s.returns.put({ ...record, sync: 'waiting', invoice_no: sale.invoice_no });
        s.sales.put(sale);
        addToOutbox('return', record, s);
        for (const l of lines.filter((x) => x.restock)) {
            const vid = sale.lines.find((x) => x.id === l.sale_line_id).variant_id;
            const qty = (state.cat.stock.get(vid) ?? 0) + l.quantity;
            state.cat.stock.set(vid, qty);
            s.stock.put({ variant_id: vid, quantity: qty, updated_at: null });
        }
        s.kv.put({ key: 'series', value: state.series });
    });
    closeModal();
    printReturn(record, sale);
    syncNow();
}

async function voidSale(sale) {
    const reason = prompt(t('void_reason'));
    if (!reason) return;
    const record = { sale_id: sale.id, voided_by: state.user.id, voided_at: now(), reason };
    sale.status = 'voided';
    await db.atomic(['sales', 'outbox', 'stock'], (s) => {
        s.sales.put(sale);
        addToOutbox('void', record, s);
        for (const l of sale.lines) {
            const qty = (state.cat.stock.get(l.variant_id) ?? 0) + l.quantity;
            state.cat.stock.set(l.variant_id, qty);
            s.stock.put({ variant_id: l.variant_id, quantity: qty, updated_at: null });
        }
    });
    closeModal();
    syncNow();
}

// ---------------------------------------------------------------- printing (80 mm receipts)

function header() {
    const s = state.settings.store;
    return [h('div', { class: 'p-center strong', text: s.name }), s.address ? h('div', { class: 'p-center', text: s.address }) : null,
        s.phone ? h('div', { class: 'p-center', text: s.phone }) : null, s.gstin ? h('div', { class: 'p-center', text: `${t('gstin')}: ${s.gstin}` }) : null,
        s.receipt_header ? h('div', { class: 'p-center', text: s.receipt_header }) : null];
}

function printOut(...nodes) {
    $('#print-area').replaceChildren(h('div', { class: 'receipt' }, ...nodes));
    window.print();
}

function printSale(sale) {
    const s = state.settings.store;
    printOut(...header(), h('div', { class: 'p-center strong', text: t('invoice') }),
        h('div', { text: `${sale.invoice_no} · ${new Date(sale.sold_at).toLocaleString()}` }),
        sale.customer_name ? h('div', { text: `${t('customer')}: ${sale.customer_name}` }) : null,
        sale.customer_gstin ? h('div', { text: `${t('gstin')}: ${sale.customer_gstin}` }) : null,
        h('hr'),
        ...sale.lines.map((l) => h('div', { class: 'p-line' }, h('div', { text: l.name }),
            h('div', { class: 'p-row' }, h('span', { text: `${qtyText(l.quantity)} × ${money(l.unit_price)}${l.discount ? ' −' + money(l.discount) : ''}${l.hsn_code ? ` · ${t('hsn')} ${l.hsn_code}` : ''}` }), h('span', { text: money(l.line_total) })))),
        h('hr'),
        row(t('taxable'), money(sale.taxable_total)),
        sale.igst_total ? row('IGST', money(sale.igst_total)) : [row('CGST', money(sale.cgst_total)), row('SGST', money(sale.sgst_total))],
        sale.cess_total ? row('Cess', money(sale.cess_total)) : null,
        sale.round_off ? row(t('round_off'), money(sale.round_off)) : null,
        h('div', { class: 'p-row strong big' }, h('span', { text: t('total') }), h('span', { text: money(sale.total) })),
        ...sale.payments.map((p) => row(t(p.method) + (p.reference ? ` (${p.reference})` : ''), money(p.amount))),
        sale.change_given ? row(t('change'), money(sale.change_given)) : null,
        h('hr'), h('div', { text: `${t('cashier')}: ${sale.cashier_name ?? state.user?.name ?? ''} · ${s.code}-${state.settings.register.code}` }),
        h('div', { class: 'p-center', text: s.receipt_footer || t('thanks') }));
}

function printReturn(r, sale) {
    printOut(...header(), h('div', { class: 'p-center strong', text: t('credit_note') }),
        h('div', { text: `${r.credit_note_no} · ${new Date(r.returned_at).toLocaleString()}` }), h('div', { text: `${t('invoice')}: ${sale.invoice_no}` }),
        h('hr'), ...r.lines.map((l) => row(`${sale.lines.find((x) => x.id === l.sale_line_id).name} × ${qtyText(l.quantity)}`, money(l.amount))),
        h('hr'), row(t('taxable'), money(r.taxable_total)), h('div', { class: 'p-row strong big' }, h('span', { text: t('total') }), h('span', { text: money(r.total) })),
        row(t('refund_by'), t(r.refund_method)), h('div', { text: `${t('reason')}: ${r.reason}` }));
}

function printShift(titleKey, sum) {
    printOut(...header(), h('div', { class: 'p-center strong', text: t(titleKey) }), h('div', { text: new Date().toLocaleString() }), h('hr'),
        row(t('float'), money(state.shift.opening_float)), row(t('sales_count'), sum.count), row(t('returns_count'), sum.returns), row(t('total'), money(sum.total)),
        h('div', { class: 'strong', text: t('by_method') }), ...Object.entries(sum.byMethod).map(([m, a]) => row(t(m), money(a))),
        row(t('cash_refunds'), money(-sum.cashRefunds)), row(t('expected'), money(sum.expected)),
        sum.counted !== undefined ? [row(t('counted').replace(' (₹)', ''), money(sum.counted)), row(t('difference'), money(sum.difference))] : null);
}

function row(label, value) {
    return h('div', { class: 'p-row' }, h('span', { text: label }), h('span', { text: String(value) }));
}

// ---------------------------------------------------------------- status, offline lock, idle lock

async function renderSync() {
    state.pending = (await db.all('outbox')).length;
    const last = state.lastSync ? new Date(state.lastSync).toLocaleTimeString() : t('never');
    const text = `${navigator.onLine ? t('online') : t('offline')} · ${state.pending ? t('pending', { count: state.pending }) : t('synced')}`;
    const bar = $('#bar-sync');
    bar.textContent = text;
    bar.title = t('last_sync', { time: last });
    bar.className = 'sync ' + (navigator.onLine ? (state.pending ? 'warn' : 'ok') : 'off');
    $('#lock-sync').textContent = `${text} · ${t('last_sync', { time: last })}`;
    checkOfflineLock();
}

/** After max_offline_hours without a successful sync the till stops selling (stock and prices are too old). */
function checkOfflineLock() {
    const hours = state.settings?.store?.max_offline_hours ?? 72;
    const locked = state.lastSync && Date.now() - state.lastSync > hours * 3_600_000;
    const banner = $('#offline-lock');
    banner.hidden = !locked;
    banner.textContent = locked ? t('offline_locked', { hours }) : '';
    return !!locked;
}

let idleTimer;
function resetIdle() {
    clearTimeout(idleTimer);
    idleTimer = setTimeout(() => state.user && showLock(), IDLE_LOCK);
}

/** The bill being built survives a page reload or a power cut. */
async function saveCartDraft() {
    if (state.cart) await db.kv('cart', state.cart);
}

// ---------------------------------------------------------------- start

async function boot() {
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/pos/sw.js', { scope: '/pos' }).catch(() => {});

    $('#activate-form').addEventListener('submit', activate);
    $('#pin-form').addEventListener('submit', checkPin);
    $('#pin-back').addEventListener('click', showLock);
    $('#shift-form').addEventListener('submit', openShift);
    $('#search').addEventListener('input', renderCatalog);
    $('#search').addEventListener('keydown', onSearchKey);
    $('#btn-pay').addEventListener('click', payPanel);
    $('#btn-hold').addEventListener('click', holdCart);
    $('#btn-clear').addEventListener('click', () => state.cart.lines.length && confirm(t('confirm_clear')) && ((state.cart = newCart()), renderCart()));
    $('#btn-customer').addEventListener('click', customerPanel);
    $('#btn-lock').addEventListener('click', showLock);
    $('#modal-close').addEventListener('click', closeModal);
    document.addEventListener('keydown', (e) => e.key === 'Escape' && !$('#modal').hidden && closeModal());
    document.querySelectorAll('[data-panel]').forEach((b) => b.addEventListener('click', () => ({ sales: salesPanel, held: heldPanel, shift: shiftPanel })[b.dataset.panel]()));
    ['pointerdown', 'keydown'].forEach((e) => document.addEventListener(e, resetIdle, { passive: true }));
    window.addEventListener('online', () => syncNow(true));
    window.addEventListener('offline', renderSync);
    // Tap the sync badge to fetch new products and prices now; also refresh when the till comes back into view.
    for (const id of ['#bar-sync', '#lock-sync']) $(id).addEventListener('click', () => syncNow(true));
    document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && syncNow(true));

    state.token = await db.kv('token');
    if (!state.token) return show('screen-activate');

    state.settings = await db.kv('settings');
    state.series = await db.kv('series');
    state.lastSync = await db.kv('last_sync');
    state.cart = (await db.kv('cart')) ?? null;
    await loadCatalog();
    showLock();
    startSyncLoop();
}

/** Upload every few seconds and fetch changes every minute. Started once: at boot, or right after activation. */
function startSyncLoop() {
    if (state.loopStarted) return;
    state.loopStarted = true;
    syncNow();
    setInterval(() => syncNow(), PUSH_EVERY);
}

boot();
