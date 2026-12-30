<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Tests\Unit\Infrastructure;

use Phil\FormsAutosaveBundle\Application\DraftKeys;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Application\PlainSealer;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftContent;
use Phil\FormsAutosaveBundle\Domain\ValueObject\DraftKey;
use Phil\FormsAutosaveBundle\Infrastructure\Http\DraftController;
use Phil\FormsAutosaveBundle\Infrastructure\Http\DraftRequest;
use Phil\FormsAutosaveBundle\Infrastructure\Http\Routes;
use Phil\FormsAutosaveBundle\Infrastructure\Memory\InMemoryDraftStore;
use Phil\FormsAutosaveBundle\Tests\Unit\Fixture\FixedOwner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\SameOriginCsrfTokenManager;

#[CoversClass(DraftController::class)]
#[CoversClass(DraftRequest::class)]
#[CoversClass(Routes::class)]
final class HttpTest extends TestCase
{
    private const string TOKEN = 'a-token-of-24-characters';

    private const string KEY = 'abcdefghijklmnop';

    private const array TOO_LARGE = [413, ['type' => 'urn:phil:problem:draft:too-large', 'status' => 413, 'title' => 'Draft too large', 'detail' => 'The draft is larger than the server keeps.']];

    private RequestStack $requests;

    private MockClock $clock;

    private Drafts $drafts;

    private FixedOwner $owner;

    private DraftController $controller;

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
        $this->clock = new MockClock('2026-11-08 15:00:00 UTC');
        $this->drafts = new Drafts(new InMemoryDraftStore(), new PlainSealer(), new DraftKeys('secret'), $this->clock, 60, 200);
        $this->owner = new FixedOwner();
        $guard = new DraftRequest(new SameOriginCsrfTokenManager($this->requests, null, null, [DraftRequest::TOKEN_ID]));
        $this->controller = new DraftController($this->drafts, $guard, $this->owner, 200);
    }

    public function testADraftThroughTheEndpoints(): void
    {
        self::assertSame([204, ''], $this->call('GET'));
        $first = $this->saved(['revision' => null, 'version' => 'v1', 'fields' => ['title' => ['Hello']]]);
        $next = $first + 1;
        $this->clock->sleep(5);
        self::assertSame([200, ['revision' => $next]], $this->call('PUT', ['revision' => $first, 'version' => 'v1', 'fields' => ['title' => ['Hello!'], '0' => []]]));
        self::assertSame([200, ['revision' => $next, 'savedAt' => '2026-11-08T15:00:05+00:00', 'version' => 'v1', 'fields' => ['title' => ['Hello!'], '0' => []]]], $this->call('GET'));
        self::assertSame([409, ['type' => 'urn:phil:problem:draft:conflict', 'status' => 409, 'title' => 'Draft saved elsewhere', 'detail' => 'Another revision of the draft was saved meanwhile.', 'revision' => $next]], $this->call('PUT', ['revision' => $first, 'version' => 'v1', 'fields' => []]));
        self::assertSame([409, ['type' => 'urn:phil:problem:draft:conflict', 'status' => 409, 'title' => 'Draft saved elsewhere', 'detail' => 'Another revision of the draft was saved meanwhile.', 'revision' => $next]], $this->call('PUT', ['version' => 'v1', 'fields' => []]));
        self::assertSame([204, ''], $this->call('DELETE'));
        self::assertSame([204, ''], $this->call('GET'));
    }

    public function testTheNameOfASaveIsAnsweredWithItsDraft(): void
    {
        $this->saved(['version' => 'v', 'fields' => [], 'save' => 'the-name-of-this-save']);
        $read = $this->call('GET')[1];

        self::assertIsArray($read);
        self::assertSame('the-name-of-this-save', $read['save'] ?? null);
    }

    public function testAnEmptyDraftIsAnsweredAsAnObject(): void
    {
        $this->drafts->save('ada', DraftKey::of(self::KEY), null, DraftContent::of('v', []));
        $response = $this->response('GET');

        self::assertStringContainsString('"fields":{}', (string) $response->getContent());
    }

    public function testEveryAnswerIsPrivateAndNeverCached(): void
    {
        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            self::assertSame('no-store, private', $this->response($method, ['version' => 'v', 'fields' => []])->headers->get('Cache-Control'), $method);
        }

        self::assertSame('no-store, private', $this->response('PUT', '{')->headers->get('Cache-Control'));
        self::assertSame('no-store, private', $this->response('GET', trusted: false)->headers->get('Cache-Control'));
    }

    public function testABodyThatIsNoDraftIsRefused(): void
    {
        $refused = [400, ['type' => 'urn:phil:problem:draft:invalid', 'status' => 400, 'title' => 'Invalid draft', 'detail' => 'The key or the body is not one of a draft.']];

        foreach ([
            '{',
            '"text"',
            '{"version":"v","fields":{"a":[["b"]]}}',
            '{"version":"v","fields":{},"more":[[[]]]}',
            ['revision' => '1', 'version' => 'v', 'fields' => []],
            '{"revision":1.5,"version":"v","fields":{}}',
            ['fields' => []],
            ['version' => 'v'],
            ['version' => 'v', 'fields' => [], 'save' => 'too-short'],
            ['version' => 'v', 'fields' => [], 'save' => 1],
        ] as $body) {
            self::assertSame($refused, $this->call('PUT', $body));
        }

        self::assertSame($refused, $this->call('GET', key: 'short'));
        self::assertSame('application/problem+json', $this->response('GET', key: 'short')->headers->get('Content-Type'));
    }

    public function testABodyWithoutLengthIsReadToOneBytePastTwiceTheBoundAndNoFurther(): void
    {
        $stream = $this->stream('{"version":"v","fields":{}}'.str_repeat(' ', 4096));
        $request = $this->streamed($stream);
        $request->headers->remove('Content-Length');

        $response = $this->controller->save($request, self::KEY);

        self::assertSame(self::TOO_LARGE, [$response->getStatusCode(), json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR)]);
        self::assertSame(2 * 200 + 1, ftell($stream));
        self::assertSame([204, ''], $this->call('GET'));
    }

    public function testALengthDeclaredPastTwiceTheBoundIsRefusedUnread(): void
    {
        $stream = $this->stream('{"version":"v","fields":{}}');
        $request = $this->streamed($stream);
        $request->headers->set('Content-Length', '401');

        self::assertSame(413, $this->controller->save($request, self::KEY)->getStatusCode());
        self::assertSame(0, ftell($stream));
    }

    public function testABodyOfTwiceTheBoundIsRead(): void
    {
        $body = '{"version":"v","fields":{}}';
        $request = $this->streamed($this->stream($body.str_repeat(' ', 400 - \strlen($body))));
        $request->headers->remove('Content-Length');

        self::assertSame(200, $this->controller->save($request, self::KEY)->getStatusCode());
    }

    /**
     * @return resource
     */
    private function stream(string $content): mixed
    {
        $stream = fopen('php://temp', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    /**
     * @param resource $stream
     */
    private function streamed(mixed $stream): Request
    {
        $request = new Request([], [], [], ['csrf-token_'.self::TOKEN => 'csrf-token'], [], ['REQUEST_METHOD' => 'PUT'], $stream);
        $this->requests->push($request);
        $request->headers->set(DraftRequest::HEADER, '1');
        $request->headers->set('csrf-token', self::TOKEN);

        return $request;
    }

    public function testADraftTooLargeIsRefused(): void
    {
        $fits = ['version' => 'v', 'fields' => ['a' => [str_repeat('x', 200 - 35)]]];
        self::assertSame(200, \strlen(DraftContent::of('v', $fits['fields'])->toJson()));
        $first = $this->saved($fits);

        self::assertSame(self::TOO_LARGE, $this->call('PUT', ['revision' => $first, 'version' => 'v', 'fields' => ['a' => [str_repeat('x', 166)]]]));
        self::assertSame(self::TOO_LARGE, $this->call('PUT', '{"version":"v","fields":{}}'.str_repeat(' ', 400 - 27 + 1)), 'a body larger than twice the bound is not even read');
        self::assertSame([200, ['revision' => $first + 1]], $this->call('PUT', str_pad('{"revision":'.$first.',"version":"v","fields":{}}', 400)));
    }

    public function testOnlyTheControllerOfASignedInUserIsAnswered(): void
    {
        $refused = [403, ['type' => 'urn:phil:problem:draft:forbidden', 'status' => 403, 'title' => 'Request not allowed', 'detail' => 'Drafts are kept for a signed-in user, from a form of this site.']];

        self::assertSame($refused, $this->call('GET', trusted: false));
        self::assertSame($refused, $this->call('GET', site: 'cross-site'));
        self::assertSame([204, ''], $this->call('GET', site: 'same-origin', token: false), 'reading carries no token');
        self::assertSame($refused, $this->call('PUT', ['version' => 'v', 'fields' => []], token: false));
        self::assertSame($refused, $this->call('DELETE', token: null));
        self::assertSame($refused, $this->call('PUT', ['version' => 'v', 'fields' => []], token: 'another-token-of-24-chars'));
        self::assertSame([204, ''], $this->call('DELETE', site: 'same-origin'));

        $this->owner->user = null;
        self::assertSame($refused, $this->call('GET'));
    }

    public function testEachUserHasTheirOwnDrafts(): void
    {
        $this->call('PUT', ['version' => 'v', 'fields' => ['a' => ['ada']]]);
        $this->owner->user = 'bob';

        self::assertSame([204, ''], $this->call('GET'));
        $this->saved(['version' => 'v', 'fields' => ['a' => ['bob']]]);
    }

    public function testTheGuardNamesTheCookieOfTheToken(): void
    {
        $guard = new DraftRequest(new SameOriginCsrfTokenManager($this->requests, null, null, [DraftRequest::TOKEN_ID]));

        self::assertSame('csrf-token', $guard->cookieName());
        self::assertSame('phil_forms_autosave', DraftRequest::TOKEN_ID);
        self::assertSame('X-Phil-Forms-Autosave', DraftRequest::HEADER);
        self::assertSame(['phil_forms_autosave_draft', 'phil_forms_autosave_draft_save', 'phil_forms_autosave_draft_discard'], [Routes::DRAFT, Routes::SAVE, Routes::DISCARD]);
    }

    /**
     * The revision of a save the server kept.
     *
     * @param array<string, mixed> $body
     */
    private function saved(array $body): int
    {
        [$status, $answer] = $this->call('PUT', $body);
        self::assertSame(200, $status);
        self::assertIsArray($answer);
        self::assertSame(['revision'], array_keys($answer));
        self::assertIsInt($answer['revision']);

        return $answer['revision'];
    }

    /**
     * @param array<string, mixed>|string $body
     *
     * @return array{int, mixed}
     */
    private function call(string $method, array|string $body = [], bool $trusted = true, ?string $site = null, string|false|null $token = self::TOKEN, string $key = self::KEY): array
    {
        $response = $this->response($method, $body, $trusted, $site, $token, $key);
        $content = (string) $response->getContent();

        return Response::HTTP_NO_CONTENT === $response->getStatusCode() ? [204, $content] : [$response->getStatusCode(), json_decode($content, true, 512, \JSON_THROW_ON_ERROR)];
    }

    /**
     * @param array<string, mixed>|string $body
     */
    private function response(string $method, array|string $body = [], bool $trusted = true, ?string $site = null, string|false|null $token = self::TOKEN, string $key = self::KEY): Response
    {
        $cookies = \is_string($token) ? ['csrf-token_'.$token => 'csrf-token'] : [];
        $request = new Request([], [], [], $cookies, [], ['REQUEST_METHOD' => $method], \is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR));
        $this->requests->push($request);

        if ($trusted) {
            $request->headers->set(DraftRequest::HEADER, '1');
        }

        if (false !== $token) {
            $request->headers->set('csrf-token', self::TOKEN);
        }

        if (null !== $site) {
            $request->headers->set('Sec-Fetch-Site', $site);
        }

        return match ($method) {
            'GET' => $this->controller->read($request, $key),
            'PUT' => $this->controller->save($request, $key),
            default => $this->controller->discard($request, $key),
        };
    }
}
