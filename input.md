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

**Commands executed:**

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

Composer completed installation and generated autoload files. It also reported several abandoned packages and two security vulnerability advisories affecting one package.

The subsequent `composer install` reported:

```text
Nothing to install, update or remove
Generating autoload files
```

### Sample Data media archive access test

A request was made to test access to the protected Magento sample-data media archive using the saved Composer authentication credentials.

**Output:**

```text
HTTP 403 after 0 redirect(s), 9 bytes, 13 bytes/s
```

**Result:**

- The 19 sample-data module packages were installed.
- The `magento/sample-data-media` archive remained inaccessible and returned HTTP 403.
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

**Result:**

- 40 catalog categories are present.
- 2,041 products are present.
- The main catalog categories are available.
- Products now appear on the storefront.

### Part 3 — Category page performance testing

**Cache flush:**

```bash
docker compose exec phpfpm bin/magento cache:flush
```

Output:

```text
Flushed cache types:
config
layout
block_html
collections
reflection
db_ddl
compiled_config
eav
customer_notification
config_integration
config_integration_api
graphql_query_resolver_result
full_page
config_webservice
translate
mindzer_supplier_products
```

**Disable full-page and block HTML caches:**

```bash
docker compose exec phpfpm bin/magento cache:disable full_page block_html
for i in 1 2 3 4 5; do curl -sk -o /dev/null -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html; done
```

Output:

```text
Changed cache status:
                    block_html: 1 -> 0
                     full_page: 1 -> 0
```

**Re-enable full-page and block HTML caches:**

```bash
docker compose exec phpfpm bin/magento cache:enable full_page block_html
for i in 1 2 3 4 5; do curl -sk -o /dev/null -D - -w "%{time_starttransfer}\n" https://magento.test/women/tops-women.html | grep -i -e x-magento-cache-debug -e '^[0-9]'; done
```

Output:

```text
Changed cache status:
                    block_html: 0 -> 1
                     full_page: 0 -> 1
Cleaned cache types:
block_html
full_page
```

### Restore original EcoRating implementation

**Command:**

```bash
git checkout HEAD -- src/app/code/Mindzer/EcoRating
```

Then checked the Git status:

```bash
git status --short src/app/code/Mindzer/EcoRating
```

Output: no changes printed.

**Final cache flush:**

```bash
docker compose exec phpfpm bin/magento cache:flush
```

Output:

```text
Flushed cache types:
config
layout
block_html
collections
reflection
db_ddl
compiled_config
eav
customer_notification
config_integration
config_integration_api
graphql_query_resolver_result
full_page
config_webservice
translate
mindzer_supplier_products
```

**Result:**

- The original committed EcoRating implementation was restored.
- Git reported no remaining changes in the EcoRating directory.
- Magento cache flush completed successfully.
