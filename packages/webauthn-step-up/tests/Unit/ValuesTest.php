<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use InvalidArgumentException;
use Phil\Webauthn\PublicKey;
use Phil\WebauthnFixtures\Authenticator;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StoredCredential;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

#[CoversClass(RelyingParty::class)]
#[CoversClass(SensitiveAction::class)]
#[CoversClass(StoredCredential::class)]
final class ValuesTest extends TestCase
{
    public function testARelyingPartyAllowsItsOriginsOnly(): void
    {
        $party = new RelyingParty('example.com', ['https://example.com', 'https://app.example.com:8443'], 30);

        self::assertSame('example.com', $party->id);
        self::assertSame(30, $party->timeout);
        self::assertSame(300, new RelyingParty('localhost', ['http://localhost:8000', 'https://localhost'])->timeout);
        self::assertTrue($party->allows('https://app.example.com:8443'));
        self::assertFalse($party->allows('https://app.example.com'));
        self::assertFalse($party->allows('https://EXAMPLE.com'));
        self::assertSame(600, new RelyingParty('a.example.com', ['https://a.example.com:65535'], 600)->timeout);
    }

    /**
     * @return iterable<string, array{string, array<mixed>, int, string}>
     */
    public static function badParties(): iterable
    {
        yield 'an empty identifier' => ['', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier in capitals' => ['Example.com', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier with a scheme' => ['https://example.com', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier with a port' => ['example.com:443', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier with a trailing dot' => ['example.com.', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier with a dash at the end of a label' => ['example-.com', ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier with a new line' => ["example.com\n", ['https://example.com'], 300, 'host in lower case'];
        yield 'an identifier of 254 characters' => [str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 62), ['https://example.com'], 300, 'host in lower case'];
        yield 'a label of 64 characters' => [str_repeat('a', 64).'.com', ['https://example.com'], 300, 'host in lower case'];
        yield 'no origin' => ['example.com', [], 300, 'at least one origin'];
        yield 'an origin with something before the scheme' => ['example.com', ['xhttps://example.com'], 300, 'scheme, a host'];
        yield 'an origin with a path' => ['example.com', ['https://example.com/'], 300, 'scheme, a host'];
        yield 'an origin with a new line' => ['example.com', ["https://example.com\n"], 300, 'scheme, a host'];
        yield 'an origin with another scheme' => ['example.com', ['ftp://example.com'], 300, 'scheme, a host'];
        yield 'an origin with a port of zero' => ['example.com', ['https://example.com:0'], 300, 'scheme, a host'];
        yield 'an origin with a port too big' => ['example.com', ['https://example.com:65536'], 300, 'scheme, a host'];
        yield 'an origin in capitals' => ['example.com', ['https://Example.com'], 300, 'scheme, a host'];
        yield 'plain HTTP' => ['example.com', ['http://example.com'], 300, 'HTTP on localhost'];
        yield 'an origin on another site' => ['example.com', ['https://example.com', 'https://evil.example'], 300, 'not on the relying party'];
        yield 'an origin that only ends like the site' => ['example.com', ['https://badexample.com'], 300, 'not on the relying party'];
        yield 'an origin above the identifier' => ['app.example.com', ['https://example.com'], 300, 'not on the relying party'];
        yield 'a timeout too short' => ['example.com', ['https://example.com'], 29, '30 to 600'];
        yield 'a timeout too long' => ['example.com', ['https://example.com'], 601, '30 to 600'];
    }

    /**
     * @param array<mixed> $origins
     */
    #[DataProvider('badParties')]
    public function testARelyingPartyIsCheckedWhenItIsBuilt(string $id, array $origins, int $timeout, string $why): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($why);

        /** @phpstan-ignore argument.type */
        new RelyingParty($id, $origins, $timeout);
    }

    public function testTheLongestIdentifierIsAccepted(): void
    {
        $id = str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61);

        self::assertSame(253, \strlen($id));
        self::assertSame($id, new RelyingParty($id, ['https://'.$id])->id);
    }

    public function testTheDigestOfAnActionIgnoresTheOrderOfItsParameters(): void
    {
        $action = new SensitiveAction('site.delete', ['site' => 42, 'owner' => 'ada'], 300);

        self::assertSame(32, \strlen($action->digest()));
        self::assertSame($action->digest(), new SensitiveAction('site.delete', ['owner' => 'ada', 'site' => 42])->digest());
        self::assertSame(hash('sha256', "phil/webauthn-step-up\x00site.delete\x00{\"owner\":\"ada\",\"site\":42}", true), $action->digest());
        self::assertNotSame($action->digest(), new SensitiveAction('site.delete', ['owner' => 'ada', 'site' => '42'])->digest());
        self::assertNotSame($action->digest(), new SensitiveAction('site.archive', ['owner' => 'ada', 'site' => 42])->digest());
        self::assertSame(hash('sha256', "phil/webauthn-step-up\x00a\x00{\"b\":true,\"n\":null,\"u\":\"/é\",\"x\":1.0}", true), new SensitiveAction('a', ['x' => 1.0, 'u' => '/é', 'n' => null, 'b' => true])->digest());
        self::assertSame('[]', json_encode(new SensitiveAction('a')->parameters));
    }

    public function testFreshnessFollowsTheMaxAgeOfTheAction(): void
    {
        $once = new SensitiveAction('account.delete');
        $fresh = new SensitiveAction('email.change', [], 300);

        self::assertSame(0, $once->maxAge);
        self::assertTrue($once->isFresh(1000, 1000));
        self::assertTrue($once->isFresh(1000, 1000 + SensitiveAction::ONCE_WINDOW));
        self::assertFalse($once->isFresh(1000, 1001 + SensitiveAction::ONCE_WINDOW));
        self::assertFalse($once->isFresh(1000, 999));
        self::assertTrue($fresh->isFresh(1000, 1300));
        self::assertFalse($fresh->isFresh(1000, 1301));
        self::assertTrue(new SensitiveAction('a', [], SensitiveAction::MAX_AGE)->isFresh(0, SensitiveAction::MAX_AGE));
    }

    /**
     * @return iterable<string, array{string, array<mixed>, int}>
     */
    public static function badActions(): iterable
    {
        yield 'an empty name' => ['', [], 0];
        yield 'a name in capitals' => ['Site.delete', [], 0];
        yield 'a name that starts with a dot' => ['.delete', [], 0];
        yield 'a name with a space' => ['site delete', [], 0];
        yield 'a name with a new line' => ["site.delete\n", [], 0];
        yield 'a name of 129 characters' => [str_repeat('a', 129), [], 0];
        yield 'a parameter without name' => ['a', [42], 0];
        yield 'a parameter named by digits, which PHP makes an integer key' => ['a', ['9' => 2], 0];
        yield 'a parameter that is a list' => ['a', ['ids' => [1, 2]], 0];
        yield 'a parameter that is an object' => ['a', ['at' => new stdClass()], 0];
        yield 'a parameter that is not a number' => ['a', ['x' => \NAN], 0];
        yield 'a parameter that is infinite' => ['a', ['x' => \INF], 0];
        yield 'a negative freshness' => ['a', [], -1];
        yield 'a freshness over a day' => ['a', [], SensitiveAction::MAX_AGE + 1];
    }

    /**
     * @param array<mixed> $parameters
     */
    #[DataProvider('badActions')]
    public function testAnActionIsCheckedWhenItIsBuilt(string $name, array $parameters, int $maxAge): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SensitiveAction($name, $parameters, $maxAge);
    }

    public function testTheLongestActionNameIsAccepted(): void
    {
        self::assertSame(128, \strlen(new SensitiveAction(str_repeat('a', 128))->name));
        self::assertSame('0_a-b.c', new SensitiveAction('0_a-b.c')->name);
    }

    public function testAStoredCredentialLeavesNoValueOutInSilence(): void
    {
        $constructor = new ReflectionClass(StoredCredential::class)->getConstructor();

        self::assertNotNull($constructor);
        self::assertSame(['id', 'publicKey', 'signCount', 'userHandle', 'backupEligible'], array_column($constructor->getParameters(), 'name'));
        self::assertSame(5, $constructor->getNumberOfRequiredParameters());
    }

    public function testAStoredCredentialIsCheckedWhenItIsBuilt(): void
    {
        $key = PublicKey::fromCose(new Authenticator()->cose());
        $credential = new StoredCredential(str_repeat('i', StoredCredential::MAX_ID), $key, 0xFFFFFFFF, 'handle', true);

        self::assertSame(0xFFFFFFFF, $credential->signCount);
        self::assertSame('handle', $credential->userHandle);
        self::assertSame($key, $credential->publicKey);
        self::assertTrue($credential->backupEligible);
        self::assertSame(0, new StoredCredential('i', $key, 0, null, null)->signCount);

        foreach ([['', 0], [str_repeat('i', 1024), 0], ['i', -1], ['i', 0x100000000]] as [$id, $count]) {
            try {
                new StoredCredential($id, $key, $count, null, null);
                self::fail('The credential was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
