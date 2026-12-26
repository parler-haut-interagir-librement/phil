<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\Signature\DoubleKnock;
use Phil\ActivitypubBundle\Application\Signature\FetchSigner;
use Phil\ActivitypubBundle\Application\Signature\HttpSigner;
use Phil\ActivitypubBundle\Domain\SignatureVersion;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySignatureVersionStore;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DoubleKnock::class)]
#[CoversClass(FetchSigner::class)]
#[CoversClass(HttpSigner::class)]
#[CoversClass(SignatureVersion::class)]
final class DoubleKnockTest extends TestCase
{
    private const SignatureVersion NEW = SignatureVersion::Rfc9421;

    private const SignatureVersion OLD = SignatureVersion::Cavage;

    /**
     * @return iterable<string, array{?SignatureVersion, list<int>, list<SignatureVersion>, ?SignatureVersion}>
     */
    public static function knocks(): iterable
    {
        yield 'accepted at once' => [null, [202], [self::NEW], self::NEW];
        yield 'the lowest success' => [null, [200], [self::NEW], self::NEW];
        yield 'the highest success' => [null, [299], [self::NEW], self::NEW];
        yield 'a redirect teaches nothing' => [null, [300], [self::NEW], null];
        yield 'nor an informational answer' => [null, [199], [self::NEW], null];
        yield 'refused by 401, then accepted' => [null, [401, 202], [self::NEW, self::OLD], self::OLD];
        yield 'refused by 400, then accepted' => [null, [400, 202], [self::NEW, self::OLD], self::OLD];
        yield 'refused by 403, then accepted' => [null, [403, 202], [self::NEW, self::OLD], self::OLD];
        yield 'broken by the first, then accepted' => [null, [500, 202], [self::NEW, self::OLD], self::OLD];
        yield 'refused twice' => [null, [401, 401], [self::NEW, self::OLD], null];
        yield 'not a refusal of the signature' => [null, [404], [self::NEW], null];
        yield 'a server overloaded' => [null, [503], [self::NEW], null];
        yield 'the choice kept' => [self::OLD, [202], [self::OLD], self::OLD];
        yield 'a known server broken' => [self::OLD, [500], [self::OLD], self::OLD];
        yield 'a server that dropped the draft' => [self::OLD, [401, 202], [self::OLD, self::NEW], self::NEW];
        yield 'a server gone back' => [self::NEW, [401, 202], [self::NEW, self::OLD], self::OLD];
        yield 'a known server that refuses both' => [self::NEW, [401, 403], [self::NEW, self::OLD], self::NEW];
    }

    /**
     * @param list<int>              $answers
     * @param list<SignatureVersion> $expected
     */
    #[DataProvider('knocks')]
    public function testAServerIsKnockedAt(?SignatureVersion $known, array $answers, array $expected, ?SignatureVersion $kept): void
    {
        $versions = new InMemorySignatureVersionStore();

        if ($known instanceof SignatureVersion) {
            $versions->save('remote.example', $known);
        }

        $sent = [];
        $status = Federation::knock($versions)->send(Federation::local(), 'POST', Address::of('https://remote.example/inbox'), '{}', static function (array $headers) use (&$sent, $answers): int {
            $sent[] = isset($headers['Signature-Input']) ? self::NEW : self::OLD;

            return $answers[\count($sent) - 1];
        });

        self::assertSame($expected, $sent);
        self::assertSame($answers[\count($answers) - 1], $status);
        self::assertSame($kept, $versions->find('remote.example'));
    }

    public function testTheOlderSignatureIsWhole(): void
    {
        $versions = new InMemorySignatureVersionStore();
        $versions->save('remote.example', self::OLD);

        $url = Address::of('https://remote.example/inbox');
        $sent = [];
        Federation::knock($versions)->send(Federation::local(), 'POST', $url, '{}', static function (array $headers) use (&$sent): int {
            $sent = $headers;

            return 202;
        });

        self::assertSame(new HttpSigner()->sign(Federation::local(), 'POST', $url, '{}', Federation::at()), $sent);
    }

    public function testAReadingIsSignedByItsActor(): void
    {
        $sent = [];
        $status = new FetchSigner(new Actors(Federation::local()), Federation::knock(), 'alice')->get(Address::of(Federation::REMOTE), static function (array $headers) use (&$sent): int {
            $sent = $headers;

            return 200;
        });

        self::assertSame(200, $status);
        self::assertStringStartsWith('sig1=("@method" "@target-uri");', $sent['Signature-Input'] ?? '');
        self::assertStringContainsString('keyid="'.Federation::LOCAL.'#main-key"', $sent['Signature-Input'] ?? '');
    }

    public function testAReaderThatDoesNotExistIsAMistakeOfTheConfiguration(): void
    {
        $this->expectExceptionObject(new RuntimeException('"phil_activitypub.fetch_actor" names "bob", an actor LocalActors does not return.'));

        new FetchSigner(new Actors(Federation::local()), Federation::knock(), 'bob')->get(Address::of(Federation::REMOTE), static fn (): int => 200);
    }
}
