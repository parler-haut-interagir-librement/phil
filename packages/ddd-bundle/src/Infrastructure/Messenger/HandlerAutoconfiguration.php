<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Messenger;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Turns `#[AsCommandHandler]` or `#[AsQueryHandler]` into the `messenger.message_handler` tag of one bus, as
 * Messenger does for `#[AsMessageHandler]`, the bus excepted: it is the one the configuration names.
 */
final readonly class HandlerAutoconfiguration
{
    private const string TAG = 'messenger.message_handler';

    public function __construct(
        private string $bus,
    ) {
    }

    /**
     * @param ReflectionClass<object>|ReflectionMethod $reflector
     */
    public function __invoke(ChildDefinition $definition, AsCommandHandler|AsQueryHandler $attribute, ReflectionClass|ReflectionMethod $reflector): void
    {
        $class = $reflector instanceof ReflectionMethod ? $reflector->getDeclaringClass() : $reflector;

        // `#[AsMessageHandler]` without a bus tags the handler on every bus: a command would then also be handled on
        // the query bus, outside its transaction.
        if ($this->carriesAsMessageHandler($class)) {
            throw new LogicException(\sprintf('"%s" carries #[%s] and #[AsMessageHandler]: keep only the first, which decides the bus.', $class->getName(), new ReflectionClass($attribute)->getShortName()));
        }

        $method = $attribute->method;

        if ($reflector instanceof ReflectionMethod) {
            if (null !== $method) {
                throw new LogicException(\sprintf('#[%s] on "%s::%s()" cannot name another method.', new ReflectionClass($attribute)->getShortName(), $class->getName(), $reflector->getName()));
            }

            $method = $reflector->getName();
        }

        $definition->addTag(self::TAG, array_filter(
            [
                'bus' => $this->bus,
                'handles' => $attribute->handles,
                'method' => $method,
                'priority' => $attribute->priority,
                'from_transport' => $attribute->fromTransport,
            ],
            static fn (int|string|null $value): bool => null !== $value,
        ));
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private function carriesAsMessageHandler(ReflectionClass $class): bool
    {
        if ([] !== $class->getAttributes(AsMessageHandler::class, ReflectionAttribute::IS_INSTANCEOF)) {
            return true;
        }

        return array_any(
            $class->getMethods(),
            static fn (ReflectionMethod $method): bool => [] !== $method->getAttributes(AsMessageHandler::class, ReflectionAttribute::IS_INSTANCEOF),
        );
    }
}
