<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Infrastructure;

use Phil\Spaces\SpaceRef;
use Phil\SpacesBundle\Infrastructure\Twig\SpacesExtension;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;
use Twig\Extension\AttributeExtension;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(SpacesExtension::class)]
final class TwigTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->world->twig->addExtension(new AttributeExtension(SpacesExtension::class));
        $this->world->twig->addRuntimeLoader(new FactoryRuntimeLoader([SpacesExtension::class => fn (): SpacesExtension => new SpacesExtension($this->world->spaces)]));
    }

    public function testASpaceIsNamedByTextNumberOrUuid(): void
    {
        $uuid = Uuid::fromString('0197a000-0000-7000-8000-000000000001');
        $template = $this->world->twig->createTemplate("{% set space = space_ref('group', id) %}{{ space.kind }} {{ space.id }}");

        self::assertSame(['group chess', 'group 7', 'group '.$uuid], [$template->render(['id' => 'chess']), $template->render(['id' => 7]), $template->render(['id' => $uuid])]);
        self::assertEquals(new SpaceRef('group', 'chess'), new SpacesExtension($this->world->spaces)->ref('group', 'chess'));
    }

    public function testTheViewOfASpace(): void
    {
        $this->world->spaces->enable($this->world->chess, 'forum', ['posts_per_page' => 50]);
        $template = $this->world->twig->createTemplate("{% set view = space_view('group', id) %}{{ view.isActive('forum') ? 'on' : 'off' }} {{ view.setting('forum', 'posts_per_page') }}");

        self::assertSame(['on 50', 'off 20'], [$template->render(['id' => 'chess']), $template->render(['id' => 'go'])]);
    }

    public function testTheTabs(): void
    {
        $include = "{{ include('@PhilSpaces/tabs.html.twig', {view: space_view('group', 'chess')%s}) }}";
        $render = fn (string $more): Crawler => new Crawler($this->world->twig->createTemplate(\sprintf($include, $more))->render());
        self::assertSame('', trim($this->world->twig->createTemplate(\sprintf($include, ''))->render()));

        $this->world->spaces->enable($this->world->chess, 'forum');
        $this->world->spaces->enable($this->world->chess, 'calendar');

        $nav = $render(", parameters: {slug: 'chess'}, current: 'calendar', domain: 'modules'")->filter('nav');
        self::assertSame('Sections of this space', $nav->attr('aria-label'));
        self::assertSame([['/clubs/chess/club_forum', 'Forum <i>', null], ['/clubs/chess/club_calendar', 'Calendar', 'page']], $nav->filter('a')->each(static fn (Crawler $tab): array => [$tab->attr('href'), $tab->text(), $tab->attr('aria-current')]));
        self::assertSame(['Forum <i>', 'module.calendar'], $render(", parameters: {slug: 'chess'}")->filter('a')->each(static fn (Crawler $tab): string => $tab->text()));
        self::assertCount(0, $render(", parameters: {slug: 'chess'}")->filter('[aria-current]'));
    }
}
