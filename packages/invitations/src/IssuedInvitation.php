<?php

declare(strict_types=1);

namespace Phil\Invitations;

use LogicException;
use Phil\Url\Url;
use SensitiveParameter;

/**
 * An invitation and its link, in clear for the one moment the application sends it: the store keeps only the keyed
 * hash of the token. It hides its token from dumps and is never serialized, so that it never reaches a log or a queue.
 */
final readonly class IssuedInvitation
{
    public function __construct(
        public Invitation $invitation,
        #[SensitiveParameter]
        public string $token,
        public Url $url,
    ) {
    }

    /**
     * @return array{invitation: string, token: string, url: string}
     */
    public function __debugInfo(): array
    {
        return ['invitation' => $this->invitation->id, 'token' => 'hidden', 'url' => 'hidden'];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('An issued invitation holds its token in clear: it is never serialized.');
    }
}
