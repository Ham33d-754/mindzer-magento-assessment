# Report: Mindzer Magento assessment

Magento Open Source 2.4.9 · Hyvä 1.5.5 · docker-magento on WSL2 Ubuntu. Detailed test log: [findings.md](findings.md).

| Part | Completed | Time spent |
|---|---|---|
| 1. Set up the project | Yes | 11 h |
| 2. Fix Gift Message Plus | Yes (9 problems) | 13 h |
| 3. Fix slow category pages | Yes | 9 h |
| 4. Frequently Bought Together | Yes | 8 h |
| 5. Supplier API products | Yes | 8 h |
| **Total** | | **49 h** |

---

## Part 1: Set up the project (11 h)

**What I did:** installed Magento 2.4.9 with docker-magento on WSL2, added Hyvä 1.5.5 and the Mindzer modules, created the child theme `Mindzer/custom-hyva` with its own Tailwind build, and installed the Luma sample data (40 categories, 2,041 products).

**What did not work, and why:**
- `sampledata:deploy` stalled on `magento/sample-data-media`: repo.magento.com refuses that package (HTTP 403). I installed the 19 data modules without it and took the images from Magento's GitHub repository.
- The supplier token as read from the PDF: capital `I` and lowercase `l` look the same in that font.

**Problems fixed and root causes:**
| Problem | Root cause | Fix |
|---|---|---|
| WSL2 would not start | Virtualization off, WSL kernel missing | Enabled virtualization, updated WSL |
| Docker `permission denied` | User had no access to the Docker socket | Gave the user access |
| `magento.test` not found | Not in the Windows hosts file | Added `127.0.0.1 magento.test` |
| `git clone`: `Filename too long` | Path over Windows' 260-character limit | `core.longpaths true`, restored files and index |
| Child theme missing styles | No own Tailwind build | Copied the parent's Tailwind setup, built it |
| No categories / navigation bar | Sample data not installed | Installed sample data, reindexed |
| Sample data: HTTP 401 | Outdated Hyvä repository credentials | Updated `auth.json` |

---

## Part 2: Fix Gift Message Plus (13 h)

**What I did:** read every file, checked each class, method and layout name against Magento and Hyvä, fixed 9 problems, and tested in the store (form, saved message, fee, "Gift Wrapping" row).

**What did not work, and why:**
- Reading the fee with `getTotalAmount()` in `fetch()`: the row vanished, because Magento passes `fetch()` a fresh object where that value is always 0.
- Separating cart lines with a hash of the gift choice: a line could not recover its own message, so one line's message overwrote another's (Problem 9).

**Problems fixed and root causes:**
| # | Problem | Root cause | Fix |
|---|---|---|---|
| 1 | Cart page error (reported) | `di.xml` injects a class that does not exist (`GiftConfig`) | Removed the wrong argument |
| 2 | No gift form (reported) | Layout uses a container that does not exist in Hyvä | Moved to `product.info.additional`, fields linked with `form=` |
| 3 | Message never saved | Plugin method `afterPrepareItem()` matches no real method | Renamed to `afterPrepare()` |
| 4 | Store settings ignored | Config read without the store scope | Read per store |
| 5 | Fee missing from order, invoice, credit memo | The fee existed only in the cart | Stored and shown on order, invoices, credit memos, emails, PDFs |
| 6 | Different messages merged into one line | Magento merges lines with identical options | Gift choice added as a cart option |
| 7 | Observer copying data to the order | Done by hand instead of Magento's `fieldset.xml` | Replaced with `fieldset.xml` |
| 8 | Code quality | Public mutable properties | `private readonly` properties |
| 9 | One line's message replaced by another's | Message copied from the last request; Edit page opened empty | Each line reads its own stored choice; Edit page pre-filled |

---

## Part 3: Fix slow category pages (9 h)

**What I did:** investigated the "Eco Ratings" panel on category pages and removed four causes of slowness. Ratings are unchanged.

**What slowed the pages, and the evidence:**
1. `cacheable="false"` turned off Full Page Cache for every category page (header `MISS` on every request).
2. A 250,000-sample Monte Carlo simulation ran per product and variant (1–1.6 s per call) and always returned about 0.93, so it never changed a rating.
3. Every product and variant was fully reloaded from the database (`getById(..., forceReload: true)`).
4. One database query per material value.

**What I changed:** removed `cacheable="false"` and added cache tags; replaced the simulation with its exact formula; loaded products and variants in two queries; loaded material labels once.

**Load time** (`women/tops-women.html`, time to first byte, `scripts/measure-part3.sh`):
| | Before | After |
|---|---|---|
| Caches off | median **27.3 s** | _to measure_ |
| Caches on | 28–31 s, never cached | _to measure_ |

**What did not work, and why:**
- Caching the simulation result: every cache flush would bring back the slow pages; the formula removes the cost entirely.
- Manual timing: switching code versions without recompiling breaks the page, so I wrote a script that recompiles between runs.

---

## Part 4: Frequently Bought Together (8 h)

**What I did:** a block on the product page showing up to 3 related products with checkboxes, a total that updates instantly, and one button that adds everything. It reuses Magento's own `related_product` add-to-cart field and refreshes the mini cart with Hyvä's `reload-customer-section-data` event, without a page reload.

**How Hyvä differs from Luma:** Luma uses RequireJS, jQuery and Knockout; Hyvä uses Alpine.js components inside the template and Tailwind CSS. So the feature is one template with an Alpine component, no jQuery widget or Knockout template.

**What did not work, and why:** a custom add-to-cart controller was not needed (core already supports adding related products), and configurable products are skipped because they need options chosen first.

**Problems fixed:** none found so far.

---

## Part 5: Supplier API products (8 h)

**What I did:** a module that fetches all supplier products (every page, 50 per page) with the `Token` and `Private-Key` headers, caches them for 15 minutes (keeping a backup copy if the API is down), and shows name, price, special price and stock on the product page. URL, token and key are set in the admin (token and key encrypted).

**Assumptions about the data:** prices are in BHD and shown as delivered; the `tax: "10"` value is a 10% tax not included in the prices (to confirm with Mindzer); special prices apply only inside their dates; out-of-stock products are still shown with a label; English or Arabic name by store language.

**What did not work, and why:** decrypting every stored token: a token saved as plain text became random bytes, and the API rejected the request.

**Problems fixed and root causes:**
| Problem | Root cause | Fix |
|---|---|---|
| Token rejected (`invalid_token`) | `I` and `l` confused in the PDF | Used the correct token |
| Products not loading (HTTP 400) | Plain-text token decrypted into random bytes | Decrypt only encrypted values; clear error message |
