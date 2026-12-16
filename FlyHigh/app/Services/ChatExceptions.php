<?php
declare(strict_types=1);

final class ChatQuotaExceeded extends RuntimeException {}

final class ChatProviderException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $safeMessage,
        string $reason
    ) {
        parent::__construct($reason);
    }
}
