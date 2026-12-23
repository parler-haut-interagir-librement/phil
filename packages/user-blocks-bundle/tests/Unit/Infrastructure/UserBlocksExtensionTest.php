<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use Phil\UserBlocks\Content;
use Phil\UserBlocks\Context;
use Phil\UserBlocks\FilterAction;
use Phil\UserBlocks\FilterDefinition;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\Keyword;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocks\UserBlocks;
use Phil\UserBlocksBundle\Infrastructure\Twig\UserBlocksExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(UserBlocksExtension::class)]
final class UserBlocksExtensionTest extends TestCase
{
    private UserBlocks $blocks;

    private UserBlocksExtension $extension;

    protected function setUp(): void
    {
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), new MockClock('2026-12-21 10:00:00'));
        $this->extension = new UserBlocksExtension($this->blocks);
    }

    public function testATemplateNoLongerOffersToReactOnAMessageSentBeforeTheBlock(): void
    {
        // Lemmy CVE-2026-54741: a member blocked kept acting on the messages they sent before the block.
        self::assertSame('reply react', $this->render("{{ user_blocks_can_interact('member-2', 'member-1', 'reply') ? 'reply' }} {{ user_blocks_can_interact('member-2', 'member-1', 'reaction') ? 'react' }}"));

        $this->blocks->block('member-1', 'member-2');

        self::assertSame(' ', $this->render("{{ user_blocks_can_interact('member-2', 'member-1', 'reply') ? 'reply' }} {{ user_blocks_can_interact('member-2', 'member-1', 'reaction') ? 'react' }}"));
        self::assertSame('no', $this->render("{{ user_blocks_can_interact('member-1', 'member-2', 'message') ? 'yes' : 'no' }}"));
    }

    public function testTheVerdictOfAPieceOfContent(): void
    {
        $this->blocks->addFilter('member-1', new FilterDefinition('Spoilers', [new Keyword('ending')], [Context::Feed], FilterAction::Hide));
        $this->blocks->restrict('member-1', Target::group('trolls'), RestrictionLevel::Mute);

        self::assertTrue($this->extension->verdict('member-1', new Content('member-2', 'The ending!'), 'feed')->isHidden());
        self::assertTrue($this->extension->verdict('member-1', new Content('member-2', 'The ending!'), 'discussion')->isShown());
        self::assertSame('hide', $this->render("{{ user_blocks_verdict('member-1', content, 'feed').visibility.value }}", ['content' => new Content('member-2', 'The ending!')]));
    }

    public function testTheFilterOfAViewerIsCompiledOncePerRequest(): void
    {
        $content = new Content('member-2', 'hello');

        self::assertTrue($this->extension->verdict('member-1', $content, 'feed')->isShown());
        $this->blocks->ignore('member-1', 'member-2');
        self::assertTrue($this->extension->verdict('member-1', $content, 'feed')->isShown());
        self::assertTrue($this->extension->verdict('member-3', $content, 'feed')->isShown());

        $this->extension->reset();

        self::assertTrue($this->extension->verdict('member-1', $content, 'feed')->isHidden());
    }

    public function testTheMeasureAnOwnerHoldsOnAMember(): void
    {
        self::assertNull($this->extension->measure('member-1', 'member-2'));

        $this->blocks->mute('member-1', 'member-2');

        self::assertSame('mute', $this->render("{{ user_blocks_measure('member-1', 'member-2').level.value }}"));
        self::assertNull($this->extension->measure('member-2', 'member-1'));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context = []): string
    {
        $twig = new Environment(new ArrayLoader(['page' => $template]), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(UserBlocksExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([UserBlocksExtension::class => fn (): UserBlocksExtension => $this->extension]));

        return $twig->render('page', $context);
    }
}
