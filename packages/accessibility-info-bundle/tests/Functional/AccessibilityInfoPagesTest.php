<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\OrganizerController;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\PageController;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryInfoStore;
use Phil\AccessibilityInfoBundle\Tests\Functional\App\TestKernel;
use Phil\AccessibilityInfoBundle\Tests\Unit\Fixture\Infos;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The public page and the organiser page served by an application, the information and the sealed needs kept in the
 * tables that Doctrine's schema tool generates with the bundle's listener.
 */
#[CoversClass(PageController::class)]
#[CoversClass(OrganizerController::class)]
#[CoversClass(AccessibilityInfoSchemaListener::class)]
final class AccessibilityInfoPagesTest extends WebTestCase
{
    private static bool $accessNeeds = true;

    private KernelBrowser $client;

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', true, self::$accessNeeds);
    }

    #[Override]
    protected function setUp(): void
    {
        self::$accessNeeds = true;
        $this->boot();
    }

    public function testTheSchemaToolCreatesTheTablesOfTheBundle(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $schema = new SchemaTool($entityManager)->getSchemaFromMetadata([]);

        self::assertTrue($schema->hasTable(AccessibilityInfoTables::INFOS));
        self::assertTrue($schema->hasTable(AccessibilityInfoTables::ACCESS_NEEDS));
    }

    public function testThePublicPageShowsTheInformation(): void
    {
        $this->client->request('GET', '/accessibility-info/salon');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'max-age=300, public');
        self::assertSelectorTextSame('h1', 'Accessibility: Centre des congrès');
        self::assertSelectorTextContains('main', 'Wheelchair access: Yes');
        self::assertSelectorTextContains('[role=alert]', 'Elevator to the second floor: until about 2026-07-11 17:00.');
        self::assertSelectorTextContains('[role=alert]', 'Workshops of the second floor move to room 104.');
        self::assertSelectorTextContains('main', 'Quebec Sign Language interpretation: On request Ask 14 days ahead.');
        self::assertSelectorTextContains('main', 'Support persons come in at no charge and without proof of need.');
        self::assertSelectorTextContains('main', 'Guide dogs and service dogs are welcome everywhere.');
        self::assertSelectorTextContains('main', 'Prepared with Regroupement des personnes handicapées, on 2026-05-01.');
        self::assertSelectorExists('a[href="/maps/centre.pdf"]');
        self::assertSelectorExists('a[href="mailto:access@example.org"]');
        self::assertSelectorExists('a[href="tel:514555-0100"]');
        self::assertSelectorCount(1, 'img');
        self::assertSelectorExists('img[src="/photos/entrance.jpg"][alt=""]');

        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Rooms &lt;201&gt; to 210 upstairs.', $content);
        self::assertStringContainsString("Two halls on the ground floor.<br />\nRooms", $content);
        self::assertStringContainsString('<script type="application/ld+json">{"@context":"https://schema.org","@type":"Place"', $content);
    }

    public function testThePublicPageInFrench(): void
    {
        $this->client->request('GET', '/infos-accessibilite/salon');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Accessibilité : Centre des congrès');
        self::assertSelectorTextContains('main', 'Accès en fauteuil roulant : Oui');
        self::assertSelectorTextContains('main', 'Interprétation en LSQ : Sur demande');
    }

    public function testADisruptionOverOrAnInformationWithoutPiecesShowsLess(): void
    {
        $this->infos()->save(InfoKey::of('vide'), Infos::empty(Subject::Event));
        $this->client->request('GET', '/accessibility-info/vide');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[role=alert]');
        self::assertSelectorNotExists('section');
        self::assertSelectorTextContains('main', 'Wheelchair access: Limited');
    }

    public function testAnUnknownOrInvalidKeyIsNotFound(): void
    {
        $this->client->request('GET', '/accessibility-info/nowhere');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/accessibility-info/Salon');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheOrganizerPageNeedsTheAttribute(): void
    {
        $this->client->request('GET', '/accessibility-info/salon/organizer');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/accessibility-info/salon/organizer', server: ['PHP_AUTH_USER' => 'reader', 'PHP_AUTH_PW' => 'reader']);
        self::assertResponseStatusCodeSame(403);

        // A refusal does not tell whether the key exists.
        $this->client->request('GET', '/accessibility-info/nowhere/organizer', server: ['PHP_AUTH_USER' => 'reader', 'PHP_AUTH_PW' => 'reader']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/accessibility-info/nowhere/organizer', server: $this->organizer());
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheOrganizerPageShowsTheGapsAndTheDeclaredNeeds(): void
    {
        $vault = self::getContainer()->get(AccessNeedsVault::class);
        self::assertInstanceOf(AccessNeedsVault::class, $vault);
        $salon = InfoKey::of('salon');
        $vault->declare($salon, 'ada', AccessNeeds::of([Feature::QuebecSignLanguage, Feature::Braille], true, "Front row\n<b>please</b>"));
        $vault->declare($salon, 'grace', AccessNeeds::of([Feature::Braille]));

        $sealed = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $sealed);
        $row = $sealed->fetchOne('SELECT sealed FROM '.AccessibilityInfoTables::ACCESS_NEEDS." WHERE participant = 'ada'");
        self::assertIsString($row);
        self::assertStringNotContainsString('Front row', $row);

        $this->client->request('GET', '/accessibility-info/salon/organizer', server: $this->organizer());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSelectorTextSame('h1', 'Accessibility, for the organisers: Centre des congrès');
        self::assertSelectorExists('a[href="/accessibility-info/salon"]');
        self::assertSelectorTextContains('#phil-ai-gaps + p', 'Everything CAN-ASC-5.2.1 asks to publish is there.');
        self::assertSelectorTextSame('tr[data-need="lsq"] td:nth-of-type(1)', '1');
        self::assertSelectorTextSame('tr[data-need="lsq"] td:nth-of-type(2)', 'On request: to arrange');
        self::assertSelectorTextSame('tr[data-need="braille"] td:nth-of-type(1)', '2');
        self::assertSelectorTextSame('tr[data-need="braille"] td:nth-of-type(2)', 'Not offered');
        self::assertSelectorTextContains('main', 'Participants coming with a support person: 1');
        self::assertStringContainsString("Front row<br />\n&lt;b&gt;please&lt;/b&gt;", (string) $this->client->getResponse()->getContent());

        $this->infos()->save(InfoKey::of('vide'), Infos::complete()->withProcedures(null, null)->withLayout(null));
        $this->client->request('GET', '/infos-accessibilite/vide/organisation', server: $this->organizer());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('li[data-gap="map"]', 'Un plan des lieux (CAN-ASC-5.2.1, 13.2 a) i)');
        self::assertSelectorTextContains('li[data-gap="disruption-procedure"]', 'CAN-ASC-5.2.1, 11.5.1');
        self::assertSelectorTextContains('#phil-ai-needs + p', 'Aucun participant n’a déclaré de besoin d’accès.');
    }

    public function testWithoutTheAccessNeedsTheOrganizerPageSaysSo(): void
    {
        self::ensureKernelShutdown();
        self::$accessNeeds = false;
        $this->boot();

        self::assertFalse(self::getContainer()->has(AccessNeedsVault::class));

        $this->client->request('GET', '/accessibility-info/salon/organizer', server: $this->organizer());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#phil-ai-needs + p', 'The access needs of the participants are not collected.');
    }

    public function testWithoutSymfonySecurityNobodyIsGranted(): void
    {
        $controller = new OrganizerController(new InMemoryInfoStore(), null, new Environment(new ArrayLoader([])), 'layout', 'ROLE_ADMIN', null);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessageIsOrContains('The organiser page needs Symfony Security.');

        $controller('salon');
    }

    private function boot(): void
    {
        $this->client = self::createClient();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        foreach ([AccessibilityInfoTables::ACCESS_NEEDS, AccessibilityInfoTables::INFOS] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        foreach (AccessibilityInfoTables::configure($connection->createSchemaManager()->introspectSchema())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $this->infos()->save(InfoKey::of('salon'), Infos::complete());
    }

    private function infos(): InfoStore
    {
        $infos = self::getContainer()->get(InfoStore::class);
        self::assertInstanceOf(InfoStore::class, $infos);

        return $infos;
    }

    /**
     * @return array<string, string>
     */
    private function organizer(): array
    {
        return ['PHP_AUTH_USER' => 'organizer', 'PHP_AUTH_PW' => 'organizer'];
    }
}
