<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\ViewModel;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mindzer\GiftMessagePlus\Model\Config;

class ProductGiftForm implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency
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

    private function getStoreId(): int
    {
        return (int) $this->storeManager->getStore()->getId();
    }
}
