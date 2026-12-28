<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional;

use Closure;
use Override;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Tests\Functional\App\ArticleDocuments;
use Phil\TranslationUi\Tests\Functional\App\QueryLog;
use Phil\TranslationUi\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelBrowser;

abstract class ApplicationTestCase extends TestCase
{
    protected const string ADMIN = '/admin/translations';

    protected TestKernel $kernel;

    protected HttpKernelBrowser $browser;

    private bool $isStarted = false;

    #[Override]
    protected function setUp(): void
    {
        $this->boot($this->environment());
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->isStarted) {
            $this->isStarted = false;
            $this->kernel->shutdown();
            restore_exception_handler();
        }
    }

    /**
     * The environment of the kernel.
     */
    protected function environment(): string
    {
        return 'test';
    }

    protected function boot(string $environment): void
    {
        $this->start($environment)->reset();
    }

    /**
     * The application, on the tables and the files as they are.
     */
    protected function start(string $environment): TestKernel
    {
        $this->kernel = new TestKernel($environment, true);
        $this->kernel->boot();

        $this->isStarted = true;
        $this->browser = new HttpKernelBrowser($this->kernel, ['HTTP_ACCEPT' => 'text/html', 'HTTP_ACCEPT_LANGUAGE' => 'en'], cookieJar: new CookieJar());
        $this->browser->followRedirects(false);

        return $this->kernel;
    }

    protected function get(string $path, ?string $user = 'lead', string $language = 'en'): Crawler
    {
        return $this->browser->request('GET', $path, server: ['HTTP_ACCEPT_LANGUAGE' => $language, ...$this->credentials($user)]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    protected function post(string $path, array $fields, ?string $user = 'lead', string $site = 'same-origin'): Response
    {
        $this->browser->request('POST', $path, $fields, server: ['HTTP_SEC_FETCH_SITE' => $site, ...$this->credentials($user)]);

        return $this->answer();
    }

    /**
     * Sends the form of a page as a browser does, with the button of that action.
     *
     * @param array<string, string> $fields
     */
    protected function send(Crawler $form, string $action, array $fields = [], ?string $user = 'lead'): Response
    {
        $sent = [];

        foreach ($form->filter('input, textarea')->each(static fn (Crawler $field): Crawler => $field) as $field) {
            $value = 'textarea' === $field->nodeName() ? $field->text('', false) : (string) $field->attr('value');
            $sent[(string) $field->attr('name')] = strtr($value, ["\n" => "\r\n"]);
        }

        self::assertSame(SameOriginGuard::FIELD, array_key_first($sent), 'first, so that a form cut short keeps it');

        return $this->post((string) $form->attr('action'), [...$sent, ...$fields, 'action' => $action], $user);
    }

    protected function answer(): Response
    {
        return $this->browser->getResponse();
    }

    protected function translations(): Translations
    {
        $translations = $this->kernel->getContainer()->get('test.translations');
        self::assertInstanceOf(Translations::class, $translations);

        return $translations;
    }

    protected function translate(string $language, string $key, string $target, string $document = 'article:1'): void
    {
        $this->translations()->prepare($document, ArticleDocuments::first(), LanguageTag::of('en'), LanguageTag::of($language));
        $this->translations()->translate($document, LanguageTag::of($language), $key, $target);
    }

    /**
     * How many statements read or write the texts.
     */
    protected function queries(Closure $asked): int
    {
        $log = $this->kernel->getContainer()->get(QueryLog::class);
        self::assertInstanceOf(QueryLog::class, $log);
        $log->clear();
        $asked();

        return $log->touching('phil_translation_segment');
    }

    /**
     * @return array<string, string>
     */
    private function credentials(?string $user): array
    {
        return null === $user ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'test'];
    }
}
