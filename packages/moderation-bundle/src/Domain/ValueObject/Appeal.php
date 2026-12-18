<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Identifiers;
use Phil\ModerationBundle\Domain\Status\AppealOutcome;

/**
 * The internal complaint of a member against a decision that restricted them (article 20 of the European Digital
 * Services Act): what they say, then the outcome, the role that reviewed it — never the role that decided — and the
 * answer they read. The reviewer is kept for the moderation, never shown to the member.
 */
final readonly class Appeal
{
    public const int MAX_STATEMENT_LENGTH = 2000;

    public const int MAX_RESPONSE_LENGTH = 2000;

    public string $statement;

    public ?string $response;

    public function __construct(
        public string $id,
        public string $decisionId,
        public TargetReference $target,
        public MemberId $appellant,
        ?string $statement,
        public DateTimeImmutable $filedAt,
        public ?AppealOutcome $outcome = null,
        public ?MemberId $reviewer = null,
        public ?string $reviewerRole = null,
        ?string $response = null,
        public ?DateTimeImmutable $resolvedAt = null,
    ) {
        Identifiers::check($id, 'An appeal');
        Identifiers::check($decisionId, 'A decision');
        $this->statement = Identifiers::text($statement, self::MAX_STATEMENT_LENGTH, 'An appeal')
            ?? throw InvalidModeration::because('An appeal says why the decision is contested.');
        $this->response = Identifiers::text($response, self::MAX_RESPONSE_LENGTH, 'An answer');

        if (!$outcome instanceof AppealOutcome) {
            if (null !== $reviewerRole || null !== $this->response || $resolvedAt instanceof DateTimeImmutable) {
                throw InvalidModeration::because('An open appeal has no answer yet.');
            }

            return;
        }

        if (null === $reviewerRole || null === $this->response || !$resolvedAt instanceof DateTimeImmutable) {
            throw InvalidModeration::because('A resolved appeal has the role that reviewed it, an answer and its moment.');
        }

        Identifiers::code($reviewerRole, 'a role');
    }

    public static function file(string $decisionId, TargetReference $target, MemberId $appellant, ?string $statement, DateTimeImmutable $at): self
    {
        return new self(Identifiers::generate(), $decisionId, $target, $appellant, $statement, $at);
    }

    /**
     * @throws InvalidModeration when the appeal is already resolved, or the answer is missing or too long
     */
    public function resolve(AppealOutcome $outcome, MemberId $reviewer, string $role, ?string $response, DateTimeImmutable $at): self
    {
        if (!$this->isOpen()) {
            throw InvalidModeration::because('The appeal is already resolved.');
        }

        if (null === Identifiers::text($response, self::MAX_RESPONSE_LENGTH, 'An answer')) {
            throw InvalidModeration::because('The answer to an appeal tells the member why.');
        }

        return new self($this->id, $this->decisionId, $this->target, $this->appellant, $this->statement, $this->filedAt, $outcome, $reviewer, $role, $response, $at);
    }

    public function isOpen(): bool
    {
        return !$this->outcome instanceof AppealOutcome;
    }
}
