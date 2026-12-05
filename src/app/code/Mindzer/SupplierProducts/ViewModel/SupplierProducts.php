<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Mindzer\SupplierProducts\Model\Config;

class SupplierProducts implements ArgumentInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled((int) $this->storeManager->getStore()->getId());
    }

    public function getEndpointUrl(): string
    {
        return $this->urlBuilder->getUrl('mindzer_supplier/products/index');
    }
}
