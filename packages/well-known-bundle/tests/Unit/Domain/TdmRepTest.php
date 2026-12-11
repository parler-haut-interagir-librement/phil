<?php

declare(strict_types=1);

namespace Phil\WellKnownBundle\Tests\Unit\Domain;

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\TdmRep;
use Phil\WellKnownBundle\Domain\ValueObject\TdmRepRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TdmRep::class)]
#[CoversClass(TdmRepRule::class)]
final class TdmRepTest extends TestCase
{
    public function testTheRulesAreWrittenInTheirOrderAsTheReportWritesThem(): void
    {
        $file = new TdmRep([
            new TdmRepRule('/images/free/*.jpg$', false),
            new TdmRepRule('/books/*', true, 'https://example.com/policies/tdm.json'),
            new TdmRepRule('/', true),
        ]);

        self::assertSame([
            ['location' => '/images/free/*.jpg$', 'tdm-reservation' => 0],
            ['location' => '/books/*', 'tdm-reservation' => 1, 'tdm-policy' => 'https://example.com/policies/tdm.json'],
            ['location' => '/', 'tdm-reservation' => 1],
        ], $file->toArray());
        self::assertCount(3, $file->rules);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locations(): iterable
    {
        yield 'the root' => ['/'];
        yield 'a wildcard' => ['/a/*'];
        yield 'an end' => ['/a.html$'];
        yield 'a dollar of the path' => ['/price-%24'];
        yield 'the characters of a path' => ["/a-b._~!&'()+,;=:@/c*"];
        yield 'the longest' => ['/'.str_repeat('a', TdmRepRule::MAX_LENGTH - 1)];
    }

    #[DataProvider('locations')]
    public function testALocationIsAPathPattern(string $location): void
    {
        self::assertSame($location, new TdmRepRule($location, true)->location);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLocations(): iterable
    {
        yield 'empty' => [''];
        yield 'relative' => ['images/*'];
        yield 'an address' => ['https://example.com/'];
        yield 'a dollar inside' => ['/a$b'];
        yield 'two dollars' => ['/a$$'];
        yield 'a space' => ['/a b'];
        yield 'a query' => ['/a?b'];
        yield 'a fragment' => ['/a#b'];
        yield 'a broken percent' => ['/a%2'];
        yield 'a percent not hexadecimal' => ['/a%zz'];
        yield 'a new line after' => ["/a\n"];
        yield 'a letter beyond ASCII' => ['/é'];
        yield 'too long' => ['/'.str_repeat('a', TdmRepRule::MAX_LENGTH)];
    }

    #[DataProvider('badLocations')]
    public function testALocationThatIsNoPathPatternIsRefused(string $location): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The location of a tdmrep.json rule is a path starting with "/", where "*" matches any characters and "$" ends the pattern; "%s" is not one.', $location));

        new TdmRepRule($location, true);
    }

    public function testAPolicyIsAnHttpsUrl(): void
    {
        $longest = 'https://example.com/'.str_repeat('a', TdmRepRule::MAX_LENGTH - 20);

        self::assertSame($longest, new TdmRepRule('/', true, $longest)->policy);
        self::assertSame('HTTPS://a', new TdmRepRule('/', true, 'HTTPS://a')->policy);
        self::assertNull(new TdmRepRule('/', false)->policy);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPolicies(): iterable
    {
        yield 'http' => ['http://example.com/policy.json'];
        yield 'relative' => ['/policy.json'];
        yield 'the scheme alone' => ['https://'];
        yield 'a space' => ['https://example.com/a b'];
        yield 'a new line' => ["https://example.com/\n"];
        yield 'a letter beyond ASCII' => ['https://exemple.com/é'];
        yield 'a delete' => ["https://example.com/\x7F"];
        yield 'too long' => ['https://example.com/'.str_repeat('a', TdmRepRule::MAX_LENGTH - 19)];
    }

    #[DataProvider('badPolicies')]
    public function testAPolicyThatIsNoHttpsUrlIsRefused(string $policy): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The policy of a tdmrep.json rule is an https:// URL of printable ASCII characters, %d at most; "%s" is not one.', TdmRepRule::MAX_LENGTH, $policy));

        new TdmRepRule('/', true, $policy);
    }

    public function testARuleThatDoesNotReserveTakesNoPolicy(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The rule of "/free/*" does not reserve mining: agents read no policy for it.');

        new TdmRepRule('/free/*', false, 'https://example.com/policy.json');
    }

    public function testAFileHoldsAtLeastOneRule(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A tdmrep.json holds from 1 to 1000 rules.');

        new TdmRep([]);
    }

    public function testAFileHoldsAThousandRulesAtMost(): void
    {
        $rules = array_map(static fn (int $index): TdmRepRule => new TdmRepRule('/'.$index, true), range(1, TdmRep::MAX_RULES));

        self::assertCount(1000, new TdmRep($rules)->rules);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A tdmrep.json holds from 1 to 1000 rules.');

        new TdmRep([...$rules, new TdmRepRule('/0', true)]);
    }

    public function testTwoRulesOfOneLocationAreRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The location "/a/*" has two rules in tdmrep.json: agents apply the first only.');

        new TdmRep([new TdmRepRule('/a/*', true), new TdmRepRule('/b', true), new TdmRepRule('/a/*', false)]);
    }
}
