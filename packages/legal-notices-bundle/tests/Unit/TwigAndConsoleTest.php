<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\LegalNotices\Contract\RetentionDurations;
use Phil\LegalNotices\Event\DocumentPublished;
use Phil\LegalNotices\LegalNotices;
use Phil\LegalNotices\PlainTextBody;
use Phil\LegalNotices\RetentionDuration;
use Phil\LegalNotices\RetentionKind;
use Phil\LegalNotices\SiteIdentity;
use Phil\LegalNoticesBundle\Application\Contract\FooterLinkProvider;
use Phil\LegalNoticesBundle\Infrastructure\Console\AnnounceCommand;
use Phil\LegalNoticesBundle\Infrastructure\Console\CheckCommand;
use Phil\LegalNoticesBundle\Infrastructure\Console\FreezeCommand;
use Phil\LegalNoticesBundle\Infrastructure\Source\ConfigDocumentSource;
use Phil\LegalNoticesBundle\Infrastructure\Twig\FooterLinks;
use Phil\LegalNoticesBundle\Infrastructure\Twig\KitComponents;
use Phil\LegalNoticesBundle\Infrastructure\Twig\LegalNoticesExtension;
use Phil\LegalNoticesBundle\Tests\Unit\Fixture\Announcements;
use Phil\LegalNoticesBundle\Tests\Unit\Fixture\Kit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandCompletionTester;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Extra\String\StringExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(FooterLinks::class)]
#[CoversClass(LegalNoticesExtension::class)]
#[CoversClass(KitComponents::class)]
#[CoversClass(CheckCommand::class)]
#[CoversClass(FreezeCommand::class)]
#[CoversClass(AnnounceCommand::class)]
final class TwigAndConsoleTest extends TestCase
{
    public function testTheFooterLinks(): void
    {
        $links = new FooterLinks(Kit::notices(), $this->urls(), new MockClock(new DateTimeImmutable('2026-11-15 UTC')), ['terms', 'code_of_conduct']);

        self::assertSame([
            ['url' => '/legal', 'label' => 'link.legal_notice', 'domain' => 'phil_legal_notices'],
            ['url' => '/terms/terms', 'label' => 'policy.terms', 'domain' => 'phil_terms'],
            ['url' => '/terms/code_of_conduct', 'label' => 'policy.code_of_conduct', 'domain' => 'phil_terms'],
        ], $links->links());
        self::assertSame([
            ['url' => '/legal', 'label' => 'link.legal_notice', 'domain' => 'phil_legal_notices'],
            ['url' => '/privacy', 'label' => 'link.privacy_policy', 'domain' => 'phil_legal_notices'],
        ], new FooterLinks(Kit::notices(), $this->urls(), new MockClock(new DateTimeImmutable('2026-12-01 UTC')))->links());

        self::assertSame($links->links(), new LegalNoticesExtension($links)->links());
        self::assertSame('/legal /terms/terms /terms/code_of_conduct · Table:Row', $this->render(new LegalNoticesExtension($links), "{% for link in phil_legal_notices_links() %}{{ link.url }}{{ loop.last ? '' : ' ' }}{% endfor %} · {{ phil_legal_notices_kit('Table:Row') }}"));
    }

    /**
     * The name of a recipe follows the subdirectory the Toolkit installs the kit in, slashes and all.
     */
    public function testTheNamesOfTheRecipes(): void
    {
        $links = new FooterLinks(Kit::notices(), $this->urls(), new MockClock());

        self::assertSame('ui:Badge', $this->render(new LegalNoticesExtension($links, new KitComponents('ui')), "{{ phil_legal_notices_kit('Badge') }}"));
        self::assertSame('Table:Cell', new KitComponents()->name('Table:Cell'));
        self::assertSame('Table:Cell', new KitComponents('/')->name('Table:Cell'));
        self::assertSame('ui:kit:Table:Cell', new KitComponents('/ui/kit/')->name('Table:Cell'));
    }

    /**
     * A template rendered with the functions of the extension, as Twig declares them from its attributes.
     */
    private function render(LegalNoticesExtension $extension, string $template): string
    {
        $twig = new Environment(new ArrayLoader(['page' => $template]));
        $twig->addExtension(new AttributeExtension(LegalNoticesExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([LegalNoticesExtension::class => static fn (): LegalNoticesExtension => $extension]));

        return $twig->render('page');
    }

    public function testTheCheck(): void
    {
        $failing = new CommandTester(new CheckCommand(Kit::notices()));
        self::assertSame(Command::FAILURE, $failing->execute([]));
        self::assertStringContainsString('missing_field: The legal_notice requires the field "publisher_address" of the identity.', $failing->getDisplay());
        self::assertStringContainsString('missing_field: The privacy_policy requires the field "dpo_contact" of the identity.', $failing->getDisplay());
        self::assertStringContainsString('9 problem(s) found.', $failing->getDisplay());

        $passing = new CommandTester(new CheckCommand(new LegalNotices(new ConfigDocumentSource([]), new PlainTextBody(), new SiteIdentity())));
        self::assertSame(Command::SUCCESS, $passing->execute([]));
        self::assertStringContainsString('The public legal documents lack nothing.', $passing->getDisplay());
        self::assertSame('phil:legal-notices:check', new CheckCommand(Kit::notices())->getName());
    }

    public function testTheCheckNotesTheOldVersionsThatShowTheValuesOfToday(): void
    {
        $notices = $this->named('Example', [Kit::version(1, 'withdrawn', '2026-11-01', null, ['en' => '${site_name}'])]);
        $tester = new CommandTester(new CheckCommand($notices, new MockClock(new DateTimeImmutable('2026-12-15 UTC'))));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('unfrozen_placeholder (note): Version 1 in "en" names "${site_name}", which shows the value of today, not the one of its time.', $tester->getDisplay());
        self::assertStringContainsString('7 problem(s) found.', $tester->getDisplay());

        $complete = $this->named('Example', [Kit::version(1, 'withdrawn', '2026-11-01', null, ['en' => '${site_name}'])], ['publisher_name' => 'E', 'contact_email' => 'e@example.com', 'publisher_address' => 'A', 'publication_director' => 'D', 'host_name' => 'H', 'host_address' => 'HA', 'host_contact' => 'HC']);
        $noting = new CommandTester(new CheckCommand($complete, new MockClock(new DateTimeImmutable('2026-12-15 UTC'))));
        self::assertSame(Command::SUCCESS, $noting->execute([]));
        self::assertStringContainsString('unfrozen_placeholder (note)', $noting->getDisplay());
        self::assertStringContainsString('1 note(s): phil:legal-notices:freeze writes the values a version keeps.', $noting->getDisplay());
        self::assertStringContainsString('The public legal documents lack nothing.', $noting->getDisplay());

        $without = new CommandTester(new CheckCommand($complete));
        self::assertSame(Command::SUCCESS, $without->execute([]));
        self::assertStringNotContainsString('note', $without->getDisplay());
    }

    public function testTheValuesOfAVersionAreWrittenForItsConfiguration(): void
    {
        $name = "<info>50 % \"d'été\"</info>\nc:\\x";
        $notices = $this->named('Example', [
            Kit::version(1, 'published', '2026-11-01', null, ['en' => '${publisher_address} ${version}', 'fr_CA' => 'Par ${publisher_address}']),
            Kit::version(2, 'draft', null, '2027-01-01', ['en' => 'Nothing']),
        ], ['publisher_address' => $name]);
        $tester = new CommandTester($command = new FreezeCommand($notices));

        self::assertSame('phil:legal-notices:freeze', $command->getName());
        self::assertSame(Command::SUCCESS, $tester->execute(['document' => 'legal_notice', 'number' => '1']));
        self::assertStringStartsWith("# legal_notice, version 1\nvalues:\n    en:\n        publisher_address: \"<info>50 %% \\\"d'été\\\"</info>\\nc:\\\\x\"\n", $tester->getDisplay());
        $escaped = str_replace('%', '%%', $name);
        self::assertSame(['values' => ['en' => ['publisher_address' => $escaped], 'fr_CA' => ['publisher_address' => $escaped]]], Yaml::parse($tester->getDisplay()));

        self::assertSame(Command::SUCCESS, $tester->execute(['document' => 'legal_notice', 'number' => '2']));
        self::assertStringContainsString('Version 2 of the legal_notice names no value that may change.', $tester->getDisplay());
        self::assertStringNotContainsString('values:', $tester->getDisplay());
        self::assertSame(['legal_notice', 'privacy_policy'], new CommandCompletionTester($command)->complete(['']));
    }

    public function testAVersionThatIsNoneOrCannotKeepItsValuesIsRefused(): void
    {
        $tester = new CommandTester(new FreezeCommand($this->named('Example', [Kit::version(1, 'published', '2026-11-01', null, ['en' => '${retention.R-1}'])], retention: new RetentionDuration('R-1', 'a', RetentionKind::UntilEvent, note: str_repeat('a', 4001)))));

        foreach ([['cookies', '1', '"cookies" is not a document; legal_notice and privacy_policy are.'], ['legal_notice', '2', 'The legal_notice has no version 2.'], ['legal_notice', '1x', 'The legal_notice has no version 1x.'], ['privacy_policy', '1', 'The privacy_policy has no version 1.']] as [$document, $number, $message]) {
            self::assertSame(Command::INVALID, $tester->execute(['document' => $document, 'number' => $number]), $message);
            self::assertStringContainsString($message, $tester->getDisplay());
        }

        self::assertSame(Command::FAILURE, $tester->execute(['document' => 'legal_notice', 'number' => '1']));
        self::assertStringContainsString('The value of "retention.R-1" in "en" is UTF-8 text of 4000 bytes at most.', $tester->getDisplay());
    }

    /**
     * @param list<array{number: int, format: string, state: string, published_at: string|null, effective_at: string|null, bodies: array<string, string>, summaries: array<string, string>}> $versions
     * @param array<string, string>                                                                                                                                                          $identity
     */
    private function named(string $site, array $versions, array $identity = [], ?RetentionDuration $retention = null): LegalNotices
    {
        $periods = new readonly class($retention) implements RetentionDurations {
            public function __construct(
                private ?RetentionDuration $retention,
            ) {
            }

            public function durations(): array
            {
                return $this->retention instanceof RetentionDuration ? [$this->retention] : [];
            }
        };

        return new LegalNotices(new ConfigDocumentSource(['legal_notice' => $versions]), new PlainTextBody(), new SiteIdentity([...$identity, 'site_name' => $site]), $periods);
    }

    public function testTheAnnouncements(): void
    {
        $events = new EventDispatcher();
        $announced = new Announcements();
        $events->addListener(DocumentPublished::class, $announced->record(...));
        $command = new AnnounceCommand(Kit::notices(), $events, new MockClock(new DateTimeImmutable('2026-12-02 00:00 UTC')));
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['legal_notice 2', 'privacy_policy 2'], $announced->take());
        self::assertSame("legal_notice v2\nprivacy_policy v2\n", $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--days' => '31']));
        self::assertSame(['legal_notice 1', 'legal_notice 2', 'privacy_policy 2'], $announced->take());

        self::assertSame(Command::SUCCESS, $tester->execute(['--days' => '366']));
        self::assertSame(['legal_notice 1', 'legal_notice 2', 'privacy_policy 2'], $announced->take());

        foreach (['0', '367', '999', 'x', '1.5', '01', ' 1', "1\n"] as $days) {
            self::assertSame(Command::INVALID, $tester->execute(['--days' => $days]), $days);
            self::assertStringContainsString('--days goes from 1 to 366.', $tester->getDisplay());
        }

        self::assertSame('phil:legal-notices:announce', $command->getName());
    }

    public function testTheLinksOfTheOtherPackagesComeLast(): void
    {
        $link = ['url' => '/accessibility', 'label' => 'link', 'domain' => 'other'];
        $provider = new readonly class($link) implements FooterLinkProvider {
            /**
             * @param array{url: string, label: string, domain: string} $link
             */
            public function __construct(
                private array $link,
            ) {
            }

            public function footerLinks(): array
            {
                return [$this->link, $this->link];
            }
        };

        $links = new FooterLinks(Kit::notices(), $this->urls(), new MockClock(new DateTimeImmutable('2026-11-15 UTC')), ['terms'], [$provider])->links();

        self::assertCount(4, $links);
        self::assertSame([$link, $link], \array_slice($links, 2));
        self::assertSame('policy.terms', $links[1]['label']);
    }

    /**
     * The footer template makes the first letter of a link a capital and leaves the others as they are written: an
     * acronym stays one, `WCAG statement`, not `Wcag statement`.
     */
    public function testTheFooterLinksKeepTheCapitalsOfTheirLabels(): void
    {
        $provider = new readonly class implements FooterLinkProvider {
            public function footerLinks(): array
            {
                return [
                    ['url' => '/accessibility', 'label' => 'WCAG statement', 'domain' => 'other'],
                    ['url' => '/data', 'label' => 'your data under the GDPR', 'domain' => 'other'],
                    ['url' => '/ijs', 'label' => 'éditeur', 'domain' => 'other'],
                ];
            }
        };
        $extension = new LegalNoticesExtension(new FooterLinks(Kit::notices(), $this->urls(), new MockClock(new DateTimeImmutable('2026-12-01 UTC')), [], [$provider]));
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 2).'/templates', 'PhilLegalNotices');

        $twig = new Environment($loader);
        $twig->addExtension(new AttributeExtension(LegalNoticesExtension::class));
        $twig->addExtension(new TranslationExtension());
        $twig->addExtension(new StringExtension());
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([LegalNoticesExtension::class => static fn (): LegalNoticesExtension => $extension]));

        $html = $twig->render('@PhilLegalNotices/_links.html.twig');

        self::assertStringContainsString('<a href="/accessibility">WCAG statement</a>', $html);
        self::assertStringContainsString('<a href="/data">Your data under the GDPR</a>', $html);
        self::assertStringContainsString('<a href="/ijs">Éditeur</a>', $html);
        self::assertStringContainsString('<a href="/legal">Link.legal_notice</a>', $html, 'without a translator, the key is written');
    }

    private function urls(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('phil_legal_notices_legal_notice', new Route('/legal'));
        $routes->add('phil_legal_notices_privacy_policy', new Route('/privacy'));
        $routes->add('phil_terms_policy', new Route('/terms/{policy}'));

        return new UrlGenerator($routes, new RequestContext());
    }
}
