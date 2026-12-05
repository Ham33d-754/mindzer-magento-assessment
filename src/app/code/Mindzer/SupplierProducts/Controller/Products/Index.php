<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\Controller\Products;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json as JsonResult;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mindzer\SupplierProducts\Model\Config;
use Mindzer\SupplierProducts\Model\ProductProvider;

/**
 * GET /mindzer_supplier/products/index: supplier products as JSON for the product page block.
 *
 * The block loads this asynchronously so that (1) the product page stays in Full Page Cache and
 * supplier prices are not frozen inside cached HTML, and (2) a slow or failing supplier API never
 * delays the product page itself.
 */
class Index implements HttpGetActionInterface
{
    /** Currencies whose minor unit has 3 decimals (the supplier uses BHD, e.g. 173.995). */
    private const THREE_DECIMAL_CURRENCIES = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    public function __construct(
        private readonly JsonFactory $jsonFactory,
        private readonly ProductProvider $productProvider,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    public function execute(): JsonResult
    {
        $result = $this->jsonFactory->create();
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId)) {
            return $result->setData(['products' => [], 'error' => false]);
        }

        $data = $this->productProvider->getProducts($storeId);
        $currency = $data['currency'];
        $precision = in_array($currency, self::THREE_DECIMAL_CURRENCIES, true) ? 3 : 2;

        $products = [];
        // Fields are ready to display, so the Alpine template needs no expressions (CSP-compatible).
        foreach ($data['products'] as $product) {
            $hasSpecialPrice = $product['special_price'] !== null;
            $finalPrice = $this->format($product['final_price'], $currency, $precision);
            $products[] = [
                'id' => $product['id'],
                'sku' => $product['sku'],
                'name' => $product['name'],
                'displayPrice' => $finalPrice ?? (string) __('Price on request'),
                'regularPrice' => $hasSpecialPrice ? $this->format($product['price'], $currency, $precision) : null,
                'hasSpecialPrice' => $hasSpecialPrice,
                'isOutOfStock' => !$product['in_stock'],
                'imageUrl' => $product['image_url'],
            ];
        }

        return $result->setData([
            'products' => $products,
            'currency' => $currency,
            'taxRate' => $data['tax_rate'],
            'error' => $data['error'],
        ]);
    }

    /**
     * Prices are shown in the supplier's currency as delivered (not converted to the store currency).
     */
    private function format(?float $amount, string $currency, int $precision): ?string
    {
        if ($amount === null) {
            return null;
        }
        if ($currency === '') {
            return number_format($amount, $precision);
        }

        return $this->priceCurrency->format($amount, false, $precision, null, $currency);
    }
}
