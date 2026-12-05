## 1.2 Problems found during setup, and how they were solved

| Problem                                                                                                             | Cause                                                                                                                                                                     | Solution                                                                                                                                                                                                                              |
| ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `git clone` on Windows failed with `Filename too long` and left an empty checkout.                                  | Magento's test fixture `src/dev/tests/acceptance/tests/_data/adobe-base-image-long-name-...jpg` exceeds Windows' traditional 260-character path limit.                    | Enabled `git config core.longpaths true` for this repository, then used `git restore --source=HEAD :/` and `git reset` to restore the working tree and rebuild the index.                                                             |
| `git status` listed every file as deleted.                                                                          | The failed checkout left the Git index empty while files were restored on disk.                                                                                           | Ran `git reset` to rebuild the index from `HEAD` without deleting files.                                                                                                                                                              |
| Module code exists twice: in the repository root (`/EcoRating`, `/GiftMessagePlus`) and in `src/app/code/Mindzer/`. | The root copies are the original delivered modules. Magento loads modules from `app/code`.                                                                                | Kept the root copies as untouched references. All working changes are made in `src/app/code/Mindzer/`. The original root `GiftMessagePlus/view/frontend/layout/catalog_product_view.xml` still contains the incorrect container name. |
| Supplier API token returned `invalid_token`.                                                                        | The PDF font made capital `I` and lowercase `l` difficult to distinguish.                                                                                                 | Tested the ambiguous characters and identified the working capitalization. The token is intentionally not reproduced in this report; it should be stored securely and never committed to Git.                                         |
| The Hyvä child theme initially had no `web/tailwind` folder.                                                        | Only `theme.xml`, `registration.php` and `composer.json` had been created. Without its own Tailwind build, custom template classes may be missing from the generated CSS. | Copied the parent's Tailwind setup into the child theme, configured the include paths, built `web/css/styles.css` and selected the custom theme.                                                                                      |
| WSL2 would not start.                                                                                               | The Linux kernel component was missing and hardware virtualization was disabled.                                                                                          | Enabled hardware virtualization and the required Windows virtualization features, then installed and updated WSL.                                                                                                                     |
| Docker returned `permission denied` for `/var/run/docker.sock` without `sudo`.                                      | The Linux user did not have permission to access the Docker socket.                                                                                                       | Configured Docker socket access for the Linux user. Docker now works without `sudo`.                                                                                                                                                  |
| Windows could not resolve `magento.test`.                                                                           | The local development domain was not registered in the Windows hosts file.                                                                                                | Added `127.0.0.1 magento.test` to the Windows hosts file using PowerShell as Administrator.                                                                                                                                           |
| Browser displayed a security warning on `https://magento.test`.                                                     | The browser does not trust the local development certificate authority.                                                                                                   | Confirmed that HTTPS works. Trusting the local development certificate authority removes the browser warning.                                                                                                                         |
| Media Gallery warning appeared during `setup:upgrade`.                                                              | Some media files are outside the folders allowed for Media Gallery indexing.                                                                                              | Reviewed the warning. The upgrade completed successfully; it does not prevent local development.                                                                                                                                      |
| Magento Admin requested two-factor authentication.                                                                  | Magento enables 2FA by default.                                                                                                                                           | Disabled the relevant 2FA modules in the local development environment only. This should not be done in production.                                                                                                                   |

**Smaller setup notes**

- `bin/magento theme:status` is not a valid Magento command. Check the applied theme in Admin under **Content > Design > Configuration**.
- An early PHP check using ObjectManager failed because the script did not initialize Magento's ObjectManager. The check was incorrect; the installation was working.
- Module names such as `Mindzer_EcoRating` are arguments to `bin/magento module:enable`, not standalone shell commands.

### 1.3 Child theme: steps completed

1. Copied the parent theme's Tailwind setup into the child theme:

   ```bash
   cp -r src/vendor/hyva-themes/magento2-default-theme/web/tailwind \
   src/app/design/frontend/Mindzer/custom-hyva/web/
   ```

2. Updated `custom-hyva/web/tailwind/hyva.config.json` to include the parent theme and Mindzer module templates:

   ```json
   {
     "src": "vendor/hyva-themes/magento2-default-theme"
   },
   {
     "src": "app/code/Mindzer"
   }
   ```

3. Built the Tailwind CSS using:

   ```bash
   bin/hyva-build
   ```

   Alternatively:

   ```bash
   npm --prefix src/app/design/frontend/Mindzer/custom-hyva/web/tailwind ci
   npm --prefix src/app/design/frontend/Mindzer/custom-hyva/web/tailwind run build
   ```

4. Selected the theme in Magento Admin:

   **Content > Design > Configuration > Store View > Applied Theme > Mindzer Hyva Custom**

5. Verified that the custom theme works on the storefront.

---

## Part 2: Gift Message Plus

### Client-reported problems

1. Some pages show an error.
2. The gift form does not appear on the product page.

Eight problems were identified: the two reported issues and six additional issues.

### 2.1 Open item: the "Gift Wrapping" row is missing from cart totals

**Observed behavior**

The gift form works, the gift message is saved, and the wrapping fee is included in the grand total. However, the cart totals do not show a separate "Gift Wrapping" row.

**Root cause**

The running version of `GiftWrapFee::fetch()` read the amount using:

```php
$total->getTotalAmount('mindzer_giftwrap');
```

When Magento displays totals, `Quote\TotalsReader::fetch()` creates a new `Total` object from the quote address data using `setData()`.

Only `setTotalAmount()` populates the object's internal `totalAmounts` array. The new object has an empty array, so `getTotalAmount()` returns `0` and `fetch()` returns no row.

The grand total remains correct because it is calculated in `collect()`, which does not depend on `fetch()`.

**Fix — commit `dee8d8d`**

The `fetch()` method must read the address data field:

```php
$total->getData('mindzer_giftwrap_amount');
```

Core Magento totals, including shipping and discount, use the same approach when fetching displayed totals.

**Verification procedure**

1. Pull the fix and confirm that the PHP container sees it.
2. Run `setup:upgrade` to register the new `etc/pdf.xml`.
3. Flush Magento cache.
4. Reload the cart and check for the separate row.
5. If the row is still missing, inspect the saved fee on the quote address.

The exact commands are provided below the report.

### Problem 1: The cart page crashes

- **Symptom:** The cart page (`checkout/cart`) displays an error, and `setup:di:compile` also fails.
- **Investigation:** The cart layout (`checkout_cart_index.xml`) adds a block using the `CartGiftSummary` view model. Its `di.xml` entry injects `Mindzer\GiftMessagePlus\Model\GiftConfig`, a class that does not exist in the module.
- **Root cause:** The dependency injection configuration references a non-existent class, causing an object manager exception when Magento builds the cart page.
- **Fix:** Removed the invalid argument so the existing `Model\Config` dependency is injected automatically. The session proxy argument is retained.

### Problem 2: The gift form does not appear on the product page

- **Symptom:** No gift form appears on product pages.
- **Investigation:** The original layout placed the block in `product.info.gift.options`. This container does not exist in the Hyvä `catalog_product_view.xml`.
- **Root cause:** Magento silently ignores references to unknown layout containers.
- **Fix:** Moved the block to `product.info.additional`. This container is outside Hyvä's add-to-cart form, so the gift fields use `form="product_addtocart_form"` to associate them with the form. Hyvä submits the fields with the normal add-to-cart request.

### Problem 3: Gift message and wrapping selection are not saved

- **Symptom:** The form is visible, but the message and wrapping selection do not reach the cart.
- **Investigation:** `Plugin/Quote/ItemProcessorPlugin` defines `afterPrepareItem()`, but `Magento\Quote\Model\Quote\Item\Processor` has no `prepareItem()` method. Its actual method is `prepare(Item $item, DataObject $request, Product $candidate)`.
- **Root cause:** An after plugin only executes when its method name corresponds to an existing public method on the target class. The incorrect plugin method never runs and can also cause dependency injection compilation to fail.
- **Fix:** Renamed the plugin method to `afterPrepare()`. Request parsing was moved into a small `Model\GiftRequest` class shared with the plugin in Problem 6.

### Problem 4: Store and website settings are ignored

- **Symptom:** The Enabled and Gift Wrap Fee settings can be configured per website and store view, but only default values are used.
- **Root cause:** `Model\Config` accepts `$storeId` but does not pass the scope and store ID to `isSetFlag()` and `getValue()`.
- **Fix:** Read configuration using `ScopeInterface::SCOPE_STORE` and `$storeId`. Negative fees are treated as zero.

### Problem 5: Gift-wrap fee is not recorded correctly on orders, invoices or credit memos

- **Symptom:** The order grand total includes the fee, but the order has no separate Gift Wrapping line. Invoices and credit memos also fail to include the fee, which can cause incorrect invoiced, refunded and outstanding amounts.
- **Investigation:** `GiftWrapFee` adds the fee to the quote grand total, but the amount was not being copied to the order or handled by invoice and credit memo totals.
- **Fixes:**
  - Added `mindzer_giftwrap_amount` and `base_mindzer_giftwrap_amount` columns to `quote_address`, `sales_order`, `sales_invoice` and `sales_creditmemo`.
  - Added `etc/fieldset.xml` to copy the fee from the quote address to the order.
  - Added invoice and credit memo total collectors to charge the fee on the first invoice and refund it on the first credit memo, following Magento's shipping-total approach.
  - Added a totals block to display the Gift Wrapping row in order, invoice and credit memo totals in customer account pages, Admin, print views and emails.
  - Added `etc/pdf.xml` to display Gift Wrapping in invoice and credit memo PDFs.
  - Reset the quote total to zero at the beginning of each collection to prevent stale fee values.
  - Updated `fetch()` to read `getData('mindzer_giftwrap_amount')` instead of `getTotalAmount()`, because Magento supplies a new `Total` object populated from quote address data when displaying totals.

### Problem 6: Different gift messages for the same product merge into one cart line

- **Symptom:** Adding the same product with two different gift messages can result in one cart line with quantity two and only the latest message.
- **Root cause:** `Quote\Item::representProduct()` merges items when the product and custom options match. Gift fields in the buy request are not automatically part of that comparison.
- **Fix:** `Plugin\Catalog\SeparateGiftLinesPlugin`, running after `AbstractType::prepareForCartAdvanced`, adds a custom option containing a hash of the gift choice. Identical gift choices can still merge, while different choices produce separate cart lines. Products without gift options are unaffected.

### Problem 7: Copying gift data to the order used an observer

- **Original implementation:** `sales_quote_submit_before` and `Observer\CopyGiftDataToOrder` copied gift data to the order.
- **Issue:** Magento provides a standard fieldset mechanism for copying quote item fields to order item fields.
- **Fix:** Replaced the observer and `events.xml` implementation with `etc/fieldset.xml` entries using `quote_convert_item` and `to_order_item`.

### Problem 8: Code quality improvements

- Replaced public mutable dependency properties, such as `public $config` and `public $scopeConfig`, with private readonly constructor-promoted dependencies.
- Updated `gift-form.phtml` to declare `$block` and `$escaper`.
- Added an `id` to the gift-wrap checkbox.

### Part 2 verification checklist

| Test                                               | Status               |
| -------------------------------------------------- | -------------------- |
| Gift form appears on product page                  | Passed               |
| Gift message is submitted                          | Passed               |
| Gift-wrap selection is saved to quote item         | Passed               |
| Cart page loads without `GiftConfig` exception     | Passed               |
| Gift message appears in cart                       | Passed               |
| Gift-wrap fee is included in grand total           | Passed               |
| Separate Gift Wrapping row appears in cart         | Pending verification |
| Different gift messages create separate cart lines | Pending verification |
| Gift data is copied to order                       | Pending verification |
| Invoice and credit memo include the fee            | Pending verification |
| Admin, customer account, print and email displays  | Pending verification |
| PDF invoice and credit memo totals                 | Pending verification |
| Dependency injection compilation                   | Pending verification |

### Part 5 — Supplier Products verification

- The Supplier Products module is visible on the product page.
- The "From Our Supplier" section renders correctly.
- The section displays: "Supplier products are not available right now."
- Expected result: 30 supplier products.
- Status: Not verified successfully; supplier products are not loading.
