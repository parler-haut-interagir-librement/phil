<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Exception;

use Phil\ContentExpiry\Exception\AccessDenied;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Exception\NothingToExpire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessDenied::class)]
#[CoversClass(ActionRefused::class)]
#[CoversClass(ContentChanged::class)]
#[CoversClass(ContentGone::class)]
#[CoversClass(InvalidExpiry::class)]
#[CoversClass(NothingToExpire::class)]
final class TranslationKeyTest extends TestCase
{
    public function testEachRefusalHasItsText(): void
    {
        $exceptions = [AccessDenied::to('plan', 'x'), ActionRefused::because('x'), ContentChanged::record('x'), ContentGone::named('x'), InvalidExpiry::because('x'), NothingToExpire::for('x')];

        self::assertSame(['error.denied', 'error.action', 'error.changed', 'error.gone', 'error.invalid', 'error.nothing_to_expire'], array_map(static fn (ContentExpiryException $exception): string => $exception->translationKey(), $exceptions));
    }
}
