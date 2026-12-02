<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use Phil\TrustLevels\Contract\PseudonymStoreInterface;
use Phil\TrustLevels\Event\PseudonymAssumed;
use Phil\TrustLevels\Event\PseudonymUnmasked;
use Phil\TrustLevels\Exception\InvalidTrustLevel;
use Phil\TrustLevels\Exception\PrivilegeMissing;
use Phil\TrustLevels\Exception\UnknownPseudonym;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;

/**
 * Pseudonyms for trusted members, the moderation kept informed.
 *
 * A member whose level opens the privilege `pseudonym` contributes in a context under a handle drawn from a keyed hash
 * of the context and the member: the same handle in that context at every call, unrelated handles from one context to
 * another, and no way back to the member without the key. The store records who wears each handle, so that a moderator
 * unmasks it, with a reason, each time dispatched for the audit journal.
 */
final readonly class Pseudonyms
{
    public const int MIN_KEY_LENGTH = 32;

    private const string HANDLE = '/^p-[0-9a-f]{20}$/D';

    private string $key;

    public function __construct(
        private TrustLevels $trust,
        private PseudonymStoreInterface $store,
        #[SensitiveParameter]
        string $key,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private string $privilege = Privilege::PSEUDONYM,
    ) {
        if (\strlen($key) < self::MIN_KEY_LENGTH) {
            throw InvalidTrustLevel::because(\sprintf('The key of the pseudonyms is at least %d bytes, read from the secrets vault.', self::MIN_KEY_LENGTH));
        }

        $this->key = $key;
    }

    /**
     * The member's pseudonym in the context.
     *
     * @throws PrivilegeMissing when the member's level does not open pseudonyms
     */
    public function mask(string $member, string $context): Pseudonym
    {
        $context = Identifier::context($context);
        $this->trust->require($member, $this->privilege);
        $handle = 'p-'.substr(hash_hmac('sha256', $context."\0".$member, $this->key), 0, 20);

        if (!$this->store->find($context, $handle) instanceof PseudonymRecord) {
            $now = $this->clock->now();
            $this->store->add(new PseudonymRecord($handle, $context, $member, $now));
            $this->events?->dispatch(new PseudonymAssumed($handle, $context, $member, $now));
        }

        return new Pseudonym($handle, $context);
    }

    /**
     * Who wears the pseudonym in the context, for a moderator who gives the reason.
     *
     * @throws UnknownPseudonym when no member wears it there
     */
    public function unmask(string $handle, string $context, string $moderator, string $reason): string
    {
        $context = Identifier::context($context);
        $moderator = Identifier::member($moderator);
        $reason = Identifier::reason($reason);
        $record = 1 === preg_match(self::HANDLE, $handle) ? $this->store->find($context, $handle) : null;

        if (!$record instanceof PseudonymRecord) {
            throw UnknownPseudonym::in($context);
        }

        $this->events?->dispatch(new PseudonymUnmasked($handle, $context, $record->member, $moderator, $reason, $this->clock->now()));

        return $record->member;
    }
}
