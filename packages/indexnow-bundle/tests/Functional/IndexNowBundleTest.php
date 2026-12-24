<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle\Tests\Functional;

use ArrayObject;
use Override;
use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\IndexNow;
use Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow;
use Phil\IndexnowBundle\Infrastructure\Http\KeyFileController;
use Phil\IndexnowBundle\PhilIndexnowBundle;
use Phil\IndexnowBundle\Tests\Functional\App\TestKernel;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[CoversClass(PhilIndexnowBundle::class)]
#[CoversClass(KeyFileController::class)]
#[CoversClass(FlushIndexNow::class)]
final class IndexNowBundleTest extends WebTestCase
{
    private KernelBrowser $browser;

    /**
     * The requests the endpoint received; an object, since the client adds to it while a test reads it.
     *
     * @var ArrayObject<int, array{url: string, body: string}>
     */
    private ArrayObject $requests;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->requests = new ArrayObject();
        $this->browser = self::createClient();
        $this->browser->catchExceptions(true);
        $this->browser->disableReboot();

        $client = self::getContainer()->get('test.indexnow_client');
        self::assertInstanceOf(MockHttpClient::class, $client);
        $client->setResponseFactory(function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? '';
            $this->requests[] = ['url' => $url, 'body' => \is_string($body) ? $body : ''];

            return new MockResponse('', ['http_code' => 202]);
        });
    }

    public function testTheKeyFileOfTheHostIsServedAsPlainText(): void
    {
        $this->browser->request('GET', 'https://example.org/'.TestKernel::KEY.'.txt');

        self::assertResponseIsSuccessful();
        self::assertSame(TestKernel::KEY, $this->browser->getResponse()->getContent());
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Cache-Control', 'max-age=86400, public');
    }

    public function testAKeyFileInAFolderIsServedThereOnly(): void
    {
        $this->browser->request('GET', 'https://docs.example.org/guide/'.TestKernel::FOLDER_KEY.'.txt');
        self::assertResponseIsSuccessful();
        self::assertSame(TestKernel::FOLDER_KEY, $this->browser->getResponse()->getContent());

        $this->browser->request('GET', 'https://docs.example.org/'.TestKernel::FOLDER_KEY.'.txt');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnotherKeyOrHostAnswersNotFound(): void
    {
        foreach (['https://example.org/aaaaaaaaaaaaaaaa.txt', 'https://other.example/'.TestKernel::KEY.'.txt', 'https://docs.example.org/'.TestKernel::KEY.'.txt'] as $url) {
            $this->browser->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testATextFileOfTheApplicationKeepsItsRoute(): void
    {
        $this->browser->request('GET', 'https://example.org/llms-full.txt');

        self::assertResponseIsSuccessful();
        self::assertSame('The text of the application.', $this->browser->getResponse()->getContent());
    }

    /**
     * The recipe leaves `INDEXNOW_KEY` empty: until it is set, no command, message nor response may fail for it.
     */
    public function testWithoutAKeyNothingFailsWhileNoPageIsPublished(): void
    {
        $key = $_SERVER['INDEXNOW_KEY'] ?? null;
        $_SERVER['INDEXNOW_KEY'] = '';

        try {
            $dispatcher = self::getContainer()->get('event_dispatcher');
            self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
            $kernel = self::$kernel;
            self::assertInstanceOf(HttpKernelInterface::class, $kernel);

            $dispatcher->dispatch(new TerminateEvent($kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);
            $dispatcher->dispatch(new ConsoleTerminateEvent(new Command('app:migrate'), new ArrayInput([]), new NullOutput(), Command::SUCCESS), ConsoleEvents::TERMINATE);
            $dispatcher->dispatch(new WorkerMessageHandledEvent(new Envelope(new stdClass()), 'async'), WorkerMessageHandledEvent::class);
            self::assertCount(0, $this->requests);

            $this->expectException(InvalidIndexNow::class);
            $dispatcher->dispatch(new PagePublished(Url::fromString('https://example.org/news/1'), 'en', true, 'news:1'));
        } finally {
            unset($_SERVER['INDEXNOW_KEY']);

            if (null !== $key) {
                $_SERVER['INDEXNOW_KEY'] = $key;
            }
        }
    }

    public function testThePagesPublishedOrRetiredAreSubmittedOnceTheResponseIsSent(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $indexNow = self::getContainer()->get(IndexNow::class);
        self::assertInstanceOf(IndexNow::class, $indexNow);

        $dispatcher->dispatch(new PagePublished(Url::fromString('https://example.org/news/1'), 'en', true, 'news:1'));
        $dispatcher->dispatch(new PageRetired(Url::fromString('https://example.org/news/2'), 'en', true, 'news:2'));
        $dispatcher->dispatch(new PagePublished(Url::fromString('https://example.org/draft'), 'en', false, 'news:3'));

        self::assertSame(2, $indexNow->pending());
        self::assertCount(0, $this->requests);

        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $dispatcher->dispatch(new TerminateEvent($kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);

        self::assertSame(0, $indexNow->pending());
        self::assertCount(1, $this->requests);
        $request = $this->requests[0];
        self::assertIsArray($request);
        self::assertSame('https://api.indexnow.org/indexnow', $request['url']);
        $body = json_decode($request['body'], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['https://example.org/news/1', 'https://example.org/news/2'], $body['urlList']);

        $dispatcher->dispatch(new TerminateEvent($kernel, Request::create('/'), new Response()), KernelEvents::TERMINATE);
        self::assertCount(1, $this->requests, 'An empty queue sends nothing.');
    }

    public function testTheQueueIsAlsoSubmittedAfterACommandAndAfterEachMessage(): void
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $events = [
            ConsoleEvents::TERMINATE => new ConsoleTerminateEvent(new Command('app:publish'), new ArrayInput([]), new NullOutput(), Command::SUCCESS),
            WorkerMessageHandledEvent::class => new WorkerMessageHandledEvent(new Envelope(new stdClass()), 'async'),
        ];
        $index = 0;

        foreach ($events as $name => $event) {
            $dispatcher->dispatch(new PagePublished(Url::fromString('https://docs.example.org/guide/'.$index), 'en', true, 'doc:'.$index));
            $dispatcher->dispatch($event, $name);

            self::assertCount(++$index, $this->requests, $name);
            $request = $this->requests[$index - 1];
            self::assertIsArray($request);
            self::assertStringContainsString('"keyLocation":"https://docs.example.org/guide/'.TestKernel::FOLDER_KEY.'.txt"', $request['body']);
        }
    }
}
