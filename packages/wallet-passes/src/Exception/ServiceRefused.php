<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use RuntimeException;

/**
 * Google refused the request: made again unchanged, it would be refused again.
 */
final class ServiceRefused extends RuntimeException implements WalletPassException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $reason,
    ) {
        parent::__construct($message);
    }

    /**
     * @param string|null $reason the code Google gives, such as `PERMISSION_DENIED`; never the text of its answer, which
     *                            may repeat what was sent
     */
    public static function answered(int $status, ?string $reason): self
    {
        return new self(\sprintf('Google refused the request: status %d%s.', $status, null === $reason ? '' : ', '.$reason), $status, $reason);
    }
}
