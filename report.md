# Report: Mindzer Magento assessment

Magento Open Source 2.4.9 · Hyvä default theme 1.5.5 · docker-magento on WSL2 Ubuntu (Windows host)

This is the write-up the brief asks for: the problems found in each part, how they were found and solved, and the time spent.
Test results, open items and the commands to finish them are in [findings.md](findings.md).

| Part | Status | Time spent |
|---|---|---|
| 1. Set up the project | Done and running. Hyvä child theme built and selected | _fill in_ |
| 2. Fix Gift Message Plus | Fixed (9 problems). Confirmed in the store: form, saved message, fee, "Gift Wrapping" cart row, DI compile. Separate-lines fix (Problem 9) and order/invoice steps still to confirm | _fill in_ |
| 3. Fix slow category pages | Fixed. Before/after timings still to measure | _fill in_ |
| 4. Frequently Bought Together | Built (`Mindzer_FrequentlyBoughtTogether`). Not yet tested in the store | _fill in_ |
| 5. Supplier API products | Built (`Mindzer_SupplierProducts`). Block renders; products not loading yet in the test store (see findings.md, problem 5.A) | _fill in_ |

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

### 1.3 What I tried that did not work
- **Plain `git clone` on Windows:** failed on long paths (see the table). Fixed with `core.longpaths`.
- **`bin/magento theme:status`:** not a Magento command. The applied theme is checked in the admin.
- **A quick ObjectManager check script:** failed because it did not bootstrap Magento first.
- **The supplier token exactly as read from the PDF:** rejected (`invalid_token`); the PDF font hides capital `I` vs lowercase `l`.

### 1.4 Child theme: steps that were done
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

I found nine problems: those two, plus seven the client did not report. Problem 9 was found while testing Problem 6 in the store.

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
- **Fix:** `Plugin\Catalog\SeparateGiftLinesPlugin` (after `AbstractType::prepareForCartAdvanced`) adds a custom option `mindzer_gift_options` with the gift choice to the item being added. Identical gift choices still merge; different ones become separate lines. Products added without gift options are unaffected. (The first version stored a hash of the choice; see Problem 9 for why it now stores the choice itself.)

### Problem 7: copying gift data to the order used an observer (cleanup)
- `sales_quote_submit_before` + `Observer\CopyGiftDataToOrder` worked, but Magento's standard mechanism for copying quote item fields to order item fields is `fieldset.xml` (`quote_convert_item` → `to_order_item`). The observer and `events.xml` were replaced by the fieldset entries.

### Problem 8: code quality
- Public mutable dependency properties (`public $config`, `public $scopeConfig`, …) replaced with `private readonly` constructor promotion.
- The `gift-form.phtml` template now declares `$block` and `$escaper`, and the wrap checkbox has an `id`.

---

---

### Problem 9: a cart line's gift message can be replaced by another line's message (found in store testing)
- **Symptom:** in the store, two lines of the same product with different messages were shown correctly at first. After the cart was updated, both lines showed the second message (`hello again world`).
- **How I found it:** traced every place that writes `mindzer_gift_message` on a cart line. The only writer is the `Processor::prepare()` plugin, and it copied the message from *the incoming request* onto whichever line Magento picked for that request. Then checked what the cart's **Edit** link does: `checkout/cart/configure` reopens the product page pre-filled from the line's buy request through `Product::processBuyRequest()`, which only keeps the product type's own options, so the gift box opened **empty**.
- **Root cause:** two weaknesses together.
  1. The line's message columns were a copy of "the last request that touched this line", not of the line's own gift choice. The option that decides which line a request lands on held only a hash, so the real message could not be recovered from the line. Any path that runs `prepare()` on a line with a different request (editing a line, re-adding, cart updates that go through `Quote::updateItem()`) can therefore write another message onto it.
  2. Editing a line posts an empty message (the form was not pre-filled), which wipes or moves that line's message.
- **Fix:**
  - `mindzer_gift_options` now stores the gift choice itself (`{"message": ..., "wrap": ...}`, written and read by `Model\GiftRequest`).
  - `ItemProcessorPlugin` sets each line's message and wrap columns **from that line's own option**, not from the request. Because the same option decides which line a request lands on, a line's columns always describe that line. Lines without the option get no message; lines with an option from the old (hash) version keep their current values.
  - New `Plugin\Catalog\PreconfigureGiftFieldsPlugin` (after `AbstractType::processBuyRequest`) carries the gift fields into the Edit page's pre-filled values, and `gift-form.phtml` (now a `Catalog\Block\Product\View` block, so it knows the product) pre-fills the message and checkbox. Saving an edit keeps the message unless the customer changes it.
  - Grouped products: each item added gets the option (previously only the first one did).

### What I tried that did not work (Part 2)
- **Reading the fee in `fetch()` with `$total->getTotalAmount()`** (a change made during testing): the "Gift Wrapping" row disappeared from the cart. `TotalsReader::fetch()` passes a new `Total` object filled from the address data with `setData()`, so its internal `totalAmounts` array is empty and `getTotalAmount()` is always 0. Reverted to `getData('mindzer_giftwrap_amount')` (Problem 5); confirmed working in the store.
- **Keeping cart lines apart with a hash of the gift choice** (first version of Problem 6): lines were separate at first, but the message columns were still copied from the request, and a line edit could put another line's message on it. Replaced by storing the choice itself and reading the columns from it (Problem 9).
- **Keeping the observer for copying data to the order:** it worked, but was replaced with Magento's standard `fieldset.xml` mechanism (Problem 7).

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
- `getIdentities()` (which Magento calls for every block on a page-cache miss, even when the block's HTML comes from the block cache) only fetches the product ids with one query. It no longer recalculates all ratings.
- Checked against the original module: same product list, same order, same attributes, same material labels and the same formula, so the ratings are unchanged.

### What I tried that did not work (Part 3)
- **Caching each product's Monte Carlo result** was considered first: it would hide the cost after the first view, but every cache flush or product save would bring back multi-second renders, and the result was a constant anyway. Replacing the simulation with its closed form removes the cost entirely.
- **Only adding a block cache while keeping `cacheable="false"`:** does not help, because one non-cacheable block still disables Full Page Cache for the whole page. The flag had to go, with cache identities added so the page is still cleared when products change.

### Load time before / after
The measurements need the running store. Suggested method, run on the same category with the same data:
```bash
# Before (checkout the commit before the fix) and after (this commit)
docker compose exec phpfpm bin/magento cache:disable full_page block_html   # cold, uncached rendering
for i in 1 2 3 4 5; do curl -s -o /dev/null -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html; done
docker compose exec phpfpm bin/magento cache:enable full_page block_html    # real-world, with FPC
for i in 1 2 3 4 5; do curl -s -o /dev/null -w "%{time_starttransfer}\n" -D - https://magento.test/women/tops-women.html | grep -i x-magento-cache-debug; done
```
For profiler evidence, run `bin/blackfire enable` (docker-magento) and profile the page, or set `MAGE_PROFILER=html`. The before profile should show `EmissionCalculator::calculate` and `ProductRepository::getById` dominating.

Measured on `women/tops-women.html` with Luma sample data (2,041 products), time to first byte, with `scripts/measure-part3.sh` (raw output: `part3-timings.txt`):

| Scenario | Before (original code) | After (fixed code) |
|---|---|---|
| FPC + block cache disabled (5 runs) | 30.1, 28.3, 27.3, 25.9, 25.9 s; **median 27.3 s** | _to measure_ |
| FPC + block cache enabled | 28.1, 28.6, 31.5 s (run stopped after 3); `X-Magento-Cache-Debug: MISS` every time: the page is never cached | _to measure_ |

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
- **Reading the credentials:** only values in Magento's encrypted format (`<n>:<n>:...`, as saved by the admin) are decrypted. A value set outside the admin as plain text (e.g. in `env.php`) is used as it is. The first version decrypted everything, which turned a plain-text token into random bytes; the supplier's server then answered `400 Invalid HTTP request received.` (found in store testing). The client now also refuses to send a token with invalid characters and logs a clear message.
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
