<?php

declare(strict_types=1);

namespace Phil\AlmanacBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\Almanac\Almanac;
use Phil\Almanac\Astronomy\Eclipses;
use Phil\Almanac\Astronomy\EclipseView;
use Phil\Almanac\Astronomy\LunarEclipse;
use Phil\Almanac\Astronomy\SolarEclipse;
use Phil\Almanac\Astronomy\SolarEclipseKind;
use Phil\Almanac\Definition;
use Phil\Almanac\Rule\RuleParser;
use Phil\AlmanacBundle\Application\AlmanacFactory;
use Phil\AlmanacBundle\Application\Definitions;
use Phil\AlmanacBundle\Application\LocalEclipses;
use Phil\AlmanacBundle\Application\Places;
use Phil\AlmanacBundle\Infrastructure\Twig\EclipseExtension;
use Phil\AlmanacBundle\Infrastructure\Twig\SkyExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(EclipseExtension::class)]
#[CoversClass(LocalEclipses::class)]
#[CoversClass(SkyExtension::class)]
final class EclipseExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, string, string}>
     */
    public static function mentions(): iterable
    {
        yield 'total from Montreal, partial from Quebec' => ['2024-04-08', ['quebec', 'montreal'], 'Total, visible from Quebec', 'Totale, visible depuis Quebec'];
        yield 'partial' => ['2024-04-08', ['quebec'], 'Partial, visible from Quebec', 'Partielle, visible depuis Quebec'];
        yield 'annular' => ['2023-10-14', ['albuquerque'], 'Annular, visible from Quebec', 'Annulaire, visible depuis Quebec'];
        yield 'not seen, 2027 February 6' => ['2027-02-06', ['quebec', 'montreal'], 'Not visible from Quebec', 'Non visible depuis Quebec'];
        yield 'not seen, 2027 August 2' => ['2027-08-02', ['quebec', 'montreal'], 'Not visible from Quebec', 'Non visible depuis Quebec'];
        yield 'the Moon through the penumbra' => ['2027-02-20', ['montreal'], 'Penumbral, visible from Quebec', 'Par la pénombre, visible depuis Quebec'];
        yield 'the Moon down' => ['2027-07-18', ['montreal'], 'Not visible from Quebec', 'Non visible depuis Quebec'];
    }

    /**
     * @param list<string> $visibleFrom
     */
    #[DataProvider('mentions')]
    public function testTheMention(string $day, array $visibleFrom, string $english, string $french): void
    {
        $extension = $this->extension($visibleFrom, 'Quebec');

        self::assertSame($english, $extension->mention($this->eclipse($day)));
        self::assertSame($french, $extension->mention($this->eclipse($day), 'fr'));
    }

    public function testTheRegionIsHereByDefaultAndMayBeAKey(): void
    {
        $eclipse = $this->eclipse('2024-04-08');

        self::assertSame('Partial, visible from here', $this->extension(['quebec'])->mention($eclipse));
        self::assertSame('Partielle, visible depuis ici', $this->extension(['quebec'])->mention($eclipse, 'fr'));
        self::assertSame('Partielle, visible depuis le Québec', $this->extension(['quebec'], 'app.region')->mention($eclipse, 'fr'));
    }

    public function testTheViewOfTheRegion(): void
    {
        $view = $this->extension(['quebec', 'montreal'])->view($this->eclipse('2024-04-08'));

        self::assertSame(SolarEclipseKind::Total, $view?->kind);
        self::assertSame(45.5017, $view->place->latitude);
        self::assertSame('2024-04-08 15', $view->at->format('Y-m-d H'));
        self::assertNull($this->extension(['quebec'])->view($this->eclipse('2027-02-06')));
    }

    /**
     * Without a region there is nothing to say.
     */
    public function testWithoutARegion(): void
    {
        self::assertNull($this->extension([])->view($this->eclipse('2024-04-08')));
        self::assertNull($this->extension([])->mention($this->eclipse('2024-04-08')));
    }

    /**
     * A date of the almanac is taken for its eclipse, shown at its instant or on its day; another date, or one moved
     * from its eclipse, says nothing.
     */
    public function testADateOfTheAlmanac(): void
    {
        $extension = $this->extension(['montreal']);
        $almanac = new Almanac([
            new Definition('instant', 'A', RuleParser::parse('solar eclipse'), allDay: false),
            new Definition('day', 'B', RuleParser::parse('solar eclipse')),
            new Definition('moved', 'C', RuleParser::parse('solar eclipse + 1 day')),
            new Definition('moon', 'D', RuleParser::parse('new moon'), allDay: false),
        ], new AlmanacFactory(new Definitions([]), 'America/Toronto')->zone());
        $mentions = [];

        foreach ($almanac->between(new DateTimeImmutable('2024-04-07'), new DateTimeImmutable('2024-04-11')) as $date) {
            $mentions[$date->definition->key] = $extension->mention($date);
            self::assertSame(null === $mentions[$date->definition->key], !$extension->view($date) instanceof EclipseView);
        }

        ksort($mentions);
        self::assertSame(['day' => 'Total, visible from here', 'instant' => 'Total, visible from here', 'moon' => null, 'moved' => null], $mentions);
    }

    /**
     * `only_visible` keeps in `almanac_eclipses()` what the region sees.
     */
    public function testOnlyTheVisibleEclipses(): void
    {
        $places = $this->places();
        $factory = new AlmanacFactory(new Definitions([]), 'America/Toronto');
        $days = static fn (?LocalEclipses $local): array => array_map(
            static fn (SolarEclipse|LunarEclipse $eclipse): string => $eclipse->at->format('m-d'),
            new SkyExtension($places, $factory, $local)->eclipses('2027-01-01', '2028-01-01'),
        );
        $all = ['02-06', '02-20', '07-18', '08-02', '08-17'];

        self::assertSame($all, $days(null));
        self::assertSame($all, $days(new LocalEclipses($places, ['montreal'])));
        self::assertSame(['02-20', '08-17'], $days(new LocalEclipses($places, ['montreal'], true)));
    }

    private function eclipse(string $day): SolarEclipse|LunarEclipse
    {
        $from = new DateTimeImmutable($day.' UTC');
        $until = $from->modify('+1 day');

        return [...Eclipses::solar($from, $until), ...Eclipses::lunar($from, $until)][0];
    }

    /**
     * @param list<string> $visibleFrom
     */
    private function extension(array $visibleFrom, ?string $region = null): EclipseExtension
    {
        $translator = new Translator('en');
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', __DIR__.'/../../../translations/phil_almanac.'.$locale.'.php', $locale, 'phil_almanac');
        }

        $translator->getCatalogue('fr')->set('app.region', 'le Québec', 'phil_almanac');

        return new EclipseExtension(new LocalEclipses($this->places(), $visibleFrom), $translator, $region);
    }

    private function places(): Places
    {
        return new Places([
            'montreal' => ['latitude' => 45.5017, 'longitude' => -73.5673, 'timezone' => 'America/Toronto'],
            'quebec' => ['latitude' => 46.8139, 'longitude' => -71.2080, 'timezone' => 'America/Toronto'],
            'albuquerque' => ['latitude' => 35.0844, 'longitude' => -106.6504, 'timezone' => 'America/Denver'],
        ]);
    }
}
