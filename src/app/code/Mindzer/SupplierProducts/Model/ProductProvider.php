<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Mindzer\SupplierProducts\Model\Cache\Type as CacheType;
use Psr\Log\LoggerInterface;

/**
 * Supplier products, normalised for display, with caching.
 *
 * - A successful response is cached for the configured lifetime (default 15 minutes), so the supplier
 *   API is called at most once per lifetime, not once per page view.
 * - A "last good" copy is kept for 7 days and served if the API is down or returns an error, so a
 *   supplier outage does not empty the block.
 * - The cache key includes the URL and credentials, so changing the settings takes effect immediately.
 */
class ProductProvider
{
    private const STALE_LIFETIME = 604800;

    public function __construct(
        private readonly ApiClient $apiClient,
        private readonly Config $config,
        private readonly CacheType $cache,
        private readonly Json $json,
        private readonly ResolverInterface $localeResolver,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @return array{currency: string, tax_rate: ?float, products: array<int, array<string, mixed>>, error: bool}
     */
    public function getProducts(?int $storeId = null): array
    {
        $raw = $this->getRawData($storeId);
        if ($raw === null) {
            return ['currency' => '', 'tax_rate' => null, 'products' => [], 'error' => true];
        }

        return [
            'currency' => strtoupper((string) $raw['currency']),
            'tax_rate' => is_numeric($raw['tax']) ? (float) $raw['tax'] : null,
            'products' => $this->normalise($raw['products']),
            'error' => false,
        ];
    }

    /**
     * @return array{currency: string, tax: string, products: array}|null
     */
    private function getRawData(?int $storeId): ?array
    {
        $key = $this->getCacheKey($storeId);
        $cached = $this->load($key);
        if ($cached !== null) {
            return $cached;
        }

        try {
            $data = $this->apiClient->fetchAllProducts($storeId);
        } catch (LocalizedException $e) {
            $this->logger->error('Mindzer supplier products: ' . $e->getMessage());

            return $this->load($key . '_stale');
        }

        $serialized = $this->json->serialize($data);
        $tags = [CacheType::CACHE_TAG];
        $lifetime = $this->config->getCacheLifetime($storeId);
        if ($lifetime > 0) {
            $this->cache->save($serialized, $key, $tags, $lifetime);
        }
        $this->cache->save($serialized, $key . '_stale', $tags, self::STALE_LIFETIME);

        return $data;
    }

    private function load(string $key): ?array
    {
        $cached = $this->cache->load($key);
        if (!$cached) {
            return null;
        }
        try {
            $data = $this->json->unserialize($cached);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return is_array($data) && isset($data['products']) ? $data : null;
    }

    private function getCacheKey(?int $storeId): string
    {
        return CacheType::TYPE_IDENTIFIER . '_' . hash('sha256', implode('|', [
            $this->config->getApiUrl($storeId),
            $this->config->getToken($storeId),
            $this->config->getPrivateKey($storeId),
        ]));
    }

    /**
     * Maps the supplier payload to what the storefront needs. Assumptions about the data are documented
     * in findings.md (Part 5).
     *
     * @param array<int, array<string, mixed>> $products
     * @return array<int, array<string, mixed>>
     */
    private function normalise(array $products): array
    {
        $language = strtolower(substr($this->localeResolver->getLocale(), 0, 2));
        $now = $this->dateTime->gmtTimestamp();

        $result = [];
        foreach ($products as $product) {
            // The same id can appear twice if the catalogue changes between page requests.
            $id = (string) ($product['id'] ?? $product['sku'] ?? '');
            if ($id === '' || isset($result[$id])) {
                continue;
            }

            $price = is_numeric($product['price'] ?? null) ? (float) $product['price'] : null;
            $specialPrice = $this->getActiveSpecialPrice($product, $price, $now);

            $result[$id] = [
                'id' => $id,
                'sku' => (string) ($product['sku'] ?? ''),
                'name' => $this->getLocalisedName($product, $language),
                'price' => $price,
                'special_price' => $specialPrice,
                'final_price' => $specialPrice ?? $price,
                'in_stock' => (bool) ($product['is_in_stock'] ?? true),
                'image_url' => $this->getSafeUrl($product['image_url'] ?? null),
            ];
        }

        return array_values($result);
    }

    /**
     * Names come as {"en": "...", "ar": "..."}: use the store language, then English, then any value.
     */
    private function getLocalisedName(array $product, string $language): string
    {
        $name = $product['name'] ?? '';
        if (is_array($name)) {
            $name = $name[$language] ?? $name['en'] ?? reset($name) ?: '';
        }
        $name = trim((string) $name);

        return $name !== '' ? $name : (string) ($product['sku'] ?? '');
    }

    /**
     * special_price only applies inside its [special_from, special_to) window and when lower than price.
     * The API returns expired and future specials, so the window must be checked.
     */
    private function getActiveSpecialPrice(array $product, ?float $price, int $now): ?float
    {
        if (!is_numeric($product['special_price'] ?? null)) {
            return null;
        }
        $special = (float) $product['special_price'];
        if ($price !== null && $special >= $price) {
            return null;
        }

        $from = $this->toTimestamp($product['special_from'] ?? null);
        $to = $this->toTimestamp($product['special_to'] ?? null);
        if (($from !== null && $now < $from) || ($to !== null && $now >= $to)) {
            return null;
        }

        return $special;
    }

    private function toTimestamp(mixed $value): ?int
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $timestamp = strtotime($value);

        return $timestamp === false ? null : $timestamp;
    }

    private function getSafeUrl(mixed $url): ?string
    {
        if (!is_string($url) || !preg_match('#^https?://#i', $url)) {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
