<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Phil\AccountLifecycle\Contract\NoticeSenderInterface;
use Phil\AccountLifecycle\Notice;
use RuntimeException;

/**
 * Keeps the notices it was given, or fails for the accounts a test names.
 */
final class RecordingNotices implements NoticeSenderInterface
{
    /** @var list<Notice> */
    public array $sent = [];

    /** @var list<string> */
    public array $failFor = [];

    public function send(Notice $notice): void
    {
        if (\in_array($notice->accountId, $this->failFor, true)) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->sent[] = $notice;
    }
}
