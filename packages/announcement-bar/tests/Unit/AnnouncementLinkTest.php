<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar\Tests\Unit;

use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Exception\InvalidAnnouncement;
use Phil\Url\Exception\UrlException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AnnouncementLink::class)]
#[CoversClass(InvalidAnnouncement::class)]
final class AnnouncementLinkTest extends TestCase
{
    public function testAPathOfTheSite(): void
    {
        $link = new AnnouncementLink('/news/new-hours?from=bar#today', ' See the new hours ');

        self::assertSame('/news/new-hours?from=bar#today', $link->target);
        self::assertSame('See the new hours', $link->label);
        self::assertFalse($link->external);
    }

    public function testAnAbsoluteAddressIsNormalised(): void
    {
        $link = new AnnouncementLink('HTTPS://Example.ORG:443/notice', 'Read the notice');

        self::assertSame('https://example.org/notice', $link->target);
        self::assertTrue($link->external);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRefusedTargets(): iterable
    {
        yield 'a script' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,hi'];
        yield 'protocol-relative' => ['//evil.example/'];
        yield 'a backslash after the slash' => ['/\\evil.example/'];
        yield 'relative' => ['news'];
        yield 'empty' => [''];
        yield 'mail' => ['mailto:info@example.org'];
    }

    #[DataProvider('provideRefusedTargets')]
    public function testRefusedTargets(string $target): void
    {
        try {
            new AnnouncementLink($target, 'Go');
            self::fail('The target is refused.');
        } catch (InvalidAnnouncement $invalidAnnouncement) {
            self::assertSame('The link goes to a path of the site, from "/", or to an http or https address.', $invalidAnnouncement->getMessage());
            self::assertInstanceOf(UrlException::class, $invalidAnnouncement->getPrevious());
        }
    }

    public function testAPathWithABackslashIsRefused(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The path of a link holds no backslash.'));

        new AnnouncementLink('/news\\today', 'Go');
    }

    public function testAPathWithASpaceIsRefused(): void
    {
        $this->expectExceptionObject(InvalidAnnouncement::because('The link path is 1 to 2048 visible ASCII characters, without spaces.'));

        new AnnouncementLink('/my news', 'Go');
    }

    public function testThePathLengthLimit(): void
    {
        $path = '/'.str_repeat('a', AnnouncementLink::MAX_PATH_LENGTH - 1);

        self::assertSame($path, new AnnouncementLink($path, 'Go')->target);

        $this->expectException(InvalidAnnouncement::class);

        new AnnouncementLink($path.'a', 'Go');
    }

    public function testTheLabelIsChecked(): void
    {
        self::assertSame(str_repeat('é', 80), new AnnouncementLink('/', str_repeat('é', 80))->label);

        $this->expectExceptionObject(InvalidAnnouncement::because('The link label is UTF-8 text of 1 to 80 characters.'));

        new AnnouncementLink('/', str_repeat('é', 81));
    }
}
