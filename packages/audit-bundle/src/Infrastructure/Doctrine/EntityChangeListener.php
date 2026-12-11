<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Doctrine;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Override;
use Phil\AuditBundle\Application\Attribute\AuditIgnore;
use Phil\AuditBundle\Application\Attribute\AuditPersonal;
use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Application\Contract\ActorResolver;
use Phil\AuditBundle\Application\Contract\Auditable;
use Phil\AuditBundle\Application\Contract\PersonalValueKeeper;
use Phil\AuditBundle\Application\PayloadValue;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\AuditBundle\Domain\Commitment\Commitment;
use Phil\AuditBundle\Domain\Commitment\Salt;
use ReflectionClass;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The changes of `Auditable` entities, recorded once a flush succeeds: `entity.<type>.created`, `.updated` or
 * `.deleted` about the subject the entity names, by the current actor. The payload holds, for each field that
 * changed, its old value under `<field>.old` and its new one under `<field>.new` — a creation has new values only, a
 * deletion none. A field marked `#[AuditIgnore]`, or named in the ignored list, is left out; a field marked
 * `#[AuditPersonal]` is written as the hexadecimal salted commitment of its value, never the value, and its salt goes to
 * the `PersonalValueKeeper`, or nowhere. To-many collections are not followed.
 */
final class EntityChangeListener implements ResetInterface
{
    private const string IGNORED = 'ignored';

    private const string PERSONAL = 'personal';

    /**
     * @var list<array{verb: string, entity: Auditable, subject: ?Subject, changes: array<string, array{mixed, mixed}>}>
     */
    private array $pending = [];

    /**
     * @var array<class-string, array<string, self::IGNORED|self::PERSONAL>>
     */
    private array $marks = [];

    /**
     * @param list<string> $ignored fields left out of every entity, such as `updatedAt`
     */
    public function __construct(
        private readonly AuditTrail $trail,
        private readonly string $segment,
        private readonly array $ignored = [],
        private readonly ?ActorResolver $actors = null,
        private readonly ?PersonalValueKeeper $keeper = null,
    ) {
    }

    /**
     * Collects the changes before they are written: the identifier of an entity removed is gone after the flush, and
     * the identifier of an entity created is not known before it.
     */
    public function onFlush(OnFlushEventArgs $event): void
    {
        $work = $event->getObjectManager()->getUnitOfWork();
        $this->pending = [];

        foreach ($work->getScheduledEntityInsertions() as $entity) {
            $this->collect('created', $entity, null, $work->getEntityChangeSet($entity));
        }

        foreach ($work->getScheduledEntityUpdates() as $entity) {
            $this->collect('updated', $entity, null, $work->getEntityChangeSet($entity));
        }

        foreach ($work->getScheduledEntityDeletions() as $entity) {
            $this->collect('deleted', $entity, $entity instanceof Auditable ? $entity->auditSubject() : null, []);
        }
    }

    public function postFlush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as ['verb' => $verb, 'entity' => $entity, 'subject' => $subject, 'changes' => $changes]) {
            $subject ??= $entity->auditSubject();
            $fields = [];
            $secrets = [];

            foreach ($changes as $field => [$old, $new]) {
                $personal = self::PERSONAL === $this->mark($entity, $field);

                foreach ('created' === $verb ? ['new' => $new] : ['old' => $old, 'new' => $new] as $side => $value) {
                    $key = \sprintf('%s.%s', $field, $side);
                    $fields[$key] = $personal ? $this->commit($key, $value, $secrets) : PayloadValue::of($value);
                }
            }

            $row = $this->trail->record($this->segment, $fields, Facts::of(substr(\sprintf('entity.%s.%s', $subject->type, $verb), 0, 64), $this->actors?->current(), $subject));

            foreach ($secrets as $key => [$salt, $value]) {
                $this->keeper?->keep($row, $key, $salt, $value);
            }
        }
    }

    #[Override]
    public function reset(): void
    {
        $this->pending = [];
    }

    /**
     * @param array<string, array{mixed, mixed}|object> $changeSet the unit of work's changes, field by field; a to-many
     *                                                             collection as its `PersistentCollection`, not followed
     */
    private function collect(string $verb, object $entity, ?Subject $subject, array $changeSet): void
    {
        if (!$entity instanceof Auditable) {
            return;
        }

        $changes = [];

        foreach ($changeSet as $field => $change) {
            if (\is_array($change) && self::IGNORED !== $this->mark($entity, $field) && !\in_array($field, $this->ignored, true)) {
                $changes[$field] = $change;
            }
        }

        // An update of ignored fields only, such as a timestamp touched on every save, is no event.
        if ('updated' !== $verb || [] !== $changes) {
            $this->pending[] = ['verb' => $verb, 'entity' => $entity, 'subject' => $subject, 'changes' => $changes];
        }
    }

    /**
     * The commitment of a personal value, in hexadecimal, its salt and value kept aside for the keeper; `null` stays
     * `null`, which reveals nothing.
     *
     * @param array<string, array{Salt, string}> $secrets
     */
    private function commit(string $key, mixed $value, array &$secrets): ?string
    {
        $value = PayloadValue::of($value);

        if (null === $value) {
            return null;
        }

        $salt = Salt::generate();
        $secrets[$key] = [$salt, (string) $value];

        return sodium_bin2hex(Commitment::of($salt, (string) $value)->bytes);
    }

    /**
     * How a field of an embeddable (`address.city`) is marked: by the property of the entity that holds it.
     *
     * @return self::IGNORED|self::PERSONAL|null
     */
    private function mark(object $entity, string $field): ?string
    {
        return ($this->marks[$entity::class] ??= $this->marksOf($entity::class))[explode('.', $field)[0]] ?? null;
    }

    /**
     * @param class-string $class
     *
     * @return array<string, self::IGNORED|self::PERSONAL>
     */
    private function marksOf(string $class): array
    {
        $marks = [];

        // Up the hierarchy, for the private properties of a mapped superclass; the closest declaration wins.
        for ($reflection = new ReflectionClass($class); false !== $reflection; $reflection = $reflection->getParentClass()) {
            foreach ($reflection->getProperties() as $property) {
                $mark = match (true) {
                    [] !== $property->getAttributes(AuditIgnore::class) => self::IGNORED,
                    [] !== $property->getAttributes(AuditPersonal::class) => self::PERSONAL,
                    default => null,
                };

                if (null !== $mark) {
                    $marks += [$property->getName() => $mark];
                }
            }
        }

        return $marks;
    }
}
