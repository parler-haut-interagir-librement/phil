<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Messenger;

use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use Phil\DddBundle\Infrastructure\Messenger\HandlerAutoconfiguration;
use Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture\ClassWithAsMessageHandler;
use Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture\ExampleCommand;
use Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture\ExampleHandlers;
use Phil\DddBundle\Tests\Unit\Infrastructure\Messenger\Fixture\MethodWithAsMessageHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Exception\LogicException;

#[CoversClass(HandlerAutoconfiguration::class)]
final class HandlerAutoconfigurationTest extends TestCase
{
    public function testAnAttributeWithoutOptionsTagsTheClassOnTheConfiguredBusOnly(): void
    {
        self::assertSame(
            [['bus' => 'write.bus']],
            $this->tags(new AsCommandHandler(), new ReflectionClass(ExampleHandlers::class)),
        );
    }

    public function testTheOptionsBecomeThoseOfTheMessengerTag(): void
    {
        self::assertSame(
            [['bus' => 'write.bus', 'handles' => ExampleCommand::class, 'method' => 'handle', 'priority' => 0, 'from_transport' => 'async']],
            $this->tags(
                new AsCommandHandler(handles: ExampleCommand::class, method: 'handle', priority: 0, fromTransport: 'async'),
                new ReflectionClass(ExampleHandlers::class),
            ),
        );
    }

    public function testOnAMethodTheMethodIsTheHandler(): void
    {
        self::assertSame(
            [['bus' => 'write.bus', 'method' => 'handle']],
            $this->tags(new AsCommandHandler(), new ReflectionMethod(ExampleHandlers::class, 'handle')),
        );
    }

    public function testOnAMethodTheAttributeCannotNameAnotherMethod(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('#[AsCommandHandler] on "'.ExampleHandlers::class.'::handle()" cannot name another method.');

        $this->tags(new AsCommandHandler(method: '__invoke'), new ReflectionMethod(ExampleHandlers::class, 'handle'));
    }

    public function testAClassThatAlsoCarriesAsMessageHandlerIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"'.ClassWithAsMessageHandler::class.'" carries #[AsQueryHandler] and #[AsMessageHandler]: keep only the first, which decides the bus.');

        $this->tags(new AsQueryHandler(), new ReflectionClass(ClassWithAsMessageHandler::class));
    }

    /**
     * The other method of the class carries `#[AsMessageHandler]`: the class would be on every bus all the same.
     */
    public function testAMethodOfAClassWithAsMessageHandlerOnAnotherMethodIsRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('"'.MethodWithAsMessageHandler::class.'" carries #[AsCommandHandler] and #[AsMessageHandler]');

        $this->tags(new AsCommandHandler(), new ReflectionMethod(MethodWithAsMessageHandler::class, '__invoke'));
    }

    /**
     * @param ReflectionClass<object>|ReflectionMethod $reflector
     *
     * @return array<array-key, mixed>
     */
    private function tags(AsCommandHandler|AsQueryHandler $attribute, ReflectionClass|ReflectionMethod $reflector): array
    {
        $definition = new ChildDefinition('');

        new HandlerAutoconfiguration('write.bus')($definition, $attribute, $reflector);

        return $definition->getTag('messenger.message_handler');
    }
}
