# Magento 2.4.9 – Sample Data Deployment Failure (Technical Troubleshooting)

Act as a senior Magento Open Source developer, Composer specialist, and Docker/WSL2 troubleshooting engineer.

I need you to diagnose and FIX an existing Magento installation. Do not give me generic Magento installation instructions. Work from the evidence below, identify the actual failure, and provide the shortest reliable solution.

## 1. Environment

- OS: Windows 10 Home with WSL2 Ubuntu.
- Docker Engine: 29.10.1.
- Docker Compose: 5.8.1.
- Magento Open Source: 2.4.9.
- PHP: 8.5.13.
- Composer: 2.10.3.
- Hyvä theme: 1.5.5.
- Docker environment: markshust/docker-magento.
- Project directory: `~/Sites/magento`.
- Magento source directory inside the container: `/var/www/html`.
- PHP container service: `phpfpm`.
- Database service: `db`.
- Database CLI: `mariadb` (not `mysql`).
- Storefront: `https://magento.test`.

## 2. Actual problem

The Magento database contains almost no catalog data.

I queried the database and got:

Categories:

| entity_id | level | name             |
| --------- | ----- | ---------------- |
| 1         | 0     | Root Catalog     |
| 2         | 1     | Default Category |

Product count:

`1`

There is no Women, Men, Gear, Training, or Sale category. Consequently, `/women/tops-women.html` returns a Magento 404 page.

I need Magento sample data because other assessment tasks require realistic catalog products, categories, attributes, and related products.

## 3. Sample data deployment failure

I initially ran:

`docker compose exec phpfpm php -d memory_limit=-1 bin/magento sampledata:deploy`

The first attempt failed with:

`HTTP 401 Invalid credentials`

The rejected repository was:

`https://hyva-themes.repo.packagist.com/magento-test-pdf6cc3/packages.json`

Hyvä credentials were subsequently updated, and Composer was able to resolve the sample-data packages.

Composer successfully resolved 20 packages, including:

- magento/module-catalog-sample-data
- magento/module-bundle-sample-data
- magento/module-theme-sample-data
- magento/module-cms-sample-data
- magento/module-customer-sample-data
- magento/module-product-links-sample-data
- magento/module-configurable-sample-data
- magento/module-sales-sample-data
- magento/sample-data-media

The 19 sample-data module ZIP files were downloaded and appeared in Composer's cache.

However, installation repeatedly stalled at the final package:

`magento/sample-data-media (100.4.0)`

Composer's verbose output showed:

`Using HTTP basic authentication with username "aa2***"`

`Downloading https://repo.magento.com/archives/magento/sample-data-media/magento-sample-data-media-100.4.0.0.zip`

The process remained running without visible progress.

## 4. Authentication investigation

Composer's global authentication configuration contained:

- `repo.magento.com` HTTP Basic authentication.
- `hyva-themes.repo.packagist.com` HTTP Basic authentication.

The credentials were previously exposed in a troubleshooting conversation, so they must be rotated. Never ask me to paste credentials into chat.

A request without authentication to the Magento archive returned HTTP 401. This is expected for a protected repository.

A separate PHP test using the saved Magento credentials returned:

`HTTP/1.1 403 Forbidden`

This is the important unresolved result.

Do not automatically conclude that the credentials are simply incorrect. Investigate possible causes, including:

- Adobe Commerce Marketplace Access Key validity.
- Account or repository access permissions.
- Whether the sample-data-media archive is accessible to this account.
- Package availability and version compatibility with Magento 2.4.9.
- Whether Composer is using the expected authentication file.
- Whether the archive URL and authentication method are correct.

Determine the actual reason for the 403 before prescribing a fix.

## 5. Current Magento status

The following commands have successfully completed:

`docker compose exec phpfpm bin/magento setup:upgrade`

Output:

`Nothing to import.`
`Upgrade completed successfully.`

`docker compose exec phpfpm bin/magento setup:di:compile`

Output:

`Generated code and dependency injection configuration successfully.`

`docker compose exec phpfpm bin/magento cache:flush`

All cache types flushed successfully.

All four custom modules are enabled:

- Mindzer_EcoRating
- Mindzer_FrequentlyBoughtTogether
- Mindzer_GiftMessagePlus
- Mindzer_SupplierProducts

Important: These successful commands do NOT prove that Magento sample data has been installed.

## 6. What I need you to accomplish

1. Determine whether all 20 sample-data packages are installed or only present in Composer's cache.
2. Diagnose why `magento/sample-data-media` returns HTTP 403.
3. Identify the correct authentication and access requirements for this package.
4. Provide a safe way to complete sample-data installation without reinstalling Magento or destroying existing custom modules and database data.
5. Complete the sample-data deployment.
6. Run the required Magento upgrade and indexing commands.
7. Verify that the database contains the expected sample categories and products.
8. Verify that the storefront category navigation works.
9. Explain exactly which files changed, especially `src/composer.json` and `src/composer.lock`.
10. Tell me what changes should be committed to GitHub.

## 7. Important working instructions

- Do not reinstall Magento.
- Do not delete the database or reset the existing project.
- Do not overwrite my Mindzer modules or Hyvä child theme.
- Do not assume that Composer's cache means packages are installed.
- Do not assume that `setup:upgrade` importing nothing means sample data is present.
- Do not invent successful test results.
- Do not repeat troubleshooting commands that have already been executed.
- Check official Adobe Commerce and Magento documentation when necessary.
- Explain the reason for each command.
- Give me one executable step at a time and wait for its output before proceeding.
- Never ask me to share passwords, private keys, Marketplace keys, or Hyvä tokens.

**Start by determining the exact cause of the Magento Marketplace HTTP 403 response and the current installation state of the 20 packages.**

## Additional execution results and findings

### Magento setup and upgrade

Command executed:

```bash
docker compose exec phpfpm bin/magento setup:upgrade
```

Output:

```text
Nothing to import.
Media files stored outside of 'Media Gallery Allowed' folders will not be available to the media gallery.
Please refer to Developer Guide for more details.
Upgrade completed successfully.
```

Result:

- `setup:upgrade` completed successfully.
- Magento reported `Nothing to import`.
- Magento displayed a Media Gallery allowed-folders warning.
- This output does not confirm that sample catalog data was installed.

### Gift Message Plus code verification

Command:

```bash
docker compose exec phpfpm grep -n "getData(self::CODE\|getTotalAmount(self::CODE" app/code/Mindzer/GiftMessagePlus
```

## Commands Output

### Storefront verification

After installing sample data:

- Navigation bar displays the product categories.
- Product images are visible on the storefront.
- Products are available in the catalog.

### Sample Data package verification

**Command:**

```bash
docker compose exec phpfpm composer show | grep sample-data
```

**Output:**

```text
magento/module-sample-data 100.4.7
```

**Command:**

```bash
docker compose exec phpfpm bin/magento module:status | grep SampleData
```

**Output:**

```text
Magento_SampleData
```

### Sample Data package installation

The following commands were executed:

```bash
docker compose exec phpfpm composer remove magento/sample-data-media --no-update
docker compose exec phpfpm composer update magento/sample-data-media
docker compose exec phpfpm composer install
```

The Composer update removed `magento/sample-data-media` and installed 19 sample-data packages.

**Installed packages:**

```text
magento/module-catalog-sample-data (100.4.5)
magento/module-bundle-sample-data (100.4.5)
magento/module-theme-sample-data (100.4.5)
magento/module-cms-sample-data (100.4.5)
magento/module-customer-sample-data (100.4.5)
magento/module-downloadable-sample-data (100.4.5)
magento/module-grouped-product-sample-data (100.4.5)
magento/module-msrp-sample-data (100.4.5)
magento/module-offline-shipping-sample-data (100.4.5)
magento/module-product-links-sample-data (100.4.5)
magento/module-review-sample-data (100.4.5)
magento/module-catalog-rule-sample-data (100.4.5)
magento/module-sales-rule-sample-data (100.4.5)
magento/module-configurable-sample-data (100.4.5)
magento/module-sales-sample-data (100.4.5)
magento/module-swatches-sample-data (100.4.5)
magento/module-tax-sample-data (100.4.5)
magento/module-widget-sample-data (100.4.5)
magento/module-wishlist-sample-data (100.4.5)
```

Composer completed installation and generated autoload files. It also reported abandoned packages and two security vulnerability advisories affecting one package.

The subsequent `composer install` reported:

```text
Nothing to install, update or remove
Generating autoload files
```

### Sample Data media archive access test

The request to access the protected Magento sample-data media archive returned:

```text
HTTP 403 after 0 redirect(s), 9 bytes, 13 bytes/s
```

Result:

- The 19 sample-data module packages were installed.
- The `magento/sample-data-media` archive remained inaccessible.
- The media package was removed from the Composer dependency installation.

### Catalog data verification

**Command:**

```bash
docker compose exec db sh -c 'mariadb -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -e "
SELECT COUNT(*) AS categories FROM catalog_category_entity;
SELECT COUNT(*) AS products FROM catalog_product_entity;
SELECT e.entity_id, v.value AS name FROM catalog_category_entity e
JOIN catalog_category_entity_varchar v ON v.entity_id = e.entity_id AND v.store_id = 0
 AND v.attribute_id = (SELECT attribute_id FROM eav_attribute WHERE attribute_code = \"name\" AND entity_type_id = 3)
WHERE e.level = 2 ORDER BY e.position;"'
```

**Output:**

```text
+------------+
| categories |
+------------+
|         40 |
+------------+

+----------+
| products |
+----------+
|     2041 |
+----------+

+-----------+-------------+
| entity_id | name        |
+-----------+-------------+
|        38 | What's New  |
|        20 | Women       |
|        11 | Men         |
|         3 | Gear        |
|         7 | Collections |
|         9 | Training    |
|        29 | Promotions  |
|        37 | Sale        |
+-----------+-------------+
```

Result:

- 40 catalog categories.
- 2,041 products.
- Main catalog categories are available.
- Products and product images are visible on the storefront.

### Part 3 — Category page performance testing

**Script executed:**

```bash
bash scripts/measure-part3.sh
```

Target URL:

```text
https://magento.test/women/tops-women.html
```

Date: 2026-12-05 15:49 UTC

**Before — Original EcoRating implementation (7fc3973)**

The script ran dependency injection/code generation before measuring the page.

**Caches disabled — 5 requests:**

| Run | HTTP status | Time to first byte |
| --- | ----------: | -----------------: |
| 1   |         200 |        30.145164 s |
| 2   |         200 |        28.305022 s |
| 3   |         200 |        27.272455 s |
| 4   |         200 |        25.887899 s |
| 5   |         200 |        25.943098 s |

<text>Median: **27.272455 seconds**</text>

**Caches enabled — 3 requests before interruption:**

| Run | HTTP status | Time to first byte | Cache |
| --- | ----------: | -----------------: | ----- |
| 1   |         200 |        28.099099 s | MISS  |
| 2   |         200 |        28.566576 s | MISS  |
| 3   |         200 |        31.538483 s | MISS  |

The script was interrupted with Ctrl+C after the third cached request. All three recorded responses were cache MISS.

**Result:**

- The category page returned HTTP 200.
- Uncached median TTFB was 27.272455 seconds.
- Cached measurements were incomplete and all returned MISS.
- These results represent the original implementation, not the final fixed implementation.

### Restore original EcoRating implementation

**Command:**

```bash
git checkout HEAD -- src/app/code/Mindzer/EcoRating
git status --short src/app/code/Mindzer/EcoRating
```

The Git status command printed no changes.

A cache flush was then executed:

```bash
docker compose exec phpfpm bin/magento cache:flush
```

Result:

- Original committed EcoRating implementation restored.
- No remaining Git changes in the EcoRating directory.
- Cache flush completed successfully.

### Supplier API configuration and logs

**API URL:**

```bash
docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/url
```

Output:

```text
https://supplier-api.mindzerdev.click/v1/products
```

**API enabled status:**

```bash
docker compose exec phpfpm bin/magento config:show mindzer_supplier/api/enabled
```

Output:

```text
1
```

**Supplier API log inspection:**

```bash
docker compose exec phpfpm sh -c "grep -h 'Mindzer supplier products' var/log/system.log var/log/exception.log 2>/dev/null | tail -5"
```

Output:

```text
[2026-12-05T09:47:12.664960+00:00] main.ERROR: Mindzer supplier products: Supplier API returned HTTP 400  [] []
[2026-12-05T12:29:32.006918+00:00] main.ERROR: Mindzer supplier products: Supplier API request failed: Could not resolve host: supplier-api.mindzerdev.click [] []
[2026-12-05T15:17:09.262485+00:00] main.ERROR: Mindzer supplier products: Supplier API returned HTTP 400  [] []
[2026-12-05T15:17:35.125111+00:00] main.ERROR: Mindzer supplier products: Supplier API returned HTTP 400  [] []
[2026-12-05T15:56:02.872631+00:00] main.ERROR: Mindzer supplier products: Supplier API returned HTTP 400  [] []
```

Result:

- Supplier API integration is enabled.
- The configured API endpoint is saved.
- Logs show HTTP 400 responses and one DNS resolution failure.
- Supplier product retrieval is not yet working consistently.

### Part 4 — Frequently Bought Together

**Current test results:**

| Check                                                               | Result     |
| ------------------------------------------------------------------- | ---------- |
| Block shows up to 3 related products and total updates when ticking | Not tested |
| One click adds everything; mini cart updates without reload         | Not tested |
| Main product with options asks for required options first           | Not tested |

**Observed issue:**

The Frequently Bought Together feature is currently affected following the sample-data/catalog changes. The expected storefront behavior has not yet been verified.

**Expected behavior:**

1. Display the main product and up to 3 related products.
2. Keep products selected by default and update the combined total when selections change.
3. Add the main product and selected related products with one click.
4. Update the mini cart without a page reload.
5. Require configurable product options before adding the main product.
6. Display no Alpine.js or CSP errors in the browser console.

The `reload-customer-section-data` event still needs to be verified against Hyvä 1.5.5 if the mini cart does not refresh.

**Status:** Part 4 testing is pending.
