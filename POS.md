# Point of sale (POS): setup, how it works, debugging

A billing counter for shops that **keeps selling when the internet drops**. Each counter (a "till") is a
web page at `/pos` that saves products, prices, stock and staff in the browser, bills offline with Indian
GST, and uploads sales to the back office whenever the connection is there. Stores, products, stock,
staff and reports are managed in the admin panel.

**Contents**

| Part | Sections |
|---|---|
| Start | [1 What you get](#1-what-you-get) · [2 Setup](#2-setup) · [3 Demo data](#3-demo-data) |
| Using it | [4 Stores, tills and staff](#4-stores-tills-and-staff) · [5 Products and stock](#5-products-and-stock) · [6 Selling at the till](#6-selling-at-the-till) · [7 Reports](#7-reports) |
| How it works | [8 Offline](#8-how-offline-works) · [9 Rules](#9-rules-prices-stock-bill-numbers-gst) · [10 Browser data](#10-what-is-stored-in-the-browser) |
| Reference | [11 Permissions](#11-permissions) · [12 Code map](#12-code-map) · [13 Till API](#13-till-api) · [14 Database](#14-database) |
| Problems | [15 Debugging](#15-debugging) · [16 Limits](#16-limits-and-next-steps) |

---

## 1. What you get

Four modules, all in **Admin › Point of sale**:

| Module | What it does |
|---|---|
| **Stores** (`app/Modules/Stores`) | Shops and their tills (counters), staff per store, till PINs, activation codes |
| **Catalog** (`app/Modules/Catalog`) | Products, variants (what is scanned, priced and stocked), barcodes, categories, GST rates, price history |
| **Inventory** (`app/Modules/Inventory`) | Stock per store as a ledger (every change is a line), stock levels, adjustments, recount list |
| **Pos** (`app/Modules/Pos`) | The till app at `/pos`, its sync API, sales, returns, shifts, sync problems, price check |

## 2. Setup

```bash
php artisan migrate
php artisan module:sync              # creates the POS permissions and the "Point of sale" menu
php artisan permission:cache-reset
php artisan optimize:clear
```

`./deploy.sh` already runs `migrate` and `module:sync`. Run `module:sync` yourself after pulling POS changes
locally, or the menu items will be missing (§15).

**HTTPS is required** for the till on a server (the PIN check and offline mode use browser features that only
work on `https://` or `http://localhost`). Use a real domain, not an IP address.

## 3. Demo data

```bash
php artisan db:seed --class="App\Modules\Pos\Database\Seeders\PosDemoSeeder"
php artisan db:seed --class="App\Modules\Pos\Database\Seeders\PosStaffSeeder"
```

- **PosDemoSeeder**: GST 0 / 5 / 18 / 40 %, 8 categories, 31 products (44 variants) with HSN codes and
  in-store barcodes (prefix `200`), store **MAIN** with till **T1**, opening stock. The first super admin is
  added to the store with PIN `1234` (not in production). Change `state_code` at the top of the file to the
  shop's GST state.
- **PosStaffSeeder**: roles **Store Manager** and **Cashier**, and three demo staff linked to MAIN
  (PINs 1111, 2222, 3333). Does not run in production.

Both are safe to run again. GST rates and HSN codes are demo values: confirm real ones with the shop's accountant.

## 4. Stores, tills and staff

**Store** (Admin › Point of sale › Stores and tills › Add store)

| Field | Notes |
|---|---|
| Code | Short, capitals, e.g. `CBE1`. Printed in every bill number. Do not change later. |
| State code | GST state (33 Tamil Nadu, 07 Delhi, 29 Karnataka, 27 Maharashtra…). Same state as the customer's GSTIN = CGST + SGST, else IGST. |
| GSTIN, address, phone, receipt header / footer | Printed on the bill |
| Allow negative stock | On: tills always sell. Off: tills stop at zero, a manager with *oversell* can confirm and sell (§9). |
| Max offline hours | A till that has not synced for this long locks itself (default 72). |

A new store gets till **T1** automatically. Store setting changes reach the tills within a minute.

**Tills**: one per counter / device. Add on the store page (code `T2`, name "Counter 2"). Each till has its
own bill number series.

**Staff**: staff are normal users. On the store page tick who sells there and set a 4–6 digit PIN for each.
A person shows on the till's "Who is selling?" screen only when **all four** are true:

1. ticked for this store, 2. user is Active, 3. has a PIN, 4. their role has **Point of sale: sell**.

**Connect a device**: click **Activation code** next to the till (8 characters, valid 15 minutes, one use),
open `https://your-domain/pos` on that device and type it.

| Situation | Do this |
|---|---|
| New or replacement device for the same counter | New activation code for the **same till**. Numbering carries on; the old device is signed out. |
| Lost / stolen device | **Disable** the till. The device is signed out and its local data wiped at its next sync. |
| Shop closing | Untick **Active** on the store. Its tills stop at their next sync. |
| Two tills on one PC (testing) | Two Chrome profiles. One browser profile = one till. |

## 5. Products and stock

**Product** (Catalog › Products › Add product): name, category, GST rate, HSN code, unit. Then one row per
**variant** (size / colour / pack): SKU, option, price, MRP, cost, barcodes, Active.

- Prices **include GST** (like a printed MRP). Price cannot be above MRP.
- No options? One row with an empty Option.
- **On sale** (product) and **Active** (variant) must be ticked or the till hides it.
- **Sold by weight** for loose goods (rice, cloth): the till asks for the quantity (decimal).

**Stock** (Stock › Adjust stock): store, SKU or barcode, what happened, quantity, reason.

| What happened | Use for |
|---|---|
| Stock came in | Opening stock, purchases |
| Stock went out | Damage, loss |
| I counted it | Set the count to what is on the shelf (recounts) |

A new store starts at zero stock; products and prices are shared by all stores.
Every change is a line in **Stock history**. `php artisan inventory:rebuild` recalculates levels from the history.

## 6. Selling at the till

1. Open `/pos` → tap your name → PIN.
2. **Open shift** with the cash in the drawer (first person of the day).
3. Scan a barcode or type a SKU and press Enter, or tap a product. Tap a line to change quantity,
   discount (needs *discount*) or price (needs *price_override*).
4. **Customer**: walk-in by default; pick a customer and enter their GSTIN for a B2B bill (IGST if another state).
5. **Pay**: cash, card, UPI, other (with a reference number); split payments allowed. Cash shows change. Returns can refund by cash, card, UPI or store credit.
6. **Print**: 80 mm receipt from the browser's print dialog.

Other buttons: **Held** (park a bill, serve the next customer), **Sales** (reprint, return, void),
**Shift** (X report, close shift + Z report with expected vs counted cash), **Lock** (switch user).
The till locks itself after 10 minutes idle. The sync badge at the top shows
*Online · All sent* / *Offline · N waiting to send*; **tap it to fetch new products now**.

Shops: **Chrome menu › Cast, save and share › Install page as app** so the till opens in its own window.

## 7. Reports

Admin › Point of sale › Sales:

| Page | Shows |
|---|---|
| Sales | Every bill, by store / status / date; open one for lines, GST, payments, returns |
| Returns | Credit notes (`CN-…`) |
| Shifts | Opening cash, sales, expected vs counted cash, difference |
| Price check | Bill lines not charged the catalog price of that moment: **Old price** (till was offline when the price changed) or **Changed at till** (staff changed it) |
| Sync problems | Records the server could not take as sent, or flagged (e.g. GST mismatch). Nothing is dropped; mark resolved when checked. |

Stock › Stock levels shows a **recount** banner when anything is below zero.

## 8. How offline works

```
Till (browser)                                   Server
  App files     ← saved by the service worker
  Local database (IndexedDB "pos-till")   ← changes every 60 s ─── /api/pos/v1/pull
  Outbox (sales, returns, voids, shifts)  ── upload every 5 s  ──→ /api/pos/v1/push
```

1. **Activation** (online, once): the till gets its own token, downloads catalog, stock, customers, staff
   (with PIN hashes, never PINs) and its bill number series.
2. **A sale** (online or not): PIN checked on the device, prices and GST from the local database, next bill
   number from the till's own series. In one step the sale is saved, put in the outbox, local stock lowered.
3. **Sync**: every 5 s the outbox is sent (up to 50 records). The server stores each one and answers
   `ok` / `duplicate` / `retry` / `error`; the till removes it from the outbox. Every 60 s (and when the badge
   is tapped, the tab comes back into view or the internet returns) the till asks for rows changed since its
   last download, plus store settings and the staff list.

**No duplicates**: every record has an ID made on the device. Sending it again gets `duplicate`, nothing is
saved twice.

**Offline you cannot**: activate a till, or get new products / prices (the till sells with what it last
downloaded). After *max offline hours* without a sync the till locks.

## 9. Rules: prices, stock, bill numbers, GST

- **A completed bill is final.** The server stores what the till charged and never re-prices it. A till that
  was offline during a price change sells at the old price until it syncs; those lines appear in **Price check**.
- **Stock can go below zero.** Two tills can sell the last item while one is offline; both sales are real, so
  both are kept. Below zero = recount (Stock › Adjust stock › I counted it).
- **Allow negative stock off**: the till stops at its own count; a cashier is blocked, a user with
  *oversell* confirms and sells. The server still accepts every uploaded sale.
- **Bill numbers**: `STORE-TILL-YYyy-NNNNNN`, e.g. `MAIN-T1-2627-000015` (financial year 1 April – 31 March).
  Credit notes: `CN-MAIN-T1-2627-000001`. Each till has its own series, so tills never clash offline.
- **GST**: prices include tax; per line taxable value + CGST/SGST (same state) or IGST; bill rounded to the
  rupee with a round-off line. Money is stored in paise, GST rates in basis points (5 % = 500).

## 10. What is stored in the browser

F12 › Application:

| Where | What |
|---|---|
| IndexedDB › `pos-till` | `categories`, `tax_rates`, `products`, `variants`, `barcodes`, `store_prices`, `stock`, `customers`, `staff` (downloaded); `sales`, `returns`, `shifts`, `held` (made here); `outbox` (waiting to upload); `kv` (`token`, `settings`, `series`, `cursors`, `last_sync`, `cart`) |
| Cache storage › `till-<version>` | The page and its files, for offline start |
| Service workers | `/pos/sw.js`, scope `/pos` |

**Shop rules**: never run a till in **Incognito** (everything is wiped when the window closes, including unsent
sales); never **clear browsing data** on a till PC; before switching off for the day, check the badge says
*All sent*.

## 11. Permissions

| Permission | Allows |
|---|---|
| `pos.sell` | Sign in at a till and sell |
| `pos.oversell` | Sell more than the till's stock count when the store does not allow negative stock |
| `pos.discount` | Discount on a line or bill |
| `pos.price_override` | Change a price on the bill |
| `pos.refund` | Returns / credit notes |
| `pos.void` | Cancel a bill |
| `pos.shift.close` | Close a shift, see the Z report |
| `pos.reports` | Sales, returns, shifts, price check, sync problems in admin |
| `stores.*`, `catalog.*`, `inventory.view`, `inventory.adjust` | Admin pages for stores, products, stock |

Suggested roles: **Cashier** = `pos.sell`. **Store Manager** = all `pos.*`, catalog view/create/edit,
inventory view/adjust, stores view. A manager signs in at the till (Lock › name › PIN) to approve returns,
voids and closing.

## 12. Code map

| Part | Files |
|---|---|
| Till routes (`/pos`, `/pos/sw.js`, `/pos/manifest.webmanifest`, `/pos/assets/*`) and API routes | `Pos/Providers/PosServiceProvider.php`, `Pos/Routes/till_api.php` |
| Till page and files (no build step) | `Pos/Controllers/TillAppController.php` (page, CSP, translated texts), `Pos/Views/till/app.blade.php`, `Pos/Resources/till/till.js` (app), `db.js` (IndexedDB), `gst.js` (GST maths, same as PHP), `sw.js` (service worker), `till.css` |
| Sync | `Pos/Controllers/Api/TillSyncController.php`, `Pos/Support/SyncPuller.php` (what tills download), `SyncPusher.php` (storing sales, returns, voids, shifts), `Pos/Http/Middleware/TillAccess.php` |
| GST and PINs | `Pos/Support/Gst.php`, `Pos/Support/PosPin.php` (PBKDF2-SHA256, 100,000 rounds) |
| Back office | `Pos/Controllers/Admin/SalesController.php`, `Stores/Controllers/Admin/StoreController.php`, `Catalog/Controllers/Admin/*`, `Inventory/Controllers/Admin/StockController.php` |
| Stock | `Inventory/Support/StockService.php` (`move()` = ledger line + level in one transaction) |
| Till sign-in | `Stores/Models/Register.php` (a till is the token owner; activation codes, bill series) |
| Seeders | `Pos/Database/Seeders/PosDemoSeeder.php`, `PosStaffSeeder.php` |
| Tests | `tests/Feature/PosSyncTest.php`, `PosAdminTest.php`, `PosChecksTest.php` (`php artisan test --filter=Pos`) |

Till texts are in `TillAppController::texts()` (wrapped in `__()`, so they translate with the rest of the site).

## 13. Till API

Base `/api/pos/v1`, JSON. Everything except `activate` needs `Authorization: Bearer <till token>` (a till
token, not a staff or customer token).

| Method | Path | Purpose |
|---|---|---|
| POST | `/activate` | `{code, device_label}` → till token, store, till, bill series. 10 tries a minute. |
| GET | `/bootstrap` | Settings + full download (first start) |
| GET | `/pull?cursors[table]=…` | Rows changed since each cursor (5 s overlap), deletions included, up to 1,000 per table (`has_more`), plus `store` and `staff` |
| POST | `/push` | `{batch_id, records:[{type: sale|return|void|shift, data}]}` → one result per record |

A disabled till or inactive store gets `401` with `wipe: true`; the till clears its data.

## 14. Database

| Table | Holds |
|---|---|
| `stores`, `store_user`, `pos_registers`, `pos_invoice_series` | Stores, staff per store, tills, bill number series |
| `catalog_categories`, `catalog_tax_rates`, `catalog_products`, `catalog_variants`, `catalog_barcodes`, `catalog_store_prices`, `catalog_price_history` | Catalog; price history = every price with the time it started |
| `stock_movements`, `stock_levels` | Stock ledger and running totals per store |
| `pos_shifts`, `pos_sales`, `pos_sale_lines`, `pos_payments`, `pos_returns`, `pos_return_lines` | What tills sent |
| `pos_sync_batches`, `pos_sync_errors` | Upload log and problems |
| `users.pos_pin_hash`, `users.pos_pin_salt` | PIN hashes (hidden from JSON) |

Records made on tills use UUIDs; times are stored in UTC with milliseconds.

## 15. Debugging

| Problem | Check |
|---|---|
| No "Point of sale" menu, or a POS page missing | `php artisan module:sync`, `permission:cache-reset`, `optimize:clear`; `php artisan module:list` shows Stores, Catalog, Inventory, Point of sale **enabled** |
| A person is missing on "Who is selling?" | The four conditions in §4: ticked for the store, Active, PIN set, role has `pos.sell`. Tap the badge or wait a minute. |
| A product is missing on the till | Product **On sale** and variant **Active** ticked; search box empty and ★ selected; tap the badge. DevTools › Network › `pull` response › `variants` shows `is_active`. |
| Stock shows wrong | Stock history for that SKU and store; `php artisan inventory:rebuild` |
| "N waiting to send" never goes down | DevTools › Network › `push`: status and response. A `401` means the till was disabled; `500` see `storage/logs`. Records answered `error` are in **Sync problems**. |
| Till won't open offline | DevTools › Application › Service workers shows `/pos/sw.js` activated; Cache storage has `till-<version>`. Open the page once online after each deploy. |
| PIN screen errors on a server | Site must be HTTPS on a domain. |
| "Activation code is wrong" | Codes expire in 15 minutes and work once; make a new one. |
| Start a till again from scratch | Disable it in admin (device wipes at next sync), or DevTools › Application › Storage › Clear site data **after** checking the outbox is empty; then activate again. |

## 16. Limits and next steps

- New customers cannot be created at the till yet (customers need an email); add them in admin.
- Receipts print through the browser; direct thermal printer (ESC/POS) and cash drawer are not built in.
- Per-store prices (`catalog_store_prices`) are synced to tills but have no admin screen yet.
- Price check covers price changes made after the price history table was added.
- Not yet built: daily summary and GST-by-HSN reports, stock transfers between stores, purchase orders.
- SaaS mode: the till API has not been tested per tenant yet.
