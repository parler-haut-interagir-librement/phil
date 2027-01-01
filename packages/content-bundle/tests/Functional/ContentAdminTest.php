<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ContentBundle\Application\ContentManager;
use Phil\ContentBundle\Application\Editing\WorkingCopies;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentBundle\Infrastructure\EasyAdmin\ContentAdmin;
use Phil\ContentBundle\Infrastructure\Http\ContentAdminController;
use Phil\ContentBundle\Tests\Functional\App\SlugTakenMeanwhile;
use Phil\ContentBundle\Tests\Functional\App\TestKernel;
use Phil\DevTools\Testing\QueryBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The administration in a kernel: signed in, behind its role, every form with its CSRF token, every action through
 * the bundle's services.
 */
#[CoversClass(ContentAdminController::class)]
#[CoversClass(ContentAdmin::class)]
final class ContentAdminTest extends WebTestCase
{
    use QueryBudget;

    private KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->start();
    }

    public function testThePagesAskTheRole(): void
    {
        $this->client->request('GET', '/admin/contents/');
        self::assertSame(401, $this->client->getResponse()->getStatusCode(), 'Nobody is signed in.');

        $this->signIn('reader');
        $this->client->request('GET', '/admin/contents/');
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testTheListShowsEachKindWithItsContentsAndTheirPlaces(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture']);
        $this->contents()->publish($news, 'fr');
        $this->signIn('alice');

        $crawler = $this->client->request('GET', '/admin/contents/');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertCount(1, $crawler->filter('#phil-content-admin-news'));
        self::assertCount(1, $crawler->filter('#phil-content-admin-static_page'));
        self::assertStringContainsString('ouverture', $crawler->filter('table')->text());
        self::assertSame('/admin/contents/'.$news->toString().'/fr', $crawler->filter('table a')->attr('href'));
    }

    public function testTheListStaysWithinItsBudgetOfQueries(): void
    {
        foreach (range(1, 5) as $number) {
            $this->contents()->publish($this->contents()->create('news', 'fr', ['slug' => 'nouvelle-'.$number]), 'fr');
        }

        $this->signIn('alice');
        // One query per kind, then three per content.
        $page = $this->assertQueryBudget(17, fn (): Crawler => $this->client->request('GET', '/admin/contents/'));

        self::assertStringContainsString('nouvelle-5', $page->filter('#phil-content-admin-news')->closest('section')?->text() ?? $page->text());
    }

    public function testAContentIsCreatedThenEditedAndPublishedFromItsPage(): void
    {
        $this->signIn('alice');
        $crawler = $this->client->request('GET', '/admin/contents/new/news');
        $form = $crawler->filter('form')->form(['locale' => 'fr', 'slug' => 'ouverture']);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(303);
        $news = $this->contents()->list('news')[0];
        self::assertResponseRedirects('/admin/contents/'.$news->toString().'/fr');

        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Publish')->form(['content[excerptTitle]' => 'Ouverture', 'content[bodySource]' => 'Le site **ouvre**.']);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/contents/'.$news->toString().'/fr?done=published');
        self::assertSame('published', $this->contents()->status($news)[0]->place);
        self::assertSame('Ouverture', $this->contents()->live($news, 'fr')['excerptTitle']);
        $crawler = $this->client->followRedirect();
        self::assertSame('The content is published.', $crawler->filter('[role=status]')->text());

        $this->client->submit($crawler->selectButton('Take offline')->form());
        self::assertSame('unpublished', $this->contents()->status($news)[0]->place);
    }

    public function testAPublicationThatLosesContentIsRefusedUntilTheLossesAreAccepted(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'pertes', 'bodyFormat' => 'html', 'bodySource' => '<p><object>x</object></p>']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));

        self::assertStringContainsString('object', $crawler->filter('#phil-content-losses + ul')->text());

        $crawler = $this->client->submit($crawler->selectButton('Publish')->form());

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('would lose 1 element(s)', $crawler->filter('[role=alert]')->text());
        self::assertSame('unpublished', $this->contents()->status($news)[0]->place);

        $form = $crawler->selectButton('Publish')->form();
        $acceptLosses = $form['accept_losses'];
        self::assertInstanceOf(ChoiceFormField::class, $acceptLosses);
        $acceptLosses->tick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->page($news).'?done=published');
        self::assertSame('published', $this->contents()->status($news)[0]->place);
    }

    public function testARefusedEditShowsTheReasonAndKeepsWhatWasTyped(): void
    {
        $this->contents()->create('news', 'fr', ['slug' => 'prise']);
        $news = $this->contents()->create('news', 'fr', ['slug' => 'libre']);
        $this->contents()->publish($this->contents()->list('news')[0], 'fr');
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));

        $crawler = $this->client->submit($crawler->selectButton('Save the draft')->form(['content[slug]' => 'prise', 'content[excerptTitle]' => 'Gardé']));

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('[role=alert]'));
        self::assertSame('Gardé', $crawler->filter('#phil-content-excerptTitle')->attr('value'));
    }

    public function testAnUnknownFormatIsRefusedWithoutLosingWhatWasTyped(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'format']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));

        $crawler = $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodyFormat]' => 'textile', 'content[bodySource]' => 'Gardé']));

        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('"textile" is not a body format; use one of:', $crawler->filter('[role=alert]')->text());
        self::assertCount(0, $crawler->filter('#phil-content-refusal'));
        self::assertSame('Gardé', $crawler->filter('#phil-content-bodySource')->text());
    }

    public function testADraftThatCannotBePublishedSaysSoOnItsPage(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'tableau', 'bodyFormat' => 'html', 'bodySource' => '<table>'.str_repeat('<tr><td>x</td></tr>', 16_385).'</table>']);
        $this->signIn('alice');

        $crawler = $this->client->request('GET', $this->page($news));

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('This text cannot be published as it is: The tables of the input hold more than 16384 cells', $crawler->filter('#phil-content-refusal')->text());
        self::assertCount(0, $crawler->filter('[role=alert], #phil-content-losses'));

        $crawler = $this->client->submit($crawler->selectButton('Publish')->form());

        self::assertResponseStatusCodeSame(422);
        self::assertStringStartsWith('The tables of the input hold more than 16384 cells', $crawler->filter('[role=alert]')->text());
        self::assertCount(0, $crawler->filter('#phil-content-refusal'));
        self::assertSame('unpublished', $this->contents()->status($news)[0]->place);
    }

    public function testASlugTakenByAnotherPublicationMeanwhileIsShownAsTaken(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'course', 'excerptTitle' => 'Course']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));
        // The listener set here is the one the next request runs.
        $this->client->disableReboot();
        $taken = $this->client->getContainer()->get(SlugTakenMeanwhile::class);
        self::assertInstanceOf(SlugTakenMeanwhile::class, $taken);
        $taken->slug = 'course';

        $crawler = $this->client->submit($crawler->selectButton('Publish')->form(['content[excerptTitle]' => 'Gardé']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('The slug "course" was just taken by another content in the locale "fr".', $crawler->filter('[role=alert]')->text());
        self::assertSame('Gardé', $crawler->filter('#phil-content-excerptTitle')->attr('value'));
    }

    public function testTheSecondOfTwoEditorsIsWarnedAndKeepsWhatTheyTyped(): void
    {
        foreach (['Save the draft', 'Publish'] as $index => $button) {
            $news = $this->contents()->create('news', 'fr', ['slug' => 'equipe-'.$index, 'excerptTitle' => 'Équipe', 'bodySource' => 'Appelez le 514-555-0199.']);
            $this->signIn('bob');
            $bobs = $this->client->request('GET', $this->page($news));
            $this->signIn('alice');
            $alices = $this->client->request('GET', $this->page($news));
            $this->client->submit($alices->selectButton('Save the draft')->form(['content[bodySource]' => 'Écrivez-nous.']));
            self::assertResponseRedirects($this->page($news).'?done=saved');

            $this->signIn('bob');
            $crawler = $this->client->submit($bobs->selectButton($button)->form(['content[excerptTitle]' => 'Notre équipe']));

            self::assertResponseStatusCodeSame(422);
            self::assertStringStartsWith('Someone changed this draft', $crawler->filter('[role=alert]')->text());
            self::assertSame('Écrivez-nous.', $this->contents()->draft($news, 'fr')['bodySource'], "Alice's text stays.");
            self::assertSame('Équipe', $this->contents()->draft($news, 'fr')['excerptTitle']);
            self::assertSame('unpublished', $this->contents()->status($news)[0]->place);
            self::assertSame('Notre équipe', $crawler->filter('#phil-content-excerptTitle')->attr('value'), 'What Bob typed stays in the form.');
            self::assertSame('Appelez le 514-555-0199.', $crawler->filter('#phil-content-bodySource')->text());
            self::assertSame(['Title', 'Text'], $crawler->filter('#phil-content-current dt')->each(static fn (Crawler $field): string => $field->text()));
            self::assertSame(['Équipe', 'Écrivez-nous.'], $crawler->filter('#phil-content-current dd')->each(static fn (Crawler $value): string => $value->text()));

            // Warned, Bob takes Alice's text and saves.
            $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodySource]' => 'Écrivez-nous.']));
            self::assertResponseRedirects($this->page($news).'?done=saved');
            self::assertSame(['Notre équipe', 'Écrivez-nous.'], [$this->contents()->draft($news, 'fr')['excerptTitle'], $this->contents()->draft($news, 'fr')['bodySource']]);
        }
    }

    public function testARefusalForAnotherReasonDoesNotHideAChangeMadeMeanwhile(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'equipe', 'excerptTitle' => 'Équipe']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));
        $crawler = $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodyFormat]' => 'textile', 'content[bodySource]' => 'Gardé']));
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $crawler->filter('#phil-content-current'));
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Changé entre-temps']);

        $this->client->submit($crawler->selectButton('Save the draft')->form(['content[bodyFormat]' => 'markdown']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Changé entre-temps', $this->contents()->draft($news, 'fr')['excerptTitle']);
    }

    public function testAnOldPageNeitherRestoresNorDiscardsOverANewerDraft(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'equipe', 'excerptTitle' => 'Équipe']);
        $this->contents()->publish($news, 'fr');
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Modifiée']);
        $this->copies()->saveNamed($news, 'fr', 'Court', 'bob', ['excerptTitle' => 'Court']);
        $this->copies()->autosave($news, 'fr', 'alice', ['excerptTitle' => 'Automatique']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));
        $this->contents()->edit($news, 'fr', ['excerptTitle' => 'Plus récent']);

        foreach (['Use it', 'Restore them', 'Discard the changes'] as $button) {
            $this->client->submit($crawler->selectButton($button)->form());

            self::assertResponseStatusCodeSame(422, $button);
            self::assertSame('Plus récent', $this->contents()->draft($news, 'fr')['excerptTitle'], $button);
        }

        self::assertNotNull($this->copies()->autosaved($news, 'fr', 'alice'), 'The refused autosave is kept.');
    }

    public function testAFormWithoutItsRevisionIsRefused(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'equipe', 'excerptTitle' => 'Équipe']);
        $this->signIn('alice');
        $token = $this->client->request('GET', $this->page($news))->filter('input[name=_token]')->attr('value');

        $this->client->request('POST', $this->page($news), ['_token' => $token, 'action' => 'save', 'content' => ['excerptTitle' => 'Sans révision']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Équipe', $this->contents()->draft($news, 'fr')['excerptTitle']);
    }

    public function testTheAutosaveIsKeptForItsAuthorAloneAndRestoredFromThePage(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture', 'excerptTitle' => 'Ouverture']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));
        $token = $crawler->filter('input[name=_token]')->attr('value');

        $this->client->request('POST', $this->page($news).'/autosave', ['_token' => $token, 'content' => ['excerptTitle' => 'Ouverture du site', 'seoNoIndex' => '1']]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(['excerptTitle' => 'Ouverture du site', 'seoNoIndex' => true], $this->copies()->autosaved($news, 'fr', 'alice')?->data());
        self::assertNull($this->copies()->autosaved($news, 'fr', 'bob'));

        $this->client->request('POST', $this->page($news).'/autosave', ['_token' => 'forged', 'content' => []]);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', $this->page($news).'/autosave', ['_token' => $token, 'content' => ['bodySource' => str_repeat('x', 300_000)]]);
        self::assertResponseStatusCodeSame(422);

        $crawler = $this->client->request('GET', $this->page($news));
        self::assertCount(1, $crawler->filter('#phil-content-autosave'));
        $this->client->submit($crawler->selectButton('Restore them')->form());

        self::assertResponseRedirects($this->page($news).'?done=autosave_applied');
        self::assertSame('Ouverture du site', $this->contents()->draft($news, 'fr')['excerptTitle']);
        self::assertNull($this->copies()->autosaved($news, 'fr', 'alice'));

        $this->signIn('bob');
        $crawler = $this->client->request('GET', $this->page($news));
        self::assertCount(0, $crawler->filter('#phil-content-autosave'), 'Another author sees no autosave.');
    }

    public function testANamedDraftIsSavedAppliedAndDeletedFromThePage(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture', 'excerptTitle' => 'Ouverture']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));

        $this->client->submit($crawler->selectButton('Save as a named draft')->form(['name' => 'Court', 'content[excerptTitle]' => 'Court']));
        self::assertResponseRedirects($this->page($news).'?done=named_saved');
        self::assertSame('Ouverture', $this->contents()->draft($news, 'fr')['excerptTitle'], 'A named draft does not touch the draft.');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Use it')->form());
        self::assertSame('Court', $this->contents()->draft($news, 'fr')['excerptTitle']);

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertSame([], $this->copies()->named($news, 'fr'));
    }

    /**
     * The news shares no value with its locale until a row of every locale says so: saving the page untouched leaves the
     * locale without a value of its own, and the shared one is still followed.
     */
    public function testSavingAnUntouchedPageCopiesNothingOntoTheLocale(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture', 'bodySource' => "Un **texte**\nsur deux lignes."]);
        $connection = $this->connection();
        $connection->executeStatement("UPDATE test_news_dimension SET seo_no_index = NULL WHERE locale_key <> '*'");
        $this->signIn('alice');

        $this->client->submit($this->client->request('GET', $this->page($news))->selectButton('Save the draft')->form());

        self::assertResponseRedirects($this->page($news).'?done=saved');
        self::assertNull($this->localized('seo_no_index'), 'A flag nobody set.');

        $connection->executeStatement("UPDATE test_news_dimension SET seo_no_index = ?, seo_title = 'Commun' WHERE locale_key = '*'", [true], [Types::BOOLEAN]);
        $crawler = $this->client->request('GET', $this->page($news));
        self::assertNotNull($crawler->filter('#phil-content-seoNoIndex')->attr('checked'));
        self::assertSame('Commun', $crawler->filter('#phil-content-seoTitle')->attr('value'));

        $this->client->submit($crawler->selectButton('Save the draft')->form());

        self::assertNull($this->localized('seo_no_index'), 'A flag the locales share.');
        self::assertNull($this->localized('seo_title'), 'A text the locales share.');
        self::assertSame("Un **texte**\nsur deux lignes.", $this->localized('body_source'));

        $form = $this->client->request('GET', $this->page($news))->selectButton('Save the draft')->form();
        $flag = $form['content[seoNoIndex]'];
        self::assertInstanceOf(ChoiceFormField::class, $flag);
        $flag->untick();
        $this->client->submit($form);

        self::assertFalse($this->contents()->draft($news, 'fr')['seoNoIndex']);
        self::assertNotNull($this->localized('seo_no_index'), 'Unticked for this locale.');
    }

    public function testApplyingAWorkingCopyCopiesNothingOntoTheLocale(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture']);
        $connection = $this->connection();
        $connection->executeStatement("UPDATE test_news_dimension SET seo_no_index = NULL WHERE locale_key <> '*'");
        $this->signIn('alice');
        $form = $this->client->request('GET', $this->page($news))->selectButton('Save as a named draft')->form(['name' => 'Court', 'content[excerptTitle]' => 'Court']);
        $this->client->submit($form);
        self::assertFalse($this->copies()->named($news, 'fr')[0]->data()['seoNoIndex'], 'The copy keeps the whole form.');

        $this->client->submit($this->client->followRedirect()->selectButton('Use it')->form());

        self::assertSame('Court', $this->localized('excerpt_title'));
        self::assertNull($this->localized('seo_no_index'));
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture']);
        $this->signIn('alice');

        $this->client->request('POST', $this->page($news), ['_token' => 'forged', 'action' => 'publish']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('unpublished', $this->contents()->status($news)[0]->place);
    }

    public function testAnUnknownActionOrContentIsRefused(): void
    {
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture']);
        $this->signIn('alice');
        $token = $this->client->request('GET', $this->page($news))->filter('input[name=_token]')->attr('value');

        $this->client->request('POST', $this->page($news), ['_token' => $token, 'action' => 'explode']);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', '/admin/contents/news:nope/fr');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/contents/new/unknown');
        self::assertResponseStatusCodeSame(404);
    }

    public function testWithoutScheduleTheSchedulingFormIsNotShownAndRefused(): void
    {
        $this->start('unscheduled');
        $news = $this->contents()->create('news', 'fr', ['slug' => 'ouverture']);
        $this->signIn('alice');
        $crawler = $this->client->request('GET', $this->page($news));

        self::assertCount(0, $crawler->filter('#phil-content-schedule'));

        $this->client->request('POST', $this->page($news), ['_token' => $crawler->filter('input[name=_token]')->attr('value'), 'action' => 'schedule', 'transition' => 'publish', 'at' => '2026-12-01T08:00']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheMenuLinksToTheList(): void
    {
        $items = ContentAdmin::menuItems();

        self::assertCount(1, $items);
        self::assertSame(ContentAdminController::LIST_ROUTE, $items[0]->getAsDto()->getRouteName());
    }

    /**
     * @param string $environment `unscheduled` does without phil/scheduled-transitions-bundle
     */
    private function start(string $environment = 'test'): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => $environment]);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    /**
     * Signs in a user of the kernel's provider, so the firewall finds the same user on the next requests.
     */
    private function signIn(string $user): void
    {
        $provider = self::getContainer()->get('security.user.provider.concrete.editors');
        self::assertInstanceOf(UserProviderInterface::class, $provider);
        $this->client->loginUser($provider->loadUserByIdentifier($user));
    }

    private function page(ContentReference $content): string
    {
        return '/admin/contents/'.$content->toString().'/fr';
    }

    private function contents(): ContentManager
    {
        $service = self::getContainer()->get(ContentManager::class);
        self::assertInstanceOf(ContentManager::class, $service);
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        return $service;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * A column of the draft of the only news, on the row of its locale.
     */
    private function localized(string $column): mixed
    {
        return $this->connection()->fetchOne("SELECT {$column} FROM test_news_dimension WHERE locale_key <> '*' AND stage = 'draft'");
    }

    private function copies(): WorkingCopies
    {
        $service = self::getContainer()->get(WorkingCopies::class);
        self::assertInstanceOf(WorkingCopies::class, $service);

        return $service;
    }
}
