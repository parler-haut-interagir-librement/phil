<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\WebmentionBundle\Application\AuthorMentions;
use Phil\WebmentionBundle\Application\Contract\MentionSubjects;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Infrastructure\Doctrine\MentionTables;

/**
 * The mentions' part of an access or erasure request, the data subject being the one whose pages wrote them. The export
 * gives what is kept of each page, not what a moderator decided of it; the erasure deletes the rows, and the comments
 * the replies became. Run twice, the erasure reports the same.
 */
final readonly class WebmentionPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'webmention';

    public function __construct(
        private AuthorMentions $mentions,
        private MentionSubjects $subjects,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $mentions = array_map(static fn (Mention $mention): array => [
            'source' => $mention->source->toString(),
            'target' => $mention->target->toString(),
            'kind' => $mention->kind->value,
            'author' => $mention->author?->toArray(),
            'content' => $mention->content,
            'published' => $mention->published?->format(DateTimeInterface::ATOM),
            'received_at' => $mention->receivedAt->format(DateTimeInterface::ATOM),
            'verified_at' => $mention->verifiedAt?->format(DateTimeInterface::ATOM),
        ], $this->mentions->of($this->subjects->addressesOf($subject->value)));

        return [] === $mentions ? [] : ['mentions' => $mentions];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->mentions->forget($this->subjects->addressesOf($subject->value));

        return ErasureReport::of(self::MODULE, [MentionTables::MENTIONS => ErasureEffect::Deleted]);
    }
}
