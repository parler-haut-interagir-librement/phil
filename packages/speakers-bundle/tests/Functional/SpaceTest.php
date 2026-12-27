<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Functional;

use Closure;
use DateTimeZone;
use DOMElement;
use Phil\DevTools\Testing\Query\QueryLog;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Registrations;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use Phil\UploadScan\FakeScanner;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * The space of a speaker, as a browser without JavaScript goes through it.
 */
#[CoversNothing]
final class SpaceTest extends ApplicationTestCase
{
    private const string UNKNOWN = '0192d3a4-5b6c-7def-8123-456789abcdef';

    public function testTheWholeWay(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->service(Talks::class)->noteRoom('spring', 'Room B', 'The adapter is at the front desk.');
        $token = $this->token($ana);
        $page = $this->space($token);
        self::assertSame(200, $this->answered());
        self::assertSame('Your speaker space: Spring Days', $page->filter('h1')->text());
        self::assertStringContainsString('The adapter is at the front desk.', $page->filter('main')->text());

        $this->submit('profile', ['name' => 'Ana Lopes', 'pronouns' => 'she/her', 'headline' => 'Cartographer', 'biography' => "\nDraws\nmaps", 'event_biography' => 'Here', 'link_label' => ['Site'], 'link_url' => ['https://example.org/ana'], 'published' => true]);
        self::assertSame(303, $this->answered());
        $page = $this->browser->followRedirect();
        self::assertSame('Your profile is saved.', $page->filter('[role=status]')->text());
        self::assertSame(['Ana Lopes', 'https://example.org/ana'], [$page->filter('#name')->attr('value'), $page->filter('#link-url-0')->attr('value')]);
        self::assertSame("Draws\nmaps", $this->service(Speakers::class)->get($ana)->profile()->biography);
        self::assertTrue($this->service(Speakers::class)->get($ana)->isPublished());

        // The rows left empty give no window; a new page has three more.
        self::assertCount(3, $page->filter('[name="from[]"]'));
        $this->submit('availability', ['answer' => 'windows', 'from' => ['2027-04-10T09:00', '2027-04-11T13:00'], 'until' => ['2027-04-10T12:00', '2027-04-11T17:00']]);
        $page = $this->browser->followRedirect();
        self::assertSame('Your availability is saved.', $page->filter('[role=status]')->text());
        self::assertCount(5, $page->filter('[name="from[]"]'));
        self::assertSame('2027-04-11T17:00', $page->filter('#until-1')->attr('value'));

        $this->submit('talk', ['title' => 'Atlas', 'description' => 'Drawn']);
        $page = $this->browser->followRedirect();
        self::assertSame(['Your talk is saved.', 'Atlas'], [$page->filter('[role=status]')->text(), $this->service(Talks::class)->get($talk->id)->title()]);

        $this->submit('slides', ['label' => 'Handout', 'url' => 'https://example.org/handout', 'everyone' => true]);
        $page = $this->browser->followRedirect();
        self::assertSame('Your slides are added.', $page->filter('[role=status]')->text());
        self::assertSame('https://example.org/handout', $page->selectLink('Handout')->attr('href'));

        $this->submit('message', ['subject' => 'The room', 'body' => 'Come early.']);
        // Before the next request, which empties the transport kept in memory.
        $this->work();
        self::assertSame(['zoe@example.org', 'ben@example.org'], array_map(static fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $this->mails()));
        self::assertSame('Your message is on its way to your attendees.', $this->browser->followRedirect()->filter('[role=status]')->text());

        $this->submit('remove_slides');
        self::assertSame('The slides are removed.', $this->browser->followRedirect()->filter('[role=status]')->text());
        self::assertSame([], $this->service(TalkRepository::class)->slidesOf([$talk->id]));
    }

    public function testAFileIsKeptThenSentAsADownload(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $token = $this->token($ana);
        $this->space($token);
        $this->submit('slides', ['label' => "L'été: 100 % \"cartes\"/", 'file' => $this->file("%PDF-1.7\nabc")]);
        self::assertSame(303, $this->answered());
        $link = $this->browser->followRedirect()->filter('a[href*="/space/slides/"]')->attr('href');
        $this->browser->request('GET', (string) $link);
        $headers = $this->response()->headers;

        self::assertSame(200, $this->answered());
        self::assertSame("%PDF-1.7\nabc", $this->browser->getInternalResponse()->getContent());
        self::assertSame(['application/pdf', '12', 'nosniff', "default-src 'none'; sandbox", 'no-referrer', 'noindex'], [$headers->get('Content-Type'), $headers->get('Content-Length'), $headers->get('X-Content-Type-Options'), $headers->get('Content-Security-Policy'), $headers->get('Referrer-Policy'), $headers->get('X-Robots-Tag')]);
        self::assertStringStartsWith('attachment; ', (string) $headers->get('Content-Disposition'));

        // Kept for the speakers: the public address of the same slides gives nothing.
        $slides = $this->service(TalkRepository::class)->slidesOf([$talk->id])[$talk->id][0];
        $this->browser->request('GET', '/speakers/slides/'.$slides->id);
        self::assertSame(404, $this->answered());

        // The file gone from the disk.
        $this->service(TalkSlides::class)->deleteFile($slides);
        $this->browser->request('GET', (string) $link);
        self::assertSame(404, $this->answered());
        $this->assertKeptPrivate();
    }

    /**
     * A link that opens nothing says so in the same words, whatever the reason.
     */
    public function testALinkThatOpensNothing(): void
    {
        $ana = $this->speaker();
        $revoked = $this->token($ana);
        $this->service(SpeakerLinks::class)->revoke('spring', $ana);
        $live = $this->token($ana);
        $pages = [];

        foreach (['', '&token=', 'token=x', 'token=%00', 'token='.$revoked, 'token='.$live.'x'] as $query) {
            $this->browser->request('GET', '/speakers/space?'.$query);
            self::assertSame(404, $this->answered(), $query);
            $this->assertKeptPrivate();
            $pages[] = $this->response()->getContent();
            $this->browser->request('POST', '/speakers/space?'.$query, ['action' => 'profile']);
            self::assertSame(404, $this->answered(), $query);
        }

        self::assertCount(1, array_unique($pages));
        $this->clock->modify('2028-01-01');
        $this->space($live);
        self::assertSame(404, $this->answered());
    }

    /**
     * Each action of the space with a talk that is not theirs: of another speaker at the same event, theirs at another
     * event, and none.
     */
    #[DataProvider('actionsOnATalk')]
    public function testATalkThatIsNotTheirsIsNotFound(string $action): void
    {
        [$ana, $ben] = [$this->speaker(), $this->speaker('Ben')];
        $mine = $this->talk($ana);
        $theirs = $this->talk($ben);
        $this->service(SpeakerEvents::class)->save('autumn', 'Autumn', 'UTC', World::moment('2027-10-10'), World::moment('2027-10-11'));
        $this->service(SpeakerEvents::class)->invite('autumn', $ana);
        $elsewhere = $this->service(Talks::class)->create('autumn', 'Elsewhere', null, [$ana]);
        $slides = array_map(fn (string $talk): string => $this->service(TalkSlides::class)->addAddress($talk, 'Deck', 'https://example.org/deck')->id, [$theirs->id, $elsewhere->id, $mine->id]);
        $token = $this->token($ana);
        $csrf = $this->space($token)->filter('[name=_token]')->first()->attr('value');

        foreach ([$theirs->id => $slides[0], $elsewhere->id => $slides[1], self::UNKNOWN => $slides[2], $mine->id."\0" => $slides[2], '' => $slides[2]] as $talk => $one) {
            $this->browser->request('POST', '/speakers/space?token='.$token, ['_token' => $csrf, 'action' => $action, 'talk' => $talk, 'complete' => '1', 'title' => 'Stolen', 'revision' => '1', 'label' => 'x', 'url' => 'https://example.org/x', 'slides' => $one, 'subject' => 'x', 'body' => 'x']);
            self::assertSame(404, $this->answered());
            $this->assertKeptPrivate();
        }

        self::assertSame(['Maps', 'Elsewhere'], [$this->service(Talks::class)->get($theirs->id)->title(), $this->service(Talks::class)->get($elsewhere->id)->title()]);
        self::assertSame([1, 1, 1], array_map(count(...), array_values($this->service(TalkRepository::class)->slidesOf([$theirs->id, $elsewhere->id, $mine->id]))));
        self::assertSame([], $this->transport()->getSent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actionsOnATalk(): iterable
    {
        foreach (['talk', 'slides', 'remove_slides', 'message'] as $action) {
            yield $action => [$action];
        }
    }

    public function testTheSlidesOfAnotherSpeakerAreNotFound(): void
    {
        [$ana, $ben] = [$this->speaker(), $this->speaker('Ben')];
        $slides = $this->service(TalkSlides::class)->addFile($this->talk($ben)->id, 'Deck', $this->file()->getPathname());

        foreach ([$this->token($ana) => 404, $this->token($ben) => 200, 'unknown' => 404] as $token => $status) {
            $this->browser->request('GET', '/speakers/space/slides/'.$slides->id.'?token='.$token);
            self::assertSame($status, $this->answered());
            $this->assertKeptPrivate();
        }

        $this->browser->request('GET', '/speakers/space/slides/'.self::UNKNOWN.'?token='.$this->token($ana));
        self::assertSame(404, $this->answered());
    }

    /**
     * What each form refuses: said beside it, with what was typed still there, and nothing saved.
     *
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusals')]
    public function testARefusalKeepsWhatWasTyped(string $action, array $values, string $sentence, string $kept, string $typed): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->space($this->token($ana));
        $page = $this->submit($action, $values);

        self::assertSame(422, $this->answered());
        $this->assertKeptPrivate();
        self::assertSame('Nothing was saved: see the message beside the form.', $page->filter('main > [role=status]')->text());
        self::assertSame($sentence, $page->filter('section [role=alert]')->text());
        $field = $page->filter(str_replace('TALK', $talk->id, $kept));
        self::assertSame($typed, 'textarea' === $field->nodeName() ? $field->text(normalizeWhitespace: false) : $field->attr('value'));
        self::assertSame(['Ana', 'Maps'], [$this->service(Speakers::class)->get($ana)->name(), $this->service(Talks::class)->get($talk->id)->title()]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, string, string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'no name' => ['profile', ['name' => ' ', 'biography' => "<b>Typed</b>\n"], 'This is a line of 1 to 120 characters.', '#biography', "<b>Typed</b>\n"];
        yield 'a link that is no address' => ['profile', ['link_label' => ['Site'], 'link_url' => ['javascript:alert(1)']], 'Give a public web address, such as https://example.org/page.', '#link-url-0', 'javascript:alert(1)'];
        yield 'a time outside the event' => ['availability', ['answer' => 'windows', 'from' => ['2027-05-10T09:00'], 'until' => ['2027-05-10T12:00']], 'Each time has a start and a later end, during the event.', '#from-0', '2027-05-10T09:00'];
        yield 'half a time' => ['availability', ['answer' => 'windows', 'from' => ['2027-04-10T09:00']], 'Each time has a start and a later end, during the event.', '#from-0', '2027-04-10T09:00'];
        yield 'a title too long' => ['talk', ['title' => str_repeat('a', 201), 'description' => 'Typed'], 'This is a line of 1 to 200 characters.', '[id="talk-TALK-description"]', 'Typed'];
        yield 'slides without an address' => ['slides', ['label' => 'Typed'], 'Give a public web address, such as https://example.org/page.', '[id="talk-TALK-label"]', 'Typed'];
        yield 'an empty message' => ['message', ['subject' => 'Typed', 'body' => ''], 'This text has 5000 characters at most, and is not empty where one is needed.', '[id="talk-TALK-subject"]', 'Typed'];
    }

    /**
     * The files refused, one after the other on the same page.
     */
    public function testTheFilesRefused(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->space($this->token($ana));

        $refused = [
            'Slides are a PDF, a .pptx or an .odp file, without macros.' => '<html><script>alert(1)</script></html>',
            'The file is empty or larger than 1 MB.' => '%PDF-'.str_repeat('a', 1048576),
            'This file was not accepted by the security check.' => "%PDF-1.7\n".FakeScanner::eicar(),
        ];

        foreach ($refused as $sentence => $content) {
            $page = $this->submit('slides', ['label' => 'Deck', 'file' => $this->file($content)]);
            self::assertSame([422, $sentence], [$this->answered(), $page->filter('section [role=alert]')->text()]);
        }

        self::assertSame([], $this->service(TalkRepository::class)->slidesOf([$talk->id]));
    }

    /**
     * A file PHP refused for its size, and a body it dropped whole for the same reason.
     */
    public function testAFileTooLargeForPhp(): void
    {
        $ana = $this->speaker();
        $this->talk($ana);
        $token = $this->token($ana);
        $form = $this->space($token)->filterXPath('//form[input[@name="action" and @value="slides"]]')->form();
        $this->browser->request('POST', '/speakers/space?token='.$token, $form->getPhpValues(), ['file' => new UploadedFile($this->file()->getPathname(), 'deck.pdf', null, \UPLOAD_ERR_INI_SIZE, true)]);
        self::assertSame([422, 'The file did not arrive: it may be too large.'], [$this->answered(), $this->browser->getCrawler()->filter('section [role=alert]')->text()]);

        $this->browser->request('POST', '/speakers/space?token='.$token, server: ['HTTP_CONTENT_LENGTH' => '90000000']);
        self::assertSame([422, 'The file did not arrive: it may be too large.'], [$this->answered(), $this->browser->getCrawler()->filter('main > [role=alert]')->text()]);
    }

    /**
     * PHP drops the fields past `max_input_vars` without an error: a form cut there saves nothing, and does not fill
     * the page with what is left of it.
     */
    public function testAFormCutShortSavesNothing(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->service(Speakers::class)->revise($ana, new SpeakerProfile('Ana', links: [new ProfileLink('Site', 'https://example.org/')]), true);
        $token = $this->token($ana);

        foreach (['profile', 'availability', 'talk', 'slides', 'message'] as $action) {
            $form = $this->space($token)->filterXPath('//form[input[@name="action" and @value="'.$action.'"]]');
            $names = $form->filter('[name]')->each(static fn (Crawler $field): ?string => $field->attr('name'));
            self::assertSame('complete', array_last($names), $action);
            $values = $form->form()->getPhpValues();
            unset($values['complete'], $values['link_url'], $values['published']);
            $page = $this->browser->request('POST', '/speakers/space?token='.$token, ['name' => 'Cut', 'title' => 'Cut'] + $values);
            self::assertSame(422, $this->answered());
            self::assertStringStartsWith('The form arrived cut short and nothing was saved', $page->filter('section [role=alert]')->text());
            self::assertSame(['Ana', 'https://example.org/'], [$page->filter('#name')->attr('value'), $page->filter('#link-url-0')->attr('value')]);
        }

        self::assertCount(1, $this->service(Speakers::class)->get($ana)->profile()->links);
        self::assertTrue($this->service(Speakers::class)->get($ana)->isPublished());
        self::assertSame('Maps', $this->service(Talks::class)->get($talk->id)->title());
    }

    /**
     * Every form of the page without its token, or with another one.
     */
    public function testTheTokenAgainstForgery(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->service(TalkSlides::class)->addAddress($talk->id, 'Deck', 'https://example.org/deck');
        $token = $this->token($ana);

        foreach (['profile', 'availability', 'talk', 'slides', 'remove_slides', 'message'] as $action) {
            foreach ([null, 'other'] as $csrf) {
                $values = $this->space($token)->filterXPath('//form[input[@name="action" and @value="'.$action.'"]]')->form()->getPhpValues();
                $page = $this->browser->request('POST', '/speakers/space?token='.$token, ['_token' => $csrf, 'name' => 'Forged', 'title' => 'Forged'] + $values);
                self::assertSame(422, $this->answered());
                self::assertStringContainsString('The page was open for too long. Send the form again.', $page->filter('main')->text());
            }
        }

        self::assertSame(['Ana', 'Maps'], [$this->service(Speakers::class)->get($ana)->name(), $this->service(Talks::class)->get($talk->id)->title()]);
        self::assertCount(1, $this->service(TalkRepository::class)->slidesOf([$talk->id])[$talk->id]);
    }

    public function testWithoutTheCsrfProtection(): void
    {
        $this->tearDown();
        $this->start('without_csrf');
        $ana = $this->speaker();
        self::assertCount(0, $this->space($this->token($ana))->filter('[name=_token]'));
        $this->submit('profile', ['name' => 'Anna']);
        self::assertSame([303, 'Anna'], [$this->answered(), $this->service(Speakers::class)->get($ana)->name()]);
    }

    /**
     * What no form of the page sends is a wrong request, answered with the headers of the page all the same.
     */
    #[DataProvider('malformed')]
    public function testAMalformedForm(string $field, mixed $value): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $token = $this->token($ana);
        $values = $this->space($token)->filterXPath('//form[input[@name="action" and @value="talk"]]')->form()->getPhpValues();
        $this->browser->request('POST', '/speakers/space?token='.$token, [$field => $value] + $values);

        self::assertSame(400, $this->answered());
        $this->assertKeptPrivate();
        self::assertSame('Maps', $this->service(Talks::class)->get($talk->id)->title());
    }

    /**
     * The page is filled again with what was posted, before any of it is read: a field of another shape is left out.
     */
    public function testAListWhereAStringIsExpectedWithAWrongToken(): void
    {
        $ana = $this->speaker();
        $token = $this->token($ana);
        $page = $this->browser->request('POST', '/speakers/space?token='.$token, ['action' => 'profile', '_token' => 'other', 'name' => ['Typed'], 'biography' => ['Typed'], 'link_label' => 'Typed', 'link_url' => 'Typed']);
        self::assertSame([422, 'Ana', ''], [$this->answered(), $page->filter('#name')->attr('value'), $page->filter('#biography')->text()]);
        $this->browser->request('POST', '/speakers/space?token='.$token, ['action' => 'availability', '_token' => 'other', 'answer' => ['windows'], 'from' => 'Typed', 'until' => [['Typed']]]);
        self::assertSame(422, $this->answered());
        $this->browser->request('POST', '/speakers/talks/'.$this->talk($ana)->id.'/feedback', ['_token' => 'other', 'rating' => ['5'], 'comment' => ['Typed'], 'signature' => ['Typed']]);
        self::assertSame(422, $this->answered());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function malformed(): iterable
    {
        yield 'no action of the space' => ['action', 'erase'];
        yield 'a list of actions' => ['action', ['talk']];
        yield 'a list of titles' => ['title', ['Atlas']];
        yield 'a revision that is no number' => ['revision', 'one'];
        yield 'a revision past the integers' => ['revision', '99999999999999999999'];
    }

    /**
     * Of two speakers on the same page of the same talk, the second reads what the first saved.
     */
    public function testATalkChangedSinceThePageWasOpened(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->space($this->token($ana));
        $this->service(Talks::class)->rewrite($talk->id, 'Atlas <i>', 'Now');
        $page = $this->submit('talk', ['title' => 'Mine', 'description' => 'Typed']);

        self::assertSame(422, $this->answered());
        self::assertSame('Atlas <i>', $page->filter('details[open] p')->first()->text());
        self::assertSame(['Mine', 'Typed'], [$page->filter('[id="talk-'.$talk->id.'-title-field"]')->attr('value'), $page->filter('[id="talk-'.$talk->id.'-description"]')->text()]);
        $this->submit('talk');
        self::assertSame([303, 'Mine'], [$this->answered(), $this->service(Talks::class)->get($talk->id)->title()]);

        // Another refusal shows no such thing.
        $this->browser->followRedirect();
        self::assertCount(0, $this->submit('talk', ['title' => ''])->filter('details[open]'));

        // Seven digits are a revision like another, and an old one.
        $values = $this->browser->getCrawler()->filterXPath('//form[input[@name="action" and @value="talk"]]')->form()->getPhpValues();
        $this->browser->request('POST', '/speakers/space?token='.$this->token($ana), ['revision' => '1000000'] + $values);
        self::assertSame(422, $this->answered());
    }

    /**
     * Once the event started, the profile and the slides still change; the talks and the availability do not.
     */
    public function testAnEventThatStarted(): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $token = $this->token($ana);
        $this->space($token);
        $this->clock->modify('2027-04-10 13:00:00');
        $page = $this->submit('talk', ['title' => 'Late']);
        self::assertSame([422, 'The event no longer takes changes. Write to the organisers.'], [$this->answered(), $page->filter('section [role=alert]')->text()]);

        $page = $this->space($token);
        self::assertMatchesRegularExpression('/no longer change since April 10, 2027 at 9:00\sAM \(America\/Toronto\)\./u', $page->filter('main')->text());
        self::assertCount(0, $page->filterXPath('//form[input[@name="action" and @value="talk"]]'));
        self::assertGreaterThan(0, $page->filter('input[disabled], fieldset[disabled]')->count());
        self::assertCount(0, $page->selectButton('Save the availability'));
        $this->submit('profile', ['name' => 'Ana Lopes']);
        self::assertSame(303, $this->answered());
        $this->browser->followRedirect();
        $this->submit('slides', ['label' => 'Deck', 'url' => 'https://example.org/deck']);
        self::assertSame(303, $this->answered());
        self::assertSame('Maps', $this->service(Talks::class)->get($talk->id)->title());
    }

    /**
     * Whatever people write is text, on every page, and the address of nobody is ever shown.
     */
    public function testNothingWrittenIsHtmlAndNoAddressIsShown(): void
    {
        $script = '<script>alert(1)</script>';
        $ana = $this->service(Speakers::class)->create(new SpeakerProfile($script, $script, $script, $script, [new ProfileLink($script, 'https://example.org/?"><script>')]), 'secret-ana@example.org')->id;
        $this->service(SpeakerEvents::class)->save('spring', $script, 'America/Toronto', World::moment('2027-04-10 09:00'), World::moment('2027-04-11 18:00'));
        $this->service(SpeakerEvents::class)->invite('spring', $ana);
        $this->service(SpeakerEvents::class)->writeBiography('spring', $ana, $script);
        $this->service(Speakers::class)->publish($ana, true);
        $talk = $this->talk($ana);
        $this->service(Talks::class)->rewrite($talk->id, $script, $script);
        $this->service(Talks::class)->schedule($talk->id, World::span('2027-04-10 10:00', '2027-04-10 11:00'), $script);
        $this->service(Talks::class)->noteRoom('spring', $script, $script);
        $this->service(TalkSlides::class)->addAddress($talk->id, $script, 'https://example.org/deck', SlidesAudience::Everyone);
        $this->service(Registrations::class)->people = [new Attendee('zoe', $script, 'secret-zoe@example.org')];
        $this->clock->modify('2027-04-10 16:00:00');
        $this->service(Feedbacks::class)->give($talk->id, 'zoe', 5, $script, $script);
        $token = $this->token($ana);

        foreach (['/speakers/space?token='.$token, '/speakers/'.$ana, '/speakers/talks/'.$talk->id.'/feedback'] as $path) {
            $this->browser->request('GET', $path, server: ['PHP_AUTH_USER' => 'zoe', 'PHP_AUTH_PW' => 'unused']);
            self::assertSame(200, $this->answered(), $path);
            $html = (string) $this->response()->getContent();
            self::assertStringNotContainsString($script, $html);
            self::assertStringContainsString('&lt;script&gt;', $html);
            self::assertStringNotContainsString('secret-', $html);
        }
    }

    public function testNoTemplateTrustsWhatPeopleWrite(): void
    {
        $templates = glob(\dirname(__DIR__, 2).'/templates/*.twig');
        self::assertIsArray($templates);
        self::assertGreaterThan(5, \count($templates));

        foreach ($templates as $template) {
            self::assertDoesNotMatchRegularExpression('/\|\s*raw\b|autoescape\s+false|<style|<script|class=/', (string) file_get_contents($template), $template);
        }
    }

    /**
     * The page is in the language of the reader, dates and numbers included, and each field has its label.
     */
    #[DataProvider('languages')]
    public function testThePageInEachLanguage(string $language, string $title): void
    {
        $ana = $this->speaker();
        $talk = $this->talk($ana);
        $this->service(TalkSlides::class)->addAddress($talk->id, 'Deck', 'https://example.org/deck');
        $page = $this->space($this->token($ana), $language);

        self::assertSame($title, $page->filter('h1')->text());
        self::assertSame($language, $page->filter('html')->attr('lang'));
        self::assertDoesNotMatchRegularExpression('/\b(profile|availability|talk|slides|space|message|attendees)\.[a-z_]+\b/', $page->filter('main')->text());

        foreach ($page->filter('main input:not([type=hidden]), main textarea') as $field) {
            $this->assertInstanceOf(DOMElement::class, $field);
            $id = $field->getAttribute('id');
            self::assertNotSame('', $id);
            self::assertCount(1, $page->filterXPath('//*[@id="'.$id.'"]'), $id);
            self::assertCount(1, $page->filterXPath('//label[@for="'.$id.'"]'), $id);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en', 'Your speaker space: Spring Days'];
        yield 'French' => ['fr', 'Votre espace de présentation : Spring Days'];
    }

    /**
     * Ten talks cost no more queries than one.
     */
    public function testTheQueriesDoNotGrowWithTheTalks(): void
    {
        $ana = $this->speaker();
        $this->talk($ana);
        $token = $this->token($ana);
        $one = $this->queries(fn (): Crawler => $this->space($token));

        for ($more = 0; $more < 9; ++$more) {
            $this->service(TalkSlides::class)->addAddress($this->talk($ana)->id, 'Deck', 'https://example.org/deck');
        }

        self::assertSame($one, $this->queries(fn (): Crawler => $this->space($token)));
        self::assertLessThanOrEqual(12, $one);
    }

    public function testTheLinkIsMailedThroughMessenger(): void
    {
        $ana = $this->speaker();
        $this->service(Speakers::class)->contact($ana, 'ana@example.org', null, 'fr');
        $this->service(SpeakerLinks::class)->send('spring', $ana);
        self::assertInstanceOf(SendSpeakerLink::class, $this->transport()->getSent()[0]->getMessage());
        self::assertSame([], $this->mails());
        $this->work();
        [$mail] = $this->mails();
        self::assertSame('Votre espace de présentation : Spring Days', $mail->getSubject());
        self::assertSame(1, preg_match('/^http:\/\/localhost(\S+)$/m', (string) $mail->getTextBody(), $link));
        $this->browser->request('GET', $link[1]);
        self::assertSame(200, $this->answered());
    }

    /**
     * The page says the same thing to a speaker and to anyone else, and only the speaker gets a mail.
     */
    public function testALinkLostIsAskedForAgain(): void
    {
        $this->token($this->speaker());
        $answers = [];
        $mails = [];

        foreach (['nobody@example.org', 'ana@example.org'] as $address) {
            $page = $this->browser->request('GET', '/speakers/link', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
            self::assertSame('Get your personal link again', $page->filter('h1')->text());
            $this->browser->submitForm('Send me my link', ['email' => $address]);
            self::assertSame(303, $this->answered());
            // Handled now: the next request empties the transport and the mails.
            $this->work();
            $mails = [...$mails, ...$this->mails()];
            $answers[] = $this->browser->followRedirect()->filter('main')->text();
        }

        self::assertSame($answers[0], $answers[1]);
        self::assertStringContainsString('a message is on its way', $answers[0]);
        self::assertCount(1, $mails);
        self::assertSame('ana@example.org', $mails[0]->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('/^http:\/\/localhost(\S+)$/m', (string) $mails[0]->getTextBody(), $link));
        $this->browser->request('GET', $link[1]);
        self::assertSame(200, $this->answered());

        $ask = function (): Crawler {
            $this->browser->request('GET', '/speakers/link');

            return $this->browser->submitForm('Send me my link', ['email' => 'ana@example.org']);
        };
        $statuses = [];

        for ($sent = 0; $sent < 2; ++$sent) {
            $ask();
            $statuses[] = $this->answered();
        }

        $page = $ask();
        self::assertSame([303, 303, 429], [...$statuses, $this->answered()]);
        self::assertSame(['Too many forms were sent in a short time, and this one was not taken. Wait a while, then send it again.', 'ana@example.org'], [$page->filter('[role=alert]')->text(), $page->filter('#email')->attr('value')]);
        self::assertTrue($this->response()->headers->has('Retry-After'));
    }

    /**
     * A space never answered « no times » from « not said » the same way.
     */
    public function testNeverAndNotYetAreShownApart(): void
    {
        $ana = $this->speaker();
        $token = $this->token($ana);
        self::assertSame('unknown', $this->space($token)->filter('[name=answer][checked]')->attr('value'));
        $this->submit('availability', ['answer' => 'never']);
        self::assertSame('never', $this->browser->followRedirect()->filter('[name=answer][checked]')->attr('value'));
        self::assertEquals(new AvailabilityWindows([]), $this->service(SpeakerEvents::class)->participations('spring')[0]->availability(new DateTimeZone('UTC')));
        $this->submit('availability', ['answer' => 'unknown']);
        self::assertSame('unknown', $this->browser->followRedirect()->filter('[name=answer][checked]')->attr('value'));
    }

    private function assertKeptPrivate(): void
    {
        $headers = $this->response()->headers;
        self::assertSame(['no-referrer', 'noindex'], [$headers->get('Referrer-Policy'), $headers->get('X-Robots-Tag')]);
        self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $headers->get('Cache-Control'));
    }

    private function file(string $content = "%PDF-1.7\n"): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'phil-speakers');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'photo.jpg', 'image/jpeg', test: true);
    }

    private function queries(Closure $work): int
    {
        $log = $this->service(QueryLog::class);
        $log->clear();
        $work();

        return $log->count();
    }

    private function transport(): InMemoryTransport
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $transport = $container->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * Handles what waits in the transport, and what that sends there, as a worker does.
     */
    private function work(): void
    {
        while ([] !== $envelopes = [...$this->transport()->get()]) {
            foreach ($envelopes as $envelope) {
                $this->service(MessageBusInterface::class)->dispatch($envelope->with(new ReceivedStamp('async')));
                $this->transport()->ack($envelope);
            }
        }
    }

    /**
     * @return list<Email>
     */
    private function mails(): array
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $logger = $container->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $logger);

        return array_values(array_filter($logger->getEvents()->getMessages(), static fn (object $one): bool => $one instanceof Email));
    }
}
