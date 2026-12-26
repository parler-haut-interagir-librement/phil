<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Exception\InvalidItem;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Domain\Contract\CalendarRepository;
use Phil\EditorialCalendarBundle\Domain\Contract\FeedTokenRepository;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The bundle's part of an access or erasure request, through the contracts of `phil/privacy-bundle`: the items a person
 * is the author of, and the secret address of their account. The erasure keeps the items under the author `erased`, and
 * deletes the address. What a title says of someone is for the application to judge.
 */
final readonly class EditorialCalendarPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'editorial_calendar';

    /** The author of the items whose author was erased. */
    public const string ERASED = 'erased';

    private const int BATCH = 100;

    public function __construct(
        private CalendarRepository $calendar,
        private FeedTokenRepository $tokens,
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
        $author = self::author($subject);
        $items = [];

        foreach ($author instanceof AuthorId ? $this->of($author) : [] as $item) {
            // The collation of the database may have matched another case of the identifier: another account.
            if ($subject->value === $item->author->value) {
                $items[] = [
                    'title' => $item->title,
                    'content' => IdeaContent::is($item->content) ? null : $item->content->toString(),
                    'language' => $item->locale,
                    'section' => $item->section,
                    'state' => $item->state->value,
                    'publish_at' => $item->publishAt?->format(DateTimeInterface::ATOM),
                ];
            }
        }

        $token = $this->tokens->ofPerson($subject->value);

        return [
            ...([] === $items ? [] : ['items' => $items]),
            ...($token instanceof FeedToken ? ['feed_address_issued_at' => $token->issuedAt->format(DateTimeInterface::ATOM)] : []),
        ];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $author = self::author($subject);

        if ($author instanceof AuthorId && self::ERASED !== $author->value) {
            $this->calendar->replaceAuthor($author, new AuthorId(self::ERASED));
        }

        $this->tokens->forget($subject->value);

        return ErasureReport::of(self::MODULE, [EditorialItem::TABLE => ErasureEffect::Redacted, FeedToken::TABLE => ErasureEffect::Deleted]);
    }

    /**
     * The subject as an author; null when no item can have it, an email address for instance.
     */
    private static function author(DataSubject $subject): ?AuthorId
    {
        try {
            return new AuthorId($subject->value);
        } catch (InvalidItem) {
            return null;
        }
    }

    /**
     * @return iterable<PlannedItem>
     */
    private function of(AuthorId $author): iterable
    {
        $after = null;

        do {
            $batch = $this->calendar->ofAuthor($author, self::BATCH, $after);

            foreach ($batch as $item) {
                $after = $item->id;
                yield $item->item();
            }
        } while (self::BATCH === \count($batch));
    }
}
