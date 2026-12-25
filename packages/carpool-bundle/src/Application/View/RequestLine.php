<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

use Phil\CarpoolBundle\Domain\Enum\RequestStatus;

/**
 * A request as the driver reads it.
 */
final readonly class RequestLine
{
    /**
     * @param string|null $passenger the name of the passenger, when the application gives names
     * @param string|null $messages  where to write to them
     */
    public function __construct(
        public string $id,
        public ?string $passenger,
        public int $seats,
        public RequestStatus $status,
        public ?string $messages,
    ) {
    }
}
