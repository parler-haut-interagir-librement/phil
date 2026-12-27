<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Infrastructure\Http;

use Override;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Message\SendRequestedLinks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\Http\FeedbackController;
use Phil\SpeakersBundle\Infrastructure\Http\LinkRequestController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerPageController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerSpaceController;
use Phil\SpeakersBundle\Infrastructure\RateLimiter\PageRateLimiter;
use Phil\SpeakersBundle\Infrastructure\Security\SignedInAttendee;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Tokens;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * What the controllers answer and hand to the templates, which are here the variables they are given.
 */
#[CoversClass(SpeakerSpaceController::class)]
#[CoversClass(SpeakerPageController::class)]
#[CoversClass(FeedbackController::class)]
#[CoversClass(LinkRequestController::class)]
#[CoversClass(SignedInAttendee::class)]
final class ControllersTest extends TestCase
{
    private const array HEADERS = ['no-store, private', 'no-referrer', 'noindex'];

    private World $world;

    private string $ana;

    private string $talk;

    private string $token;

    #[Override]
    protected function setUp(): void
    {
        $this->world = World::inMemory();
        $this->world->event();

        $this->ana = $this->world->speaker('Ana', 'spring')->id;
        $this->talk = $this->world->talk($this->ana)->id;
        $this->token = $this->world->token($this->ana);
        $this->world->registrations->people = [new Attendee('zoe', 'Zoé')];
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->world->removeFiles();
    }

    public function testTheSpaceIsShownAndKeptPrivate(): void
    {
        [$response, $given] = $this->space(Request::create('/', parameters: ['token' => $this->token, 'saved' => 'profile']));
        self::assertSame([200, self::HEADERS], [$response->getStatusCode(), $this->headers($response)]);
        self::assertSame([
            'layout' => 'the layout',
            'space' => $this->ana,
            'link' => 'https://example.org/speakers/space?token='.$this->token,
            'token_parameter' => 'token',
            'token' => $this->token,
            'csrf_token' => 'phil_speakers_space',
            'max_megabytes' => 50,
            'max_slides' => 3,
            'saved' => 'profile',
        ], $given);

        foreach (['unknown', ''] as $saved) {
            self::assertNull($this->space(Request::create('/', parameters: ['token' => $this->token, 'saved' => $saved]))[1]['saved']);
        }

        [$response, $given] = $this->space(Request::create('/', parameters: ['token' => 'unknown']));
        self::assertSame([404, self::HEADERS, ['layout' => 'the layout', 'space' => null]], [$response->getStatusCode(), $this->headers($response), $given]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('actions')]
    public function testAnActionThenTheSpaceAgain(array $fields, string $read): void
    {
        $slides = $this->world->slides->addAddress($this->talk, 'Deck', 'https://example.org/deck')->id;
        $fields = array_map(fn (mixed $value): mixed => ['TALK' => $this->talk, 'SLIDES' => $slides][\is_string($value) ? $value : ''] ?? $value, $fields);
        [$response] = $this->space($this->post($fields));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame([303, 'https://example.org/speakers/space?token='.$this->token.'&saved='.(\is_string($fields['action']) ? $fields['action'] : ''), self::HEADERS], [$response->getStatusCode(), $response->getTargetUrl(), $this->headers($response)]);
        $view = $this->world->space->view($this->token);
        self::assertNotNull($view);
        $shown = $view->talks[0];
        self::assertSame($read, implode(' ', [$view->profile->name, $view->biography, $view->published ? 'public' : 'private', implode(',', World::shown($view->availability ?? World::windows())), $shown->talk->title(), $shown->talk->description(), implode(',', array_map(static fn (Slides $one): string => $one->label.':'.$one->audience->value, $shown->slides)), $shown->messagesLeft]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function actions(): iterable
    {
        yield 'the profile' => [['action' => 'profile', 'name' => 'Ana Lopes', 'event_biography' => 'Here', 'published' => '1'], 'Ana Lopes Here public  Maps  Deck:speakers 5'];
        yield 'the availability' => [['action' => 'availability', 'answer' => 'windows', 'from' => ['2027-04-10T09:00'], 'until' => ['2027-04-10T12:00']], 'Ana  private 10 09:00-12:00 Maps  Deck:speakers 5'];
        yield 'the talk' => [['action' => 'talk', 'talk' => 'TALK', 'title' => 'Atlas', 'description' => 'Drawn', 'revision' => '1'], 'Ana  private  Atlas Drawn Deck:speakers 5'];
        yield 'slides' => [['action' => 'slides', 'talk' => 'TALK', 'label' => 'Notes', 'url' => 'https://example.org/notes'], 'Ana  private  Maps  Deck:speakers,Notes:speakers 5'];
        yield 'slides for everyone' => [['action' => 'slides', 'talk' => 'TALK', 'label' => 'Notes', 'url' => 'https://example.org/notes', 'everyone' => '1'], 'Ana  private  Maps  Deck:speakers,Notes:everyone 5'];
        yield 'fewer slides' => [['action' => 'remove_slides', 'talk' => 'TALK', 'slides' => 'SLIDES'], 'Ana  private  Maps   5'];
        yield 'a message' => [['action' => 'message', 'talk' => 'TALK', 'subject' => 'Hello', 'body' => 'Come early.'], 'Ana  private  Maps  Deck:speakers 4'];
    }

    public function testAFileOfSlides(): void
    {
        $fields = ['action' => 'slides', 'talk' => $this->talk, 'label' => 'Deck', 'url' => 'https://example.org/deck', 'everyone' => '1'];
        $this->space($this->post($fields, new UploadedFile($this->world->file(), 'deck.pdf', test: true)));
        [$kept] = $this->world->talkRows->slidesOf([$this->talk])[$this->talk];
        self::assertSame(['application/pdf', null, SlidesAudience::Everyone], [$kept->mimeType, $kept->url, $kept->audience]);

        [$response, $given] = $this->space($this->post($fields, new UploadedFile($this->world->file(), 'deck.pdf', error: \UPLOAD_ERR_PARTIAL, test: true)));
        self::assertSame([422, 'refusal.slides_upload'], [$response->getStatusCode(), $given['refusal']]);

        $sent = $this->spaceController()->slides(Request::create('/', parameters: ['token' => $this->token]), $kept->id);
        self::assertSame([200, 'application/pdf', self::HEADERS], [$sent->getStatusCode(), $sent->headers->get('Content-Type'), $this->headers($sent)]);
    }

    /**
     * @param array<string, mixed>  $fields
     * @param array<string, string> $server
     */
    #[DataProvider('refusals')]
    public function testARefusalIsSaidOnThePage(array $fields, string $key, ?string $posted, array $server = []): void
    {
        [$response, $given] = $this->space($this->post(['talk' => $this->talk] + $fields, server: $server));
        self::assertSame([422, self::HEADERS], [$response->getStatusCode(), $this->headers($response)]);
        self::assertSame([$key, $fields['action'] ?? '', $posted, $this->ana, null], [$given['refusal'], $given['refusal_action'], $given['posted'], $given['space'], $given['saved']]);
        self::assertSame([$this->talk, 'refusal.line' === $key ? ['%max%' => 120] : []], [$given['refusal_talk'], $given['refusal_parameters']]);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string|null, 3?: array<string, string>}>
     */
    public static function refusals(): iterable
    {
        yield 'the name' => [['action' => 'profile', 'name' => ''], 'refusal.line', ''];
        yield 'the token against forgery' => [['action' => 'profile', 'name' => 'X', '_token' => 'other'], 'refusal.csrf', 'X'];
        yield 'the token against forgery first' => [['action' => 'unknown', 'name' => 'X', '_token' => 'other', 'complete' => null], 'refusal.csrf', 'X'];
        yield 'cut short' => [['action' => 'profile', 'name' => 'X', 'complete' => null], 'refusal.cut_short', null];
        yield 'a body with its length' => [['action' => 'profile', 'name' => ''], 'refusal.line', '', ['HTTP_CONTENT_LENGTH' => '20']];
    }

    /**
     * The page of a refusal shows what another request changed meanwhile.
     */
    public function testTheSpaceIsReadAgainAfterARefusal(): void
    {
        $tokens = self::createStub(CsrfTokenManagerInterface::class);
        $tokens->method('getToken')->willReturn(new CsrfToken('phil_speakers_space', 'x'));
        $tokens->method('isTokenValid')->willReturnCallback(function (): bool {
            $this->world->speakers->revise($this->ana, new SpeakerProfile('Ana Lopes'));

            return false;
        });
        $twig = $this->twig(['space' => '{{ space.profile.name }}, {{ max_megabytes }}']);
        $slides = new TalkSlides($this->world->talkRows, $this->world->storage, $this->world->clock, maxBytes: 2097151);
        $controller = new SpeakerSpaceController($this->world->space, $slides, $this->world->format, $twig, $tokens);
        self::assertSame('Ana Lopes, 1', $controller->space($this->post(['action' => 'profile', 'name' => 'X']))->getContent());
    }

    /**
     * PHP drops the whole body past `post_max_size`.
     */
    public function testABodyPhpDropped(): void
    {
        foreach (['1' => 'refusal.slides_upload', '0' => 'refusal.csrf'] as $length => $key) {
            [$response, $given] = $this->space(Request::create('/?token='.$this->token, 'POST', server: ['HTTP_CONTENT_LENGTH' => (string) $length]));
            self::assertSame([422, $key, ''], [$response->getStatusCode(), $given['refusal'], $given['refusal_action']]);
        }
    }

    public function testWhatIsNotFoundOrMalformedKeepsTheHeaders(): void
    {
        $controller = $this->spaceController();
        $theirs = $this->world->slides->addAddress($this->world->talk()->id, 'Deck', 'https://example.org/deck')->id;
        $gone = $this->world->slides->addFile($this->talk, 'Gone', $this->world->file())->id;
        $this->world->removeFiles();

        foreach ([
            fn (): Response => $controller->space($this->post(['action' => 'talk', 'talk' => 'unknown', 'title' => 'X', 'revision' => '1'])),
            fn (): Response => $controller->slides(Request::create('/', parameters: ['token' => $this->token]), $theirs),
            fn (): Response => $controller->slides(Request::create('/', parameters: ['token' => $this->token]), $gone),
            static fn (): Response => $controller->slides(Request::create('/', parameters: ['token' => 'unknown']), $gone),
        ] as $request) {
            $this->assertFails(NotFoundHttpException::class, 404, $request);
        }

        $malformed = $this->assertFails(BadRequestHttpException::class, 400, fn (): Response => $controller->space($this->post(['action' => 'erase'])));
        self::assertSame('The form names no action of the space.', $malformed->getPrevious()?->getMessage());
    }

    public function testThePublicPageAndItsSlides(): void
    {
        $twig = $this->twig(['speaker' => '{{ {layout: layout, page: page.id}|json_encode|raw }}']);
        $controller = new SpeakerPageController($this->world->pages, $this->world->slides, $twig, 'the layout');
        $kept = $this->world->slides->addFile($this->talk, 'Kept', $this->world->file())->id;
        $open = $this->world->slides->addFile($this->talk, 'Open', $this->world->file(), SlidesAudience::Everyone)->id;

        foreach ([fn (): Response => $controller->page($this->ana), static fn (): Response => $controller->slides($kept)] as $request) {
            try {
                $request();
                self::fail('It was shown.');
            } catch (NotFoundHttpException $notFound) {
                self::assertSame([], $notFound->getHeaders());
            }
        }

        $this->world->speakers->publish($this->ana, true);
        self::assertSame(['layout' => 'the layout', 'page' => $this->ana], json_decode((string) $controller->page($this->ana)->getContent(), true));
        self::assertSame('attachment; filename=Open.pdf', $controller->slides($open)->headers->get('Content-Disposition'));
    }

    public function testTheFeedbackOfAnAttendee(): void
    {
        self::assertSame([403, ['layout' => 'the layout', 'talk' => $this->talk, 'open' => false, 'known' => false, 'given' => null, 'csrf' => 'phil_speakers_feedback', 'refusal' => null, 'parameters' => null, 'posted' => null, 'saved' => false]], $this->feedback(null));
        self::assertSame([200, false, true], [$this->feedback('zoe')[0], $this->feedback('zoe')[1]['open'], $this->feedback('zoe')[1]['known']]);
        $this->world->clock->modify('2027-04-10 15:00');
        self::assertTrue($this->feedback('zoe', query: ['saved' => '1'])[1]['open']);

        [$status, $given] = $this->feedback('zoe', ['rating' => '4', 'comment' => 'Clear', 'signature' => 'Zoé']);
        self::assertSame([303, '/feedback?saved=1'], [$status, $given['target']]);
        $kept = $this->world->feedback->of($this->talk, 'zoe');
        self::assertInstanceOf(Feedback::class, $kept);
        self::assertSame([4, 'Clear', 'Zoé'], [$kept->rating(), $kept->comment(), $kept->signature()]);
        self::assertSame([4, true], [$this->feedback('zoe', query: ['saved' => '1'])[1]['given'], $this->feedback('zoe', query: ['saved' => '1'])[1]['saved']]);
    }

    public function testWhatTheFeedbackRefuses(): void
    {
        $this->world->clock->modify('2027-04-10 15:00');

        foreach ([
            'refusal.not_attendee' => [null, ['rating' => '4']],
            'refusal.csrf' => ['zoe', ['rating' => '4', '_token' => 'other', 'complete' => null]],
            'refusal.rating' => ['zoe', ['rating' => '6']],
            'refusal.text' => ['zoe', ['rating' => '4', 'comment' => str_repeat('a', 2001)]],
        ] as $key => [$person, $fields]) {
            [$status, $given] = $this->feedback($person, $fields);
            self::assertSame([422, $key, $fields['rating'], 'refusal.text' === $key ? ['%max%' => 2000] : []], [$status, $given['refusal'], $given['posted'], $given['parameters']]);
        }

        self::assertSame([422, null], [$this->feedback('zoe', ['rating' => '4', 'complete' => null])[0], $this->feedback('zoe', ['rating' => '4', 'complete' => null])[1]['posted']]);
        self::assertSame([], $this->world->feedback->ofPerson('zoe'));
        $this->world->talks->publish($this->talk, false);

        foreach ([$this->talk, 'unknown'] as $talk) {
            try {
                $this->feedbackController('zoe')->feedback(Request::create('/feedback'), $talk);
                self::fail('The page was shown.');
            } catch (NotFoundHttpException $notFound) {
                self::assertSame(404, $notFound->getStatusCode());
            }
        }
    }

    /**
     * The count is by person, whatever their network, and by network for someone nobody knows.
     */
    public function testTooManyOpinions(): void
    {
        $this->world->clock->modify('2027-04-10 15:00');
        $this->world->registrations->people[] = new Attendee('ben', 'Ben');
        $limiter = $this->limiter(1);
        $send = fn (?string $person, string $address): Response => $this->feedbackController($person, $limiter)->feedback(Request::create('/feedback', 'POST', ['rating' => '4', '_token' => 'phil_speakers_feedback', 'complete' => '1'], server: ['REMOTE_ADDR' => $address]), $this->talk);
        self::assertSame([303, 429, 303, 422, 429, 422], [
            $send('zoe', '192.0.2.1')->getStatusCode(),
            $send('zoe', '192.0.2.2')->getStatusCode(),
            $send('ben', '192.0.2.1')->getStatusCode(),
            $send(null, '192.0.2.1')->getStatusCode(),
            $send(null, '192.0.2.1')->getStatusCode(),
            $send(null, '192.0.2.2')->getStatusCode(),
        ]);

        $refused = $send('zoe', '192.0.2.1');
        $given = (array) json_decode((string) $refused->getContent(), true);
        self::assertSame(['refusal.too_many_requests', '4'], [$given['refusal'], $given['posted']]);
        self::assertGreaterThan(time(), strtotime((string) $refused->headers->get('Retry-After')));
        self::assertSame(['no-store, private', 'noindex'], [$refused->headers->get('Cache-Control'), $refused->headers->get('X-Robots-Tag')]);
        self::assertSame(200, $this->feedbackController('zoe', $limiter)->feedback(Request::create('/feedback'), $this->talk)->getStatusCode());
        self::assertFalse($this->feedbackController('zoe', $limiter)->feedback(Request::create('/feedback'), $this->talk)->headers->has('Retry-After'));
    }

    /**
     * The answer is the same for a speaker, for someone else, and when the mail fails.
     */
    public function testALinkAskedForAgain(): void
    {
        $shown = ['layout' => 'the layout', 'csrf' => 'phil_speakers_link', 'refusal' => null, 'email' => '', 'sent' => false];
        self::assertSame([200, $shown, null], $this->link());
        self::assertSame([200, array_replace($shown, ['sent' => true]), null], $this->link(query: ['sent' => '1']));

        foreach (['ana@example.org', 'nobody@example.org', ' Ana@Example.org '] as $address) {
            self::assertSame([303, ['target' => '/app.php/link?sent=1'], null], $this->link(['email' => $address]));
        }

        self::assertEquals([new SendRequestedLinks('ana@example.org'), new SendRequestedLinks('nobody@example.org'), new SendRequestedLinks('ana@example.org')], $this->world->bus->messages);

        $this->world->bus->failure = new TransportException('No server.');
        $logger = new BufferingLogger();
        self::assertSame([303, ['target' => '/app.php/link?sent=1'], null], $this->link(['email' => 'ana@example.org'], logger: $logger));
        self::assertSame([['error', "A speaker's link asked for on the page could not be sent.", ['exception' => $this->world->bus->failure]]], $logger->cleanLogs());
        self::assertSame(303, $this->link(['email' => 'ana@example.org'])[0]);
    }

    public function testWhatTheLinkRequestRefuses(): void
    {
        foreach (['refusal.email' => ['email' => 'ana'], 'refusal.csrf' => ['email' => 'ana@example.org', '_token' => 'other']] as $key => $fields) {
            [$status, $given, $retry] = $this->link($fields);
            self::assertSame([422, $key, $fields['email'], null], [$status, $given['refusal'], $given['email'], $retry]);
        }

        self::assertSame([422, 'refusal.email'], [$this->link(['email' => ' '])[0], $this->link([])[1]['refusal']]);
        self::assertSame([], $this->world->bus->messages);

        $without = new LinkRequestController($this->world->links, $this->limiter(), $this->limiter(), $this->twig(['link' => '{{ csrf_token is null ? "none" }}']));
        self::assertSame('none', $without->request(Request::create('/link'))->getContent());
        self::assertSame(303, $without->request(Request::create('/link', 'POST', ['email' => 'ana@example.org']))->getStatusCode());
    }

    /**
     * So many from one network, then so many for one address whoever asks, a speaker's or not.
     */
    public function testTooManyLinksAskedFor(): void
    {
        [$networks, $addresses] = [$this->limiter(3), $this->limiter(1)];
        $ask = fn (string $email, string $from): array => $this->link(['email' => $email], networks: $networks, addresses: $addresses, from: $from);

        foreach (['ana@example.org' => '192.0.2.1', 'nobody@example.org' => '192.0.2.2'] as $email => $from) {
            [[$first], [$second, $given, $retry]] = [$ask($email, $from), $ask($email, $from)];
            self::assertSame([303, 429, 'refusal.too_many_requests', $email], [$first, $second, $given['refusal'], $given['email']]);
            self::assertGreaterThan(time(), strtotime((string) $retry));
            self::assertSame(429, $ask($email, '192.0.2.9')[0]);
        }

        self::assertSame([303, 429], [$ask('one@example.org', '192.0.2.1')[0], $ask('two@example.org', '192.0.2.1')[0]]);
        // Refused for its network, the request did not count for the address.
        self::assertSame(303, $ask('two@example.org', '192.0.2.3')[0]);
        self::assertCount(4, $this->world->bus->messages);
    }

    public function testWithoutTheProtectionAgainstForgery(): void
    {
        $twig = $this->twig(['feedback' => '{{ csrf_token is null ? "none" }}', 'space' => '{{ csrf_token is null ? "none" }}']);
        $space = new SpeakerSpaceController($this->world->space, $this->world->slides, $this->world->format, $twig);
        self::assertSame('none', $space->space(Request::create('/', parameters: ['token' => $this->token]))->getContent());
        self::assertSame(303, $space->space($this->post(['action' => 'profile', 'name' => 'Ana', '_token' => null]))->getStatusCode());

        $this->world->clock->modify('2027-04-10 15:00');
        $feedback = new FeedbackController($this->world->feedback, $this->world->talkRows, $this->identity('zoe'), $this->world->clock, $this->limiter(), $twig);
        self::assertSame('none', $feedback->feedback(Request::create('/feedback'), $this->talk)->getContent());
        self::assertSame(303, $feedback->feedback(Request::create('/feedback', 'POST', ['rating' => '4', 'complete' => '1']), $this->talk)->getStatusCode());
        $address = Request::create('/app.php/feedback', 'POST', ['rating' => '4', 'complete' => '1'], server: ['SCRIPT_FILENAME' => 'app.php', 'SCRIPT_NAME' => '/app.php']);
        self::assertSame('/app.php/feedback?saved=1', $feedback->feedback($address, $this->talk)->headers->get('Location'));
        self::assertNull(new SignedInAttendee()->current());
        $tokens = new TokenStorage();
        $tokens->setToken(new NullToken());
        self::assertNull(new SignedInAttendee($tokens)->current());
    }

    /**
     * @param array<string, mixed>  $fields
     * @param array<string, string> $server
     */
    private function post(array $fields, ?UploadedFile $file = null, array $server = []): Request
    {
        $fields = array_filter($fields + ['_token' => 'phil_speakers_space', 'complete' => '1'], static fn (mixed $value): bool => null !== $value);

        return Request::create('/?token='.$this->token, 'POST', $fields, files: $file instanceof UploadedFile ? ['file' => $file] : [], server: $server);
    }

    private function spaceController(): SpeakerSpaceController
    {
        $twig = $this->twig(['space' => <<<'TWIG'
            {{ {layout: layout, space: space is null ? null : space.speaker}|merge(link is defined ? {link: link, token_parameter: token_parameter, token: token, csrf_token: csrf_token, max_megabytes: max_megabytes, max_slides: max_slides, saved: saved} : {})|merge(refusal is defined ? {refusal: refusal.key, refusal_action: refusal.action, refusal_talk: refusal.talk, refusal_parameters: refusal.parameters, posted: posted is null ? null : (posted.name ?? '')} : {})|json_encode|raw }}
            TWIG]);

        return new SpeakerSpaceController($this->world->space, $this->world->slides, $this->world->format, $twig, new Tokens(), 'the layout');
    }

    /**
     * @return array{Response, array<array-key, mixed>}
     */
    private function space(Request $request): array
    {
        $response = $this->spaceController()->space($request);

        return [$response, (array) json_decode((string) $response->getContent(), true)];
    }

    private function feedbackController(?string $person, ?PageRateLimiter $limiter = null): FeedbackController
    {
        $twig = $this->twig(['feedback' => '{{ {layout: layout, talk: talk.id, open: open, known: known, given: given.rating ?? null, csrf: csrf_token, refusal: refusal.key ?? null, parameters: refusal.parameters ?? null, posted: posted.rating ?? null, saved: saved}|json_encode|raw }}']);

        return new FeedbackController($this->world->feedback, $this->world->talkRows, $this->identity($person), $this->world->clock, $limiter ?? $this->limiter(), $twig, new Tokens(), 'the layout');
    }

    /**
     * @param array<string, string|null>|null $fields
     * @param array<string, string>           $query
     *
     * @return array{int, array<array-key, mixed>}
     */
    private function feedback(?string $person, ?array $fields = null, array $query = []): array
    {
        $request = null === $fields
            ? Request::create('/feedback', parameters: $query)
            : Request::create('/feedback', 'POST', array_filter($fields + ['_token' => 'phil_speakers_feedback', 'complete' => '1'], static fn (?string $value): bool => null !== $value));
        $response = $this->feedbackController($person)->feedback($request, $this->talk);
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);

        return [$response->getStatusCode(), $response instanceof RedirectResponse ? ['target' => $response->getTargetUrl()] : (array) json_decode((string) $response->getContent(), true)];
    }

    /**
     * @param array<string, string>|null $fields
     * @param array<string, string>      $query
     *
     * @return array{int, array<array-key, mixed>, string|null} the status, what the page is given, and `Retry-After`
     */
    private function link(?array $fields = null, array $query = [], ?PageRateLimiter $networks = null, ?PageRateLimiter $addresses = null, string $from = '192.0.2.1', ?BufferingLogger $logger = null): array
    {
        $twig = $this->twig(['link' => '{{ {layout: layout, csrf: csrf_token, refusal: refusal, email: email, sent: sent}|json_encode|raw }}']);
        $controller = new LinkRequestController($this->world->links, $networks ?? $this->limiter(), $addresses ?? $this->limiter(), $twig, new Tokens(), 'the layout', $logger);
        $server = ['REMOTE_ADDR' => $from, 'SCRIPT_FILENAME' => 'app.php', 'SCRIPT_NAME' => '/app.php'];
        $response = $controller->request(null === $fields ? Request::create('/app.php/link', parameters: $query, server: $server) : Request::create('/app.php/link', 'POST', $fields + ['_token' => 'phil_speakers_link'], server: $server));
        self::assertSame(['no-store, private', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('X-Robots-Tag')]);

        return [$response->getStatusCode(), $response instanceof RedirectResponse ? ['target' => $response->getTargetUrl()] : (array) json_decode((string) $response->getContent(), true), $response->headers->get('Retry-After')];
    }

    private function limiter(int $limit = 100): PageRateLimiter
    {
        return new PageRateLimiter(new RateLimiterFactory(['id' => 'test', 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 hour'], new InMemoryStorage()), World::KEY);
    }

    private function identity(?string $person): SignedInAttendee
    {
        $tokens = new TokenStorage();

        if (null !== $person) {
            $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($person, null), 'main'));
        }

        return new SignedInAttendee($tokens);
    }

    /**
     * @param array<string, string> $templates
     */
    private function twig(array $templates): Environment
    {
        $files = [];

        foreach ($templates as $name => $template) {
            $files['@PhilSpeakers/'.$name.'.html.twig'] = $template;
        }

        return new Environment(new ArrayLoader($files), ['strict_variables' => true]);
    }

    /**
     * @return list<string|null>
     */
    private function headers(Response $response): array
    {
        return [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy'), $response->headers->get('X-Robots-Tag')];
    }

    /**
     * @param class-string<HttpException> $class
     * @param callable(): Response        $request
     */
    private function assertFails(string $class, int $status, callable $request): HttpException
    {
        try {
            $request();
        } catch (HttpException $httpException) {
            self::assertInstanceOf($class, $httpException);
            self::assertSame([$status, ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex']], [$httpException->getStatusCode(), $httpException->getHeaders()]);

            return $httpException;
        }

        self::fail('It was answered.');
    }
}
