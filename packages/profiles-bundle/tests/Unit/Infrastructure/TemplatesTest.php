<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ProfilesBundle\Application\DirectoryEntry;
use Phil\ProfilesBundle\Application\ProfileView;
use Phil\ProfilesBundle\Application\ShownField;
use Phil\ProfilesBundle\Application\ShownLink;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The templates the application renders from its own controllers, with strict variables so that a variable left out
 * that the template needs fails here rather than on a page.
 */
#[CoversNothing]
final class TemplatesTest extends TestCase
{
    public function testThePageShowsTheShownPartsAndMarksOnlyVerifiedLinksAsTheMembersOwn(): void
    {
        $html = $this->render('profile', ['profile' => $this->ada(own: false)]);

        self::assertStringContainsString('<title>Ada &lt;Lovelace&gt;</title>', $html);
        self::assertStringContainsString('<p>Pronouns: she/her</p>', $html);
        self::assertStringContainsString('<p>Counts &amp; computes.<br />'."\n".'Poet.</p>', $html);
        self::assertMatchesRegularExpression('/<dt>Home town<\/dt>\s+<dd>\s+London\s+<\/dd>/', $html);
        self::assertMatchesRegularExpression('/<dt>about<\/dt>\s+<dd>\s+Line one<br \/>\nline two\s+<\/dd>/', $html, 'A field without a label shows by name.');
        self::assertMatchesRegularExpression('/<dt>site<\/dt>\s+<dd>\s+<a href="https:\/\/ada.example\/\?a=1&amp;b=2" rel="nofollow ugc noopener">/', $html);
        self::assertStringContainsString('<a href="https://social.example/@ada" rel="me noopener">https://social.example/@ada</a> (verified)', $html);
        self::assertStringContainsString('<a href="https://blog.example/" rel="nofollow ugc noopener">https://blog.example/</a>', $html);
        self::assertStringNotContainsString('class="audience"', $html);
        self::assertStringNotContainsString('ld+json', $html);
    }

    public function testTheOwnerSeesWhoEachFieldShowsTo(): void
    {
        $html = $this->render('profile', ['profile' => $this->ada(own: true)], 'fr');

        self::assertStringContainsString('<p>Pronoms : she/her</p>', $html);
        self::assertStringContainsString('<span class="audience">visible par tous</span>', $html);
        self::assertStringContainsString('<span class="audience">visible par les membres</span>', $html);
        self::assertStringContainsString('<span class="audience">visible par vous seulement</span>', $html);
        self::assertStringContainsString('(vérifié)', $html);
    }

    public function testThePersonOfAPublicPageCannotCloseItsScript(): void
    {
        $html = $this->render('profile', ['profile' => $this->bare(), 'person' => ['@type' => 'Person', 'name' => '</script><b>é', 'url' => 'https://a.example/ada']]);

        self::assertStringContainsString('<script type="application/ld+json">{"@type":"Person","name":"'.$this->escaped('3C').'/script'.$this->escaped('3E').$this->escaped('3C').'b'.$this->escaped('3E').'é","url":"https://a.example/ada"}</script>', $html);
        self::assertStringNotContainsString('<dl>', $html);
        self::assertStringNotContainsString('<h2>', $html);
        self::assertStringNotContainsString('Pronouns', $html);
    }

    public function testQuotesAndAmpersandsOfThePersonAreEscapedToo(): void
    {
        $html = $this->render('profile', ['profile' => $this->bare(), 'person' => ['name' => 'A & "B" \'C\'']]);

        self::assertStringContainsString('{"name":"A '.$this->escaped('26').' '.$this->escaped('22').'B'.$this->escaped('22').' '.$this->escaped('27').'C'.$this->escaped('27').'"}', $html);
    }

    /** The JSON escape of a character below 0x100, given its two hexadecimal digits. */
    private function escaped(string $hex): string
    {
        return '\\u00'.$hex;
    }

    public function testTheDirectoryLinksEachListedMember(): void
    {
        $html = $this->render('directory', [
            'entries' => [new DirectoryEntry('ada', 'Ada', 'she/her'), new DirectoryEntry('bob', 'Bob', null)],
            'profile_route' => 'member',
            'previous_url' => '/members?page=1',
        ]);

        self::assertMatchesRegularExpression('/<a href="\/member\?member=ada">Ada<\/a>\s+\(she\/her\)/', $html);
        self::assertMatchesRegularExpression('/<a href="\/member\?member=bob">Bob<\/a>\s+<\/li>/', $html);
        self::assertStringContainsString('<a href="/members?page=1" rel="prev">Previous</a>', $html);
        self::assertStringNotContainsString('rel="next"', $html);
    }

    public function testAnEmptyDirectorySaysSoUnderTheDefaultRouteWithoutPages(): void
    {
        $html = $this->render('directory', ['entries' => [], 'next_url' => null], 'fr');

        self::assertStringContainsString('Aucun membre n’est listé.', $html);
        self::assertStringNotContainsString('<nav', $html);
        self::assertStringContainsString('/phil_profiles_profile?member=ada', $this->render('directory', ['entries' => [new DirectoryEntry('ada', 'Ada', null)], 'next_url' => '/n']));
    }

    public function testBothLanguagesNameEveryAudience(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_profiles+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));

        foreach (Audience::cases() as $audience) {
            self::assertArrayHasKey('audience.'.$audience->value, $catalogues['en']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en'): string
    {
        $root = \dirname(__DIR__, 3);
        $loader = new FilesystemLoader();
        $loader->addPath($root.'/templates', 'PhilProfiles');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['hometown' => 'Home town'], 'en', 'phil_profiles_fields');

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_profiles+intl-icu.'.$language.'.php', $language, 'phil_profiles+intl-icu');
        }

        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.'?'.http_build_query($parameters)));

        return $twig->render('@PhilProfiles/'.$template.'.html.twig', $context);
    }

    private function ada(bool $own): ProfileView
    {
        return new ProfileView('ada', 'Ada <Lovelace>', 'she/her', "Counts & computes.\nPoet.", [
            new ShownLink('https://social.example/@ada', new DateTimeImmutable('2026-12-01')),
            new ShownLink('https://blog.example/', null),
        ], [
            'hometown' => new ShownField('hometown', FieldType::Line, 'London', Audience::Public),
            'about' => new ShownField('about', FieldType::Text, "Line one\nline two", Audience::Members),
            'site' => new ShownField('site', FieldType::Url, 'https://ada.example/?a=1&b=2', Audience::OnlyMe),
        ], $own);
    }

    private function bare(): ProfileView
    {
        return new ProfileView('ada', 'Ada', null, null, [], [], false);
    }
}
