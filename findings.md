# Findings: test results, open problems and steps to solve them

The write-up of each part (problems, causes, fixes, design) is in [report.md](report.md).
This file tracks what has been checked in the running store, what is still open, and the steps to finish each part.

- **Passed** = checked in the store (WSL2 Ubuntu + markshust/docker-magento, `https://magento.test`).
- **Not tested yet** = the code exists but has not been run in the store.
- **Blocked** = cannot be tested until another open problem is solved.

All commands run in the **Ubuntu** terminal from `~/Sites/magento`. The database client in this environment is `mariadb` (not `mysql`).

---

## Status at a glance

| Part | State | What is left |
|---|---|---|
| 1. Setup | **Done**: store, Hyvä, child theme, sample data (40 categories, 2,041 products), navigation bar and product images | Nothing |
| 2. Gift Message Plus | Main flow passed, "Gift Wrapping" row passed | Re-test separate cart lines (**2.B**), then order / invoice / credit memo checks |
| 3. Slow category pages | Code fixed; **before measured: median 27.3 s**, never cached | **Run `setup:di:compile` now** (3.C), then measure "after" |
| 4. Frequently Bought Together | Built | Reported as "affected" but not tested yet: run `setup:di:compile` first (3.C), then test and describe what you see (4.A) |
| 5. Supplier API products | Block renders | **5.A** cause found (unreadable token, HTTP 400) and fixed in code: pull, compile, re-test |

**Order of work:** step 0 (includes `setup:di:compile`) → Part 3 "after" timings → 5.A re-test → 2.B → 4.

---

## 0. Before any part: bring the store up to date

1. Get the latest code:
   ```bash
   cd ~/Sites/magento
   git pull
   ```
2. Apply it and check that dependency injection compiles:
   ```bash
   docker compose exec phpfpm bin/magento setup:upgrade
   docker compose exec phpfpm bin/magento setup:di:compile
   docker compose exec phpfpm bin/magento cache:flush
   ```
3. Check that all four Mindzer modules are enabled:
   ```bash
   docker compose exec phpfpm bin/magento module:status | grep Mindzer
   ```

**Last result (2026-12-05):** `setup:upgrade` (only the usual Media Gallery warning), `setup:di:compile` and `cache:flush` all succeeded; all four modules are enabled. Passed.

---

## Part 1: Setup

### Test results
| Check | Result |
|---|---|
| Magento 2.4.9 installed, containers healthy, storefront reachable at `magento.test` | Passed |
| Hyvä 1.5.5 installed, child theme `Mindzer/custom-hyva` built and selected | Passed |
| Child theme CSS rebuild (`bin/hyva-build`) | Passed |
| Step 0 on the latest code | Passed |
| Sample-data modules installed with Composer (19 packages, without images) | Passed |
| Sample data imported (`setup:upgrade`, reindex) | Passed: 40 categories, 2,041 products |
| Top-level categories present | Passed: What's New, Women, Men, Gear, Collections, Training, Promotions, Sale |
| Products shown on the storefront | Passed |
| Navigation bar shows the categories | Passed |
| Product images | Passed: visible on the storefront (the Composer image package is still refused with 403; see 1.A) |

### Problem 1.A: no categories and no navigation bar (sample data): solved

**Evidence from the store**
- Before: the database had only `Root Catalog` (id 1) and `Default Category` (id 2), and 1 product. `/women/tops-women.html` returned 404. Hyvä's menu lists the subcategories of the store's root category; there were none, so there was no navigation bar.

**What has been done so far**
| Step | Result |
|---|---|
| `bin/magento sampledata:deploy` | First failed with `HTTP 401 Invalid credentials` from the **Hyvä** repository. Fixed by updating the Hyvä credentials. |
| `sampledata:deploy` again | Packages resolved and written to `composer.json` / `composer.lock`. Stalled on the last package, `magento/sample-data-media` 100.4.0 (the product images). Nothing was installed. |
| `composer show \| grep sample-data` and `module:status \| grep SampleData` | Only `magento/module-sample-data` / `Magento_SampleData` (the core helper). Confirmed: no sample-data module was installed. |
| `composer remove magento/sample-data-media --no-update`, `composer update magento/sample-data-media`, `composer install` | **Passed.** The image package was removed from `composer.json` / `composer.lock` and the **19 sample-data modules were installed** (all 100.4.5). `composer install` afterwards: `Nothing to install, update or remove`. Composer also reported some abandoned packages and two security advisories for one package (normal for a Magento 2.4.9 dependency tree; not caused by sample data). |
| Access test for the image archive | `HTTP 403 after 0 redirect(s), 9 bytes`. |
| Import into the database (`setup:upgrade`, `setup:di:compile`, `indexer:reindex`, `cache:flush`) | **Passed.** `app/etc/config.php` now enables the 19 sample-data modules (committed in `b779524`/`7623377`; the other lines in that diff only changed order). |
| Database check | **Passed.** 40 categories, 2,041 products; level-2 categories What's New (38), Women (20), Men (11), Gear (3), Collections (7), Training (9), Promotions (29), Sale (37). |
| Storefront | **Passed.** Products appear. |

**What the 403 means**
- The 403 comes **directly from repo.magento.com** (0 redirects, and a 9-byte reply, the length of the word `Forbidden`). My earlier idea that the hand-written test caused it by forwarding credentials to a download server is therefore wrong: there was no redirect.
- The keys are accepted for other packages (Magento itself and the 19 sample-data modules came from the same repository), so this is not a simple "wrong password". The repository refuses this one archive to these keys. Adobe documents a 403 on repo.magento.com as an access-key problem (keys missing, wrong, or without access), see [Adobe KB: 403 Forbidden or 404 Not Found from the repo](https://experienceleague.adobe.com/en/docs/experience-cloud-kcs/kbarticles/ka-25968). It does not say why one package would be refused while others work.
- Note: the test reads `src/auth.json` if it exists, otherwise Composer's global `auth.json`. If those two files hold **different** repo.magento.com keys, the test used the project file.
- **It does not block anything:** none of the 19 modules depends on the image package. Products and categories work without it and show Magento's placeholder image. The same images are published in Magento's public sample data repository on GitHub ([magento/magento2-sample-data](https://github.com/magento/magento2-sample-data), folder `pub/media`), which needs no Marketplace keys (step 2 below).
- **Credentials:** the Marketplace keys and the Hyvä token were shown during troubleshooting; rotate them (Marketplace: account > Access Keys; Hyvä: your Hyvä account). `src/auth.json` is git-ignored; keep it that way.

### Steps to solve
Nothing is open. All steps of 1.A are done and the storefront shows the navigation bar, categories, products and images.

For reference, if the product images are ever missing again (for example on a new environment), they can be copied from GitHub instead of the refused Composer package:
```bash
git clone --depth 1 --filter=blob:none --sparse https://github.com/magento/magento2-sample-data.git /tmp/m2-sample-data
git -C /tmp/m2-sample-data sparse-checkout set pub/media
docker compose cp /tmp/m2-sample-data/pub/media/. phpfpm:/var/www/html/pub/media/
docker compose exec -u root phpfpm chown -R app:app /var/www/html/pub/media
rm -rf /tmp/m2-sample-data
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
| Separate "Gift Wrapping" row in the cart totals (2.A) | Passed (row above Grand Total; `quote_address.mindzer_giftwrap_amount` = 10.0000) |
| `setup:di:compile` | Passed |
| Different messages for the same product give separate cart lines (2.B) | **Failed on the old version**; fixed in `60bd201`, to re-test |
| Editing a cart line keeps its gift message (2.B) | Not tested yet |
| Gift data copied to the order | Not tested yet |
| Invoice and credit memo include the fee | Not tested yet |
| Fee row in admin, customer account, print views and emails | Not tested yet |
| Fee row in invoice and credit memo PDFs | Not tested yet |

### Problem 2.A: "Gift Wrapping" row missing from the cart totals (solved)
- **Cause:** `GiftWrapFee::fetch()` read the amount with `getTotalAmount()`. Magento displays totals from a new `Total` object filled from the address data, where `getTotalAmount()` is always 0.
- **Fix (`dee8d8d`):** read `getData('mindzer_giftwrap_amount')`.
- **Result:** confirmed in the store.

### Problem 2.B: one cart line's gift message replaced by another's (fixed, to re-test)
- **Seen in the store:** two lines of the same product with different messages; after updating the cart both showed `hello again world`.
- **Cause:** each line's message was copied from whichever request last touched the line, the option that keeps lines apart only stored a hash, and the cart's Edit page opened with an empty gift box. Details: report.md, Part 2, Problem 9.
- **Fix (`60bd201`):** the line's `mindzer_gift_options` option stores the message and wrap choice; the columns are always set from the line's own option; the Edit page pre-fills the gift form.

### Steps to solve
1. Do step 0 (the fix adds a plugin, so `setup:di:compile` is needed).
2. **Empty the cart first:** lines created by the old version store a hash instead of the message.
3. **Separate cart lines:**
   - add a product with message "A" and wrapping ticked, then the same product with message "B": two lines, each with its own message;
   - change a quantity and click "Update Shopping Cart": each line keeps its own message;
   - add the same product again with message "A": line A's quantity goes up, no third line;
   - click **Edit** on line B: the gift box shows "B" and the checkbox state. Click "Update Cart" without changes: line B still has "B". Edit again, change the text to "C" and save: the line shows "C", line A still shows "A".

   If a line shows the wrong message, send the output of:
   ```bash
   docker compose exec db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "SELECT qi.item_id, qi.qty, qi.mindzer_gift_message, qi.mindzer_gift_wrap, o.value AS gift_option FROM quote_item qi LEFT JOIN quote_item_option o ON o.item_id = qi.item_id AND o.code = \"mindzer_gift_options\" WHERE qi.quote_id = (SELECT MAX(quote_id) FROM quote_item) AND qi.parent_item_id IS NULL;"'
   ```
   Each line's `mindzer_gift_message` must match the message inside its `gift_option`.
4. **Order:** check out (Check / Money order and Flat Rate are enabled by default). In the admin, Sales > Orders > the order: the "Gift Messages" section lists each item's message and wrap choice, and the totals show "Gift Wrapping".
5. **Invoice:** Invoice > Submit. The invoice shows "Gift Wrapping" and its grand total equals the order's; Total Due becomes 0.
6. **Credit memo:** create a full credit memo. It shows "Gift Wrapping" and refunds the full grand total.
7. **PDFs:** print the invoice and the credit memo; both show a "Gift Wrapping" line.
8. **Customer side and emails:** My Account > My Orders > the order, its Invoices and Refunds tabs, and the Print links show the row. Order, invoice and credit memo emails show it too (Mailcatcher: `http://magento.test:1080` unless the port was changed).

---

## Part 3: Slow category pages

### Test results
| Check | Result |
|---|---|
| Code review against the original module (same products, order, attributes, labels, formula) | Passed (static review) |
| Category page exists (`women/tops-women.html`) | Passed |
| **Before** (original code), caches off: 5 requests | Passed: HTTP 200; 30.1, 28.3, 27.3, 25.9, 25.9 s; **median 27.3 s** |
| **Before** (original code), caches on | 28.1, 28.6, 31.5 s, `MISS` every time (run stopped with Ctrl+C after 3). Confirms the original `cacheable="false"` keeps the page out of Full Page Cache |
| **After** (fixed code), caches off / on | **Not measured yet** |
| Ratings unchanged after the fix | Not tested yet |

Raw output: `part3-timings.txt`. The "before" numbers are also in report.md, Part 3.

### Problem 3.A: the original slow code was committed to `main` (solved)
- Commit `0ce205c` replaced `src/app/code/Mindzer/EcoRating` with the original module. Restored in `54832a4`.

### Problem 3.B: the first manual timing run produced no numbers (solved)
- The manual commands recorded no times, and both runs would have measured the fixed code. Replaced by `scripts/measure-part3.sh`, which produced the "before" numbers above.

### Problem 3.C: the store is still compiled for the original code
- **What happened:** the script switched to the original code and recompiled. It was stopped with Ctrl+C during the "caches on" runs, which restored the fixed files, but **not the compiled code**. `git checkout HEAD` and `cache:flush` afterwards do not recompile.
- **Why it matters:** with compiled dependency injection, Magento builds `CategoryEcoPanel` and `EcoRatingCalculator` with the original constructor arguments, but the files now hold the fixed classes, whose constructors are different. Category pages can fail with an error until `setup:di:compile` runs again. Other pages may also behave oddly until then (see 4.A).
- **Fix in the script:** it now recompiles on the way out after Ctrl+C or an error, and has an `after` mode so the slow "before" run does not have to be repeated.

### Steps to solve
1. **First, fix the compiled code** (Ubuntu, `~/Sites/magento`):
   ```bash
   git pull
   docker compose exec phpfpm bin/magento setup:di:compile
   docker compose exec phpfpm bin/magento cache:flush
   ```
2. **Measure the fixed code only** (about 2–3 minutes; "before" is already done):
   ```bash
   bash scripts/measure-part3.sh after
   ```
   The results are appended to `part3-timings.txt`. Every line should show `HTTP 200`; with caches on, `HIT` from the second run on. Let it finish: Ctrl+C is safe now (it recompiles), but the numbers would be incomplete.
3. Open `women/tops-women.html` and check the eco ratings panel shows ratings (A–E) for the products.
4. Commit and push `part3-timings.txt`. The "after" numbers go into report.md, Part 3.

Usage for other cases: `bash scripts/measure-part3.sh before|after|both [category-url]`.

---

## Part 4: Frequently Bought Together

### Test results
| Check | Result |
|---|---|
| Block shows up to 3 related products, total updates when ticking | Not tested yet (unblocked) |
| One click adds everything; mini cart updates without reload | Not tested yet (unblocked) |
| Main product with options: the button asks for the options first | Not tested yet (unblocked) |
| Reported problem | "Affected following the sample-data/catalog changes": no details yet, see 4.A |

### Problem 4.A: reported as "affected", details missing
- **Reported:** the feature "is currently affected following the sample-data/catalog changes"; none of the checks has been run yet.
- **What is known:** the store was left compiled for the original EcoRating code (3.C), which can break pages until `setup:di:compile` runs. Fix 3.C first, then test.
- **Needed to investigate:** which product URL, what is shown (no block, empty block, error page, wrong total, button does nothing), and any error in the browser console or in `var/log/exception.log`:
  ```bash
  docker compose exec phpfpm tail -n 30 var/log/exception.log
  ```

### Steps to solve
1. Do 3.C step 1 (`setup:di:compile`) first. Sample data gives many products Related Products; otherwise, in the admin, Catalog > Products > a simple product > "Related Products, Up-Sells, and Cross-Sells" > Add Related Products, pick 3–4 simple in-stock products, save, and `cache:flush`.
2. Open that product: below the main section, the "Frequently Bought Together" block shows it plus up to 3 related products, ticked, with a combined total.
3. Untick and tick: the total changes straight away.
4. Click the add-all button. Without a page reload, the mini cart count goes up, the cart has all ticked products, and a success message appears. In the browser's Network tab there is one POST to `checkout/cart/add` with `related_product` set.
5. With a configurable main product, clicking without choosing options shows the browser's "please select" message and adds nothing.
6. The browser console shows no Alpine or CSP errors. If the mini cart does not update, note it: the `reload-customer-section-data` event still needs confirming against Hyvä 1.5.5.

---

## Part 5: Supplier API products

### Test results
| Check | Result |
|---|---|
| "From Our Supplier" block renders on the product page | Passed |
| API URL and enabled flag saved | Passed (`https://supplier-api.mindzerdev.click/v1/products`, enabled `1`) |
| 30 supplier products are listed | **Failed**: "Supplier products are not available right now." Cause found and fixed in code, to re-test (5.A) |
| Supplier API reachable with the brief's credentials (tested directly, outside Magento) | Passed: HTTP 200, 30 products, BHD, tax 10 |
| Special prices, out-of-stock labels, tax note | Not tested yet |

### Problem 5.A: supplier products do not load (cause found, fix to re-test)

**Log lines from the store**
```text
09:47:12  Supplier API returned HTTP 400
12:29:32  Supplier API request failed: Could not resolve host: supplier-api.mindzerdev.click
15:17:09  Supplier API returned HTTP 400
15:17:35  Supplier API returned HTTP 400
15:56:02  Supplier API returned HTTP 400
```

**Analysis**
- The API was tested directly with different inputs:

  | Request | API answer |
  |---|---|
  | Correct token and key | HTTP 200, 30 products |
  | Wrong / missing token or key | HTTP 401 with a JSON error code (`invalid_token`, `invalid_private_key`, `missing_credentials`) |
  | `per_page` > 50 or `page` < 1 | HTTP 400 `invalid_pagination` (JSON) |
  | Token containing control/binary characters | **HTTP 400, plain text `Invalid HTTP request received.`** (from the nginx server in front of the API) |
- The store's 400s have **no error code** after them, so the reply was not the API's JSON. The module only sends `page` ≥ 1 and `per_page` = 50, so it is not `invalid_pagination`. The only request that matches is a **token or key with unreadable characters**.
- **Root cause (in my code):** `Model\Config` always ran the stored token and key through Magento's decryption. Values saved in the admin are stored encrypted, but values set outside the admin (for example `config:sensitive:set`, or by hand in `app/etc/env.php`) can be plain text. Decrypting plain text does not fail; it returns random bytes, which are then sent as the `Token` header.
- The single `Could not resolve host` line (12:29) is a one-off DNS failure inside the container; the later requests reached the server, so it is not the main problem.

**Fix (in the code, not yet tested in the store)**
- `Model\Config` only decrypts values in Magento's encrypted format (`<number>:<number>:...`, e.g. `0:3:...`); plain-text values are used as they are.
- `Model\ApiClient` refuses to send a token or key with invalid characters and logs a clear message (`The supplier API Token is not readable ... Save it again ...`).
- When the API answers with an error that is not JSON, the log now includes the start of the reply (for example `HTTP 400 Invalid HTTP request received.`).

### Steps to solve
1. Pull, compile and flush (also needed for 3.C):
   ```bash
   git pull
   docker compose exec phpfpm bin/magento setup:di:compile
   docker compose exec phpfpm bin/magento cache:flush
   ```
2. Reload a product page and look at the "From Our Supplier" block.
3. If it still shows "not available", read the newest log lines:
   ```bash
   docker compose exec phpfpm sh -c "grep -h 'Mindzer supplier products' var/log/system.log | tail -3"
   ```
   | Log line | Fix |
   |---|---|
   | `... Token is not readable` or `... Private Key is not readable` | Save both again in the admin: Stores > Configuration > Mindzer > Supplier Products (token with capital `I` in both places: `...BeZYWbE`**`I`**`qgw5`**`I`**`tCy8ZJ`; private key from the brief), then `cache:flush` |
   | `HTTP 401 invalid_token` | Same: the token is wrong (most likely lowercase `l` instead of capital `I`) |
   | `HTTP 401 invalid_private_key` | Save the private key again |
   | `Could not resolve host` | Container DNS: `docker compose exec phpfpm curl -s -o /dev/null -w "%{http_code}\n" https://supplier-api.mindzerdev.click/v1/products` should print `401`. If not, restart the containers (`bin/restart`) |
4. Check: 30 products with name, SKU, price and image; current specials show the struck-through regular price, expired/future ones only the regular price; 4 products labelled "Out of stock"; the note "Supplier prices, excluding 10% tax."; `https://magento.test/mindzer_supplier/products/index` returns `"error": false`.

---

## Other things worth mentioning

- **Credentials:** the Marketplace keys and the Hyvä token were exposed during troubleshooting and should be rotated. The brief PDF in this public repository also contains the supplier token and key; in a real project, rotate them and remove the PDF from history.
- **`src/auth.json` and `src/vendor/` are git-ignored** (correct). Hyvä packages are licensed and must not be committed.
- **Hyvä Composer repository:** `src/composer.json` contains a project-specific Hyvä Packagist URL; its credentials live in `auth.json`.
- **EcoRating depends on Luma sample-data attributes** (`material`, `eco_collection`, `performance_fabric`). This was true of the original code too.
- **Luma-style checkout summaries** would need a Knockout totals component to show the gift wrap row; Hyvä's cart shows it (2.A passed).
- **Unverified Hyvä event names:** `update-product-final-price` and `reload-customer-section-data` (Part 4, step 6).
- **Gift message length:** 200 characters (`Config::MAX_MESSAGE_LENGTH`), enforced in the form and on the server; the column is `varchar(255)`.
- **Tax on supplier prices:** assumed excluded from the prices (shown as a note). Needs confirmation with Mindzer.
