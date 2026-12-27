<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Message;

use SensitiveParameter;

/**
 * Someone asked for the personal links of an address. Whether it is a speaker's is found out by the handler, so that
 * the page that takes the request cannot tell.
 */
final readonly class SendRequestedLinks
{
    public function __construct(
        #[SensitiveParameter]
        public string $email,
    ) {
    }
}
