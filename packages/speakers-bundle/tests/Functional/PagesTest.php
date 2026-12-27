<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Privacy\SpeakersPrivacy;
use Phil\SpeakersBundle\Tests\Functional\App\TestKernel;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The public page, the feedback, and the bundle beside the others of an application.
 */
#[CoversNothing]
final class PagesTest extends ApplicationTestCase
{
    public function testThePublicPageOfASpeaker(): void
    {
        $ana = $this->speaker();
        $this->service(Speakers::class)->revise($ana, new SpeakerProfile('Ana Lopes', 'she/her', 'Cartographer', "Draws\nmaps", [new ProfileLink('Site', 'https://example.org/ana')]), true);
        $talk = $this->talk($ana);
        $draft = $this->service(Talks::class)->create('spring', 'A draft', null, [$ana]);
        $open = $this->service(TalkSlides::class)->addFile($talk->id, 'Deck', $this->pdf(), SlidesAudience::Everyone);
        $this->service(TalkSlides::class)->addAddress($talk->id, 'For us', 'https://example.org/us');
        $page = $this->browser->request('GET', '/speakers/'.$ana);

        self::assertSame(200, $this->answered());
        self::assertSame(['Ana Lopes', 'Maps'], [$page->filter('h1')->text(), $page->filter('h3')->text()]);
        self::assertSame('2027-04-10T10:00:00-04:00', $page->filter('time')->attr('datetime'));
        self::assertMatchesRegularExpression('/^April 10, 2027 at 10:00\sAM$/u', $page->filter('time')->text());
        self::assertSame('nofollow noopener ugc', $page->selectLink('Site')->attr('rel'));
        self::assertStringNotContainsString('For us', $page->filter('main')->text());
        self::assertStringNotContainsString($draft->title(), $page->filter('main')->text());

        $this->browser->click($page->selectLink('Deck')->link());
        self::assertSame([200, 'application/pdf'], [$this->answered(), $this->response()->headers->get('Content-Type')]);
        self::assertSame($open->id, basename($this->browser->getRequest()->getPathInfo()));
        $this->service(Talks::class)->publish($talk->id, false);
        $this->browser->reload();
        self::assertSame(404, $this->answered());
        self::assertSame('No talk published yet.', $this->browser->request('GET', '/speakers/'.$ana)->filter('section p')->text());
    }

    /**
     * No page for a speaker who asked for none, took it back, or was erased.
     */
    public function testNoPublicPage(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $answers = [];

        foreach ([null, true, false, true] as $published) {
            if (null !== $published) {
                $this->service(Speakers::class)->publish($ana, $published);
            }

            $this->browser->request('GET', '/speakers/'.$ana);
            $answers[] = $this->answered();
        }

        $this->service(Speakers::class)->erase($ana);
        $this->browser->request('GET', '/speakers/'.$ana);
        self::assertSame([404, 200, 404, 200, 404], [...$answers, $this->answered()]);
        self::assertSame([], $this->service(SpeakerPages::class)->programme([$talk->id]));
    }

    public function testAnAttendeeGivesTheirFeedbackThenChangesIt(): void
    {
        $talk = $this->talk($this->speaker());
        self::assertSame('This talk takes no feedback now.', $this->feedback($talk->id)->filter('main p')->text());
        $this->clock->modify('2027-04-10 15:00:00');
        $page = $this->feedback($talk->id);
        self::assertSame([200, 'Your opinion of “Maps”'], [$this->answered(), $page->filter('h1')->text()]);
        self::assertSame('complete', $page->filter('form [name]')->last()->attr('name'));

        $page = $this->browser->submitForm('Send', ['comment' => 'Clear']);
        self::assertSame([422, 'Give a rating from 1 to 5.', 'Clear'], [$this->answered(), $page->filter('[role=alert]')->text(), $page->filter('#comment')->text()]);
        $this->browser->submitForm('Send', ['rating' => '4', 'comment' => 'Clear']);
        self::assertSame(303, $this->answered());
        $page = $this->browser->followRedirect();
        self::assertSame(['Thank you, your opinion is saved.', '4'], [$page->filter('[role=status]')->text(), $page->filter('[name=rating][checked]')->attr('value')]);
        $this->browser->submitForm('Change my opinion', ['rating' => '5', 'signature' => 'Zoé']);
        self::assertSame([5, 'Clear', 'Zoé'], [$this->service(Feedbacks::class)->of($talk->id, 'zoe')?->rating(), $this->service(Feedbacks::class)->of($talk->id, 'zoe')?->comment(), $this->service(Feedbacks::class)->of($talk->id, 'zoe')?->signature()]);
        self::assertStringContainsString('no-store', (string) $this->response()->headers->get('Cache-Control'));
        self::assertSame('noindex', $this->response()->headers->get('X-Robots-Tag'));
    }

    public function testWhatTheFeedbackRefuses(): void
    {
        $talk = $this->talk($this->speaker());
        $this->clock->modify('2027-04-10 15:00:00');
        $page = $this->feedback($talk->id, null);
        self::assertSame([403, 'Sign in to give your opinion.'], [$this->answered(), $page->filter('main p')->text()]);
        $this->browser->request('POST', '/speakers/talks/'.$talk->id.'/feedback', ['rating' => '5']);
        self::assertSame(422, $this->answered());

        $values = ['rating' => '5'] + $this->feedback($talk->id)->filter('form')->form()->getPhpValues();

        foreach ([['_token' => 'other'], ['rating' => '1000000'], ['rating' => '6'], ['comment' => str_repeat('a', 2001)]] as $wrong) {
            $this->browser->request('POST', '/speakers/talks/'.$talk->id.'/feedback', $wrong + $values);
            self::assertSame(422, $this->answered());
        }

        unset($values['complete']);
        $page = $this->browser->request('POST', '/speakers/talks/'.$talk->id.'/feedback', $values);
        self::assertSame(422, $this->answered());
        self::assertStringStartsWith('The form arrived cut short', $page->filter('[role=alert]')->text());
        $this->browser->request('POST', '/speakers/talks/'.$talk->id.'/feedback', ['rating' => ['5']] + $values + ['complete' => '1']);
        self::assertSame(400, $this->answered());
        self::assertSame([], $this->service(Feedbacks::class)->ofPerson('zoe'));

        $this->service(Talks::class)->publish($talk->id, false);
        $this->feedback($talk->id);
        self::assertSame(404, $this->answered());
    }

    /**
     * The profile the bundle of the profiles has, as a visitor reads it, without anything to write.
     */
    public function testTooManyOpinions(): void
    {
        $talk = $this->talk($this->speaker());
        $this->clock->modify('2027-04-10 15:00:00');
        $this->feedback($talk->id);

        for ($sent = 0; $sent < 20; ++$sent) {
            $this->browser->submitForm('Send', ['comment' => 'Clear']);
            self::assertSame(422, $this->answered());
        }

        $page = $this->browser->submitForm('Send', ['rating' => '4', 'comment' => 'Clear']);
        self::assertSame([429, 'Clear'], [$this->answered(), $page->filter('#comment')->text()]);
        self::assertStringStartsWith('Too many forms', $page->filter('[role=alert]')->text());
        self::assertTrue($this->response()->headers->has('Retry-After'));
        self::assertNull($this->service(Feedbacks::class)->of($talk->id, 'zoe'));
        $this->feedback($talk->id, 'ben');
        $this->browser->submitForm('Send', ['rating' => '4']);
        self::assertSame(303, $this->answered());
    }

    public function testTheProfileOfAMemberIsCopied(): void
    {
        $this->service(Profiles::class)->create('ana', 'Ana Lopes', Audience::Public);
        $this->service(Profiles::class)->changeBio('ana', 'For the members');
        $ana = $this->service(Speakers::class)->create(new SpeakerProfile('Ana', biography: 'Before'), null, ResourceReference::of('user', 'ana'))->id;

        self::assertTrue($this->service(Speakers::class)->copyFromAccount($ana));
        self::assertEquals(new SpeakerProfile('Ana Lopes'), $this->service(Speakers::class)->get($ana)->profile());
        $this->service(Profiles::class)->changeAudience('ana', Audience::Members);
        self::assertFalse($this->service(Speakers::class)->copyFromAccount($ana));
    }

    /**
     * The export and the erasure are found by the bundle of the requests.
     */
    public function testThePersonalDataOfAPerson(): void
    {
        $ana = $this->speaker();
        $this->talk($ana);
        self::assertArrayHasKey('speakers', $this->service(SubjectExport::class)->export(DataSubject::fromString('ana@example.org')));
        $privacy = $this->service(SpeakersPrivacy::class);

        $speaker = $privacy->export(DataSubject::fromString('ana@example.org'))['speaker'] ?? null;
        self::assertIsArray($speaker);
        self::assertSame('Ana', $speaker['name'] ?? null);
        $privacy->erase(DataSubject::fromString('ana@example.org'));
        self::assertSame([], $privacy->export(DataSubject::fromString('ana@example.org')));
    }

    /**
     * With an entity manager and a connection of their own, the tables of the speakers and those of the links go to
     * that database alone.
     */
    public function testAnEntityManagerOfTheirOwn(): void
    {
        $this->kernel->shutdown();
        $this->kernel = new TestKernel('two_managers', true);
        $this->kernel->boot();
        $this->kernel->resetDatabase();

        $registry = $this->kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $tables = [];

        foreach (['default', 'people'] as $name) {
            $manager = $registry->getManager($name);
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tables[$name] = array_map(static fn (object $table): string => trim($table->toString(), '"'), $manager->getConnection()->createSchemaManager()->introspectTableNames());
            self::assertSame([], new SchemaTool($manager)->getUpdateSchemaSql($manager->getMetadataFactory()->getAllMetadata()));
        }

        self::assertSame([], $tables['default']);
        self::assertCount(12, $tables['people']);
        self::assertContains(DbalInvitationStore::INVITATION_TABLE, $tables['people']);

        $this->service(SpeakerEvents::class)->save('spring', 'Spring', 'UTC', new DateTimeImmutable('+1 day'), new DateTimeImmutable('+2 days'));
        $ana = $this->service(Speakers::class)->create(new SpeakerProfile('Ana'))->id;
        $this->service(SpeakerEvents::class)->invite('spring', $ana);
        self::assertSame($ana, $this->service(SpeakerLinks::class)->open($this->token($ana))?->speaker);
    }

    /**
     * An application without Twig, Messenger, the Mailer, a key or a user still manages its speakers.
     */
    public function testTheBareApplication(): void
    {
        $this->kernel->shutdown();
        $this->kernel = new TestKernel('bare', true);
        $this->kernel->boot();
        $this->kernel->resetDatabase();
        $this->service(SpeakerEvents::class)->save('spring', 'Spring', 'UTC', World::moment('2027-04-10'), World::moment('2027-04-11'));
        $ana = $this->service(Speakers::class)->create(new SpeakerProfile('Ana'))->id;
        $this->service(SpeakerEvents::class)->invite('spring', $ana);
        $talk = $this->service(Talks::class)->create('spring', 'Maps', null, [$ana]);

        self::assertTrue($this->service(SpeakerEvents::class)->remove('spring'));
        self::assertSame([], $this->service(Talks::class)->ofEvent('spring'));
        self::assertNotSame('', $talk->id);

        foreach ([SpeakerLinks::class, Feedbacks::class] as $service) {
            self::assertFalse($this->kernel->getContainer()->has($service));
        }
    }

    private function feedback(string $talk, ?string $person = 'zoe'): Crawler
    {
        $this->browser->setServerParameters(null === $person ? [] : ['PHP_AUTH_USER' => $person, 'PHP_AUTH_PW' => 'unused']);

        return $this->browser->request('GET', '/speakers/talks/'.$talk.'/feedback');
    }

    private function pdf(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'phil-speakers');
        file_put_contents($path, "%PDF-1.7\n");

        return $path;
    }
}
