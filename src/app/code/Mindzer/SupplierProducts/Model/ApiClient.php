<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * HTTP client for the supplier products endpoint.
 *
 * The endpoint is paginated (meta.page / meta.total_pages, per_page max 50), so all pages are fetched.
 * Authentication is two headers: "Token" and "Private-Key".
 */
class ApiClient
{
    /** The API rejects per_page above 50. */
    private const PER_PAGE = 50;

    /** Safety stop in case the API keeps reporting more pages. */
    private const MAX_PAGES = 100;

    public function __construct(
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly Json $json
    ) {
    }

    /**
     * @return array{currency: string, tax: string, products: array<int, array<string, mixed>>}
     * @throws LocalizedException
     */
    public function fetchAllProducts(?int $storeId = null): array
    {
        $result = ['currency' => '', 'tax' => '', 'products' => []];
        $page = 1;
        do {
            $response = $this->fetchPage($page, $storeId);
            $result['currency'] = (string) ($response['currency'] ?? $result['currency']);
            $result['tax'] = (string) ($response['tax'] ?? $result['tax']);

            $products = $response['products'] ?? [];
            if (!is_array($products)) {
                throw new LocalizedException(__('Supplier API returned an invalid "products" value.'));
            }
            foreach ($products as $product) {
                if (is_array($product)) {
                    $result['products'][] = $product;
                }
            }

            $totalPages = (int) ($response['meta']['total_pages'] ?? 1);
            $page++;
        } while ($products !== [] && $page <= $totalPages && $page <= self::MAX_PAGES);

        return $result;
    }

    /**
     * @return array<string, mixed>
     * @throws LocalizedException
     */
    private function fetchPage(int $page, ?int $storeId): array
    {
        $url = $this->config->getApiUrl($storeId);
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query([
            'page' => $page,
            'per_page' => self::PER_PAGE,
        ]);

        $token = $this->config->getToken($storeId);
        $privateKey = $this->config->getPrivateKey($storeId);
        // A token that could not be decrypted contains control or binary characters. Say so clearly instead
        // of sending an invalid header and getting an unexplained HTTP 400.
        foreach (['Token' => $token, 'Private Key' => $privateKey] as $label => $secret) {
            if (preg_match('/[^\x21-\x7E]/', $secret)) {
                throw new LocalizedException(__(
                    'The supplier API %1 is not readable (it contains invalid characters). Save it again in '
                    . 'Stores > Configuration > Mindzer > Supplier Products.',
                    $label
                ));
            }
        }

        $curl = $this->curlFactory->create();
        $curl->setTimeout($this->config->getTimeout($storeId));
        $curl->setHeaders([
            'Accept' => 'application/json',
            'Token' => $token,
            'Private-Key' => $privateKey,
        ]);

        try {
            $curl->get($url);
        } catch (\Exception $e) {
            throw new LocalizedException(__('Supplier API request failed: %1', $e->getMessage()), $e);
        }

        $status = $curl->getStatus();
        $body = (string) $curl->getBody();
        try {
            $data = $body === '' ? null : $this->json->unserialize($body);
        } catch (\InvalidArgumentException) {
            $data = null;
        }

        if ($status !== 200) {
            // The API's JSON error code when there is one, otherwise the start of the reply (no secrets in it).
            $error = is_array($data) ? (string) ($data['error']['code'] ?? '') : '';
            if ($error === '') {
                $error = mb_substr(trim(preg_replace('/\s+/', ' ', $body)), 0, 120);
            }
            throw new LocalizedException(__('Supplier API returned HTTP %1 %2', $status, $error));
        }
        if (!is_array($data)) {
            throw new LocalizedException(__('Supplier API returned a response that is not valid JSON.'));
        }

        return $data;
    }
}
