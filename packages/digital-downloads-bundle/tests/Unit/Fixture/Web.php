<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Fixture;

use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\FileContents;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Memory\InMemoryCatalog;
use Phil\DigitalDownloads\Memory\InMemoryClaimStore;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\AfterResponse;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\MailAttempt;
use Phil\DigitalDownloadsBundle\Infrastructure\Routing\PublicOrigin;
use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use Symfony\Bridge\Twig\Extension\RoutingExtension;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Translation\Loader\PhpFileLoader as CatalogLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * The pieces of the bundle's pages on real Twig, routing and translation, with the routes of `config/routes.php`
 * under `/downloads` on `https://shop.example`, a mail transport that records, and the stores in memory. The products
 * are a book for sale, in PDF and EPUB, and a free sample chapter in PDF.
 */
final readonly class Web
{
    public const string PACKAGE = __DIR__.'/../../..';

    public MockClock $clock;

    public InMemoryCatalog $catalog;

    public InMemoryEntitlementStore $store;

    public InMemoryClaimStore $claims;

    public Downloads $downloads;

    public Giveaways $giveaways;

    public UrlGenerator $urls;

    public Environment $twig;

    public Translator $translator;

    public RecordingTransport $transport;

    public DownloadsGuard $guard;

    public Pages $pages;

    public DownloadMail $mail;

    public DownloadPages $downloadPages;

    public AfterResponse $afterResponse;

    public RecordingLogger $logger;

    public MailAttempt $attempt;

    /**
     * @param string|null $origin the canonical address of the site, `pages.public_origin`
     */
    public function __construct(?string $origin = null)
    {
        $this->clock = new MockClock('2026-12-11 10:00:00', 'UTC');
        $this->catalog = new InMemoryCatalog([self::book(), self::sample()]);
        $this->store = new InMemoryEntitlementStore();
        $this->claims = new InMemoryClaimStore();
        $this->downloads = new Downloads($this->store, $this->catalog, new UriSigner('secret', clock: $this->clock), $this->clock);
        $this->giveaways = new Giveaways($this->downloads, $this->catalog, $this->claims, $this->clock);

        $routes = new PhpFileLoader(new FileLocator(self::PACKAGE.'/config'))->load('routes.php');
        $routes->addPrefix('/downloads');

        $this->urls = new UrlGenerator($routes, new RequestContext(host: 'shop.example', scheme: 'https'));

        $this->translator = new Translator('en');
        $this->translator->addLoader('php', new CatalogLoader());
        foreach (['en', 'fr'] as $locale) {
            $this->translator->addResource('php', self::PACKAGE.'/translations/phil_digital_downloads.'.$locale.'.php', $locale, 'phil_digital_downloads');
        }

        $loader = new FilesystemLoader();
        $loader->addPath(self::PACKAGE.'/templates', 'PhilDigitalDownloads');

        $this->twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'name']);
        $this->twig->addExtension(new TranslationExtension($this->translator));
        $this->twig->addExtension(new RoutingExtension($this->urls));

        $this->transport = new RecordingTransport();
        $this->guard = new DownloadsGuard(new FixedTokens());
        $publicOrigin = null === $origin ? null : new PublicOrigin($this->urls, $origin);
        $this->pages = new Pages($this->twig, $this->urls, $this->guard, origin: $publicOrigin);
        $this->mail = new DownloadMail($this->transport, $this->twig, $this->translator, 'shop@example.org');
        $this->downloadPages = new DownloadPages($this->downloads, $this->urls, $this->mail, $publicOrigin);
        $this->afterResponse = new AfterResponse();
        $this->logger = new RecordingLogger();
        $this->attempt = new MailAttempt($this->logger);
    }

    public static function book(): Product
    {
        return new Product('guide', [
            new File('book', 'The field guide', '1.0', [
                new Format('pdf', 'books/guide.pdf', Format::PDF, 'guide.pdf', 2048),
                new Format('epub', 'books/guide.epub', 'application/epub+zip', 'Guide «été».epub', 1500),
            ]),
        ]);
    }

    public static function sample(): Product
    {
        return new Product('sample', [
            new File('chapter', 'The first chapter', '1', [new Format('pdf', 'books/sample.pdf', Format::PDF, 'sample.pdf', 400)]),
            new File('old', 'An old map', '1', [new Format('pdf', 'books/old.pdf', Format::PDF, 'old.pdf', 400)], withdrawn: true),
            new File('afterword', 'The afterword', '1', [new Format('pdf', 'books/sample.pdf', Format::PDF, 'afterword.pdf', 400)]),
        ], free: true);
    }

    public function contents(string $directory): FileContents
    {
        return new FileContents(new DirectoryFiles($directory));
    }

    /**
     * The secret of the address of the last email.
     */
    public function lastSecret(): string
    {
        $email = end($this->transport->sent);
        \assert(false !== $email);

        return 1 === preg_match('~/(?:page|confirm)/([A-Za-z0-9_-]{43})~', (string) $email->getTextBody(), $match) ? $match[1] : '';
    }
}
