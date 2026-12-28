<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure\Http;

use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\PageChecks;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Phil\LivePreviewBundle\Application\Previews;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Infrastructure\Http\FrameController;
use Phil\LivePreviewBundle\Infrastructure\Http\PreviewController;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Access;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\ListedCheck;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\NoteTarget;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(FrameController::class)]
#[CoversClass(PreviewController::class)]
final class PreviewControllerTest extends TestCase
{
    private const array TRUSTED = ['HTTP_X_PHIL_LIVE_PREVIEW' => '1'];

    /** A bound of the body in these tests, which the longest one fills. */
    private const int BYTES = 100;

    public function testThePageAndItsChecks(): void
    {
        $request = $this->request('{"fields":[["text","<p>é</p>"]]}');
        $request->setLocale('fr');

        $target = new NoteTarget();

        self::assertSame(
            [200, ['html' => '<p>é</p>', 'checks' => [['level' => 'notice', 'message' => 'Result 1', 'detail' => null, 'field' => null]]]],
            $this->ask($request, target: $target),
        );
        self::assertSame(['fr', '1'], [$target->rendered[0]->locale, $target->rendered[0]->id]);
        self::assertSame([200, ['html' => '<p>é</p>', 'checks' => null]], $this->ask($request, 'email'));
    }

    public function testANewContentHasNoIdentifier(): void
    {
        $target = new NoteTarget();
        $response = $this->controller($target)($this->request('{"fields":[]}'), 'note', 'page');

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($target->rendered[0]->id);
    }

    public function testAByteThatIsNotUtf8DoesNotLoseThePreview(): void
    {
        $controller = new PreviewController($this->previews(new NoteTarget(), html: "a\xFFb"), self::BYTES, 2);

        self::assertSame("a\u{FFFD}b", $this->read($controller($this->request('{"fields":[]}'), 'latin', 'page', '1'))[1]['html'] ?? null);
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('origins')]
    public function testOnlyThePanelIsAnswered(array $server, int $status): void
    {
        [$answered, $body] = $this->ask($this->request('{"fields":[]}', $server));

        self::assertSame($status, $answered);

        if (403 === $status) {
            self::assertSame(['error' => 'This request is not allowed.'], $body);
        }
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function origins(): iterable
    {
        yield 'no header' => [[], 403];
        yield 'another value' => [['HTTP_X_PHIL_LIVE_PREVIEW' => '0'], 403];
        yield 'an older browser' => [self::TRUSTED, 200];
        yield 'this site' => [self::TRUSTED + ['HTTP_SEC_FETCH_SITE' => 'same-origin'], 200];
        yield 'no site' => [self::TRUSTED + ['HTTP_SEC_FETCH_SITE' => 'none'], 200];
        yield 'a neighbour' => [self::TRUSTED + ['HTTP_SEC_FETCH_SITE' => 'same-site'], 403];
        yield 'another site' => [self::TRUSTED + ['HTTP_SEC_FETCH_SITE' => 'cross-site'], 403];
    }

    #[DataProvider('bodies')]
    public function testABodyThatCannotBeRead(string $body, int $status, string $message): void
    {
        self::assertSame([$status, ['error' => $message]], $this->ask($this->request($body)));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function bodies(): iterable
    {
        yield 'empty' => ['', 400, 'The body is a JSON object.'];
        yield 'no JSON' => ['fields=a', 400, 'The body is a JSON object.'];
        yield 'too deep' => ['{"fields":[[["a"]]]}', 400, 'The body is a JSON object.'];
        yield 'a number' => ['1', 400, 'The fields are a list of names and values.'];
        yield 'no fields' => ['{}', 400, 'The fields are a list of names and values.'];
        yield 'too many fields' => ['{"fields":[["a",""],["b",""],["c",""]]}', 413, 'A preview reads 2 fields at most.'];
        yield 'too long' => [str_repeat(' ', self::BYTES + 1), 413, 'A preview reads 100 bytes at most.'];
    }

    public function testTheLongestBodyIsRead(): void
    {
        self::assertSame(200, $this->ask($this->request(str_pad('{"fields":[["a",""],["b",""]]}', self::BYTES)))[0]);
    }

    public function testAnUnavailableContentIsNotFound(): void
    {
        self::assertSame([404, ['error' => PreviewNotFound::create()->getMessage()]], $this->ask($this->request('{"fields":[]}'), 'poster'));
    }

    public function testTooLongAPageIsRefused(): void
    {
        $controller = new PreviewController($this->previews(new NoteTarget(), html: str_repeat('a', Previews::MAX_PAGE_BYTES + 1)), self::BYTES, 2);

        self::assertSame([413, ['error' => 'A preview shows a page of 4194304 bytes at most.']], $this->read($controller($this->request('{"fields":[]}'), 'latin', 'email', '1')));
    }

    public function testTheFrameRunsNoScriptAndIsFramedByThisSiteOnly(): void
    {
        $response = new FrameController()();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('<!doctype html><html data-phil-live-preview-frame><head><meta charset="utf-8"><title></title></head><body>', $response->getContent());
        $headers = $response->headers->all();
        unset($headers['date']);
        self::assertSame([
            'content-type' => ['text/html; charset=UTF-8'],
            'content-security-policy' => ["script-src 'none'; object-src 'none'; base-uri 'self'; form-action 'none'; frame-ancestors 'self'"],
            'x-frame-options' => ['SAMEORIGIN'],
            'x-content-type-options' => ['nosniff'],
            'x-robots-tag' => ['noindex, nofollow'],
            'referrer-policy' => ['same-origin'],
            'cache-control' => ['no-store, private'],
        ], $headers);
    }

    /**
     * @return array{int, array<array-key, mixed>}
     */
    private function ask(Request $request, string $mode = 'page', NoteTarget $target = new NoteTarget()): array
    {
        return $this->read($this->controller($target)($request, 'note', $mode, '1'));
    }

    /**
     * @return array{int, array<array-key, mixed>}
     */
    private function read(Response $response): array
    {
        self::assertSame(
            ['no-store, private', 'nosniff', 'noindex, nofollow', 'application/json'],
            array_map($response->headers->get(...), ['Cache-Control', 'X-Content-Type-Options', 'X-Robots-Tag', 'Content-Type']),
        );
        // What HTML would read is escaped, as JsonResponse does by default.
        self::assertStringNotContainsString('<', (string) $response->getContent());
        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return [$response->getStatusCode(), $body];
    }

    /**
     * @param array<string, string> $server
     */
    private function request(string $body, array $server = self::TRUSTED): Request
    {
        return Request::create('/render', 'POST', server: $server, content: $body);
    }

    private function controller(NoteTarget $target): PreviewController
    {
        return new PreviewController($this->previews($target), self::BYTES, 2);
    }

    private function previews(NoteTarget $target, string $html = ''): Previews
    {
        return new Previews(new PreviewTargets([$target, new NoteTarget('latin', $html)]), new Access(), new PreviewMarkers(), new PageChecks([new ListedCheck(1)], Words::translator()));
    }
}
