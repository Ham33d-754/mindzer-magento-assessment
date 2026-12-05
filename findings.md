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
| 1. Setup | Store, Hyvä and child theme work | **1.A** sample data not installed: no categories, no navigation bar. Blocks Parts 3 and 4 |
| 2. Gift Message Plus | Main flow passed, "Gift Wrapping" row passed | Re-test separate cart lines (**2.B**), then order / invoice / credit memo checks |
| 3. Slow category pages | Code fixed and reviewed | **Blocked by 1.A**: no category page to time. Note: `main` briefly had the original slow code (see 3.A) |
| 4. Frequently Bought Together | Built | **Blocked by 1.A**: needs products with related products |
| 5. Supplier API products | Block renders | **5.A** products do not load: waiting for the log line |

**Order of work:** step 0 → 1.A → 2.B → 3 → 4 → 5.A.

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
| Categories and navigation bar | **Failed**: see 1.A |

### Problem 1.A: no categories and no navigation bar (sample data not installed)

**Evidence from the store**
- The database has only `Root Catalog` (id 1) and `Default Category` (id 2), and 1 product. `/women/tops-women.html` returns 404.
- Hyvä's menu lists the subcategories of the store's root category; there are none, so there is no navigation bar.

**What has been tried**
| Attempt | Result |
|---|---|
| `bin/magento sampledata:deploy` | First failed with `HTTP 401 Invalid credentials` from the **Hyvä** repository (`hyva-themes.repo.packagist.com`). Fixed by updating the Hyvä credentials. |
| `sampledata:deploy` again | Composer resolved the packages and wrote them into `src/composer.json` and `src/composer.lock` (committed in `0ce205c`). The 19 module ZIPs downloaded. It then sat without progress on the last package, `magento/sample-data-media` 100.4.0 (`Using HTTP basic authentication ...`, `Downloading .../magento-sample-data-media-100.4.0.0.zip`). |
| Request to that ZIP without credentials | HTTP 401 (expected: the repository is protected). |
| A hand-written PHP request to that ZIP with the saved credentials | HTTP 403. |
| `setup:upgrade` afterwards | `Nothing to import`. As expected: the sample-data modules are not installed into `vendor/` yet, so Magento has nothing to run. |

**Analysis**
- **Composer did not get a 403.** It authenticated and started downloading; it showed no error, it just did not finish. `magento/sample-data-media` is the product image archive and is by far the largest sample-data package (hundreds of MB), so a slow download looks like a hang.
- **The 403 came from the hand-written test, so it does not prove a permission problem.** repo.magento.com answers archive requests with a redirect to a separate download server. Two common test mistakes produce a 403 there: sending the `Authorization` header on to that other server, or using a `HEAD` request on a download link that is only signed for `GET`. Composer avoids both. Step 3 below checks this properly.
- **Because Composer stopped before the install step, none of the 20 packages are installed.** Downloaded ZIPs in Composer's cache are not installed packages. Step 1 confirms this.
- **The images are not needed to get categories and products.** In the committed `composer.lock`, none of the 19 sample-data modules requires `magento/sample-data-media`; it only adds the image files. Without it, products and categories install normally and show Magento's placeholder image.
- **Credentials:** the Marketplace keys and the Hyvä token were shown during troubleshooting, so they should be rotated (Marketplace: account > Access Keys; Hyvä: your Hyvä account). `src/auth.json` is git-ignored; keep it that way.

### Steps to solve
1. **See what is actually installed** (reads Composer's installed list, not its download cache):
   ```bash
   docker compose exec phpfpm composer show | grep sample-data
   docker compose exec phpfpm bin/magento module:status | grep SampleData
   ```
   Expected now: no `magento/module-*-sample-data` lines and no `Magento_*SampleData` modules except `Magento_SampleData`.
2. **Install the 19 data modules now, without the image archive** (recommended: fastest and does not depend on the large download):
   ```bash
   docker compose exec phpfpm composer remove magento/sample-data-media --no-update
   docker compose exec phpfpm composer update magento/sample-data-media
   docker compose exec phpfpm composer install
   ```
   - The first command removes only the image package from `composer.json`.
   - The second updates `composer.lock` for that one package only; nothing else is upgraded.
   - The third installs the 19 modules into `vendor/` from Composer's cache.
   Check: `docker compose exec phpfpm composer show | grep sample-data` now lists 19 packages.
3. **Optional: diagnose the image download** (does not print your credentials; only sends them to repo.magento.com, not to the download server it redirects to):
   ```bash
   docker compose exec -T phpfpm sh -s <<'EOF'
   AUTH="$(composer config --global home)/auth.json"
   [ -f auth.json ] && AUTH=auth.json
   php -r '$a=json_decode(file_get_contents($argv[1]),true)["http-basic"]["repo.magento.com"]; file_put_contents("/tmp/.netrc-m2","machine repo.magento.com login ".$a["username"]." password ".$a["password"]."\n");' "$AUTH"
   curl -s -L --netrc-file /tmp/.netrc-m2 -r 0-1048575 -o /dev/null \
     -w "HTTP %{http_code} after %{num_redirects} redirect(s), %{size_download} bytes, %{speed_download} bytes/s\n" \
     https://repo.magento.com/archives/magento/sample-data-media/magento-sample-data-media-100.4.0.0.zip
   rm -f /tmp/.netrc-m2
   EOF
   ```
   - `HTTP 206` (or `200`) with about 1 MB downloaded: access is fine. The earlier "hang" was the large download; note the speed. The images can be added later with `composer require magento/sample-data-media:100.4.*` (leave it running), then `setup:upgrade`.
   - `HTTP 401`: the Marketplace keys used here are not valid. Create new keys and update `auth.json`.
   - `HTTP 403` from repo.magento.com itself: the account behind the keys cannot download this package. Generate new keys under the same account you use for Magento Open Source, and check the account has no pending terms to accept.
4. **Import the sample data and rebuild the indexes** (`setup:upgrade` takes several minutes on the first run):
   ```bash
   docker compose exec phpfpm bin/magento setup:upgrade
   docker compose exec phpfpm bin/magento setup:di:compile
   docker compose exec phpfpm bin/magento indexer:reindex
   docker compose exec phpfpm bin/magento cache:flush
   ```
   This time `setup:upgrade` must **not** say `Nothing to import`; it lists the sample-data modules as they install.
5. **Check the database:**
   ```bash
   docker compose exec db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "
   SELECT COUNT(*) AS categories FROM catalog_category_entity;
   SELECT COUNT(*) AS products FROM catalog_product_entity;
   SELECT e.entity_id, v.value AS name FROM catalog_category_entity e
   JOIN catalog_category_entity_varchar v ON v.entity_id = e.entity_id AND v.store_id = 0
    AND v.attribute_id = (SELECT attribute_id FROM eav_attribute WHERE attribute_code = \"name\" AND entity_type_id = 3)
   WHERE e.level = 2 ORDER BY e.position;"'
   ```
   Expected: about 40 categories, about 2,000 products, and level-2 categories What's New, Women, Men, Gear, Training, Sale (names may vary slightly).
6. **Check the storefront:** the navigation bar shows the categories, and `https://magento.test/women/tops-women.html` lists products.
7. **Commit:** `src/composer.json`, `src/composer.lock` and `src/app/etc/config.php` (it now lists the sample-data modules). Never commit `src/auth.json` or `src/vendor/`.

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
| Before/after load times | **Blocked by 1.A** (no category pages) |
| Ratings unchanged after the fix | Blocked by 1.A |
| Category page served from Full Page Cache (`HIT` on repeat requests) | Blocked by 1.A |

### Problem 3.A: the original slow code was committed to `main` (solved)
- **Seen in the repository:** commit `0ce205c` ("trouble shooting") replaced `src/app/code/Mindzer/EcoRating` with the original module (identical to the untouched copy in the repository root). This is what step 1 of the timing procedure does locally, but it was committed, so `main` lost the Part 3 fix.
- **Fix:** the fixed module was restored from `840b6fa`.
- **To avoid it next time:** after measuring "before", restore the fix with `git checkout HEAD -- src/app/code/Mindzer/EcoRating` **before** committing anything, and check `git status` shows no changes under `EcoRating`.

### Steps to solve
1. Solve 1.A first. Use a category with configurable products, for example `women/tops-women.html`.
2. **"Before":** temporarily put back the original code (do not commit this):
   ```bash
   git checkout 0bebcaf~1 -- src/app/code/Mindzer/EcoRating
   docker compose exec phpfpm bin/magento cache:flush
   ```
3. Time the page uncached (5 runs; `-k` because the local certificate is not trusted):
   ```bash
   docker compose exec phpfpm bin/magento cache:disable full_page block_html
   for i in 1 2 3 4 5; do curl -sk -o /dev/null -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html; done
   ```
4. Time it with caching on and look at the cache header:
   ```bash
   docker compose exec phpfpm bin/magento cache:enable full_page block_html
   for i in 1 2 3 4 5; do curl -sk -o /dev/null -D - -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html | grep -i -e x-magento-cache-debug -e '^[0-9]'; done
   ```
   Before the fix the header says `MISS` every time. If no `X-Magento-Cache-Debug` header appears, the store is in production mode; use the times alone.
5. Take a screenshot of the eco ratings panel.
6. **"After":** restore the fix and repeat steps 3–4:
   ```bash
   git checkout HEAD -- src/app/code/Mindzer/EcoRating
   git status --short src/app/code/Mindzer/EcoRating   # must print nothing
   docker compose exec phpfpm bin/magento cache:flush
   ```
   Repeat requests in step 4 should now say `HIT`.
7. Check the ratings match the screenshot, and put the median times into report.md, Part 3 ("Load time before / after").

---

## Part 4: Frequently Bought Together

### Test results
| Check | Result |
|---|---|
| Block shows up to 3 related products, total updates when ticking | Blocked by 1.A |
| One click adds everything; mini cart updates without reload | Blocked by 1.A |
| Main product with options: the button asks for the options first | Blocked by 1.A |

### Steps to solve
1. Solve 1.A. Sample data already gives many products Related Products; otherwise, in the admin, Catalog > Products > a simple product > "Related Products, Up-Sells, and Cross-Sells" > Add Related Products, pick 3–4 simple in-stock products, save, and `cache:flush`.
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
| 30 supplier products are listed | **Failed**: "Supplier products are not available right now." See 5.A |
| Supplier API reachable with the brief's credentials (tested directly, outside Magento) | Passed: HTTP 200, 30 products, BHD, tax 10 |
| Special prices, out-of-stock labels, tax note | Not tested yet |

### Problem 5.A: supplier products do not load (waiting for the log line)
- **What the message means:** the API call from Magento failed and there is no earlier good copy cached. The reason is logged as `Mindzer supplier products: ...`.
- **Ruled out:** the API itself. Most likely cause: the token was copied from the PDF with lowercase `l` instead of capital `I` (that gives `invalid_token`).

### Steps to solve
1. Check the settings:
   ```bash
   docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/url
   docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/enabled
   ```
   The URL must be `https://supplier-api.mindzerdev.click/v1/products`, enabled `1`.
2. Read the logged reason:
   ```bash
   docker compose exec phpfpm sh -c "grep -h 'Mindzer supplier products' var/log/system.log var/log/exception.log 2>/dev/null | tail -5"
   ```
3. Act on it:

   | Log line | Cause | Fix |
   |---|---|---|
   | `HTTP 401 invalid_token` | Wrong token saved | Save it again with a capital `I` in both places (`...BeZYWbE`**`I`**`qgw5`**`I`**`tCy8ZJ`): `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/token '<token>'` |
   | `HTTP 401` with another code | Wrong private key | `docker compose exec phpfpm bin/magento config:sensitive:set mindzer_supplier/api/private_key '<private key from the brief>'` |
   | `request failed: Could not resolve host` or an SSL error | The container cannot reach the API | `docker compose exec phpfpm curl -s -o /dev/null -w "%{http_code}\n" https://supplier-api.mindzerdev.click/v1/products` should print `401` |
   | No matching line | The request never reached the API | Open `https://magento.test/mindzer_supplier/products/index` and check the end of `var/log/exception.log` |
4. `docker compose exec phpfpm bin/magento cache:flush` and reload a product page (failed calls are not cached).
5. Check: 30 products with name, SKU, price and image; current specials show the struck-through regular price, expired/future ones only the regular price; 4 products labelled "Out of stock"; the note "Supplier prices, excluding 10% tax."; `https://magento.test/mindzer_supplier/products/index` returns `"error": false`.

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
