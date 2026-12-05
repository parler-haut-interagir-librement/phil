<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Stripe;

use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeEvent;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StripeEvent::class)]
final class StripeEventTest extends TestCase
{
    public function testAnEvent(): void
    {
        $event = StripeEvent::fromPayload(FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent'), true, 'evt_1QLive0001'));

        self::assertSame('evt_1QLive0001', $event->id);
        self::assertSame('payment_intent.succeeded', $event->type);
        self::assertTrue($event->livemode);
        self::assertSame('pi_3QTestOnline0001', $event->object->string('id'));
    }

    public function testAnEventOfFourParts(): void
    {
        self::assertSame('a.b_c.d.e', StripeEvent::fromPayload(FakeStripe::event('a.b_c.d.e', ['object' => 'x']))->type);
    }

    public function testAnEventIsReadTo32LevelsOfJson(): void
    {
        // The event, its data and its object, then 28 nested objects: 31 objects are 32 levels.
        $nested = json_decode(str_repeat('{"a":', 27).'{}'.str_repeat('}', 27), true, 32, \JSON_THROW_ON_ERROR);

        self::assertSame('x', StripeEvent::fromPayload(FakeStripe::event('payment_intent.succeeded', ['object' => 'x', 'a' => $nested]))->object->string('object'));
    }

    #[DataProvider('notEvents')]
    public function testNotAnEvent(string $payload, string $message): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains($message);

        StripeEvent::fromPayload($payload);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function notEvents(): iterable
    {
        $json = 'A Stripe notification is JSON of 32 levels at most.';
        $shape = 'A Stripe notification is an event: an id, a type, a mode and an object.';
        $event = static function (array $changes): string {
            $decoded = json_decode(FakeStripe::event('payment_intent.succeeded', FakeStripe::object('payment_intent')), true, 32, \JSON_THROW_ON_ERROR);
            \assert(\is_array($decoded));

            return json_encode(array_filter(array_replace($decoded, $changes), static fn (mixed $value): bool => null !== $value), \JSON_THROW_ON_ERROR);
        };

        yield 'not JSON' => ['{"id":', $json];
        // 32 nested arrays are 33 levels as json_decode() counts them.
        yield 'too deep' => [str_repeat('[', 32).str_repeat(']', 32), $json];
        yield 'a string' => ['"event"', $shape];
        yield 'another object' => [$event(['object' => 'payment_intent']), $shape];
        yield 'no id' => [$event(['id' => null]), $shape];
        yield 'an id of another object' => [$event(['id' => 'pi_3QTestOnline0001']), $shape];
        yield 'no type' => [$event(['type' => null]), $shape];
        yield 'a type of one part' => [$event(['type' => 'payment']), $shape];
        yield 'a type of five parts' => [$event(['type' => 'a.b.c.d.e.f']), $shape];
        yield 'a type in capitals' => [$event(['type' => 'Payment_intent.succeeded']), $shape];
        yield 'a type with a line break' => [$event(['type' => "payment_intent.succeeded\n"]), $shape];
        yield 'no mode' => [$event(['livemode' => null]), $shape];
        yield 'a mode as a string' => [$event(['livemode' => 'false']), $shape];
        yield 'no data' => [$event(['data' => null]), $shape];
        yield 'an object without its kind' => [$event(['data' => ['object' => ['id' => 'pi_1']]]), $shape];
    }
}
