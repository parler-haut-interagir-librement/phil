<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\Indexnow\Submission;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Submission::class)]
final class SubmissionTest extends TestCase
{
    public function testTheBodyNamesTheFieldsOfTheProtocolAndEachAddressOnce(): void
    {
        $submission = new Submission(new Site('example.org', new Key('abcdefgh')), [
            Url::fromString('https://example.org/a'),
            Url::fromString('https://EXAMPLE.org/b'),
            Url::fromString('https://example.org/a'),
        ]);

        self::assertSame(['https://example.org/a', 'https://example.org/b'], $submission->urls);
        self::assertSame([
            'host' => 'example.org',
            'key' => 'abcdefgh',
            'urlList' => ['https://example.org/a', 'https://example.org/b'],
        ], $submission->toArray());
    }

    public function testTheAddressesAreAListInTheOrderFirstGiven(): void
    {
        $submission = new Submission(new Site('example.org', new Key('abcdefgh')), [
            'first' => Url::fromString('https://example.org/a'),
            'again' => Url::fromString('https://example.org/a'),
            'then' => Url::fromString('https://example.org/b'),
        ]);

        self::assertSame(['https://example.org/a', 'https://example.org/b'], $submission->urls);
    }

    public function testTheBodyNamesTheKeyLocationWhenTheFileIsNotAtTheRoot(): void
    {
        $submission = new Submission(
            new Site('example.org', new Key('abcdefgh', Url::fromString('https://example.org/fr/abcdefgh.txt'))),
            [Url::fromString('https://example.org/fr/a')],
        );

        self::assertSame([
            'host' => 'example.org',
            'key' => 'abcdefgh',
            'keyLocation' => 'https://example.org/fr/abcdefgh.txt',
            'urlList' => ['https://example.org/fr/a'],
        ], $submission->toArray());
    }

    public function testAnEmptySubmissionIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('A submission holds 1 to 10000 addresses; this one holds 0.');

        new Submission(new Site('example.org', new Key('abcdefgh')), []);
    }

    public function testTenThousandAddressesAreTakenAndOneMoreIsRefused(): void
    {
        $site = new Site('example.org', new Key('abcdefgh'));
        $urls = [];

        for ($i = 0; $i < Submission::MAX_URLS; ++$i) {
            $urls[] = Url::fromString('https://example.org/p/'.$i);
        }

        self::assertCount(10_000, new Submission($site, $urls)->urls);

        $urls[] = Url::fromString('https://example.org/p/one-more');

        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('A submission holds 1 to 10000 addresses; this one holds 10001.');

        new Submission($site, $urls);
    }

    public function testAnAddressOfAnotherHostIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('https://www.example.org/a is not an address of example.org that its key vouches for.');

        new Submission(new Site('example.org', new Key('abcdefgh')), [Url::fromString('https://www.example.org/a')]);
    }

    public function testAnAddressOutOfTheKeysFolderIsRefused(): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('https://example.org/en/a is not an address of example.org that its key vouches for.');

        new Submission(
            new Site('example.org', new Key('abcdefgh', Url::fromString('https://example.org/fr/abcdefgh.txt'))),
            [Url::fromString('https://example.org/en/a')],
        );
    }
}
