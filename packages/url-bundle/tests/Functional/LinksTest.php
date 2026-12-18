<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Tests\Functional;

use Override;
use Phil\Url\PublicSuffixList;
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;
use Phil\UrlBundle\Application\Link\Link;
use Phil\UrlBundle\Application\LocaleOrigins;
use Phil\UrlBundle\Infrastructure\Form\LinkType;
use Phil\UrlBundle\PhilUrlBundle;
use Phil\UrlBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

#[CoversClass(PhilUrlBundle::class)]
final class LinksTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }

        self::bootKernel();
    }

    public function testARedirectOffTheConfiguredListIsRefused(): void
    {
        $redirects = $this->service('test.'.TrustedRedirects::class, TrustedRedirects::class);
        $page = Url::fromString('https://example.com/login');

        self::assertNull($redirects->target('https://evil.example/', $page));
        self::assertNull($redirects->target('//evil.example/', $page));
        self::assertSame('https://shop.example.com/cart', $redirects->target('https://shop.example.com/cart', $page)?->toString());
        self::assertSame('https://example.com/account', $redirects->target('/account', $page)?->toString());
    }

    public function testALinkIsSetInItsFieldAndWrittenAsATag(): void
    {
        $forms = $this->service('test.form.factory', FormFactoryInterface::class);
        $form = $forms->create(LinkType::class);
        $form->submit(['kind' => 'url', 'value' => 'example.com/guide?utm_source=x&id=2', 'text' => 'Le guide', 'new_window' => '1']);

        $link = $form->getData();
        self::assertInstanceOf(Link::class, $link);
        $choices = $form->get('kind')->getConfig()->getOption('choices');
        self::assertIsArray($choices);
        self::assertSame(['url', 'email', 'phone', 'sms', 'page'], array_values($choices));
        self::assertSame(
            '<a href="https://example.com/guide?id=2" target="_blank" rel="noopener noreferrer">Le guide</a>',
            $this->service('twig', Environment::class)->createTemplate('{{ link_tag(link) }}')->render(['link' => $link]),
        );

        $page = $forms->create(LinkType::class);
        $page->submit(['kind' => 'page', 'value' => '42']);
        self::assertSame('<a href="/pages/42">Page 42</a>', $this->service('twig', Environment::class)->createTemplate('{{ link_tag(link) }}')->render(['link' => $page->getData()]));

        $invalid = $forms->create(LinkType::class);
        $invalid->submit(['kind' => 'email', 'value' => 'not an address']);
        self::assertSame('Ce lien ne mène nulle part : son adresse n’est pas de son genre.', $invalid->getErrors()[0]->getMessage());
    }

    public function testTheCanonicalIsOnTheDomainOfItsLanguage(): void
    {
        $twig = $this->service('twig', Environment::class);

        self::assertSame(
            'https://example.ca/sheets/42 https://exemple.ca/fiches/42',
            $twig->createTemplate("{{ canonical_url('https://exemple.ca/sheets/42', 'en') }} {{ canonical_url('/fiches/42', 'fr_CA') }}")->render(),
        );
        self::assertSame('https://example.ca', $this->service('test.'.LocaleOrigins::class, LocaleOrigins::class)->origin('en')?->origin());
        self::assertSame(
            'https://example.ca/?utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=fall',
            $twig->createTemplate("{{ 'https://example.ca'|campaign_url('Newsletter', 'email', 'fall') }}")->render(),
        );
    }

    public function testThePublicSuffixesAreReadFromTheConfiguredFile(): void
    {
        $suffixes = $this->service('test.'.PublicSuffixList::class, PublicSuffixList::class);

        self::assertSame('montreal.qc.ca', $suffixes->registrableDomain(Url::fromString('https://ville.montreal.qc.ca/')));
        self::assertFalse($suffixes->sameSite(Url::fromString('https://ada.github.io/'), Url::fromString('https://eve.github.io/')));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
