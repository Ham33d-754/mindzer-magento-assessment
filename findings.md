# Findings: test results, open problems and steps to solve them

The write-up of each part (problems, causes, fixes, design) is in [report.md](report.md).
This file tracks what has been checked in the running store, what is still open, and the steps to finish each part.

Code for Parts 2–5 was written on a machine without PHP or Docker. "Passed" means checked in the store
(WSL2 Ubuntu + Docker, `https://magento.test`). "Not tested yet" means the code exists but has not been run.

**Where to run commands:** all commands below run in the **Ubuntu** terminal from `~/Sites/magento`, unless marked otherwise.

---

## 0. Before any part: bring the store up to date

1. Get the latest code:
   ```bash
   cd ~/Sites/magento
   git pull
   ```
2. Apply it (new modules, new database columns, new config files) and check that dependency injection compiles:
   ```bash
   docker compose exec phpfpm bin/magento setup:upgrade
   docker compose exec phpfpm bin/magento setup:di:compile
   docker compose exec phpfpm bin/magento cache:flush
   ```
   `setup:di:compile` must finish without errors. It catches plugins that point at methods that do not exist (Part 2, Problem 3) and classes that do not exist (Part 2, Problem 1).
3. Check that all four Mindzer modules are enabled:
   ```bash
   docker compose exec phpfpm bin/magento module:status | grep Mindzer
   ```
   If one is listed as disabled: `docker compose exec phpfpm bin/magento module:enable <Module_Name>`, then repeat step 2.

---

## Part 1: Setup

### Test results
| Check | Result |
|---|---|
| Magento 2.4.9 installed, containers healthy, storefront reachable at `magento.test` | Passed |
| Hyvä 1.5.5 installed, child theme `Mindzer/custom-hyva` built and selected | Passed |
| Mindzer modules enabled, `setup:upgrade` and cache flush complete | Passed |

### Steps to solve
Nothing is open. The setup problems and their solutions are in report.md, Part 1.

If the child theme's CSS needs rebuilding (for example after a template gets new Tailwind classes):
```bash
bin/hyva-build
docker compose exec phpfpm bin/magento cache:flush
```

---

## Part 2: Gift Message Plus

### Test results
| Check | Result |
|---|---|
| Gift form appears on the product page | Passed |
| Gift message is sent with add to cart | Passed |
| Gift wrap choice is saved on the cart item | Passed |
| Cart page loads (no `GiftConfig` error) | Passed |
| Gift message shows in the cart | Passed |
| Gift wrap fee is included in the grand total | Passed |
| Separate "Gift Wrapping" row in the cart totals | **Open**: see problem 2.A |
| Different messages for the same product give separate cart lines | Not tested yet |
| Gift data copied to the order | Not tested yet |
| Invoice and credit memo include the fee | Not tested yet |
| Fee row in admin, customer account, print views and emails | Not tested yet |
| Fee row in invoice and credit memo PDFs | Not tested yet |
| `setup:di:compile` | Not tested yet (step 0.2) |

### Problem 2.A: the "Gift Wrapping" row is missing from the cart totals
- **Seen in the store:** the gift form works, the message is saved and the fee is in the grand total, but the cart totals have no separate "Gift Wrapping" row.
- **Cause:** that store was running a version of `GiftWrapFee::fetch()` that read the amount with `$total->getTotalAmount('mindzer_giftwrap')`.
  - To display totals, Magento (`Quote\TotalsReader::fetch()`) builds a new `Total` object from the quote address data using `setData()`.
  - Only `setTotalAmount()` fills the object's internal `totalAmounts` array. On the new object it is empty, so `getTotalAmount()` always returns 0 and `fetch()` returns no row.
  - The grand total is still right because it is calculated in `collect()`, which never calls `fetch()`.
- **Fix (commit `dee8d8d`):** `fetch()` reads `$total->getData('mindzer_giftwrap_amount')`, the address field that the collector filled. Core totals such as shipping and discount read their values the same way.

### Steps to solve
1. Do step 0 (pull, `setup:upgrade`, `setup:di:compile`, `cache:flush`). `setup:upgrade` also registers the new `etc/pdf.xml`.
2. Confirm the container has the fixed `fetch()`:
   ```bash
   docker compose exec phpfpm grep -n "getData(self::CODE\|getTotalAmount(self::CODE" app/code/Mindzer/GiftMessagePlus/Model/Total/Quote/GiftWrapFee.php
   ```
   The output should show `getData(self::CODE . '_amount')`. If it still shows `getTotalAmount`, the container is using a different copy of the code: check the `src` volume in `compose.yaml`.
3. Open the cart and change a quantity (this makes Magento calculate totals again). The "Gift Wrapping" row should appear above the grand total.
4. If the row is still missing, check that the fee is saved on the cart's shipping address:
   ```bash
   docker compose exec db sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT address_id, quote_id, address_type, mindzer_giftwrap_amount, grand_total FROM quote_address ORDER BY address_id DESC LIMIT 4;"'
   ```
   - **The shipping row's amount is 0 or NULL:** the fee was not calculated. Check `mindzer_gift_wrap` on the `quote_item` rows, and that the module is enabled for the store (Stores > Configuration > Mindzer > Gift Message Plus).
   - **The amount is filled but there is still no row:** Hyvä's cart totals template is not showing this total. Send the output of `docker compose exec phpfpm ls vendor/hyva-themes/magento2-default-theme/Magento_Checkout/templates/php-cart/` so the template can be checked.
5. **Separate cart lines:** add a product with message "A" and wrapping ticked, then the same product with message "B". The cart must show two lines, each with its own message. Adding the same product again with message "A" must raise that line's quantity instead of adding a third line.
6. **Order:** go through checkout (Check / Money order and Flat Rate are enabled by default) and place the order. In the admin, open Sales > Orders > the order:
   - the "Gift Messages" section lists each item's message and wrap choice;
   - the totals show a "Gift Wrapping" row, and the grand total includes it.
7. **Invoice:** on the order, click Invoice and submit. The invoice totals show "Gift Wrapping" and its grand total equals the order's grand total. The order's Total Due goes to 0.
8. **Credit memo:** on the invoice (or order), create a credit memo for everything. The credit memo shows "Gift Wrapping" and refunds the full grand total.
9. **PDFs:** on the invoice and the credit memo, click Print. The PDF totals show a "Gift Wrapping" line.
10. **Customer side and emails:** as the customer, open My Account > My Orders > the order, then its Invoices and Refunds tabs, and the Print links: each shows the "Gift Wrapping" row. Order, invoice and credit memo emails show it too. Emails are caught by Mailcatcher (docker-magento: `http://magento.test:1080` unless the port was changed).

---

## Part 3: Slow category pages

### Test results
| Check | Result |
|---|---|
| Before/after load times | Not measured yet |
| Ratings unchanged after the fix | Not tested yet |
| Category page served from Full Page Cache (`HIT` on repeat requests) | Not tested yet |

### Steps to solve
The panel uses Luma sample-data attributes (`material`, `eco_collection`, `performance_fabric`). Use a category with sample-data products, ideally with configurable products (for example `women/tops-women.html`).

1. **Measure "before":** put back the original EcoRating code, without touching anything else:
   ```bash
   git checkout 0bebcaf~1 -- src/app/code/Mindzer/EcoRating
   docker compose exec phpfpm bin/magento cache:flush
   ```
2. Time the page uncached (5 runs; `-k` because the local certificate is not trusted):
   ```bash
   docker compose exec phpfpm bin/magento cache:disable full_page block_html
   for i in 1 2 3 4 5; do curl -sk -o /dev/null -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html; done
   ```
3. Time it with caching on, and look at the cache header:
   ```bash
   docker compose exec phpfpm bin/magento cache:enable full_page block_html
   for i in 1 2 3 4 5; do curl -sk -o /dev/null -D - -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html | grep -i -e x-magento-cache-debug -e '^[0-9]'; done
   ```
   Before the fix the header should say `MISS` every time (the page cannot be cached). If no `X-Magento-Cache-Debug` header appears, the store is in production mode; use the times alone.
4. Note the eco ratings shown in the panel (screenshot), to compare after the fix.
5. **Measure "after":** restore the fixed code and repeat steps 2–3:
   ```bash
   git checkout HEAD -- src/app/code/Mindzer/EcoRating
   docker compose exec phpfpm bin/magento cache:flush
   ```
   After the fix, repeat requests in step 3 should say `HIT`.
6. Check that the ratings match the screenshot from step 4.
7. Put the median times into the table in report.md, Part 3 ("Load time before / after").

---

## Part 4: Frequently Bought Together

### Test results
| Check | Result |
|---|---|
| Block shows up to 3 related products, total updates when ticking | Not tested yet |
| One click adds everything; mini cart updates without reload | Not tested yet |
| Main product with options: the button asks for the options first | Not tested yet |

### Steps to solve
1. Do step 0, and check that `Mindzer_FrequentlyBoughtTogether` is enabled.
2. **Give a product related products:** in the admin, Catalog > Products > edit a simple product > "Related Products, Up-Sells, and Cross-Sells" > Add Related Products. Pick 3–4 simple, in-stock products and save. Then:
   ```bash
   docker compose exec phpfpm bin/magento cache:flush
   ```
3. Open that product on the storefront. Below the main product section, the "Frequently Bought Together" block shows the product plus up to 3 related products, all ticked, with a combined total.
4. Untick and tick products: the total changes straight away.
5. Click the add-all button. Without the page reloading:
   - the mini cart count goes up and the cart contains the main product and the ticked ones;
   - a success message appears.
   In the browser developer tools (Network tab) there should be one POST to `checkout/cart/add` with `related_product` set to the ticked IDs.
6. Repeat with a **configurable** main product: clicking the button without choosing a size/colour must show the browser's "please select" message on the options instead of adding anything.
7. In the browser console there must be no Alpine or CSP errors. If the mini cart does not update, note it: the `reload-customer-section-data` event name still needs confirming against Hyvä 1.5.5 (see "Other things worth mentioning").

---

## Part 5: Supplier API products

### Test results
| Check | Result |
|---|---|
| "From Our Supplier" block renders on the product page | Passed |
| 30 supplier products are listed | **Failed**: the block shows "Supplier products are not available right now." See problem 5.A |
| Supplier API reachable with the credentials from the brief (tested directly, outside Magento, on 2026-12-05) | Passed: HTTP 200, 30 products, currency BHD, tax 10 |
| Special prices: only current ones applied | Not tested yet |
| Out-of-stock products labelled | Not tested yet |

### Problem 5.A: supplier products do not load
- **Seen in the store:** the block renders but shows "Supplier products are not available right now." instead of 30 products.
- **What that message means:** the block shows it only when the call to the supplier API failed and there is no earlier good copy in the cache. The reason is logged as a line starting with `Mindzer supplier products:`.
- **What is ruled out:** the API itself. Called directly with the token and private key from the brief, it returns HTTP 200 with all 30 products. With the token as it appears to read in the PDF (lowercase `l` instead of capital `I`) it returns `invalid_token`, so a token copied from the PDF is the most likely cause.

### Steps to solve
1. Check the settings are saved (the token and key show as encrypted values, which is expected):
   ```bash
   docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/url
   docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/enabled
   ```
   The URL must be `https://supplier-api.mindzerdev.click/v1/products` and enabled must be `1`.
2. Read the logged reason:
   ```bash
   docker compose exec phpfpm sh -c "grep -h 'Mindzer supplier products' var/log/system.log var/log/exception.log 2>/dev/null | tail -5"
   ```
3. Act on what it says:

   | Log line | Cause | Fix |
   |---|---|---|
   | `HTTP 401 invalid_token` | Wrong token saved | Save the token again, typed with a capital `I` in both places (`...BeZYWbE`**`I`**`qgw5`**`I`**`tCy8ZJ`): `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/token '<token>'` |
   | `HTTP 401` with another code | Wrong private key | `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/private_key '<private key from the brief>'` |
   | `request failed: Could not resolve host` or an SSL error | The container cannot reach the API | `docker compose exec phpfpm curl -s -o /dev/null -w "%{http_code}\n" https://supplier-api.mindzerdev.click/v1/products` should print `401` (reachable, no credentials sent). Anything else is a container network/DNS problem. |
   | No matching line | The request never got to the API | Open `https://magento.test/mindzer_supplier/products/index` in the browser and check the end of `var/log/exception.log` |
4. Clear the cache and reload a product page:
   ```bash
   docker compose exec phpfpm bin/magento cache:flush
   ```
   Failed calls are not cached, so the products appear as soon as the settings are right.
5. **Check the result:**
   - 30 products are listed, each with name, SKU, price and image.
   - Products with a current special price show it, with the regular price struck through. Expired and future specials show only the regular price.
   - The 4 out-of-stock products are listed with an "Out of stock" label.
   - The note "Supplier prices, excluding 10% tax." is shown.
   - `https://magento.test/mindzer_supplier/products/index` returns JSON with `"error": false` and 30 products.

---

## Other things worth mentioning

- **Secrets in the repository:** the brief PDF, committed in a public repository, contains the supplier API token and private key. The new module keeps credentials out of code, but the PDF still exposes them. If this were a real project, rotate the token and remove the PDF from history.
- **Hyvä Composer repository:** `src/composer.json` contains a project-specific Hyvä Packagist URL. Credentials are correctly kept in the git-ignored `auth.json`.
- **`vendor/` is git-ignored** (correct). Hyvä packages are licensed and must not be committed.
- **EcoRating depends on Luma sample-data attributes** (`material`, `eco_collection`, `performance_fabric`). Without sample data the panel cannot work. This was true of the original code too.
- **The gift wrap fee is not shown as its own row in Luma-style checkout summaries**, because that needs a Knockout totals component. Grand totals are correct and the fee row appears in the cart totals and on all order documents. Whether Hyvä's cart page shows the `mindzer_giftwrap` row is problem 2.A.
- **Unverified Hyvä event names** (from Hyvä conventions, not confirmed against 1.5.5 source): `update-product-final-price` (main price change in FBT; harmless if never fired) and `reload-customer-section-data` (mini cart refresh). Confirm both in the store (Part 4, step 7).
- **Gift message length:** 200 characters (`Config::MAX_MESSAGE_LENGTH`), enforced in the form and on the server. The column is `varchar(255)`.
- **Tax on supplier prices:** assumed to be excluded from the prices (shown as a note). Needs confirmation with Mindzer.
