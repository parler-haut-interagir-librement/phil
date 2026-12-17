<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Infrastructure\Policy\OpenWikiPolicy;
use Phil\WikiBundle\Infrastructure\Routing\RouterPageUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(OpenWikiPolicy::class)]
#[CoversClass(RouterPageUrls::class)]
final class DefaultsTest extends TestCase
{
    public function testTheOpenPolicy(): void
    {
        $policy = new OpenWikiPolicy(['mod']);
        $answers = static fn (?string $member): array => array_map(static fn (WikiAction $action): bool => $policy->allows($action, $member, 'w'), WikiAction::cases());

        self::assertSame([true, false, false, false, false, false, false, false], $answers(null));
        self::assertSame([true, true, true, false, false, false, false, false], $answers('alice'));
        self::assertSame([true, true, true, true, true, true, true, true], $answers('mod'));
        self::assertFalse(new OpenWikiPolicy()->allows(WikiAction::Move, 'mod', 'w'));
    }

    public function testTheAddressesFromTheRoutes(): void
    {
        $routes = new RouteCollection();
        $routes->add('page', new Route('/wiki/{wiki}/{slug}'));
        $routes->add('create', new Route('/wiki/{wiki}/new'));

        $urls = new RouterPageUrls(new UrlGenerator($routes, new RequestContext()), 'page', 'create');

        self::assertSame('/wiki/course-1/algebra', $urls->page('course-1', 'algebra'));
        self::assertSame('/wiki/course-1/algebra#Proof%20one', $urls->page('course-1', 'algebra', 'Proof one'));
        self::assertSame('/wiki/course-1/new?title=R%26D', $urls->create('course-1', 'R&D'));
    }
}
