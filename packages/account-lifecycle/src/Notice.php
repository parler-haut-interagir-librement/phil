<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use SensitiveParameter;

/**
 * A notice to send to an inactive account: its warning or one of its reminders.
 *
 * `keepAliveToken` goes in the one-click link that keeps the account; the page behind the link posts it back, since a
 * mail scanner follows links with GET. `deactivateAt` is null when the policy does not deactivate. The notice carries
 * identifiers only: the sender reads the address from the application.
 */
final readonly class Notice
{
    public function __construct(
        public NoticeKind $kind,
        public string $accountId,
        public DateTimeImmutable $eraseAt,
        public ?DateTimeImmutable $deactivateAt,
        public EraseMode $eraseMode,
        #[SensitiveParameter]
        public string $keepAliveToken,
        public bool $verifiedContact,
        public ?int $reminder = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'kind' => $this->kind,
            'accountId' => $this->accountId,
            'eraseAt' => $this->eraseAt,
            'deactivateAt' => $this->deactivateAt,
            'eraseMode' => $this->eraseMode,
            'keepAliveToken' => '*** hidden ***',
            'verifiedContact' => $this->verifiedContact,
            'reminder' => $this->reminder,
        ];
    }
}
