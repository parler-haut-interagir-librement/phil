<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsentBundle\Infrastructure\Http\TickedFeatures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(TickedFeatures::class)]
final class TickedFeaturesTest extends TestCase
{
    public function testTheNamesTickedAreReadAsAListWithoutWhatIsNotAName(): void
    {
        $request = Request::create('/', 'POST', ['features' => ['messages', ['nested'], 'key' => 'public-profile']]);

        self::assertSame(['messages', 'public-profile'], TickedFeatures::of($request));
    }

    public function testNothingTickedIsNoName(): void
    {
        self::assertSame([], TickedFeatures::of(Request::create('/', 'POST')));
    }
}
