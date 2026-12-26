<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateInterval;
use DateTimeImmutable;
use Phil\SecretsRotation\Contract\KeyRingStoreInterface;
use Phil\SecretsRotation\Contract\RewrapProgressInterface;
use Phil\SecretsRotation\Event\KeyCreated;
use Phil\SecretsRotation\Event\KeyPromoted;
use Phil\SecretsRotation\Event\KeyRetired;
use Phil\SecretsRotation\Event\KeyStaged;
use Phil\SecretsRotation\Event\SecretCompromised;
use Phil\SecretsRotation\Exception\ForeignFailure;
use Phil\SecretsRotation\Exception\InvalidStep;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Exception\UnknownSecret;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Rotates the secrets of an inventory in four replayable steps, after AWS Secrets Manager: create a pending key, stage
 * it where it serves, test it, promote it; then retire the previous keys whose policy says so.
 *
 * Each step reads the ring and saves it at the revision it read, so that two processes never both apply one
 * (StaleKeyRing for the second, which replays it). A step that has nothing left to do gives the ring back unchanged.
 */
final readonly class Rotator
{
    /** How long past its due moment, beyond the propagation delay, a rotation not yet done is overdue. */
    public const string OVERDUE_GRACE = 'P7D';

    public function __construct(
        private Inventory $inventory,
        private KeyRingStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * @throws UnknownSecret when the secret is not declared or its ring not initialized
     */
    public function ring(string $secret): KeyRing
    {
        $this->inventory->get($secret);

        return $this->store->load($secret) ?? throw UnknownSecret::uninitialized($secret);
    }

    /**
     * The ring of a secret, created with a first current key when the store holds none.
     */
    public function initialize(string $secret): KeyRing
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->store->load($secret);

        if ($ring instanceof KeyRing) {
            return $ring;
        }

        $ring = KeyRing::initial($secret, Key::current(1, $definition->generator->generate(), $this->clock->now()));
        $this->store->save($ring);

        return $ring;
    }

    /**
     * Step 1: a pending key, the time to place it with a provider or in a vault. Nothing when a rotation is in flight.
     *
     * @throws InvalidStep  when the ring is full
     * @throws StaleKeyRing
     */
    public function create(string $secret): KeyRing
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->ring($secret);

        if ($ring->inFlight() instanceof Key) {
            return $ring;
        }

        if (\count($ring->keys()) >= KeyRing::MAX_KEYS_BEFORE_ROTATION) {
            throw InvalidStep::because($secret, \sprintf('its ring holds %d keys, and a rotation starts below %d: shorten its retirement policy, or lengthen its maximal age, so that previous keys retire', \count($ring->keys()), KeyRing::MAX_KEYS_BEFORE_ROTATION));
        }

        $now = $this->clock->now();
        $key = Key::pending($ring->nextVersion, $definition->generator->generate(), $now);
        $ring = $this->save($ring, [...$ring->keys(), $key]);
        $this->dispatcher?->dispatch(new KeyCreated($secret, $key->version, $now));

        return $ring;
    }

    /**
     * Step 2: the pending key verifies everywhere, placed. Nothing when it is already staged or no rotation is in
     * flight.
     *
     * @throws StaleKeyRing
     */
    public function stage(string $secret): KeyRing
    {
        $ring = $this->ring($secret);
        $pending = $ring->pending();

        if (!$pending instanceof Key) {
            return $ring;
        }

        $now = $this->clock->now();
        $ring = $this->save($ring, $this->replace($ring, $pending, $pending->staged($now)));
        $this->dispatcher?->dispatch(new KeyStaged($secret, $pending->version, $now));

        return $ring;
    }

    /**
     * Step 3: what the secret's testers say of its staged key. It changes nothing; promote() asks them again.
     *
     * @throws InvalidStep when no key is staged
     */
    public function test(string $secret): TestReport
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->ring($secret);
        $staged = $ring->staged() ?? throw InvalidStep::because($secret, 'no key is staged');

        return $this->testsOf($definition, $ring, $staged);
    }

    /**
     * Step 4: the staged key signs, and the current one becomes previous — refused before the staged key has had its
     * propagation delay, or when a tester refuses it. Nothing when no rotation is in flight.
     *
     * @throws InvalidStep  when the key is still pending, too young or refused
     * @throws StaleKeyRing
     */
    public function promote(string $secret): KeyRing
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->ring($secret);
        $pending = $ring->pending();

        if ($pending instanceof Key) {
            throw InvalidStep::because($secret, \sprintf('key %d is pending: stage it once it is placed', $pending->version));
        }

        $staged = $ring->staged();

        if (!$staged instanceof Key) {
            return $ring;
        }

        $now = $this->clock->now();
        $readyAt = $this->readyAt($definition, $staged);

        if ($now < $readyAt) {
            throw InvalidStep::because($secret, \sprintf('key %d reaches every instance at %s', $staged->version, $readyAt->format(\DATE_ATOM)));
        }

        $report = $this->testsOf($definition, $ring, $staged);

        if (!$report->passed()) {
            throw InvalidStep::because($secret, \sprintf('key %d was refused: %s', $staged->version, $report->summary()));
        }

        return $this->promoteStaged($ring, $staged, $now);
    }

    /**
     * Then: the previous keys whose policy says so leave the ring. Compromised keys never do.
     *
     * @throws StaleKeyRing
     */
    public function retire(string $secret): KeyRing
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->ring($secret);
        $now = $this->clock->now();
        $retired = $this->retirable($definition, $ring, $now);

        if ([] === $retired) {
            return $ring;
        }

        $ring = $this->save($ring, array_filter($ring->keys(), static fn (Key $key): bool => !\in_array($key, $retired, true)));

        foreach ($retired as $key) {
            $this->dispatcher?->dispatch(new KeyRetired($secret, $key->version, $now));
        }

        return $ring;
    }

    /**
     * Every step that is due, in order, for a daily task: the ring initialized, the previous keys retired, a pending key
     * staged unless it waits for a person to place it, a staged key promoted once its delay has passed and its testers
     * agree, a rotation created once the current key is older than the secret's maximal age.
     *
     * @throws InvalidStep  when a rotation is due on a ring of MAX_KEYS_BEFORE_ROTATION keys or more
     * @throws StaleKeyRing
     */
    public function advance(string $secret): Advance
    {
        $definition = $this->inventory->get($secret);
        $steps = [];
        $ring = $this->store->load($secret);

        if (!$ring instanceof KeyRing) {
            $ring = $this->initialize($secret);
            $steps[] = Step::Initialized;
        }

        while (true) {
            $now = $this->clock->now();

            if ([] !== $this->retirable($definition, $ring, $now)) {
                $ring = $this->retire($secret);
                $steps[] = Step::Retired;

                continue;
            }

            $pending = $ring->pending();

            if ($pending instanceof Key) {
                if ($definition->placement) {
                    return new Advance($secret, [...$steps, Step::Waiting], $ring, \sprintf('key %d waits to be placed, then staged', $pending->version));
                }

                $ring = $this->stage($secret);
                $steps[] = Step::Staged;

                continue;
            }

            $staged = $ring->staged();

            if ($staged instanceof Key) {
                $readyAt = $this->readyAt($definition, $staged);

                if ($now < $readyAt) {
                    return new Advance($secret, [...$steps, Step::Waiting], $ring, \sprintf('key %d reaches every instance at %s', $staged->version, $readyAt->format(\DATE_ATOM)));
                }

                $report = $this->testsOf($definition, $ring, $staged);

                if (!$report->passed()) {
                    return new Advance($secret, [...$steps, Step::Refused], $ring, $report->summary());
                }

                $ring = $this->promoteStaged($ring, $staged, $now);
                $steps[] = Step::Promoted;

                continue;
            }

            $dueAt = $this->dueAt($definition, $ring);

            if (!$dueAt instanceof DateTimeImmutable || $now < $dueAt) {
                return new Advance($secret, $steps, $ring);
            }

            $ring = $this->create($secret);
            $steps[] = Step::Created;
        }
    }

    /**
     * A secret whose current key leaked: another key signs at once, with no delay — the staged key when one already
     * verifies everywhere, else a new one — and the compromised key stays in the ring for good, a previous key that
     * never signs nor verifies again. With $wholeRing, every key the ring holds is taken as known: all are compromised
     * and a new key signs.
     *
     * @throws InvalidStep  when the ring is full
     * @throws StaleKeyRing
     */
    public function compromise(string $secret, bool $wholeRing = false): KeyRing
    {
        [$ring, $event] = $this->compromiseRing($this->ring($secret), $wholeRing);
        $this->dispatcher?->dispatch($event);

        return $ring;
    }

    /**
     * Several secrets compromised, each on its own: the failure of one leaves none of the others with its leaked keys.
     * A secret another process moved past is tried once more, unless its current key changed meanwhile and $wholeRing
     * is false: the leaked key is then a previous one, which only $wholeRing reaches.
     *
     * @param array<string> $secrets
     *
     * @return list<Compromise> one per secret, in their order
     */
    public function compromiseEach(array $secrets, bool $wholeRing = false): array
    {
        return array_map(fn (string $secret): Compromise => $this->attemptCompromise($secret, $wholeRing), array_values(array_unique($secrets)));
    }

    /**
     * The operator's compromise, each secret on its own: every initialized secret of the inventory, its whole ring. A
     * ring that does not read is a failure, not an uninitialized secret.
     *
     * @return list<Compromise> in the order of the inventory
     */
    public function compromiseInventory(): array
    {
        $initialized = array_filter($this->inventory->names(), function (string $secret): bool {
            try {
                return $this->store->load($secret) instanceof KeyRing;
            } catch (Throwable) {
                return true;
            }
        });

        return $this->compromiseEach($initialized, true);
    }

    /**
     * compromiseInventory(), for a caller that wants every ring or an exception: all the secrets are tried before the
     * first failure is thrown.
     *
     * @return array<string, KeyRing> by secret name
     *
     * @throws SecretsRotationExceptionInterface
     */
    public function compromiseAll(): array
    {
        $rings = [];
        $failure = null;

        foreach ($this->compromiseInventory() as $compromise) {
            $failure ??= $compromise->failure;

            if ($compromise->ring instanceof KeyRing) {
                $rings[$compromise->secret] = $compromise->ring;
            }
        }

        if ($failure instanceof SecretsRotationExceptionInterface) {
            throw $failure;
        }

        return $rings;
    }

    /**
     * Whether the store holds the ring of any secret of the inventory. A ring that does not read counts: the store is
     * not an empty one.
     */
    public function hasRings(): bool
    {
        return array_any($this->inventory->names(), function (string $secret): bool {
            try {
                return $this->store->load($secret) instanceof KeyRing;
            } catch (Throwable) {
                return true;
            }
        });
    }

    public function status(string $secret): SecretStatus
    {
        $definition = $this->inventory->get($secret);
        $ring = $this->store->load($secret);

        if (!$ring instanceof KeyRing) {
            return new SecretStatus($secret, $definition->impact, false);
        }

        $now = $this->clock->now();
        $current = $ring->current();
        $since = $current->since();
        $dueAt = $this->dueAt($definition, $ring);
        $overdueAt = $dueAt?->add($definition->propagation)->add(new DateInterval(self::OVERDUE_GRACE));
        $inFlight = $ring->inFlight();
        $retirements = [];

        foreach ($ring->previous() as $previous) {
            $endsAt = $previous->isCompromised() ? null : $definition->retirement->windowEndsAt($previous);

            if ($endsAt instanceof DateTimeImmutable) {
                $retirements[] = $endsAt;
            }
        }

        return new SecretStatus(
            $secret,
            $definition->impact,
            true,
            $current->version,
            $since,
            $now->getTimestamp() - $since->getTimestamp(),
            $dueAt,
            $dueAt instanceof DateTimeImmutable && $now >= $dueAt,
            $overdueAt instanceof DateTimeImmutable && $now >= $overdueAt,
            $inFlight?->state,
            $inFlight?->since(),
            [] === $retirements ? null : min($retirements),
            \count($ring->compromised()),
            \count($ring->keys()),
        );
    }

    /**
     * The status of every secret of the inventory, in its order.
     *
     * @return list<SecretStatus>
     */
    public function report(): array
    {
        return array_map($this->status(...), $this->inventory->names());
    }

    private function attemptCompromise(string $secret, bool $wholeRing): Compromise
    {
        try {
            $ring = $this->ring($secret);

            try {
                [$saved, $event] = $this->compromiseRing($ring, $wholeRing);
            } catch (StaleKeyRing $staleKeyRing) {
                $fresh = $this->ring($secret);

                if (!$wholeRing && $fresh->current()->version !== $ring->current()->version) {
                    throw $staleKeyRing;
                }

                [$saved, $event] = $this->compromiseRing($fresh, $wholeRing);
            }
        } catch (Throwable $throwable) {
            return new Compromise($secret, null, ForeignFailure::of($secret, $throwable));
        }

        try {
            $this->dispatcher?->dispatch($event);
        } catch (Throwable $throwable) {
            return new Compromise($secret, $saved, ForeignFailure::of($secret, $throwable));
        }

        return new Compromise($secret, $saved);
    }

    /**
     * @return array{KeyRing, SecretCompromised} the ring saved, and the event to dispatch
     */
    private function compromiseRing(KeyRing $ring, bool $wholeRing): array
    {
        $secret = $ring->secret;
        $now = $this->clock->now();
        $staged = $ring->staged();
        $compromised = [$ring->current()->compromised($now)];
        $kept = [];

        foreach ($ring->previous() as $previous) {
            if ($wholeRing && !$previous->isCompromised()) {
                $compromised[] = $previous->compromised($now);
            } else {
                $kept[] = $previous;
            }
        }

        $replacement = $staged instanceof Key && !$wholeRing
            ? $staged->promoted($now)
            : Key::current($ring->nextVersion, $this->inventory->get($secret)->generator->generate(), $now);
        $keys = [$replacement, ...$compromised, ...$kept];

        if (\count($keys) > KeyRing::MAX_KEYS) {
            throw InvalidStep::because($secret, \sprintf('its ring would hold more than %d keys: shorten its retirement policy and retire its previous keys, or start it a new ring, then declare the compromise again', KeyRing::MAX_KEYS));
        }

        return [
            $this->save($ring, $keys),
            new SecretCompromised($secret, array_map(static fn (Key $key): int => $key->version, $compromised), $replacement->version, $now),
        ];
    }

    private function dueAt(SecretDefinition $definition, KeyRing $ring): ?DateTimeImmutable
    {
        if (!$definition->maxAge instanceof DateInterval) {
            return null;
        }

        return $ring->current()->since()->add($definition->maxAge);
    }

    private function readyAt(SecretDefinition $definition, Key $staged): DateTimeImmutable
    {
        return $staged->since()->add($definition->propagation);
    }

    private function testsOf(SecretDefinition $definition, KeyRing $ring, Key $staged): TestReport
    {
        $results = [];

        foreach ($definition->testers as $tester) {
            $results[] = $tester->test($ring, $staged);
        }

        return new TestReport($ring->secret, $staged->version, $results);
    }

    private function promoteStaged(KeyRing $ring, Key $staged, DateTimeImmutable $now): KeyRing
    {
        $current = $ring->current();
        $keys = $this->replace($ring, $current, $current->demoted($now));
        $promoted = $this->save($ring, $this->replaceIn($keys, $staged, $staged->promoted($now)));
        $this->dispatcher?->dispatch(new KeyPromoted($ring->secret, $staged->version, $current->version, $now));

        return $promoted;
    }

    /**
     * @return array<Key>
     */
    private function retirable(SecretDefinition $definition, KeyRing $ring, DateTimeImmutable $now): array
    {
        $policy = $definition->retirement;

        return array_filter($ring->previous(), static function (Key $key) use ($definition, $policy, $now): bool {
            if ($key->isCompromised()) {
                return false;
            }

            $endsAt = $policy->windowEndsAt($key);

            if (!$endsAt instanceof DateTimeImmutable || $now < $endsAt) {
                return false;
            }

            return RetirementKind::AfterRewrap !== $policy->kind
                || ($definition->rewrap instanceof RewrapProgressInterface && $definition->rewrap->remaining($definition->name, $key->version) <= 0);
        });
    }

    /**
     * @return list<Key>
     */
    private function replace(KeyRing $ring, Key $old, Key $new): array
    {
        return $this->replaceIn($ring->keys(), $old, $new);
    }

    /**
     * @param list<Key> $keys
     *
     * @return list<Key>
     */
    private function replaceIn(array $keys, Key $old, Key $new): array
    {
        return array_map(static fn (Key $key): Key => $key === $old ? $new : $key, $keys);
    }

    /**
     * @param array<Key> $keys
     */
    private function save(KeyRing $ring, array $keys): KeyRing
    {
        $next = $ring->with($keys);
        $this->store->save($next);

        return $next;
    }
}
