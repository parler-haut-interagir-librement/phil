<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Application;

use JsonException;
use Phil\AccessibilityInfoBundle\Application\Contract\AccessNeedsSealer;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\Exception\UnreadableAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * Keeps the access needs participants declare, sealed. The vault does not check who asks: the application calls it from
 * the participant's own registration, and the organiser page behind its role.
 */
final readonly class AccessNeedsVault
{
    /** The longest participant identifier, the length of an indexed VARCHAR in MySQL's utf8mb4. */
    public const int PARTICIPANT = 191;

    public function __construct(
        private AccessNeedsStore $store,
        private AccessNeedsSealer $sealer,
    ) {
    }

    /**
     * Keeps the needs the participant declares; declaring none withdraws what they declared before.
     *
     * @throws InvalidAccessNeeds when the participant identifier is empty or longer than 191 characters, or differs by
     *                            final spaces only from one MySQL or MariaDB already holds
     */
    public function declare(InfoKey $key, string $participant, AccessNeeds $needs): void
    {
        $this->check($participant);

        if ($needs->isEmpty()) {
            $this->store->remove($key, $participant);

            return;
        }

        $this->store->put($key, $participant, $this->sealer->seal(json_encode($needs->toArray(), \JSON_THROW_ON_ERROR), $this->context($key, $participant)));
    }

    /**
     * @throws InvalidAccessNeeds    when the participant identifier is empty or longer than 191 characters
     * @throws UnreadableAccessNeeds when the sealed needs do not open on access needs
     */
    public function of(InfoKey $key, string $participant): ?AccessNeeds
    {
        $this->check($participant);
        $sealed = $this->store->get($key, $participant);

        return null === $sealed ? null : $this->open($key, $participant, $sealed);
    }

    /**
     * @throws InvalidAccessNeeds when the participant identifier is empty or longer than 191 characters
     */
    public function withdraw(InfoKey $key, string $participant): void
    {
        $this->check($participant);
        $this->store->remove($key, $participant);
    }

    /**
     * @return array<array-key, AccessNeeds> the needs by participant, a numeric identifier as an integer key
     *
     * @throws UnreadableAccessNeeds when sealed needs do not open on access needs
     */
    public function all(InfoKey $key): array
    {
        $needs = [];

        foreach ($this->store->all($key) as $participant => $sealed) {
            $needs[$participant] = $this->open($key, (string) $participant, $sealed);
        }

        return $needs;
    }

    /**
     * Everything one participant declared, for every venue and event, for an access request. Null stands for needs that
     * no longer open, as when their key is gone: they are there, unreadable.
     *
     * @return array<array-key, ?AccessNeeds> by key, a numeric key as an integer
     *
     * @throws InvalidAccessNeeds when the participant identifier is empty or longer than 191 characters
     */
    public function everythingOf(string $participant): array
    {
        $this->check($participant);
        $needs = [];

        foreach ($this->store->ofParticipant($participant) as $key => $sealed) {
            try {
                $needs[$key] = $this->open(InfoKey::of((string) $key), $participant, $sealed);
            } catch (UnreadableAccessNeeds) {
                $needs[$key] = null;
            }
        }

        return $needs;
    }

    /**
     * Withdraws everything one participant declared, without opening it; returns how many declarations went.
     *
     * @throws InvalidAccessNeeds when the participant identifier is empty or longer than 191 characters
     */
    public function forget(string $participant): int
    {
        $this->check($participant);
        $keys = array_keys($this->store->ofParticipant($participant));

        foreach ($keys as $key) {
            $this->store->remove(InfoKey::of((string) $key), $participant);
        }

        return \count($keys);
    }

    private function open(InfoKey $key, string $participant, string $sealed): AccessNeeds
    {
        $plaintext = $this->sealer->open($sealed, $this->context($key, $participant));

        try {
            return AccessNeeds::fromArray(json_decode($plaintext, true, flags: \JSON_THROW_ON_ERROR));
        } catch (InvalidAccessNeeds|JsonException $exception) {
            throw UnreadableAccessNeeds::because('Sealed access needs open on something other than access needs.', $exception);
        }
    }

    /**
     * The key and the participant are both in the context: needs copied to another row, or to another venue, do not
     * open there.
     */
    private function context(InfoKey $key, string $participant): string
    {
        return 'phil_accessibility_info.access_needs:'.$key->value.':'.$participant;
    }

    private function check(string $participant): void
    {
        if ('' === $participant || mb_strlen($participant) > self::PARTICIPANT) {
            throw InvalidAccessNeeds::because(\sprintf('A participant identifier is 1 to %d characters.', self::PARTICIPANT));
        }
    }
}
