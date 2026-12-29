<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Contract\PlanOperation;
use Phil\ContentExpiry\Event\ContentVerified;
use Phil\ContentExpiry\Exception\AccessDenied;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Records;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Who answers for a content, and what they attest. Each language is attested on its own: verifying the French text says
 * nothing of its translation.
 */
final readonly class Reviews
{
    private const int MAX_LANGUAGES = 100;

    private Records $records;

    private Announcer $announcer;

    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpiryAccess $access,
        ExpiryRules $rules,
        private ClockInterface $clock,
        EventDispatcherInterface $events,
        ?LoggerInterface $logger = null,
    ) {
        $this->records = new Records($store, $rules);
        $this->announcer = new Announcer($events, $logger);
    }

    /**
     * Names who answers for a content, or nobody, and how long a verification of it holds, or the delay of its kind.
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws InvalidExpiry
     * @throws ContentChanged when another request changed the record
     */
    public function assign(string $actor, Publication $publication, ?string $reviewer, ?int $everyDays = null): ExpiryRecord
    {
        if (!$this->access->mayPlan(Text::actor($actor), $publication, PlanOperation::Assign, null, null)) {
            throw AccessDenied::to(PlanOperation::Assign->value, Text::name($publication));
        }

        $reviewer = null === $reviewer ? null : Text::actor($reviewer);
        $everyDays = null === $everyDays ? null : Text::days('A verification', $everyDays);

        $facts = $this->inspector->inspect($publication) ?? throw ContentGone::named(Text::name($publication));
        $now = $this->clock->now();
        $record = $this->records->open($publication, $now);
        $changed = $record->reviewedBy($reviewer, $everyDays);
        $isPaused = !$record->nextReviewAt instanceof DateTimeImmutable;

        // Nobody is asked to verify what readers do not see: the delay is dated once the content is online again.
        if (!$facts->isOnline() || ($isPaused && $record->expiredAt instanceof DateTimeImmutable)) {
            return $this->store->save($changed->dueForReview(null, null));
        }

        // The same delay keeps its reminders: a new reviewer is not reminded twice, but of the one nobody received.
        $keepsReminders = !$isPaused && $everyDays === $record->reviewEveryDays && !$record->reminderGivenUpAt instanceof DateTimeImmutable;

        return $this->store->save($keepsReminders ? $changed : $this->records->dated($changed, $now));
    }

    /**
     * Attests that the version the person read is still right, from now and until the next verification.
     *
     * @param int $version the version that was online when the page was shown
     *
     * @throws AccessDenied
     * @throws ContentGone
     * @throws ContentChanged when another version is online, or another request changed the record
     */
    public function verify(string $actor, Publication $publication, int $version): ExpiryRecord
    {
        $now = $this->clock->now();
        $record = $this->records->open($publication, $now);

        if (!$this->access->mayVerify(Text::actor($actor), $publication, $record->reviewer)) {
            throw AccessDenied::to('verify', Text::name($publication));
        }

        $facts = $this->inspector->inspect($publication) ?? throw ContentGone::named(Text::name($publication));

        if ($version !== $facts->liveVersion) {
            throw ContentChanged::version(Text::name($publication), $version, $facts->liveVersion);
        }

        $saved = $this->store->save($this->records->dated($record->verified(Instant::of($now), $actor, $version), $now));
        $this->announcer->announce(new ContentVerified($publication, $actor, $version));

        return $saved;
    }

    /**
     * Attests the languages selected, each under its own right and its own version; one refused stops no other.
     *
     * @param array<array-key, mixed> $versions the version read, by language, as a form sends them
     *
     * @throws InvalidExpiry when more than 100 languages are sent
     * @throws ContentGone   when the content does not exist
     */
    public function verifyLanguages(string $actor, ContentReference $reference, array $versions): VerificationReport
    {
        if (\count($versions) > self::MAX_LANGUAGES) {
            throw InvalidExpiry::because('At most 100 languages are verified at once.');
        }

        $languages = $this->inspector->languagesOf($reference);

        if ([] === $languages) {
            throw ContentGone::named($reference->toString());
        }

        $verified = [];
        $refused = [];
        $pending = [];

        // Only the languages the content has are read from the request.
        foreach ($languages as $publication) {
            $locale = $publication->locale->value;
            $version = $versions[$locale] ?? null;

            if (null === $version) {
                $pending[] = $locale;

                continue;
            }

            try {
                $verified[$locale] = $this->verify($actor, $publication, $this->version($version));
            } catch (ContentExpiryException $contentExpiryException) {
                $refused[$locale] = $contentExpiryException;
            }
        }

        return new VerificationReport($verified, $refused, $pending);
    }

    private function version(mixed $version): int
    {
        $number = \is_int($version) || \is_string($version) ? filter_var($version, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;

        return \is_int($number) ? $number : throw InvalidExpiry::because('A version is a whole number from 1.');
    }
}
