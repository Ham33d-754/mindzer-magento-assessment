<?php
declare(strict_types=1);

namespace Mindzer\GiftMessagePlus\Model;

use Magento\Framework\DataObject;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Reads and normalises the gift fields of an add-to-cart buy request, and converts a gift choice
 * to and from the value stored in the cart line's "mindzer_gift_options" option.
 */
class GiftRequest
{
    public const FIELD_MESSAGE = 'mindzer_gift_message';
    public const FIELD_WRAP = 'mindzer_gift_wrap';

    public function __construct(
        private readonly Json $json
    ) {
    }

    public function getMessage(DataObject $request): string
    {
        return $this->normaliseMessage((string) $request->getData(self::FIELD_MESSAGE));
    }

    public function isWrapRequested(DataObject $request): bool
    {
        return (bool) $request->getData(self::FIELD_WRAP);
    }

    /**
     * The gift choice as stored on the cart line. The full message is stored (not a hash), so the line
     * itself says which message it carries.
     */
    public function toOptionValue(string $message, bool $wrap): string
    {
        return $this->json->serialize(['message' => $message, 'wrap' => $wrap]);
    }

    /**
     * @return array{message: string, wrap: bool}|null Null when the value is not a gift choice written by toOptionValue()
     */
    public function fromOptionValue(?string $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $data = $this->json->unserialize($value);
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!is_array($data) || !array_key_exists('message', $data)) {
            return null;
        }

        return [
            'message' => $this->normaliseMessage((string) $data['message']),
            'wrap' => (bool) ($data['wrap'] ?? false),
        ];
    }

    private function normaliseMessage(string $message): string
    {
        return mb_substr(trim($message), 0, Config::MAX_MESSAGE_LENGTH);
    }
}
