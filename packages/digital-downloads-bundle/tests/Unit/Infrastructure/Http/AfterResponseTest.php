<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Http;

use Phil\DigitalDownloadsBundle\Infrastructure\Http\AfterResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(AfterResponse::class)]
final class AfterResponseTest extends TestCase
{
    /** @var list<string> */
    private array $ran = [];

    public function testTheWorkRunsOnceAndInOrder(): void
    {
        $after = new AfterResponse();
        $after->defer(fn () => $this->note('first'));
        $after->defer(fn () => $this->note('second'));
        self::assertSame([], $this->ran);

        $after->run();
        $after->run();

        self::assertSame(['first', 'second'], $this->ran);
    }

    public function testTheResetRunsWhatIsLeft(): void
    {
        $after = new AfterResponse();
        $after->defer(fn () => $this->note('left'));

        $after->reset();

        self::assertSame(['left'], $this->ran);
    }

    public function testAWorkThatFailsDoesNotStopTheOthers(): void
    {
        $after = new AfterResponse();
        $after->defer(static fn (): never => throw new RuntimeException('first'));
        $after->defer(static fn (): never => throw new RuntimeException('second'));
        $after->defer(fn () => $this->note('last'));

        try {
            $after->run();
            self::fail('The error is thrown again.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('first', $runtimeException->getMessage());
        }

        self::assertSame(['last'], $this->ran);
        $after->run();
    }

    private function note(string $work): void
    {
        $this->ran[] = $work;
    }
}
