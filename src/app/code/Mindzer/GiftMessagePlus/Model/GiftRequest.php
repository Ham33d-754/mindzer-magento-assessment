<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Model;

use Magento\Framework\DataObject;

/**
 * Reads and normalises the gift fields of an add-to-cart buy request.
 */
class GiftRequest
{
    public const FIELD_MESSAGE = 'mindzer_gift_message';
    public const FIELD_WRAP = 'mindzer_gift_wrap';

    public function getMessage(DataObject $request): string
    {
        $message = trim((string) $request->getData(self::FIELD_MESSAGE));

        return mb_substr($message, 0, Config::MAX_MESSAGE_LENGTH);
    }

    public function isWrapRequested(DataObject $request): bool
    {
        return (bool) $request->getData(self::FIELD_WRAP);
    }
}
