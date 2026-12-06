<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Application;

use Phil\TrustLevelsBundle\Application\Message\EvaluateMember;
use Phil\TrustLevelsBundle\Application\NoActivitySource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoActivitySource::class)]
#[CoversClass(EvaluateMember::class)]
final class DefaultsTest extends TestCase
{
    public function testTheDefaultSourceKnowsNoMember(): void
    {
        $source = new NoActivitySource();

        self::assertNull($source->activityOf('member-1'));
        self::assertSame([], $source->members(null, 10));
    }

    public function testTheMessageCarriesTheIdentifierOnly(): void
    {
        self::assertSame(['member' => 'member-1'], get_object_vars(new EvaluateMember('member-1')));
    }
}
