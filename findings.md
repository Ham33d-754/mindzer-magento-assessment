# Findings: test results and open items

The write-up of each part (problems, causes, fixes, design) is in [report.md](report.md).
This file tracks what has been checked in the running store, what is still open, and how to finish it.

Code for Parts 2–5 was written on a machine without PHP or Docker. "Passed" below means checked in the
store (WSL2 Ubuntu + Docker, `https://magento.test`). "Not tested yet" means the code exists but has not been run.

---

## 1. Test results

### Part 1: Setup
| Check | Result |
|---|---|
| Magento 2.4.9 installed, containers healthy, storefront reachable at `magento.test` | Passed |
| Hyvä 1.5.5 installed, child theme `Mindzer/custom-hyva` built and selected | Passed |
| Mindzer modules enabled, `setup:upgrade` and cache flush complete | Passed |

### Part 2: Gift Message Plus
| Check | Result |
|---|---|
| Gift form appears on the product page | Passed |
| Gift message is sent with add to cart | Passed |
| Gift wrap choice is saved on the cart item | Passed |
| Cart page loads (no `GiftConfig` error) | Passed |
| Gift message shows in the cart | Passed |
| Gift wrap fee is included in the grand total | Passed |
| Separate "Gift Wrapping" row in the cart totals | **Open**, see 2.1 |
| Different messages for the same product give separate cart lines | Not tested yet |
| Gift data copied to the order | Not tested yet |
| Invoice and credit memo include the fee | Not tested yet |
| Fee row in admin, customer account, print views and emails | Not tested yet |
| Fee row in invoice and credit memo PDFs | Not tested yet |
| `setup:di:compile` | Not tested yet |

### Part 3: Slow category pages
| Check | Result |
|---|---|
| Before/after load times | Not measured yet (method in report.md, Part 3) |
| Ratings unchanged after the fix | Not tested yet |

### Part 4: Frequently Bought Together
| Check | Result |
|---|---|
| Block shows related products, total updates when ticking | Not tested yet |
| One click adds everything; mini cart updates without reload | Not tested yet |

### Part 5: Supplier API products
| Check | Result |
|---|---|
| "From Our Supplier" block renders on the product page | Passed |
| 30 supplier products are listed | **Failed**: the block shows "Supplier products are not available right now." See 2.2 |
| Supplier API reachable with the credentials from the brief (tested directly, outside Magento, on 2026-12-05) | Passed: HTTP 200, 30 products, currency BHD, tax 10 |

---

## 2. Open items and how to fix them

All commands run in the Ubuntu terminal from `~/Sites/magento`.

### 2.1 The "Gift Wrapping" row is missing from the cart totals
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

### 2.2 Supplier products do not load
- **Seen in the store:** the block renders but shows "Supplier products are not available right now." instead of 30 products.
- **What that message means:** the block shows it only when the call to the supplier API failed and there is no earlier good copy in the cache. The reason is logged as a line starting with `Mindzer supplier products:`.
- **What is ruled out:** the API itself. Called directly with the token and private key from the brief, it returns HTTP 200 with all 30 products. With the token as it appears to read in the PDF (lowercase `l` instead of capital `I`) it returns `invalid_token`, so a token copied from the PDF is the most likely cause.
- **To find the cause and fix it:**
  1. Read the logged reason:
     ```bash
     docker compose exec phpfpm sh -c "grep -h 'Mindzer supplier products' var/log/system.log var/log/exception.log 2>/dev/null | tail -5"
     ```
  2. Act on what it says:

     | Log line | Cause | Fix |
     |---|---|---|
     | `HTTP 401 invalid_token` | Wrong token saved | Save the token again, typed with a capital `I` in both places (`...BeZYWbE`**`I`**`qgw5`**`I`**`tCy8ZJ`): `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/token '<token>'` |
     | `HTTP 401` with another code | Wrong private key | `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/private_key '<private key from the brief>'` |
     | `request failed: Could not resolve host` or an SSL error | The container cannot reach the API | `docker compose exec phpfpm curl -s -o /dev/null -w "%{http_code}\n" https://supplier-api.mindzerdev.click/v1/products` should print `401` (reachable, no credentials sent) |
     | No matching line | The request never got to the API | Open `https://magento.test/mindzer_supplier/products/index` and check the end of `var/log/exception.log` |
  3. Clear the cache and reload the product page:
     ```bash
     docker compose exec phpfpm bin/magento cache:flush
     ```
     Failed calls are not cached, so the 30 products appear as soon as the settings are right.

---

## 3. Other things worth mentioning

- **Secrets in the repository:** the brief PDF, committed in a public repository, contains the supplier API token and private key. The new module keeps credentials out of code, but the PDF still exposes them. If this were a real project, rotate the token and remove the PDF from history.
- **Hyvä Composer repository:** `src/composer.json` contains a project-specific Hyvä Packagist URL. Credentials are correctly kept in the git-ignored `auth.json`.
- **`vendor/` is git-ignored** (correct). Hyvä packages are licensed and must not be committed.
- **EcoRating depends on Luma sample-data attributes** (`material`, `eco_collection`, `performance_fabric`). Without sample data the panel cannot work. This was true of the original code too.
- **The gift wrap fee is not shown as its own row in Luma-style checkout summaries**, because that needs a Knockout totals component. Grand totals are correct and the fee row appears in the cart totals and on all order documents. Whether Hyvä's cart page shows the `mindzer_giftwrap` row is open item 2.1.
- **Unverified Hyvä event names** (from Hyvä conventions, not confirmed against 1.5.5 source): `update-product-final-price` (main price change in FBT; harmless if never fired) and `reload-customer-section-data` (mini cart refresh). Confirm both in the store.
- **Gift message length:** 200 characters (`Config::MAX_MESSAGE_LENGTH`), enforced in the form and on the server. The column is `varchar(255)`.

---

## 4. Next steps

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
1. **Open items:** follow 2.1 (Gift Wrapping cart row) and 2.2 (supplier products not loading).
2. **Part 2 check:** open a product, enter a message and tick wrapping, add to cart. The cart shows the gift summary and the "Gift Wrapping" total. Add the same product with a different message: you get two lines. Place an order, then check the admin order view (Gift Messages section plus the totals row), create an invoice (fee included), then a credit memo.
3. **Part 3 check:** measure before/after (commands above) and fill in the table.
4. **Part 4 check:** in the admin, give a simple product 3–4 Related Products. Tick and untick them (total updates), click the button, and confirm the mini cart updates with no page reload.
5. **Part 5 check:** product page shows 30 supplier products. Expired/future specials show the regular price; current ones show the struck-through regular price.
