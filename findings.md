# Findings and Report

Magento Open Source 2.4.9 · Hyvä default theme 1.5.5 · docker-magento on WSL2 Ubuntu (Windows host)

| Part | Status | Time spent |
|---|---|---|
| 1. Set up the project | Done. Store running, Hyvä child theme built and selected | _fill in_ |
| 2. Fix Gift Message Plus | Confirmed in the store: form, saved message, fee in grand total. "Gift Wrapping" cart row: fix pushed, to re-check (see 2.1) | _fill in_ |
| 3. Fix slow category pages | Code fixed. Before/after timings still to measure | _fill in_ |
| 4. Frequently Bought Together | Built (`Mindzer_FrequentlyBoughtTogether`) | _fill in_ |
| 5. Supplier API products | Built (`Mindzer_SupplierProducts`) | _fill in_ |

> **Status of verification:** the code changes in Parts 2–5 were written on a machine without PHP or Docker,
> so they have not been executed yet. The setup commands and the checks to run are listed in
> [Next steps](#next-steps). The supplier API itself was tested directly (see Part 5).

---

## Part 1: Setup

### 1.1 What is installed
- Host: Windows 10 with WSL2 (Ubuntu). The project lives in the Ubuntu filesystem (`~/Sites/magento`). All Magento, Git and Docker commands run in the Ubuntu terminal. Windows PowerShell is only used for host-level changes such as the hosts file.
- Docker Engine 29.10.1 and Docker Compose 5.8.1. Services: `phpfpm` (PHP), `db` (database), Nginx and Mailcatcher. Magento commands run as `docker compose exec phpfpm bin/magento ...`.
- Storefront: `https://magento.test`.
- Magento Open Source 2.4.9 in `src/` (docker-magento layout: `bin/`, `compose*.yaml`, `Makefile`).
- Hyvä default theme 1.5.5 and the Hyvä theme module 1.5.5 through Composer (`src/composer.json`).
- Custom modules in `src/app/code/Mindzer/` (`EcoRating`, `GiftMessagePlus`, and the new `FrequentlyBoughtTogether` and `SupplierProducts`).
- Child theme `Mindzer/custom-hyva` (`src/app/design/frontend/Mindzer/custom-hyva`), parent `Hyva/default`.

### 1.2 Problems found during setup, and how they were solved

| Problem | Cause | Solution |
|---|---|---|
| `git clone` on Windows failed with `Filename too long` and left an empty checkout. | Magento's test fixture `src/dev/tests/acceptance/tests/_data/adobe-base-image-long-name-...jpg` makes the path longer than Windows' 260-character limit. | `git config core.longpaths true` (this repository only), then `git restore --source=HEAD :/` and `git reset` to rebuild the index. |
| After that, `git status` listed every file as deleted. | The failed checkout left the index empty while the files were restored on disk. | `git reset` (rebuilds the index from `HEAD`; it does not touch files). |
| The module code exists twice: in the repository root (`/EcoRating`, `/GiftMessagePlus`) and in `src/app/code/Mindzer/`. | The root copies are the modules as delivered. They were copied into `app/code`, which is where Magento loads them from. | Left in place as the untouched original for reference. All fixes are in `src/app/code/Mindzer/`. The root `GiftMessagePlus/view/frontend/layout/catalog_product_view.xml` still has the original broken container name. |
| The supplier API token in the brief is rejected (`invalid_token`). | In the PDF font, capital `I` and lowercase `l` look the same. The working token has a capital `I` in both ambiguous places: `...BeZYWbE`**`I`**`qgw5`**`I`**`tCy8ZJ`. | Tried the look-alike variants. The capital-I version works. |
| The Hyvä child theme has no `web/tailwind` folder. | Only `theme.xml`, `registration.php` and `composer.json` were created. Without its own Tailwind build, the child theme reuses the parent's compiled CSS, so Tailwind classes that appear only in custom templates are missing. | Copied the parent's Tailwind setup into `custom-hyva/web/tailwind`, built it to `web/css/styles.css`, and selected the theme (see 1.3). |
| WSL2 would not start. | The Linux kernel component was missing and hardware virtualization was turned off. | Turned on virtualization and the Windows virtualization features, then installed and updated the WSL components. |
| Docker returned `permission denied` on `/var/run/docker.sock` without `sudo`. | The Linux user had no access to the Docker socket. | Gave the user access to the Docker socket. Docker now works without `sudo`. |
| Windows could not resolve `magento.test`. | The local domain only exists inside the dev setup. | Added `127.0.0.1 magento.test` to the Windows hosts file (PowerShell as administrator). |
| Browser security warning on `https://magento.test`. | The browser does not trust the local development certificate. | Expected for local development, and HTTPS still works. Trusting the local certificate authority removes the warning. |
| Media Gallery warning during `setup:upgrade`. | There are media files outside the folders the Media Gallery is allowed to index. | Reviewed. It is only a warning, and the upgrade completed. |
| Admin login asked for two-factor authentication. | Magento turns on 2FA by default. | Turned off the 2FA modules in the local environment only (not something to do in production). |

Smaller notes from setup:
- `bin/magento theme:status` is not a Magento command. Check the applied theme in the admin (Content > Design > Configuration).
- A quick PHP check that used the ObjectManager failed because the script did not start Magento's ObjectManager first. The check was wrong; the installation was fine.
- Module names such as `Mindzer_EcoRating` are arguments for `bin/magento module:enable`, not shell commands.

### 1.3 Child theme: steps that were done
1. Copy the parent's Tailwind setup into the child theme:
   `cp -r src/vendor/hyva-themes/magento2-default-theme/web/tailwind src/app/design/frontend/Mindzer/custom-hyva/web/`
2. In `custom-hyva/web/tailwind/hyva.config.json`, add to `tailwind.include`:
   `{ "src": "vendor/hyva-themes/magento2-default-theme" }` and `{ "src": "app/code/Mindzer" }`,
   so classes from the parent theme and from the Mindzer module templates are kept in the build.
3. Build: `bin/hyva-build` (or `npm --prefix .../web/tailwind ci && npm --prefix .../web/tailwind run build`).
4. Select the theme: Content > Design > Configuration > Store View > Applied Theme = "Mindzer Hyva Custom".

---

## Part 2: Gift Message Plus

What the client reported: (1) some pages show an error, (2) the gift form does not appear on the product page.

### 2.1 Open item: the "Gift Wrapping" row is missing from the cart totals
- **Seen in the store:** the gift form works, the message is saved and the fee is in the grand total, but the cart totals have no separate "Gift Wrapping" row.
- **Cause:** that store was running a version of `GiftWrapFee::fetch()` that read the amount with `$total->getTotalAmount('mindzer_giftwrap')`.
  - To display totals, Magento (`Quote\TotalsReader::fetch()`) builds a new `Total` object from the quote address data using `setData()`.
  - Only `setTotalAmount()` fills the object's internal `totalAmounts` array. On the new object it is empty, so `getTotalAmount()` always returns 0 and `fetch()` returns no row.
  - The grand total is still right because it is calculated in `collect()`, which never calls `fetch()`.
- **Fix (commit `dee8d8d`):** `fetch()` reads `$total->getData('mindzer_giftwrap_amount')`, the address field that the collector filled. Core totals such as shipping and discount read their values the same way.
- **To apply and check (Ubuntu, from `~/Sites/magento`):**
  1. Get the fix and confirm the container sees it:
     ```bash
     git pull
     docker compose exec phpfpm grep -n "getData(self::CODE\|getTotalAmount(self::CODE" app/code/Mindzer/GiftMessagePlus/Model/Total/Quote/GiftWrapFee.php
     ```
     The output should show `getData(self::CODE . '_amount')`. If it still shows `getTotalAmount`, the container is using a different copy of the code.
  2. Apply the change and clear the cache. `setup:upgrade` also registers the new `etc/pdf.xml`.
     ```bash
     docker compose exec phpfpm bin/magento setup:upgrade
     docker compose exec phpfpm bin/magento cache:flush
     ```
  3. Reload the cart, or change a quantity so totals are calculated again. The "Gift Wrapping" row should appear.
  4. If it still does not appear, check that the fee is saved on the cart's shipping address:
     ```bash
     docker compose exec db sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT address_id, quote_id, address_type, mindzer_giftwrap_amount, grand_total FROM quote_address ORDER BY address_id DESC LIMIT 4;"'
     ```
     - **The shipping row's amount is 0 or NULL:** the fee was not calculated. Check `mindzer_gift_wrap` on the `quote_item` rows, and that the module is enabled for the store.
     - **The amount is filled but there is still no row:** Hyvä's cart totals template is not showing this total. Check how the templates in `vendor/hyva-themes/magento2-default-theme/Magento_Checkout/templates/php-cart/` render totals.

I found eight problems: those two, plus six the client did not report.

### Problem 1: the cart page crashes
- **Symptom:** the cart page (`checkout/cart`) shows an error. Running `setup:di:compile` also fails.
- **How I found it:** the cart layout (`checkout_cart_index.xml`) adds a block whose view model is `CartGiftSummary`. Its `di.xml` entry injects `Mindzer\GiftMessagePlus\Model\GiftConfig`, a class that does not exist anywhere in the module.
- **Root cause:** `etc/di.xml` points the `config` argument at a non-existent class, so the object manager throws `Class "...\GiftConfig" does not exist` whenever the cart page is built.
- **Fix:** removed the bad argument, so the real `Model\Config` is injected automatically. The session proxy argument is kept.

### Problem 2: the gift form does not appear on the product page
- **Symptom:** no gift form on product pages.
- **How I found it:** the original layout added the block to the container `product.info.gift.options`. That container does not exist in the Hyvä `catalog_product_view.xml` (checked against the Hyvä default theme source). Magento silently ignores references to unknown containers.
- **Root cause:** wrong container name.
- **Fix:** the block is now in `product.info.additional` (this change was made during setup). In Hyvä that container is rendered *outside* the add-to-cart `<form>`. The fields still submit with it because they use the HTML `form="product_addtocart_form"` attribute, and Hyvä posts that form as a normal request.

### Problem 3: the message and gift wrap choice are never saved (not reported by the client)
- **Symptom:** even with the form visible, nothing reaches the cart: no message, no wrap, no fee.
- **How I found it:** read `Plugin/Quote/ItemProcessorPlugin`. It defines `afterPrepareItem()`, but `Magento\Quote\Model\Quote\Item\Processor` has no `prepareItem()` method. The method is `prepare(Item $item, DataObject $request, Product $candidate)`.
- **Root cause:** an *after* plugin only runs if its name matches a real public method. This one never runs. In production mode, `setup:di:compile` also fails on it, because the plugin validator rejects plugin methods that do not exist on the target class.
- **Fix:** renamed it to `afterPrepare()`. The request parsing moved to a small `Model\GiftRequest` class, shared with the plugin in Problem 6.

### Problem 4: store and website settings are ignored (not reported by the client)
- **Symptom:** "Enabled" and "Gift Wrap Fee" can be set per website and store view (`system.xml` shows them at all scopes), but only the default value is ever used.
- **Root cause:** `Model\Config` accepts `$storeId` but never passes it on. `isSetFlag()` and `getValue()` were called without a scope.
- **Fix:** read with `ScopeInterface::SCOPE_STORE` and `$storeId`. A negative fee is treated as 0.

### Problem 5: the gift wrap fee is charged but never recorded on the order (not reported by the client)
- **Symptom:** the order's grand total includes the fee, but the order has no "Gift Wrapping" line. Invoices and credit memos don't include the fee, so the invoiced total is lower than the order total, and the order shows an amount still due that can never be invoiced or refunded.
- **How I found it:** `GiftWrapFee` adds the fee to the quote's grand total, but nothing copies it to the order, and there are no invoice or credit memo totals for it.
- **Root cause:** the fee only existed in the cart.
- **Fix:**
  - New columns `mindzer_giftwrap_amount` / `base_mindzer_giftwrap_amount` on `quote_address`, `sales_order`, `sales_invoice` and `sales_creditmemo`.
  - `etc/fieldset.xml` copies the fee from the quote address to the order.
  - New invoice and credit memo totals charge the fee on the first invoice and refund it on the first credit memo, the same way Magento handles shipping.
  - A totals block adds a "Gift Wrapping" row to order, invoice and credit memo totals in the customer account, admin, print views and emails.
  - `etc/pdf.xml` adds a "Gift Wrapping" line to invoice and credit memo PDFs.
  - The quote total now resets to 0 at the start of each collect, so an address never keeps a stale fee.
  - `fetch()` reads the amount with `getData('mindzer_giftwrap_amount')`, not `getTotalAmount()`. When totals are displayed, Magento passes `fetch()` a new `Total` object filled from the quote address data, and `getTotalAmount()` on that object always returns 0. Core collectors such as shipping and discount use `getData` in `fetch()` for the same reason.

### Problem 6: different gift messages for the same product merge into one cart line (not reported by the client)
- **Symptom:** add a mug with message "Happy birthday, Sam", then the same mug with message "Congrats, Alex". The cart shows one line with qty 2 and only the second message. One recipient's message is lost.
- **Root cause:** `Quote\Item::representProduct()` merges cart lines when the product and its custom options match. The buy request, where the gift fields live, is not part of that comparison.
- **Fix:** `Plugin\Catalog\SeparateGiftLinesPlugin` (after `AbstractType::prepareForCartAdvanced`) adds a custom option holding a hash of the gift choice to the item being added. Identical gift choices still merge; different ones become separate lines. Products added without gift options are unaffected.

### Problem 7: copying gift data to the order used an observer (cleanup)
- `sales_quote_submit_before` + `Observer\CopyGiftDataToOrder` worked, but Magento's standard mechanism for copying quote item fields to order item fields is `fieldset.xml` (`quote_convert_item` → `to_order_item`). The observer and `events.xml` were replaced by the fieldset entries.

### Problem 8: code quality
- Public mutable dependency properties (`public $config`, `public $scopeConfig`, …) replaced with `private readonly` constructor promotion.
- The `gift-form.phtml` template now declares `$block` and `$escaper`, and the wrap checkbox has an `id`.

---

## Part 3: Slow category pages

`Mindzer_EcoRating` adds an "Eco Ratings in this category" panel to every category page. Four separate problems made those pages slow.

### What was slowing the pages down (evidence)
1. **Full Page Cache was switched off for every category page.** The panel's layout declared `cacheable="false"`. In Magento, one non-cacheable block makes the whole page uncacheable, so every category view was rendered from scratch.
   *Evidence:* `catalog_category_view.xml`. To confirm in the store: with FPC on, response header `X-Magento-Cache-Debug: MISS` on every request before the fix, `HIT` on repeat requests after it.
2. **A 250,000-sample Monte Carlo simulation per product and per variant.** `EmissionCalculator::calculate()` drew 500,000 random numbers (each with `log`, `sqrt`, `cos`) and sorted a 250,000-element array, once for every product and every child of every configurable product, on every page view.
   *Evidence:* a line-for-line Python port of the algorithm took about 1.0–1.6 s per call. The result never changes in practice. The spread (p95 − p5) / co2 doesn't depend on `co2`, and the seed only adds sampling noise, so it always returns about 0.93:

   | co2 | seed | Monte Carlo result |
   |---|---|---|
   | 1.0 | MH01 | 0.93129 |
   | 7.5 | WS12-M-Blue | 0.93165 |
   | 0.3 | 24-MB01 | 0.93194 |
   | 12.0 | MJ12 | 0.93276 |
   | closed form | — | **0.93165** |

   The calculator only applies a penalty when confidence is below 0.5, so this branch can never change a rating. All that work had no effect on the output.
3. **N+1 full product loads.** The block took the product IDs, then called `ProductRepository::getById(..., forceReload: true)` for each product, and the calculator did the same again for every variant. `forceReload` also bypasses the repository's own cache.
4. **One database query per material value.** `Source\Table::getOptionText()` runs `getSpecificOptions()`, which queries the database for each option id on each product.

### What changed
- Removed `cacheable="false"`. The block implements `IdentityInterface` (category tag + product tags) and has a cache key and lifetime, so FPC and the block cache are cleared automatically when the category or one of its products changes.
- Replaced the Monte Carlo with its closed-form equivalent, `1 − (2·z₀.₉₅·σ − 0.5)/2` where `σ = √(0.18² + 0.07² + 0.18²·0.07²)`. It is computed once per request. Ratings are unchanged.
- Products are loaded in one collection with only the needed attributes (`name, sku, material, weight, eco_collection, performance_fabric`). All variants of all configurable products are fetched with one query on `catalog_product_super_link` plus one collection.
- Material labels are loaded once with `getAllOptions()`.

### Load time before / after (to measure)
The measurements need the running store. Suggested method, run on the same category with the same data:
```bash
# Before (checkout the commit before the fix) and after (this commit)
bin/magento cache:disable full_page block_html   # cold, uncached rendering
for i in 1 2 3 4 5; do curl -s -o /dev/null -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html; done
bin/magento cache:enable full_page block_html    # real-world, with FPC
for i in 1 2 3 4 5; do curl -s -o /dev/null -w "%{time_starttransfer}\n" -D - https://magento.test/women/tops-women.html | grep -i x-magento-cache-debug; done
```
For profiler evidence, run `bin/blackfire enable` and profile the page, or set `MAGE_PROFILER=html`. The before profile should show `EmissionCalculator::calculate` and `ProductRepository::getById` dominating.

| Scenario | Before | After |
|---|---|---|
| Cold, FPC + block cache disabled | _measure_ | _measure_ |
| Warm, FPC enabled | _measure_ (FPC never hits) | _measure_ |

---

## Part 4: Frequently Bought Together

Module `Mindzer_FrequentlyBoughtTogether`. Block on the product page, below the main product section.

- Shows up to 3 products from the product's **Related Products** list, in admin position order. Only products that can be added in one click are offered: enabled, visible, in stock, simple or virtual, with no required options. A configurable product can't be added without the customer choosing options, so it is skipped.
- The checkboxes update the combined total immediately in Alpine.js state, formatted with `hyva.formatPrice()` (falling back to `Intl.NumberFormat`). The main product's price also updates if Hyvä sends `update-product-final-price` when options change.
- **One button, one request:** the main add-to-cart form is serialised with `FormData`, so the selected configurable options, quantity and gift options come along, and the ticked IDs are put into Magento's standard `related_product` field. Core `Checkout\Controller\Cart\Add` already adds those products in the same request (`Cart::addProductsByIds`). No custom controller was needed, and form-key validation, stock checks and messages all go through core code.
- **Mini cart without reload:** after the request, `reload-customer-section-data` is dispatched. Hyvä reloads the private customer sections (cart, messages), which updates the mini cart and shows the success or error message. If the store is set to "redirect to cart after adding", that redirect is followed.
- If the main product needs options and none are chosen, `form.reportValidity()` stops the request and scrolls to the options.

### How Hyvä differs from Luma, and how that affected the approach
| | Luma | Hyvä |
|---|---|---|
| JS stack | RequireJS + jQuery + jQuery UI widgets + Knockout.js UI components, configured with `x-magento-init` / `data-mage-init` JSON | Alpine.js components written inline in the `.phtml`. No RequireJS, jQuery or Knockout |
| CSS | LESS compiled per theme | Tailwind CSS, purged per theme. Classes must appear in scanned templates |
| Private data | `customer-data.js` sections + Knockout bindings | The same `customer/section/load` sections, exposed through events (`private-content-loaded`, `reload-customer-section-data`) |
| Add to cart | `catalogAddToCart` jQuery widget (AJAX) | Plain form POST by default |

This meant: no `requirejs-config.js`, no jQuery widget and no Knockout template. The whole feature is one PHTML with an Alpine component, using Tailwind/Hyvä utility classes (`card`, `btn btn-primary`, `form-checkbox`). The component uses the CSP-compatible pattern: registered with `Alpine.data()`, only method and property references in attributes, and `$hyvaCsp->registerInlineScript()`. Cart refresh uses Hyvä's section-reload event instead of Luma's `customer-data` module.

---

## Part 5: Supplier API products

Module `Mindzer_SupplierProducts`. "From Our Supplier" block on every product page.

### How the API is handled
- **Configuration** (Stores > Configuration > Mindzer > Supplier Products): enable flag, API URL, Token, Private Key, cache lifetime, timeout. Token and private key are `obscure` fields stored encrypted, are marked sensitive (left out of `app:config:dump`), and are **not** in `config.xml`, so no secret is committed.
- **Requests** (`Model\ApiClient`): `GET <url>?page=N&per_page=50` with headers `Token` and `Private-Key`. The API is paginated (`meta.total_pages`, `per_page` max 50; 30 products today), so all pages are fetched. That's how "show every product" is met. Non-200 responses, transport errors and invalid JSON raise an exception, and the API's error code is logged.
- **Caching** (`Model\ProductProvider`): the response is stored in a dedicated cache type, "Mindzer Supplier Products", which can be flushed or disabled in Cache Management. Default lifetime is 15 minutes. A "last good" copy is kept for 7 days and served when the API fails. The cache key includes URL + credentials, so changed settings apply immediately.
- **Display:** the block's Alpine component fetches `mindzer_supplier/products/index` (JSON) after the page loads. Why not render it on the server: product pages are full-page cached, so supplier prices rendered into the HTML would be frozen for the FPC lifetime, and a slow supplier would delay the product page. The JSON fields are display-ready (formatted prices, flags), so the template needs no inline JS expressions.

### Assumptions about the data
Checked against the live API on 2026-12-05.

| Data | Observation | Assumption / handling |
|---|---|---|
| `currency: "BHD"` | Prices have 3 decimals (e.g. `173.995`) | Shown in BHD as delivered, **not converted** to the store currency. Formatted with 3 decimals for 3-decimal currencies. |
| `tax: "10"` | A string, at response level | A 10% tax rate (Bahrain VAT). Assumed prices **exclude** it, shown as a note. **Needs confirmation with Mindzer.** |
| `name: {"en": ..., "ar": ...}` | Every product has English and Arabic names | Uses the store locale's language, falling back to English, then any value, then the SKU. |
| `special_price` + `special_from` / `special_to` | 15 of 30 products have one. Windows are current (Nov 16–Dec 16), **expired** (Sep 27–Nov 21) or **future** (Dec 11–Jan 10) | Applied only inside `[from, to)` (UTC) and only when lower than `price`. Otherwise the regular price is shown. |
| `is_in_stock: false`, `qty: 0` | 4 products | Still shown ("every product"), with an "Out of stock" label. |
| Duplicate names | e.g. "Basecamp Family Tent - Slate" (1003 and 1027), "Valley Synthetic Bag - Slate" (1017 and 1029) | Treated as different products (different id/SKU). The SKU is shown so they can be told apart. |
| `id` | Unique | Used to de-duplicate in case the catalogue changes between page requests. |
| `image_url` | SVG on the supplier domain | Shown lazy-loaded. Only `http(s)` URLs are accepted. |
| Missing or non-numeric price | Not seen | "Price on request" instead of hiding the product. |

---

## Other things worth mentioning

- **Secrets in the repository:** the brief PDF, committed in a public repository, contains the supplier API token and private key. The new module keeps credentials out of code, but the PDF still exposes them. If this were a real project, rotate the token and remove the PDF from history.
- **Hyvä Composer repository:** `src/composer.json` contains a project-specific Hyvä Packagist URL. Credentials are correctly kept in the git-ignored `auth.json`.
- **`vendor/` is git-ignored** (correct). Hyvä packages are licensed and must not be committed.
- **EcoRating depends on Luma sample-data attributes** (`material`, `eco_collection`, `performance_fabric`). Without sample data the panel cannot work. This was true of the original code too.
- **The gift wrap fee is not shown as its own row in Luma-style checkout summaries**, because that needs a Knockout totals component. Grand totals are correct and the fee row appears in the cart totals and on all order documents. Check in the store how Hyvä's cart page renders the `mindzer_giftwrap` segment.
- **Unverified Hyvä event names** (from Hyvä conventions, not confirmed against 1.5.5 source): `update-product-final-price` (main price change in FBT; harmless if never fired) and `reload-customer-section-data` (mini cart refresh). Confirm both in the store.
- **Gift message length:** 200 characters (`Config::MAX_MESSAGE_LENGTH`), enforced in the form and on the server. The column is `varchar(255)`.

---

## Next steps

Run in the Ubuntu terminal from `~/Sites/magento`:
```bash
git pull
docker compose exec phpfpm bin/magento setup:upgrade      # new modules + new DB columns
docker compose exec phpfpm bin/magento setup:di:compile   # also validates plugins (Problem 3 would fail here)
docker compose exec phpfpm bin/magento config:set mindzer_supplier/api/url https://supplier-api.mindzerdev.click/v1/products
docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/token '<token from the brief, with capital I>'
docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/private_key '<private key from the brief>'
docker compose exec phpfpm bin/magento cache:flush
```
Then:
1. **Part 2 open item:** follow 2.1 to confirm the "Gift Wrapping" cart row.
2. **Part 2 check:** open a product, enter a message and tick wrapping, add to cart. The cart shows the gift summary and the "Gift Wrapping" total. Add the same product with a different message: you get two lines. Place an order, then check the admin order view (Gift Messages section plus the totals row), create an invoice (fee included), then a credit memo.
3. **Part 3 check:** measure before/after (commands above) and fill in the table.
4. **Part 4 check:** in the admin, give a simple product 3–4 Related Products. Tick and untick them (total updates), click the button, and confirm the mini cart updates with no page reload.
5. **Part 5 check:** product page shows 30 supplier products. Expired/future specials show the regular price; current ones show the struck-through regular price.
