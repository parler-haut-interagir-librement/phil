<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit\Infrastructure;

use Phil\ActivitypubBundle\Application\ShareLink;
use Phil\ActivitypubBundle\Infrastructure\Http\ShareController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(ShareController::class)]
final class ShareControllerTest extends TestCase
{
    private const string PAGE = 'https://example.com/a';

    /**
     * @return iterable<string, array{Request, int, array<string, mixed>}>
     */
    public static function requests(): iterable
    {
        $asked = ['activitypub_layout' => ShareController::LAYOUT, 'page' => self::PAGE, 'title' => '', 'server' => '', 'link' => null, 'host' => null, 'refused' => false];
        $path = '/share-to-fediverse?url='.rawurlencode(self::PAGE);
        $post = static fn (mixed $server): Request => Request::create($path, 'POST', ['server' => $server]);

        yield 'the form' => [Request::create($path.'&title=%20Title%20'), 200, ['title' => 'Title'] + $asked];
        yield 'a title that is a list' => [Request::create($path.'&title[]=a'), 200, $asked];
        yield 'a title that is not text' => [Request::create($path.'&title=%ff'), 200, $asked];
        yield 'a title too long' => [Request::create($path.'&title='.str_repeat('a', 301)), 200, ['title' => str_repeat('a', 300)] + $asked];
        yield 'accents too long' => [Request::create($path.'&title='.str_repeat('%C3%A9', 301)), 200, ['title' => str_repeat('é', 300)] + $asked];
        yield 'a server with accents too long' => [$post(str_repeat('é', 256)), 422, ['server' => str_repeat('é', 255), 'refused' => true] + $asked];
        yield 'a server in the address, where the logs would keep it' => [Request::create($path.'&server=mastodon.social'), 200, $asked];
        yield 'a server' => [$post(' mastodon.social '), 200, ['server' => 'mastodon.social', 'link' => 'https://mastodon.social/share?text='.rawurlencode(self::PAGE), 'host' => 'mastodon.social'] + $asked];
        yield 'a server that hides another' => [$post('https://mastodon.social@evil.example/'), 200, ['server' => 'https://mastodon.social@evil.example/', 'link' => 'https://evil.example/share?text='.rawurlencode(self::PAGE), 'host' => 'evil.example'] + $asked];

        $sent = ['server' => 'mastodon.social', 'link' => 'https://mastodon.social/share?text='.rawurlencode(self::PAGE), 'host' => 'mastodon.social'] + $asked;
        $from = static function (array $headers) use ($path): Request {
            $request = Request::create('https://example.com'.$path, 'POST', ['server' => 'mastodon.social']);
            $request->headers->add($headers);

            return $request;
        };

        yield 'sent from the page' => [$from(['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'null']), 200, $sent];
        yield 'sent again by the reader' => [$from(['Sec-Fetch-Site' => 'none']), 200, $sent];
        yield 'an older browser, without a referrer' => [$from(['Origin' => 'null']), 200, $sent];
        yield 'an older browser' => [$from(['Origin' => 'https://example.com']), 200, $sent];
        yield 'sent from another site' => [$from(['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'null']), 403, $asked];
        yield 'sent from a subdomain' => [$from(['Sec-Fetch-Site' => 'same-site']), 403, $asked];
        yield 'sent from another site by an older browser' => [$from(['Origin' => 'https://evil.example']), 403, $asked];

        $link = Request::create('https://example.com'.$path);
        $link->headers->set('Sec-Fetch-Site', 'cross-site');
        yield 'a link of another site to the page' => [$link, 200, $asked];
        yield 'no server' => [$post(' '), 200, $asked];
        yield 'a server that is a list' => [$post(['x']), 200, $asked];
        yield 'what is no server' => [$post('javascript:alert(1)'), 422, ['server' => 'javascript:alert(1)', 'refused' => true] + $asked];
        yield 'a server too long' => [$post(str_repeat('a', 256)), 422, ['server' => str_repeat('a', 255), 'refused' => true] + $asked];
    }

    /**
     * @param array<string, mixed> $variables
     */
    #[DataProvider('requests')]
    public function testThePage(Request $request, int $status, array $variables): void
    {
        $response = $this->controller()($request);

        self::assertSame($status, $response->getStatusCode());
        self::assertEquals($variables, json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(['no-store, private', 'no-referrer', 'noindex'], [$response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy'), $response->headers->get('X-Robots-Tag')]);
    }

    public function testAPageOfAnotherSiteIsNotFound(): void
    {
        self::assertSame(404, $this->controller()(Request::create('/share-to-fediverse?url=https://other.example/'))->getStatusCode());
        self::assertSame(404, $this->controller()(Request::create('/share-to-fediverse'))->getStatusCode());
    }

    private function controller(): ShareController
    {
        $names = ['activitypub_layout', 'page', 'title', 'server', 'link', 'host', 'refused'];
        $template = '{'.implode(',', array_map(static fn (string $name): string => \sprintf('"%1$s":{{ %1$s|json_encode|raw }}', $name), $names)).'}';

        return new ShareController(new ShareLink(['example.com']), new Environment(new ArrayLoader(['@PhilActivitypub/share.html.twig' => $template])));
    }
}
