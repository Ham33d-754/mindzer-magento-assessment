<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mindzer\GiftMessagePlus\Model\Config;
use Mindzer\GiftMessagePlus\Model\GiftRequest;

class ProductGiftForm implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly GiftRequest $giftRequest
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled($this->getStoreId());
    }

    public function getMaxLength(): int
    {
        return Config::MAX_MESSAGE_LENGTH;
    }

    public function getFormattedWrapFee(): string
    {
        return (string) $this->priceCurrency->convertAndFormat(
            $this->config->getWrapFee($this->getStoreId()),
            false
        );
    }

    /**
     * The message of the cart line being edited (cart > Edit), so saving the edit keeps it.
     * On a normal product page there are no preconfigured values and this returns ''.
     */
    public function getPreconfiguredMessage(?Product $product): string
    {
        return $product ? $this->giftRequest->getMessage($product->getPreconfiguredValues()) : '';
    }

    public function isWrapPreconfigured(?Product $product): bool
    {
        return $product && $this->giftRequest->isWrapRequested($product->getPreconfiguredValues());
    }

    private function getStoreId(): int
    {
        return (int) $this->storeManager->getStore()->getId();
    }
}
