<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Contract\EasyReadStoreInterface;
use Phil\EasyRead\Event\VersionDrafted;
use Phil\EasyRead\Event\VersionValidated;
use Phil\EasyRead\Event\VersionWithdrawn;
use Phil\EasyRead\Exception\ChecksNotPassed;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Exception\NotAllowed;
use Phil\EasyRead\Exception\VersionNotFound;
use Phil\EasyRead\Exception\WrongStatus;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The simpler versions of a content item, in plain language (ISO 24495-1:2023, CAN-ASC-3.1:2025) or in easy read (the
 * easy-to-read rules of Inclusion Europe, FALC in French), and their checking.
 *
 * A version starts from its audience, the readers it is written for and what stands between them and the source, then
 * its text. Measurable rules check the text; what they still find is revised or justified before the version is
 * submitted. Reviews validate it: an editor's, and, for easy read, as many approvals of readers it is written for as
 * the application asks. A tool may draft the text when its declaration is named, but only people validate it, and the
 * author of a text never reviews it. A validated version records the state of the source it was written from, so a
 * page knows when the source changed since.
 *
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class EasyRead
{
    /** The most versions one read gives. */
    public const int MAX_PAGE = 1000;

    /** The most panel approvals the application may ask for. */
    public const int MAX_PANEL_APPROVALS = 20;

    private Checker $checker;

    /**
     * @param int $panelApprovals the approvals of readers an easy-read version needs, 1 to `MAX_PANEL_APPROVALS`
     */
    public function __construct(
        private EasyReadStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?Checker $checker = null,
        private int $panelApprovals = 1,
    ) {
        if ($panelApprovals < 1 || $panelApprovals > self::MAX_PANEL_APPROVALS) {
            throw InvalidVersion::because(\sprintf('An easy-read version needs 1 to %d approvals of its readers.', self::MAX_PANEL_APPROVALS));
        }

        $this->checker = $checker ?? new Checker();
    }

    /**
     * A fingerprint of the source text, for an application that has no revision number of its own.
     */
    public static function fingerprint(string $source): string
    {
        return 'sha256:'.hash('sha256', $source);
    }

    /**
     * Drafts a version of the content item, written from that state of its source.
     *
     * @param string|null $disclosure the declaration of the tool that drafted the text, as phil/creation-disclosure
     *                                keeps it; null when a person wrote it alone
     *
     * @throws InvalidVersion when a value is out of its bounds
     */
    public function draft(string $author, ContentRef $content, string $sourceFingerprint, Level $level, string $locale, Audience $audience, string $text, ?string $disclosure = null): Version
    {
        $now = $this->clock->now();
        $version = new Version(
            new Ulid()->toBase32(),
            $content,
            $level,
            Identifier::locale($locale),
            $audience,
            Text::body($text),
            Identifier::fingerprint($sourceFingerprint),
            Identifier::member($author),
            $this->disclosure($disclosure),
            Status::Draft,
            $now,
            $now,
        );
        $this->store->save($version);
        $this->events?->dispatch(new VersionDrafted($version->id, $content->key(), $level->value, $version->locale));

        return $version;
    }

    /**
     * Replaces the text of a draft, or of a version under review, which goes back to draft: its reviews and its
     * justifications are cleared, since they spoke of the former text. The member becomes its reviser.
     *
     * @param string|null $disclosure as for draft(), for the new text
     *
     * @throws InvalidVersion  when a value is out of its bounds
     * @throws VersionNotFound when no version holds that identifier
     * @throws WrongStatus     when the version is validated, superseded or withdrawn
     */
    public function revise(string $member, string $version, string $text, ?string $disclosure = null): Version
    {
        $member = Identifier::member($member);
        $current = $this->version($version);

        if (Status::Draft !== $current->status && Status::InReview !== $current->status) {
            throw WrongStatus::for('revised', $current->status->value);
        }

        $revised = $current->with(Status::Draft, $this->clock->now(), Text::body($text), $this->disclosure($disclosure), [], [], revisedBy: $member);
        $this->store->save($revised);

        return $revised;
    }

    /**
     * What the rules find in the version's text, at its level, for its locale.
     *
     * @throws VersionNotFound when no version holds that identifier
     */
    public function check(string $version): Report
    {
        $current = $this->version($version);

        return $this->checker->check($current->text, $current->level, $current->locale);
    }

    /**
     * Submits a draft for review once every rule that still finds something carries a justification, such as "the
     * name of the program is kept as the law writes it". Justifications of rules that find nothing are dropped.
     *
     * @param array<string, string> $justifications the reason for keeping what each rule finds, by rule identifier
     *
     * @throws WrongStatus     when the version is not a draft
     * @throws InvalidVersion  when a justification names no rule of the checker, or is not one line
     * @throws ChecksNotPassed when a rule still finds something without a justification
     */
    public function submit(string $version, array $justifications = []): Version
    {
        $current = $this->version($version);

        if (Status::Draft !== $current->status) {
            throw WrongStatus::for('submitted', $current->status->value);
        }

        $rules = $this->checker->ruleIds();

        foreach ($justifications as $rule => $reason) {
            if (!\in_array($rule, $rules, true)) {
                throw InvalidVersion::because('A justification names a rule of the checker.');
            }

            $justifications[$rule] = Text::line($reason, 'A justification');
        }

        $kept = [];
        $missing = [];

        foreach ($this->checker->check($current->text, $current->level, $current->locale)->rules() as $rule) {
            if (isset($justifications[$rule])) {
                $kept[$rule] = $justifications[$rule];
            } else {
                $missing[] = $rule;
            }
        }

        if ([] !== $missing) {
            throw ChecksNotPassed::for($missing);
        }

        $submitted = $current->with(Status::InReview, $this->clock->now(), justifications: $kept, reviews: []);
        $this->store->save($submitted);

        return $submitted;
    }

    /**
     * Reviews a version under review. A rejection says why and sends the version back to draft, its reviews kept for
     * its author to read. An approval counts toward validation: once an editor approved, and, for easy read, as many
     * readers as the application asks, the version is validated and supersedes the validated version of the same
     * content, level and locale. A second review by the same member in the same round replaces the first.
     *
     * @throws WrongStatus    when the version is not under review
     * @throws NotAllowed     when the reviewer wrote or revised the text
     * @throws InvalidVersion when a rejection gives no comment, or a comment is not one line
     */
    public function review(string $reviewer, string $version, ReviewerRole $role, bool $approved, ?string $comment = null): Version
    {
        $reviewer = Identifier::member($reviewer);
        $current = $this->version($version);

        if (Status::InReview !== $current->status) {
            throw WrongStatus::for('reviewed', $current->status->value);
        }

        if ($current->isWrittenBy($reviewer)) {
            throw NotAllowed::ownVersion();
        }

        if (null === $comment && !$approved) {
            throw InvalidVersion::because('A rejection says what to change.');
        }

        $now = $this->clock->now();
        $reviews = array_values(array_filter($current->reviews, static fn (Review $review): bool => $reviewer !== $review->reviewer));
        $reviews[] = new Review($reviewer, $role, $approved, null === $comment ? null : Text::line($comment, 'A comment'), $now);
        $reviewed = $current->with(Status::InReview, $now, reviews: $reviews);

        if (!$approved) {
            $reviewed = $reviewed->with(Status::Draft, $now);
        } elseif ($reviewed->approvals(ReviewerRole::Editor) > 0 && (!$reviewed->level->requiresPanel() || $reviewed->approvals(ReviewerRole::Panel) >= $this->panelApprovals)) {
            return $this->validate($reviewed);
        }

        $this->store->save($reviewed);

        return $reviewed;
    }

    /**
     * Withdraws a version that is not closed, for that reason; it is kept, never deleted.
     *
     * @throws InvalidVersion  when the member or the reason is out of its bounds
     * @throws VersionNotFound when no version holds that identifier
     * @throws WrongStatus     when the version is superseded or withdrawn already
     */
    public function withdraw(string $member, string $version, string $reason): Version
    {
        $member = Identifier::member($member);
        $reason = Text::line($reason, 'The reason of a withdrawal');
        $current = $this->version($version);

        if ($current->status->isClosed()) {
            throw WrongStatus::for('withdrawn', $current->status->value);
        }

        $withdrawn = $current->with(Status::Withdrawn, $this->clock->now(), withdrawnBy: $member, withdrawalReason: $reason);
        $this->store->save($withdrawn);
        $this->events?->dispatch(new VersionWithdrawn($withdrawn->id, $withdrawn->content->key()));

        return $withdrawn;
    }

    /**
     * @throws InvalidVersion  when the identifier is not a version's
     * @throws VersionNotFound when no version holds that identifier
     */
    public function version(string $version): Version
    {
        return $this->store->find(Identifier::version($version)) ?? throw VersionNotFound::for($version);
    }

    /**
     * The versions of a content item, every level, locale and status, in the order they were created.
     *
     * @return list<Version>
     *
     * @throws InvalidVersion when the page is out of its bounds
     */
    public function versionsOf(ContentRef $content, int $limit = 100, int $offset = 0): array
    {
        if ($limit < 1 || $limit > self::MAX_PAGE || $offset < 0) {
            throw InvalidVersion::because(\sprintf('A read gives 1 to %d versions, from an offset of 0 or more.', self::MAX_PAGE));
        }

        return $this->store->versionsOf($content, $limit, $offset);
    }

    /**
     * The validated version of the content item at that level in that locale, to show beside the source. Given the
     * fingerprint of the source as it stands, a version written from an older state is not given: the source changed
     * since, and the version is drafted again.
     *
     * @throws InvalidVersion when the locale or the fingerprint is out of its bounds
     */
    public function current(ContentRef $content, Level $level, string $locale, ?string $sourceFingerprint = null): ?Version
    {
        $version = $this->store->findValidated($content, $level, Identifier::locale($locale));

        if (null !== $sourceFingerprint && $version instanceof Version && !$version->isWrittenFrom(Identifier::fingerprint($sourceFingerprint))) {
            return null;
        }

        return $version;
    }

    /**
     * The versions a member wrote, revised, reviewed in their current round or withdrew, for the export of their data.
     *
     * @return list<Version>
     */
    public function exportOf(string $member): array
    {
        return $this->store->versionsInvolving(Identifier::member($member));
    }

    /**
     * Removes every version of a content item that is deleted.
     */
    public function forgetContent(ContentRef $content): void
    {
        $this->store->forgetContent($content);
    }

    /**
     * Takes a deleted member's name off the versions; the versions and their reviews stay, the name null.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forgetMember(Identifier::member($member));
    }

    private function validate(Version $version): Version
    {
        $now = $this->clock->now();
        $previous = $this->store->findValidated($version->content, $version->level, $version->locale);

        if ($previous instanceof Version) {
            $this->store->save($previous->with(Status::Superseded, $now));
        }

        $validated = $version->with(Status::Validated, $now);
        $this->store->save($validated);
        $this->events?->dispatch(new VersionValidated($validated->id, $validated->content->key(), $validated->level->value, $validated->locale, $previous?->id));

        return $validated;
    }

    private function disclosure(?string $disclosure): ?string
    {
        return null === $disclosure ? null : Text::line($disclosure, 'A disclosure');
    }
}
