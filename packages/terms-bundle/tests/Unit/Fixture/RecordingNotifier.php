<?php

declare(strict_types=1);

namespace Phil\TermsBundle\Tests\Unit\Fixture;

use Override;
use Phil\TermsBundle\Application\Contract\TermsNotifier;
use Phil\TermsBundle\Domain\ValueObject\PolicyVersion;
use Throwable;

/**
 * The notices, recorded; the reminders fail with `$failure` while it is set.
 */
final class RecordingNotifier implements TermsNotifier
{
    /** @var list<string> */
    public array $published = [];

    /** @var list<array{string, int, list<string>}> */
    public array $reminders = [];

    public ?Throwable $failure = null;

    #[Override]
    public function published(PolicyVersion $version): void
    {
        $this->published[] = $version->policy.' '.$version->number;
    }

    #[Override]
    public function remind(string $policy, int $version, array $members): void
    {
        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }

        $this->reminders[] = [$policy, $version, $members];
    }
}
