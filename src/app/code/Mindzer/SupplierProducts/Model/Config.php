<?php
declare(strict_types=1);

namespace Mindzer\SupplierProducts\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the supplier API settings from Stores > Configuration > Mindzer > Supplier Products.
 */
class Config
{
    private const XML_PATH_ENABLED = 'mindzer_supplier/api/enabled';
    private const XML_PATH_URL = 'mindzer_supplier/api/url';
    private const XML_PATH_TOKEN = 'mindzer_supplier/api/token';
    private const XML_PATH_PRIVATE_KEY = 'mindzer_supplier/api/private_key';
    private const XML_PATH_CACHE_LIFETIME = 'mindzer_supplier/api/cache_lifetime';
    private const XML_PATH_TIMEOUT = 'mindzer_supplier/api/timeout';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId)
            && $this->getApiUrl($storeId) !== ''
            && $this->getToken($storeId) !== ''
            && $this->getPrivateKey($storeId) !== '';
    }

    public function getApiUrl(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_PATH_URL, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function getToken(?int $storeId = null): string
    {
        return $this->decrypt(self::XML_PATH_TOKEN, $storeId);
    }

    public function getPrivateKey(?int $storeId = null): string
    {
        return $this->decrypt(self::XML_PATH_PRIVATE_KEY, $storeId);
    }

    public function getCacheLifetime(?int $storeId = null): int
    {
        return max(0, (int) $this->scopeConfig->getValue(
            self::XML_PATH_CACHE_LIFETIME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function getTimeout(?int $storeId = null): int
    {
        return max(1, (int) $this->scopeConfig->getValue(self::XML_PATH_TIMEOUT, ScopeInterface::SCOPE_STORE, $storeId));
    }

    private function decrypt(string $path, ?int $storeId): string
    {
        $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);

        return $value === '' ? '' : trim($this->encryptor->decrypt($value));
    }
}
