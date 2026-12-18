// GST per line, in paise. Same rules as App\Modules\Pos\Support\Gst (the server checks what the till sends).
//  - tax-inclusive price (most Indian retail): taxable = amount × 10000 / (10000 + rate + cess)
//  - same state: half CGST, half SGST; customer GSTIN from another state: IGST
export function gstLine(amount, rateBp, cessBp, inclusive, interState) {
    let taxable, total;
    if (inclusive) {
        taxable = Math.round((amount * 10000) / (10000 + rateBp + cessBp));
        total = amount;
    } else {
        taxable = amount;
        total = amount + Math.round((amount * rateBp) / 10000) + Math.round((amount * cessBp) / 10000);
    }
    const cess = Math.round((taxable * cessBp) / 10000);
    const tax = total - taxable - cess;
    if (interState) {
        return { taxable_value: taxable, cgst: 0, sgst: 0, igst: tax, cess, line_total: total };
    }
    const cgst = Math.trunc(tax / 2);
    return { taxable_value: taxable, cgst, sgst: tax - cgst, igst: 0, cess, line_total: total };
}

export function isInterState(storeState, customerGstin) {
    if (!storeState || !customerGstin || customerGstin.length < 2) return false;
    return customerGstin.slice(0, 2) !== String(storeState).padStart(2, '0');
}

// ₹12,34,567.50 (Indian grouping). Amounts are paise.
export function money(paise) {
    if (paise === null || paise === undefined) return '—';
    const sign = paise < 0 ? '-' : '';
    return sign + '₹' + (Math.abs(paise) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function toPaise(text) {
    const n = parseFloat(String(text).replace(/[₹,\s]/g, ''));
    return Number.isFinite(n) ? Math.round(n * 100) : null;
}
