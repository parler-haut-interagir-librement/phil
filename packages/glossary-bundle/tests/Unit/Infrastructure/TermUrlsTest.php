<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Infrastructure;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Infrastructure\Routing\NoTermUrls;
use Phil\GlossaryBundle\Infrastructure\Routing\RouteTermUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteTermUrls::class)]
#[CoversClass(NoTermUrls::class)]
final class TermUrlsTest extends TestCase
{
    private function generator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('glossary', new Route('/glossary'));
        $routes->add('localized', new Route('/{_locale}/glossary'));
        $routes->add('both', new Route('/{_locale}/{glossary}/terms'));

        return new UrlGenerator($routes, new RequestContext(host: 'example.com', scheme: 'https'));
    }

    public function testTheRouteWithTheSlugAsFragment(): void
    {
        $entry = GlossaryEntry::create(null, 'ISBN-13', 'Digits.');
        $scope = GlossaryScope::of('rules', 'fr_CA');

        self::assertSame('/glossary#isbn-13', new RouteTermUrls($this->generator(), 'glossary')->url($entry, $scope));
        self::assertSame('/fr_CA/glossary#isbn-13', new RouteTermUrls($this->generator(), 'localized', '_locale')->url($entry, $scope));
        self::assertSame('/fr_CA/rules/terms#isbn-13', new RouteTermUrls($this->generator(), 'both', '_locale', 'glossary')->url($entry, $scope));
        self::assertSame('/glossary?g=rules#isbn-13', new RouteTermUrls($this->generator(), 'glossary', glossaryParameter: 'g')->url($entry, $scope));
        self::assertSame('https://example.com/glossary#isbn-13', new RouteTermUrls($this->generator(), 'glossary', referenceType: UrlGeneratorInterface::ABSOLUTE_URL)->url($entry, $scope));
    }

    public function testNoPageNoAddress(): void
    {
        self::assertNull(new NoTermUrls()->url(GlossaryEntry::create(null, 'ISBN', 'Id.'), GlossaryScope::of('default', 'fr')));
    }
}
