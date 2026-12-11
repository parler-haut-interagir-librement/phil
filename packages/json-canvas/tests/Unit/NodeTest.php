<?php

declare(strict_types=1);

namespace Phil\JsonCanvas\Tests\Unit;

use Closure;
use Phil\JsonCanvas\BackgroundStyle;
use Phil\JsonCanvas\Color;
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\Extensions;
use Phil\JsonCanvas\Node\FileNode;
use Phil\JsonCanvas\Node\GroupNode;
use Phil\JsonCanvas\Node\LinkNode;
use Phil\JsonCanvas\Node\Node;
use Phil\JsonCanvas\Node\TextNode;
use Phil\JsonCanvas\Node\UnknownNode;
use Phil\JsonCanvas\PresetColor;
use Phil\JsonCanvas\Rectangle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Node::class)]
#[CoversClass(TextNode::class)]
#[CoversClass(FileNode::class)]
#[CoversClass(LinkNode::class)]
#[CoversClass(GroupNode::class)]
#[CoversClass(UnknownNode::class)]
#[CoversClass(Extensions::class)]
#[CoversClass(InvalidCanvas::class)]
final class NodeTest extends TestCase
{
    private Rectangle $box;

    protected function setUp(): void
    {
        $this->box = new Rectangle(1, 2, 3, 4);
    }

    public function testATextNodeIsWrittenInTheOrderOfTheFormat(): void
    {
        $node = new TextNode('t', $this->box, '**Bold**', Color::preset(PresetColor::Green), ['app:x' => 1]);

        self::assertSame('text', $node->type());
        self::assertSame(
            ['id' => 't', 'type' => 'text', 'text' => '**Bold**', 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4, 'color' => '4', 'app:x' => 1],
            $node->toArray(),
        );
        self::assertSame('Plain', $node->withText('Plain')->text);
    }

    public function testAFileNodeKeepsItsSubpath(): void
    {
        $node = new FileNode('f', $this->box, 'notes/plot.md', '#Act 1');

        self::assertSame('file', $node->type());
        self::assertSame(
            ['id' => 'f', 'type' => 'file', 'file' => 'notes/plot.md', 'subpath' => '#Act 1', 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4],
            $node->toArray(),
        );
        self::assertSame(['id' => 'f', 'type' => 'file', 'file' => 'a.png'], \array_slice(new FileNode('f', $this->box, 'a.png')->toArray(), 0, 3));
    }

    public function testAFileNodeNeedsAPath(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at file: the path is never empty.');

        new FileNode('f', $this->box, '');
    }

    public function testASubpathStartsWithAHash(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at subpath: a subpath starts with "#".');

        new FileNode('f', $this->box, 'a.md', 'Act 1');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function paths(): iterable
    {
        yield 'a relative path' => ['maps/city.png', true];
        yield 'dots in a name' => ['maps/..city../a..b.png', true];
        yield 'a dot segment' => ['./maps/city.png', true];
        yield 'an absolute path' => ['/etc/passwd', false];
        yield 'a Windows absolute path' => ['\\server\share', false];
        yield 'a drive' => ['C:/Windows/win.ini', false];
        yield 'a scheme' => ['file:///etc/passwd', false];
        yield 'a scheme with a plus' => ['git+ssh://host/x', false];
        yield 'a parent segment' => ['maps/../../secret', false];
        yield 'a leading parent segment' => ['../secret', false];
        yield 'a trailing parent segment' => ['maps/..', false];
        yield 'only a parent segment' => ['..', false];
        yield 'a Windows parent segment' => ['maps\\..\\secret', false];
        yield 'a NUL byte' => ["a.png\x00.md", false];
        yield 'a colon after a slash' => ['maps/a:b.png', true];
    }

    #[DataProvider('paths')]
    public function testAPathIsConfinedWhenItStaysInItsFolder(string $path, bool $confined): void
    {
        self::assertSame($confined, new FileNode('f', $this->box, $path)->hasConfinedPath());
    }

    public function testALinkNodeKeepsItsAddress(): void
    {
        $node = new LinkNode('l', $this->box, 'https://jsoncanvas.org/');

        self::assertSame('link', $node->type());
        self::assertSame(['id' => 'l', 'type' => 'link', 'url' => 'https://jsoncanvas.org/', 'x' => 1], \array_slice($node->toArray(), 0, 4));
    }

    public function testALinkNodeNeedsAnAddress(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at url: the address is never empty.');

        new LinkNode('l', $this->box, '');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'https' => ['https://example.org/a?b#c', true];
        yield 'http in capitals' => ['HTTP://EXAMPLE.ORG', true];
        yield 'javascript' => ['javascript:alert(1)', false];
        yield 'data' => ['data:text/html,x', false];
        yield 'no host' => ['https:///path', false];
        yield 'relative to the scheme' => ['//example.org', false];
        yield 'a leading space' => [' https://example.org', false];
        yield 'https hidden later' => ['javascript:x//https://example.org', false];
    }

    #[DataProvider('addresses')]
    public function testOnlyAWebAddressIsSafeToFollow(string $url, bool $web): void
    {
        self::assertSame($web, new LinkNode('l', $this->box, $url)->isWebAddress());
    }

    public function testAGroupLeavesOutWhatItLacks(): void
    {
        self::assertSame(
            ['id' => 'g', 'type' => 'group', 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4],
            new GroupNode('g', $this->box)->toArray(),
        );

        $group = new GroupNode('g', $this->box, 'Act 1', 'img/bg.png', BackgroundStyle::Repeat);

        self::assertSame('group', $group->type());
        self::assertSame(
            ['id' => 'g', 'type' => 'group', 'label' => 'Act 1', 'background' => 'img/bg.png', 'backgroundStyle' => 'repeat', 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4],
            $group->toArray(),
        );
        self::assertSame(['label' => ''], array_intersect_key($group->withLabel('')->toArray(), ['label' => true]));
        self::assertNull($group->withLabel(null)->label);
    }

    public function testAGroupBackgroundIsNeverEmpty(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at background: the path is never empty.');

        new GroupNode('g', $this->box, background: '');
    }

    public function testAnUnknownNodeKeepsItsTypeAndFields(): void
    {
        $node = new UnknownNode('sticker', 's', $this->box, null, ['emoji' => '🎲']);

        self::assertSame('sticker', $node->type());
        self::assertSame(['id' => 's', 'type' => 'sticker', 'x' => 1, 'y' => 2, 'width' => 3, 'height' => 4, 'emoji' => '🎲'], $node->toArray());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function knownTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['text'];
        yield 'file' => ['file'];
        yield 'link' => ['link'];
        yield 'group' => ['group'];
    }

    #[DataProvider('knownTypes')]
    public function testAnUnknownNodeHasATypeTheFormatLacks(string $type): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs(\sprintf('The canvas is invalid at type: "%s" is not the type of an unknown node.', $type));

        new UnknownNode($type, 's', $this->box);
    }

    public function testAnIdIsNeverEmpty(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at id: an id is never empty.');

        new TextNode('', $this->box, 'x');
    }

    /**
     * @return iterable<string, array{string, Closure(Rectangle, array<string, int>): Node}>
     */
    public static function clashingExtensions(): iterable
    {
        yield 'a common field' => ['color', static fn (Rectangle $box, array $extra): Node => new TextNode('t', $box, 'x', extra: $extra)];
        yield 'the field of a type' => ['subpath', static fn (Rectangle $box, array $extra): Node => new FileNode('f', $box, 'x', extra: $extra)];
        yield 'a field of a group' => ['backgroundStyle', static fn (Rectangle $box, array $extra): Node => new GroupNode('g', $box, extra: $extra)];
        yield 'the address of a link' => ['url', static fn (Rectangle $box, array $extra): Node => new LinkNode('l', $box, 'x', extra: $extra)];
        yield 'the text of a text node' => ['text', static fn (Rectangle $box, array $extra): Node => new TextNode('t', $box, 'x', extra: $extra)];
        yield 'the path of a file' => ['file', static fn (Rectangle $box, array $extra): Node => new FileNode('f', $box, 'x', extra: $extra)];
        yield 'the label of a group' => ['label', static fn (Rectangle $box, array $extra): Node => new GroupNode('g', $box, extra: $extra)];
        yield 'the background of a group' => ['background', static fn (Rectangle $box, array $extra): Node => new GroupNode('g', $box, extra: $extra)];
        yield 'the type of an unknown node' => ['type', static fn (Rectangle $box, array $extra): Node => new UnknownNode('u', 'u', $box, extra: $extra)];
    }

    /**
     * @param Closure(Rectangle, array<string, int>): Node $build
     */
    #[DataProvider('clashingExtensions')]
    public function testAnExtensionCannotTakeTheNameOfAField(string $field, Closure $build): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs(\sprintf('The canvas is invalid at %s: a field of the format is not an extension.', $field));

        $build($this->box, [$field => 1]);
    }

    public function testATextNodeMayCarryTheFieldOfAnotherType(): void
    {
        self::assertSame(['file' => 'x'], new TextNode('t', $this->box, 'x', extra: ['file' => 'x'])->extra);
    }

    public function testItsBoxColorAndExtensionsChange(): void
    {
        $node = new TextNode('t', $this->box, 'x', extra: [3 => 'kept'])
            ->movedBy(10, -10)
            ->withColor(Color::fromString('#abcdef'))
            ->withExtra('app:folded', true)
            ->withExtra('app:gone', 1)
            ->withoutExtra('app:gone')
            ->withoutExtra('app:never');

        self::assertInstanceOf(TextNode::class, $node);
        self::assertEquals(new Rectangle(11, -8, 3, 4), $node->box);
        self::assertSame('#abcdef', $node->color?->value);
        self::assertSame([3 => 'kept', 'app:folded' => true], $node->extra);
        self::assertEquals(new Rectangle(0, 0, 9, 9), $node->withBox(new Rectangle(0, 0, 9, 9))->box);
        self::assertNull($node->withColor(null)->color);
    }

    public function testAnExtensionAddedByTheApplicationHasAPrefix(): void
    {
        $this->expectException(InvalidCanvas::class);
        $this->expectExceptionMessageIs('The canvas is invalid at folded: an extension field is named with a prefix, such as "mind-map:folded".');

        new TextNode('t', $this->box, 'x')->withExtra('folded', true);
    }
}
