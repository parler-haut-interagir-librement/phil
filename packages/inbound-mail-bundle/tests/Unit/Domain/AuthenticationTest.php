<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Domain;

use Phil\InboundMailBundle\Domain\Authentication\Authentication;
use Phil\InboundMailBundle\Domain\Authentication\AuthenticationResults;
use Phil\InboundMailBundle\Domain\Authentication\MethodResult;
use Phil\InboundMailBundle\Domain\Authentication\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthenticationResults::class)]
#[CoversClass(Authentication::class)]
#[CoversClass(MethodResult::class)]
final class AuthenticationTest extends TestCase
{
    private const array TRUSTED = ['MX.example.com'];

    public function testAFieldOfEveryMethod(): void
    {
        $authentication = AuthenticationResults::read([
            'mx.example.com 1; spf=pass (sender SPF authorized) smtp.mailfrom=bounce@Mail.Example.org;'
            ." dkim=pass (2048-bit key) header.d=example.org header.s=s1 header.b=\"abc;def\";\r\n\t"
            .' dmarc=pass (p=reject) header.from=example.org; arc/1=none',
        ], self::TRUSTED);

        self::assertEquals([
            new MethodResult('spf', 'pass', 'mail.example.org'),
            new MethodResult('dkim', 'pass', 'example.org'),
            new MethodResult('dmarc', 'pass', 'example.org'),
            new MethodResult('arc', 'none'),
        ], $authentication->results);
    }

    public function testOnlyTheTrustedServersAreRead(): void
    {
        $authentication = AuthenticationResults::read([
            'evil.example; dmarc=pass header.from=example.org',
            'mx.example.com.evil; dmarc=pass header.from=example.org',
            '(mx.example.com) evil.example; dkim=pass header.d=example.org',
            '; mx.example.com; dkim=pass header.d=example.org',
            'mx.example.com; dkim=fail header.d=example.org',
        ], self::TRUSTED);

        self::assertEquals([new MethodResult('dkim', 'fail', 'example.org')], $authentication->results);
        self::assertSame([], AuthenticationResults::read(['mx.example.com; dkim=pass header.d=example.org'], [])->results);
    }

    public function testCommentsAndQuotes(): void
    {
        $authentication = AuthenticationResults::read([
            'mx.example.com (a (nested) comment; dkim=pass header.d=evil.example); dkim=pass header.i="@Example.org" (x\) y);'
            .' spf=fail smtp.mailfrom="a\"b@example.net"; dmarc=fail (it said "pass") header.from=example.org',
        ], self::TRUSTED);

        self::assertEquals([
            new MethodResult('dkim', 'pass', 'example.org'),
            new MethodResult('spf', 'fail', 'example.net'),
            new MethodResult('dmarc', 'fail', 'example.org'),
        ], $authentication->results);
    }

    public function testNamesAreNotCaseSensitive(): void
    {
        $authentication = AuthenticationResults::read(['MX.Example.COM; DKIM=PASS Header.D=Example.org'], self::TRUSTED);

        self::assertEquals([new MethodResult('dkim', 'pass', 'example.org')], $authentication->results);
    }

    public function testOpenCommentsAndQuotesRunToTheEnd(): void
    {
        $comment = AuthenticationResults::read(['mx.example.com; dkim=pass (open; dmarc=fail header.from=example.org'], self::TRUSTED);
        self::assertEquals([new MethodResult('dkim', 'pass')], $comment->results);

        $quote = AuthenticationResults::read(['mx.example.com; dkim=pass x="open; dmarc=fail header.from=example.org'], self::TRUSTED);
        self::assertEquals([new MethodResult('dkim', 'pass')], $quote->results);

        $pair = AuthenticationResults::read(["mx.example.com; dkim=pass (a \\\n) header.d=example.org"], self::TRUSTED);
        self::assertEquals([new MethodResult('dkim', 'pass', 'example.org')], $pair->results, 'a quoted pair may quote a line break');
    }

    public function testOnlyAWholeQuotedValueIsUnquoted(): void
    {
        $authentication = AuthenticationResults::read([
            'mx.example.com; dkim=pass header.d=x"example.org"; dkim=pass header.d="example.org"x; dkim=pass header.d="ex\\ample.org"',
        ], self::TRUSTED);

        self::assertEquals([
            new MethodResult('dkim', 'pass'),
            new MethodResult('dkim', 'pass'),
            new MethodResult('dkim', 'pass', 'example.org'),
        ], $authentication->results);
    }

    public function testTheFirstNamedPropertyWins(): void
    {
        $authentication = AuthenticationResults::read([
            'mx.example.com; dkim=pass header.i=@other.example header.d=example.org header.d=evil.example',
        ], self::TRUSTED);

        self::assertSame('example.org', $authentication->results[0]->domain, 'header.d before header.i, the first of a name');
    }

    public function testDomainsThatAreNotDomains(): void
    {
        $authentication = AuthenticationResults::read([
            'mx.example.com; dkim=pass header.d=ex_ample.org; spf=pass smtp.mailfrom=; dmarc=pass header.from=Example.ORG.; dkim=pass header.d="unterminated',
        ], self::TRUSTED);

        self::assertEquals([
            new MethodResult('dkim', 'pass'),
            new MethodResult('spf', 'pass'),
            new MethodResult('dmarc', 'pass', 'example.org'),
            new MethodResult('dkim', 'pass'),
        ], $authentication->results);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notResults(): iterable
    {
        yield 'none' => ['none'];
        yield 'no result' => ['dkim='];
        yield 'method too long' => [str_repeat('a', 33).'=pass'];
        yield 'result with digits' => ['dkim=pass1'];
        yield 'result too long' => ['dkim='.str_repeat('a', 17)];
        yield 'version too long' => ['dkim/1234=pass'];
        yield 'method starting with a hyphen' => ['-dkim=pass'];
        yield 'empty' => [''];
    }

    #[DataProvider('notResults')]
    public function testSegmentsThatAreNotResults(string $segment): void
    {
        self::assertSame([], AuthenticationResults::read(['mx.example.com; '.$segment], self::TRUSTED)->results);
    }

    public function testTheLongestNamesAreResults(): void
    {
        $results = AuthenticationResults::read(['mx.example.com; '.str_repeat('a', 32).'/123='.str_repeat('B', 16)], self::TRUSTED)->results;

        self::assertEquals([new MethodResult(str_repeat('a', 32), str_repeat('b', 16))], $results);
    }

    public function testBounds(): void
    {
        $long = 'mx.example.com; dkim=pass header.d=example.org header.x="'.str_repeat('x', AuthenticationResults::MAX_FIELD_BYTES).'"';
        self::assertSame([], AuthenticationResults::read([$long], self::TRUSTED)->results);
        self::assertCount(1, AuthenticationResults::read([$long, 'mx.example.com; dkim=pass'], self::TRUSTED)->results, 'a field too long is skipped, not the next');

        $exact = 'mx.example.com; dkim=pass header.d=example.org; x=';
        $exact .= str_repeat('a', AuthenticationResults::MAX_FIELD_BYTES - \strlen($exact));
        self::assertCount(1, AuthenticationResults::read([$exact], self::TRUSTED)->results);

        $many = 'mx.example.com; spf=pass'.str_repeat('; dkim=pass', 40);
        $results = AuthenticationResults::read([$many, $many], self::TRUSTED)->results;
        self::assertCount(AuthenticationResults::MAX_RESULTS, $results);
        self::assertSame('spf', $results[0]->method, 'the first results are kept');

        $properties = 'mx.example.com; dkim=pass'.str_repeat(' x=y', AuthenticationResults::MAX_PROPERTIES - 1).' header.d=example.org';
        self::assertSame('example.org', AuthenticationResults::read([$properties], self::TRUSTED)->results[0]->domain);
        $properties = 'mx.example.com; dkim=pass'.str_repeat(' x=y', AuthenticationResults::MAX_PROPERTIES).' header.d=example.org';
        self::assertNull(AuthenticationResults::read([$properties], self::TRUSTED)->results[0]->domain);
    }

    public function testAPropertyWithoutValue(): void
    {
        self::assertEquals([new MethodResult('dkim', 'pass')], AuthenticationResults::read(['mx.example.com; dkim=pass header.d'], self::TRUSTED)->results);
    }

    /**
     * @return iterable<string, array{list<string>, ?string, Verdict}>
     */
    public static function verdicts(): iterable
    {
        yield 'dmarc pass for the author' => [['dmarc=pass header.from=example.org'], 'example.org', Verdict::Pass];
        yield 'dmarc pass for another domain' => [['dmarc=pass header.from=example.net'], 'example.org', Verdict::None];
        yield 'dmarc pass for a parent' => [['dmarc=pass header.from=example.org'], 'mail.example.org', Verdict::None];
        yield 'dmarc fail wins over dkim pass' => [['dkim=pass header.d=example.org', 'dmarc=fail header.from=example.org'], 'example.org', Verdict::Fail];
        yield 'dmarc fail without author' => [['dmarc=fail'], null, Verdict::Fail];
        yield 'no author' => [['dmarc=pass header.from=example.org'], null, Verdict::None];
        yield 'no author, a dmarc pass without domain' => [['dmarc=pass'], null, Verdict::None];
        yield 'dkim of the domain' => [['dkim=pass header.d=example.org'], 'example.org', Verdict::Pass];
        yield 'dkim of a parent' => [['dkim=pass header.d=example.org'], 'news.example.org', Verdict::Pass];
        yield 'dkim of a child' => [['dkim=pass header.d=news.example.org'], 'example.org', Verdict::None];
        yield 'dkim of a sibling' => [['dkim=pass header.d=evil.github.io'], 'victim.github.io', Verdict::None];
        yield 'dkim of a suffix that is not a parent' => [['dkim=pass header.d=ample.org'], 'example.org', Verdict::None];
        yield 'dkim of a top-level domain' => [['dkim=pass header.d=org'], 'example.org', Verdict::None];
        yield 'dkim that failed' => [['dkim=fail header.d=example.org'], 'example.org', Verdict::None];
        yield 'dkim without domain' => [['dkim=pass'], 'example.org', Verdict::None];
        yield 'spf of the domain' => [['spf=pass smtp.mailfrom=b@example.org'], 'example.org', Verdict::Pass];
        yield 'spf softfail' => [['spf=softfail smtp.mailfrom=b@example.org'], 'example.org', Verdict::None];
        yield 'spf fail alone' => [['spf=fail smtp.mailfrom=b@example.org'], 'example.org', Verdict::None];
        yield 'nothing' => [[], 'example.org', Verdict::None];
    }

    /**
     * @param list<string> $segments
     */
    #[DataProvider('verdicts')]
    public function testTheVerdict(array $segments, ?string $authorDomain, Verdict $verdict): void
    {
        $field = 'mx.example.com'.implode('', array_map(static fn (string $segment): string => '; '.$segment, $segments));

        self::assertSame($verdict, AuthenticationResults::read([$field], self::TRUSTED)->verdict($authorDomain));
    }

    public function testTheResultsOfAMethod(): void
    {
        $authentication = new Authentication([new MethodResult('dkim', 'pass', 'a.example'), new MethodResult('spf', 'pass'), new MethodResult('dkim', 'fail', 'b.example')]);

        self::assertCount(2, $authentication->of('dkim'));
        self::assertEquals([new MethodResult('dkim', 'fail', 'b.example')], $authentication->of('dkim', 'fail'));
        self::assertSame([], $authentication->of('dmarc'));
        self::assertTrue($authentication->results[1]->passed());
        self::assertFalse($authentication->results[2]->passed());
    }
}
