<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Application;

use Phil\ActivitypubBundle\Application\WebFinger;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebFinger::class)]
final class WebFingerTest extends TestCase
{
    public function testAnActorOfTheSiteIsFound(): void
    {
        self::assertSame([
            'subject' => 'acct:alice@example.com',
            'aliases' => [Federation::LOCAL],
            'links' => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => Federation::LOCAL]],
        ], $this->webFinger()->resolve('acct:alice@Example.com'));
    }

    public function testTheHostsAreComparedWithoutCase(): void
    {
        self::assertNotNull(new WebFinger(new Actors(Federation::local()), ['EXAMPLE.com'])->resolve('acct:alice@example.com'));
    }

    public function testAnotherHostIsNotAnswered(): void
    {
        self::assertNull($this->webFinger()->resolve('acct:alice@remote.example'));
    }

    public function testAnUnknownActorIsNotFound(): void
    {
        self::assertNull($this->webFinger()->resolve('acct:bob@example.com'));
    }

    public function testWhatIsNotAHandleIsNotFound(): void
    {
        self::assertNull($this->webFinger()->resolve(Federation::LOCAL));
    }

    private function webFinger(): WebFinger
    {
        return new WebFinger(new Actors(Federation::local()), ['example.com', 'www.example.com']);
    }
}
