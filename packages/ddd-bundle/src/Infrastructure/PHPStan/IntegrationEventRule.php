<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\PHPStan;

use DateTimeImmutable;
use Phil\DddBundle\Domain\Attribute\IntegrationEvent;
use Phil\DddBundle\Domain\Identifier\Identifier;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

/**
 * Holds the shape of a class marked `#[IntegrationEvent]`, which another context reads, often later and elsewhere:
 *
 * - `philDdd.integrationEventNotFinalReadonly`: the class is not `final readonly`;
 * - `philDdd.integrationEventProperty`: a property is not an `Identifier`, a scalar or a `DateTimeImmutable`, nullable
 *   or not, or an array of them — an object of the domain or an entity would tie the listener to the model of the
 *   context that raised the event;
 * - `philDdd.integrationEventId`: no `eventId` property typed with an `Identifier`, which the inbox of the listener
 *   needs to handle each event once;
 * - `philDdd.integrationEventOccurredAt`: no `occurredAt` property typed `DateTimeImmutable`.
 *
 * A personal value is a scalar like any other: no type tells it apart, so the review keeps it out.
 *
 * @implements Rule<InClassNode>
 */
final class IntegrationEventRule implements Rule
{
    private const string TIP = 'Carry the identifier of an entity, never the entity, an object of the domain or a personal value.';

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $class = $node->getClassReflection();

        if ([] === $class->getNativeReflection()->getAttributes(IntegrationEvent::class)) {
            return [];
        }

        $name = $class->getName();
        $errors = [];

        if (!$class->isFinal() || !$class->isReadOnly()) {
            $errors[] = RuleErrorBuilder::message(\sprintf('Integration event %s is not final readonly: it is a past fact that travels, and changes nowhere.', $name))
                ->identifier('philDdd.integrationEventNotFinalReadonly')
                ->build();
        }

        foreach ($class->getNativeReflection()->getProperties() as $property) {
            $type = $class->getNativeProperty($property->getName())->getReadableType();

            if (!$this->carried($type)) {
                $errors[] = RuleErrorBuilder::message(\sprintf('Property %s::$%s of an integration event is %s: an integration event carries identifiers, scalars and DateTimeImmutable only, or arrays of them.', $name, $property->getName(), $type->describe(VerbosityLevel::typeOnly())))
                    ->identifier('philDdd.integrationEventProperty')
                    ->tip(self::TIP)
                    ->build();
            }
        }

        if (!$this->declares($class, 'eventId', Identifier::class)) {
            $errors[] = RuleErrorBuilder::message(\sprintf('Integration event %s has no eventId property typed with an Identifier: the inbox of its listener needs it to handle the event once.', $name))
                ->identifier('philDdd.integrationEventId')
                ->build();
        }

        if (!$this->declares($class, 'occurredAt', DateTimeImmutable::class)) {
            $errors[] = RuleErrorBuilder::message(\sprintf('Integration event %s has no occurredAt property typed DateTimeImmutable.', $name))
                ->identifier('philDdd.integrationEventOccurredAt')
                ->build();
        }

        return $errors;
    }

    private function carried(Type $type): bool
    {
        $type = TypeCombinator::removeNull($type);

        if ($type instanceof UnionType) {
            return array_all($type->getTypes(), fn (Type $member): bool => $this->carried($member));
        }

        if ($type->isScalar()->yes()) {
            return true;
        }

        if ($type->isArray()->yes()) {
            return $this->carried($type->getIterableValueType());
        }

        return $this->is($type, Identifier::class) || $this->is($type, DateTimeImmutable::class);
    }

    /**
     * @param class-string $expected
     */
    private function declares(ClassReflection $class, string $property, string $expected): bool
    {
        return $class->hasNativeProperty($property)
            && $this->is($class->getNativeProperty($property)->getReadableType(), $expected);
    }

    /**
     * @param class-string $class
     */
    private function is(Type $type, string $class): bool
    {
        return new ObjectType($class)->isSuperTypeOf($type)->yes();
    }
}
