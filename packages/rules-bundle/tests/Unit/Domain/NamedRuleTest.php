<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;
use Phil\RulesBundle\Domain\Exception\StaleRule;
use Phil\RulesBundle\Domain\Model\NamedRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(NamedRule::class)]
#[CoversClass(InvalidNamedRule::class)]
#[CoversClass(StaleRule::class)]
final class NamedRuleTest extends TestCase
{
    public function testARuleIsDefinedAtAFirstRevisionDrawnAtRandom(): void
    {
        $now = new DateTimeImmutable('2026-11-28 10:00:00 UTC');
        $rule = NamedRule::define('course:intro/prerequisites', 'course.access', 'Intro first', '{"version":1}', str_repeat('a', 64), $now);

        self::assertSame('course:intro/prerequisites', $rule->name);
        self::assertSame('course.access', $rule->scope);
        self::assertSame('Intro first', $rule->label());
        self::assertSame('{"version":1}', $rule->definition());
        self::assertSame(str_repeat('a', 64), $rule->fingerprint());
        self::assertGreaterThan(0, $rule->revision());
        self::assertLessThanOrEqual(NamedRule::FIRST, $rule->revision());
        self::assertNotSame($rule->revision(), NamedRule::define('b', 'course.access', null, '{}', 'x', $now)->revision());
        self::assertSame($now, $rule->updatedAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'one character' => ['a'];
        yield 'a digit first' => ['1st'];
        yield 'every allowed character' => ['a.b_c:d/e-f9'];
        yield '128 bytes' => [str_repeat('a', 128)];
    }

    #[DataProvider('names')]
    public function testTheNamesAccepted(string $name): void
    {
        NamedRule::assertName($name);

        self::assertSame($name, NamedRule::define($name, 'scope', null, '{}', '', new DateTimeImmutable())->name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Members'];
        yield 'a space' => ['members only'];
        yield 'a separator first' => ['-members'];
        yield 'a newline at the end' => ["members\n"];
        yield '129 bytes' => [str_repeat('a', 129)];
        yield 'accented' => ['membré'];
    }

    #[DataProvider('refusedNames')]
    public function testTheNamesRefused(string $name): void
    {
        $this->expectException(InvalidNamedRule::class);
        $this->expectExceptionMessageIsOrContains('is not a rule name');

        NamedRule::define($name, 'scope', null, '{}', '', new DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedScopes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Course'];
        yield 'a digit first' => ['1course'];
        yield 'a separator at the end' => ['course.'];
        yield 'two separators' => ['course..access'];
        yield 'a slash' => ['course/access'];
        yield '65 bytes' => [str_repeat('a', 65)];
    }

    #[DataProvider('refusedScopes')]
    public function testTheScopesRefused(string $scope): void
    {
        $this->expectException(InvalidNamedRule::class);
        $this->expectExceptionMessageIsOrContains('is not a scope');

        NamedRule::define('name', $scope, null, '{}', '', new DateTimeImmutable());
    }

    public function testAScopeOf64BytesIsAccepted(): void
    {
        $scope = str_repeat('a', 64);
        NamedRule::assertScope($scope);

        self::assertSame($scope, NamedRule::define('name', $scope, null, '{}', '', new DateTimeImmutable())->scope);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLabels(): iterable
    {
        yield 'a control character' => ["Intro\tfirst"];
        yield 'a delete character' => ["Intro\x7F"];
        yield 'not UTF-8' => ["Intro \xC3"];
        yield '256 bytes' => [str_repeat('a', 256)];
    }

    #[DataProvider('refusedLabels')]
    public function testTheLabelsRefused(string $label): void
    {
        $this->expectException(InvalidNamedRule::class);
        $this->expectExceptionMessageIsOrContains('A rule label is UTF-8 text');

        NamedRule::define('name', 'scope', $label, '{}', '', new DateTimeImmutable());
    }

    public function testALabelOf255BytesOfUtf8IsAccepted(): void
    {
        $label = str_repeat('é', 127).'a';

        self::assertSame($label, NamedRule::define('name', 'scope', $label, '{}', '', new DateTimeImmutable())->label());
    }

    public function testARevisionWithNothingNewChangesNothing(): void
    {
        $then = new DateTimeImmutable('2026-11-28 10:00:00 UTC');
        $rule = NamedRule::define('name', 'scope', 'Label', '{"a":1}', 'one', $then);

        self::assertFalse($rule->revise('Label', '{"a":1}', 'one', new DateTimeImmutable('2026-11-29 10:00:00 UTC')));
        self::assertSame($then, $rule->updatedAt());
    }

    public function testANewDefinitionIsARevision(): void
    {
        $rule = NamedRule::define('name', 'scope', 'Label', '{"a":1}', 'one', new DateTimeImmutable('2026-11-28 10:00:00 UTC'));
        $later = new DateTimeImmutable('2026-11-29 10:00:00 UTC');

        self::assertTrue($rule->revise('Label', '{"a":2}', 'two', $later));
        self::assertSame('{"a":2}', $rule->definition());
        self::assertSame('two', $rule->fingerprint());
        self::assertSame('Label', $rule->label());
        self::assertSame($later, $rule->updatedAt());
    }

    public function testANewLabelIsARevision(): void
    {
        $rule = NamedRule::define('name', 'scope', 'Label', '{"a":1}', 'one', new DateTimeImmutable('2026-11-28 10:00:00 UTC'));

        self::assertTrue($rule->revise(null, '{"a":1}', 'one', new DateTimeImmutable('2026-11-29 10:00:00 UTC')));
        self::assertNull($rule->label());
    }

    public function testARevisedLabelIsChecked(): void
    {
        $rule = NamedRule::define('name', 'scope', null, '{}', 'one', new DateTimeImmutable());

        $this->expectException(InvalidNamedRule::class);

        $rule->revise("bad\n", '{}', 'one', new DateTimeImmutable());
    }

    public function testAShownValueIsCutAndStrippedOfControlCharacters(): void
    {
        self::assertSame('a?b', InvalidNamedRule::shown("a\nb"));
        self::assertSame(str_repeat('x', 40), InvalidNamedRule::shown(str_repeat('x', 40)));
        self::assertSame(str_repeat('x', 40).'…', InvalidNamedRule::shown(str_repeat('x', 41)));
        self::assertSame(str_repeat('0123456789', 4).'…', InvalidNamedRule::shown(str_repeat('0123456789', 5)));
        self::assertStringStartsWith('"Members?" is not a rule name', InvalidNamedRule::name("Members\x00")->getMessage());
        self::assertStringStartsWith('"x?" is not a scope', InvalidNamedRule::scope("x\x7F")->getMessage());
    }

    public function testTheMessagesOfAStaleRule(): void
    {
        self::assertSame('The rule "a" is at revision 3, not 2: read it again before changing it.', StaleRule::expected('a', 2, 3)->getMessage());

        $cause = new RuntimeException('lock');
        $stale = StaleRule::concurrent('a', $cause);
        self::assertSame('The rule "a" was changed by another request: read it again before changing it.', $stale->getMessage());
        self::assertSame($cause, $stale->getPrevious());
        self::assertSame(0, $stale->getCode());
        self::assertSame(0, StaleRule::expected('a', 2, 3)->getCode());
    }
}
