<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\Tenants;

use Phil\ContentBundle\Application\Routing\RouteUpdater;
use Phil\ContentBundle\Domain\Exception\InvalidContent;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Doctrine\DoctrineRouteRepository;
use Phil\ContentBundle\Infrastructure\Doctrine\DoctrineSingleRootRepository;
use Phil\ContentBundle\Infrastructure\Tenancy\ScopedKinds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Two sites publish under the same addresses: each serves its own content, and never takes or hides the other's.
 */
#[CoversClass(ScopedKinds::class)]
#[CoversClass(RouteUpdater::class)]
#[CoversClass(DoctrineRouteRepository::class)]
#[CoversClass(DoctrineSingleRootRepository::class)]
final class SiteAddressesTest extends SitesTestCase
{
    #[TestWith(['test'])]
    #[TestWith(['unfiltered'])]
    public function testTwoSitesPublishTheSameSlug(string $environment): void
    {
        $this->bootOn($environment);

        $this->publish('acme', 'a-propos', 'Voici Acme.');
        $this->publish('globex', 'a-propos', 'Voici Globex.');

        self::assertStringContainsString('Voici Acme.', (string) $this->visit('acme', '/fr/a-propos')->getContent());
        self::assertStringContainsString('Voici Globex.', (string) $this->visit('globex', '/fr/a-propos')->getContent());
    }

    public function testASiteDoesNotServeTheAddressOfAnother(): void
    {
        $this->publish('acme', 'a-propos', 'Voici Acme.');

        self::assertSame(404, $this->visit('globex', '/fr/a-propos')->getStatusCode());
        self::assertSame(404, $this->visit('nobody', '/fr/a-propos')->getStatusCode(), 'No site is active.');
    }

    public function testARenameOnASiteRedirectsNothingOnAnother(): void
    {
        $acme = $this->publish('acme', 'a-propos', 'Voici Acme.');
        $this->publish('globex', 'a-propos', 'Voici Globex.');
        $this->on('acme', function () use ($acme): void {
            $this->contents()->edit($acme, 'fr', ['slug' => 'qui-sommes-nous']);
            $this->contents()->publish($acme, 'fr');
        });

        self::assertSame('/fr/qui-sommes-nous', $this->visit('acme', '/fr/a-propos')->headers->get('Location'));
        self::assertSame(200, $this->visit('globex', '/fr/a-propos')->getStatusCode());
        self::assertSame(404, $this->visit('globex', '/fr/qui-sommes-nous')->getStatusCode());
    }

    public function testEachSiteHasItsOnlyHomePage(): void
    {
        $create = fn (): ContentReference => $this->contents()->create('site_home', 'fr');
        $acme = $this->on('acme', $create);
        $globex = $this->on('globex', $create);

        self::assertFalse($acme->equals($globex));

        $this->on('acme', fn () => $this->contents()->delete($acme));
        $this->on('acme', $create);

        $this->expectExceptionObject(InvalidContent::singleKindTaken('site_home'));
        $this->on('globex', $create);
    }

    /**
     * The collation of a MySQL server may fold the case: the two references are two tenants all the same.
     */
    public function testTenantsWhoseReferencesDifferByCaseAreApart(): void
    {
        $this->publish('acme', 'a-propos', 'Voici acme.');
        $this->publish('ACME', 'a-propos', 'Voici ACME.');

        self::assertStringContainsString('Voici acme.', (string) $this->visit('acme', '/fr/a-propos')->getContent());
    }

    public function testASharedKindIsServedOnEverySite(): void
    {
        $this->publish('acme', 'regles', 'Les règles communes.', 'shared_page');

        self::assertSame(200, $this->visit('acme', '/fr/shared/regles')->getStatusCode());
        self::assertSame(200, $this->visit('globex', '/fr/shared/regles')->getStatusCode());
    }

    /**
     * Without the Doctrine filter, the content is found outside any site: its address still needs one.
     */
    public function testAContentOfASiteIsNotPublishedOutsideOfOne(): void
    {
        $this->bootOn('unfiltered');
        $page = $this->on('acme', fn (): ContentReference => $this->contents()->create('site_page', 'fr', ['slug' => 'a-propos']));

        $this->expectExceptionObject(InvalidContent::withoutTenant('site_page'));

        $this->contents()->publish($page, 'fr');
    }
}
