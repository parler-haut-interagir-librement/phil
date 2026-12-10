<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use SensitiveParameter;

/**
 * What a visitor receives on opening a chat: its identifier, the participant the visitor is in its conversation, and the
 * token that lets the visitor back in. The token is shown once and kept only as a hash: the application keeps it in the
 * visitor's session or in a cookie of its own, never in an address.
 */
final readonly class VisitorPass
{
    public function __construct(
        public string $chat,
        public string $visitor,
        #[SensitiveParameter]
        public string $token,
    ) {
    }

    /**
     * @return array{chat: string, visitor: string, token: string}
     */
    public function __debugInfo(): array
    {
        return ['chat' => $this->chat, 'visitor' => $this->visitor, 'token' => '***'];
    }
}
