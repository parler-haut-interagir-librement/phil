<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Integration\Notifications;

use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\RoadmapBundle\Integration\Notifications\RoadmapItemSubjects;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RoadmapItemSubjects::class)]
final class RoadmapItemSubjectsTest extends TestCase
{
    public function testAnItemIsNamedByItsTitleAndLinkedToItsPageWhenTheRouteIsNamed(): void
    {
        $world = new World();
        $item = $world->item('Dark <mode>');
        $subject = new SubjectReference('phil_roadmap.item', $item->id());

        self::assertEquals(new ResolvedSubject('Dark <mode>'), new RoadmapItemSubjects($world->store)->resolve($subject, null));
        self::assertEquals(new ResolvedSubject('Dark <mode>'), new RoadmapItemSubjects($world->store, null, 'roadmap_item')->resolve($subject, 'fr'));
        self::assertEquals(new ResolvedSubject('Dark <mode>'), new RoadmapItemSubjects($world->store, $this->urls())->resolve($subject, null));
        self::assertEquals(new ResolvedSubject('Dark <mode>', 'https://example.org/roadmap/'.$item->id()), new RoadmapItemSubjects($world->store, $this->urls(), 'roadmap_item')->resolve($subject, null));
        self::assertEquals(new ResolvedSubject('Dark <mode>'), new RoadmapItemSubjects($world->store, $this->urls(), 'unknown')->resolve($subject, null), 'a route that does not exist gives no link');
    }

    public function testOtherSubjectsAndDeletedItemsAreLeftToOtherResolvers(): void
    {
        $world = new World();
        $item = $world->item();
        $subjects = new RoadmapItemSubjects($world->store);

        self::assertNull($subjects->resolve(new SubjectReference('phil_ideas.idea', $item->id()), null));
        self::assertNull($subjects->resolve(new SubjectReference('phil_roadmap.item', '01JKZZZZZZZZZZZZZZZZZZZZZZ'), null));
    }

    private function urls(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('roadmap_item', new Route('/roadmap/{id}'));

        return new UrlGenerator($routes, new RequestContext(host: 'example.org', scheme: 'https'));
    }
}
