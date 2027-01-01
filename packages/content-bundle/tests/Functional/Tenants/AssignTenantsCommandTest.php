<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional\Tenants;

use Phil\ContentBundle\Domain\Routing\Route;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\Console\AssignTenantsCommand;
use Phil\ContentBundle\Infrastructure\Tenancy\AddressTenants;
use Phil\ContentBundle\Infrastructure\Tenancy\EveryTenant;
use Phil\ContentBundle\Infrastructure\Tenancy\ScopedKinds;
use Phil\LocaleDimensions\Locale;
use Phil\Slug\Slug;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The tables as the migration leaves them: every `tenant_key` is empty.
 */
#[CoversClass(AssignTenantsCommand::class)]
#[CoversClass(AddressTenants::class)]
#[CoversClass(EveryTenant::class)]
#[CoversClass(ScopedKinds::class)]
final class AssignTenantsCommandTest extends SitesTestCase
{
    #[TestWith(['test'])]
    #[TestWith(['unfiltered'])]
    public function testEachAddressGoesToTheTenantOfItsContent(string $environment): void
    {
        $this->bootOn($environment);
        $acme = $this->publish('acme', 'a-propos', 'Voici Acme.');
        $this->on('acme', function () use ($acme): void {
            $this->contents()->edit($acme, 'fr', ['slug' => 'nous']);
            $this->contents()->publish($acme, 'fr');
        });
        $this->publish('globex', 'contact', 'Joindre Globex.');
        $this->publish('globex', 'regles', 'Les règles communes.', 'shared_page');
        $home = $this->on('acme', fn (): ContentReference => $this->contents()->create('site_home', 'fr'));
        $this->forgetTenants();

        self::assertSame(404, $this->visit('acme', '/fr/nous')->getStatusCode(), 'Before the command.');

        self::assertSame("3 content(s) would be given their tenant.\n", $this->assign(['--dry-run' => true]));
        self::assertSame(['', '', '', ''], $this->tenants());

        self::assertSame("3 content(s) given their tenant.\n", $this->assign());
        self::assertSame(['', 'acme', 'acme', 'globex'], $this->tenants(), 'The shared page keeps none.');
        self::assertSame(['acme', $home->resourceId], $this->entityManager()->getConnection()->fetchNumeric('SELECT tenant_key, resource_id FROM phil_content_single_root'));
        self::assertSame(200, $this->visit('acme', '/fr/nous')->getStatusCode());
        self::assertSame('/fr/nous', $this->visit('acme', '/fr/a-propos')->headers->get('Location'));
        self::assertSame(200, $this->visit('globex', '/fr/contact')->getStatusCode());

        self::assertSame("0 content(s) given their tenant.\n", $this->assign(), 'Run again.');
    }

    public function testEveryBatchIsAssigned(): void
    {
        $this->on('acme', function (): void {
            foreach (range(1, 201) as $number) {
                $this->contents()->create('site_page', 'fr', ['slug' => 'page-'.$number]);
            }
        });
        $connection = $this->entityManager()->getConnection();
        $connection->insert('phil_content_single_root', ['tenant_key' => '', 'resource_key' => 'site_home', 'resource_id' => '1']);

        $this->entityManager()->clear();

        foreach ($connection->fetchFirstColumn('SELECT id FROM test_site_page') as $id) {
            self::assertIsNumeric($id);
            $this->entityManager()->persist(Route::current(ContentReference::of('site_page', (string) $id), Locale::fromString('fr'), Slug::fromString('page-'.$id)));
        }

        $this->entityManager()->flush();

        $display = $this->assign();

        self::assertStringContainsString('201 content(s) given their tenant.', $display);
        self::assertSame(array_fill(0, 201, 'acme'), $this->tenants());
        self::assertStringContainsString('deleted: nobody is served their addresses', $display);
        self::assertStringContainsString('* site_home:1', $display, 'The home page named does not exist.');
    }

    /**
     * What a tenant could do before: the address of the page of Acme now names the page of Globex.
     */
    public function testAContentWhoseAddressWasTakenIsNamed(): void
    {
        $acme = $this->publish('acme', 'a-propos', 'Voici Acme.');
        $globex = $this->publish('globex', 'contact', 'Voici Globex.');
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement("DELETE FROM phil_content_route WHERE slug = 'contact'");
        $connection->executeStatement("UPDATE phil_content_route SET resource_id = ?, tenant_key = ''", [$globex->resourceId]);

        $unaddressed = $this->on('acme', function (): ContentReference {
            $page = $this->contents()->create('site_page', 'fr', ['bodySource' => 'Sans adresse.']);
            $this->contents()->publish($page, 'fr');

            return $page;
        });

        $display = $this->assign();

        self::assertStringContainsString('1 content(s) given their tenant.', $display);
        self::assertStringContainsString('which another tenant took: save and publish them again', $display);
        self::assertMatchesRegularExpression('/^ +'.$acme->toString().' +fr +$/m', $display);
        self::assertStringNotContainsString($unaddressed->toString(), $display, 'It has no slug to be served at.');

        $this->on('acme', function () use ($acme): void {
            $this->contents()->edit($acme, 'fr', []);
            $this->contents()->publish($acme, 'fr');
        });

        self::assertSame(200, $this->visit('acme', '/fr/a-propos')->getStatusCode());
        self::assertSame("0 content(s) given their tenant.\n", $this->assign());
    }

    public function testAnAddressPublishedAgainMeanwhileIsKept(): void
    {
        $acme = $this->publish('acme', 'a-propos', 'Voici Acme.');
        $this->forgetTenants();
        $this->on('acme', function () use ($acme): void {
            $this->contents()->edit($acme, 'fr', []);
            $this->contents()->publish($acme, 'fr');
        });

        $display = $this->assign();

        self::assertStringContainsString('0 content(s) given their tenant.', $display);
        self::assertStringContainsString('the former one is left unused', $display);
        self::assertStringContainsString('* '.$acme->toString(), $display);
        self::assertSame(200, $this->visit('acme', '/fr/a-propos')->getStatusCode());
    }

    private function forgetTenants(): void
    {
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement("UPDATE phil_content_route SET tenant_key = ''");
        $connection->executeStatement("UPDATE phil_content_single_root SET tenant_key = ''");
    }

    /**
     * @return list<mixed>
     */
    private function tenants(): array
    {
        return $this->entityManager()->getConnection()->fetchFirstColumn('SELECT tenant_key FROM phil_content_route ORDER BY tenant_key');
    }

    /**
     * @param array<string, bool> $options
     */
    private function assign(array $options = []): string
    {
        $tester = new CommandTester($this->service(AssignTenantsCommand::class));
        self::assertSame(0, $tester->execute($options));

        return $tester->getDisplay(true);
    }
}
