<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Browser;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Facebook\WebDriver\WebDriverDimension;
use Override;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Application\EventDraft;
use Phil\CalendarBundle\PhilCalendarBundle;
use Phil\CalendarBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\Client;
use Throwable;
use Twig\Environment;

/**
 * What the stylesheet makes of the calendar, which its markup cannot tell, in a headless Chrome: no script runs on the
 * page. It is skipped, with the reason, when no session of Chrome starts.
 */
#[CoversNothing]
final class CalendarBrowserTest extends KernelTestCase
{
    /** A port of its own for chromedriver, so that the suite runs beside another one. */
    private const int DRIVER_PORT = 9647;

    private const string UX = __DIR__.'/../../../ux-css/dist/phil-ux.css';

    /** The numbers of the days and the "more" that a bar of the month covers. */
    private const string COVERED = <<<'JS'
        const box = (element) => element.getBoundingClientRect();
        const bars = [...document.querySelectorAll('.phil-calendar__bar')].map(box);
        return [...document.querySelectorAll('.phil-calendar__day-number, .phil-calendar__more')].filter((element) => {
            const own = box(element);
            return bars.some((bar) => own.left < bar.right - 1 && bar.left < own.right - 1 && own.top < bar.bottom - 1 && bar.top < own.bottom - 1);
        }).map((element) => element.textContent.trim());
        JS;

    private const string SHOWN = 'return [...document.querySelectorAll(".phil-calendar__month, .phil-calendar__list, .phil-calendar__title > span, [aria-current=true]")].filter((element) => element.checkVisibility()).map((element) => element.matches("div") ? element.className : element.textContent.trim())';

    /** The items of a grid, by title: the first and the last columns each covers, and its place down the grid, in rows of an hour. */
    private const string PLACED = <<<'JS'
        const box = (element) => element.getBoundingClientRect();
        const columns = [...document.querySelectorAll(arguments[0])].map(box);
        const hours = [...document.querySelectorAll('.phil-calendar__hour')].map(box);
        const hour = (y) => hours.length ? Math.round((y - hours[0].top) / (hours[1].top - hours[0].top) * 100) / 100 : null;
        const near = (a, b) => Math.abs(a - b) < 6;
        return Object.fromEntries([...document.querySelectorAll(arguments[1])].map((element) => {
            const own = box(element);
            return [element.querySelector('.phil-calendar__item-title').textContent, [
                columns.findIndex((column) => near(column.left, own.left)),
                columns.findIndex((column) => near(column.right, own.right)),
                ...(element.matches('.phil-calendar__block') ? [hour(own.top), hour(own.bottom)] : []),
            ]];
        }));
        JS;

    private ?Client $browser = null;

    private string $directory = '';

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!is_file(self::UX)) {
            self::markTestSkipped('phil/ux-css is not next to this bundle.');
        }

        try {
            $this->browser = Client::createChromeClient(null, null, ['port' => self::DRIVER_PORT]);
            $this->browser->start();
        } catch (Throwable $throwable) {
            self::markTestSkipped('No Chrome session starts: '.explode("\n", $throwable->getMessage())[0]);
        }

        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach (['Festival' => ['2026-11-09 10:00', '2026-11-11 17:00'], 'A' => ['2026-11-10 09:00', '2026-11-10 10:00'], 'B' => ['2026-11-10 11:00', '2026-11-10 12:00'], 'C' => ['2026-11-10 13:00', '2026-11-10 14:00'], 'D' => ['2026-11-10 15:00', '2026-11-10 16:00']] as $title => [$start, $end]) {
            $this->schedule($title, $start, $end);
        }

        $this->directory = sys_get_temp_dir().'/phil-calendar-browser-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $this->browser?->quit();
        $this->browser = null;

        if ('' !== $this->directory) {
            new Filesystem()->remove($this->directory);
        }

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function widths(): iterable
    {
        yield 'a desktop' => [1200];
        yield 'a narrow window' => [520];
    }

    #[DataProvider('widths')]
    public function testNoBarOfTheMonthCoversANumberOrTheMore(int $width): void
    {
        $this->open('month', $width);

        self::assertSame([3, 1], $this->client()->executeScript('return [".phil-calendar__bar", ".phil-calendar__more"].map((shown) => document.querySelectorAll(shown).length)'));
        self::assertSame([], $this->client()->executeScript(self::COVERED));
    }

    public function testTheMonthShowsOnAWideScreenAndTheListOnANarrowOne(): void
    {
        $this->open('auto', 1200);
        self::assertSame(['novembre 2026', 'Mois', 'phil-calendar__month'], $this->client()->executeScript(self::SHOWN));

        $this->open('auto', 520);
        self::assertSame(['novembre 2026', 'Liste', 'phil-calendar__list'], $this->client()->executeScript(self::SHOWN));
    }

    /**
     * The page refuses every inline style: what places the items is the stylesheet alone.
     */
    public function testUnderAStrictPolicyTheMonthKeepsItsGrid(): void
    {
        $this->schedule('Salon', '2026-11-13', '2026-11-15', true);
        $this->open('month', 1200);

        self::assertSame(0, $this->client()->executeScript('return document.querySelectorAll("[style]").length'));
        self::assertSame([7, 1], $this->client()->executeScript('const days = [...document.querySelectorAll(".phil-calendar__week:nth-of-type(4) > .phil-calendar__day")].map((day) => day.getBoundingClientRect()); return [new Set(days.map((day) => day.left)).size, new Set(days.map((day) => day.top)).size]'));
        self::assertSame(
            ['A' => [1, 1], 'B' => [1, 1], 'Festival' => [0, 2], 'Salon' => [4, 6]],
            $this->client()->executeScript(self::PLACED, ['.phil-calendar__weekday', '.phil-calendar__bar']),
        );
        self::assertSame([0, 1, 2, 0], $this->client()->executeScript('const tops = [...document.querySelectorAll(".phil-calendar__bar")].map((bar) => bar.getBoundingClientRect().top); const lanes = [...new Set(tops)].sort((a, b) => a - b); return tops.map((top) => lanes.indexOf(top))'));
    }

    public function testUnderAStrictPolicyTheWeekKeepsItsHours(): void
    {
        $this->schedule('Salon', '2026-11-13', '2026-11-15', true);
        $this->schedule('Foire', '2026-11-12', '2026-11-13', true);
        $this->schedule('Veille', '2026-11-14 20:37', '2026-11-14 23:59');
        $this->open('week', 1200);

        self::assertSame(0, $this->client()->executeScript('return document.querySelectorAll("[style]").length'));
        self::assertSame(
            ['Foire' => [3, 4], 'Salon' => [4, 6]],
            $this->client()->executeScript(self::PLACED, ['.phil-calendar__column-head', '.phil-calendar__all-day .phil-calendar__bar']),
        );
        $blocks = $this->client()->executeScript(self::PLACED, ['.phil-calendar__column', '.phil-calendar__block']);
        self::assertIsArray($blocks);
        self::assertSame([5, 5, 20.62, 23.98], $blocks['Veille'] ?? null);
        self::assertSame([-1, 1, 9, 10], $blocks['A'] ?? null, 'beside the festival, in the second half of its day');
        self::assertSame([2, 2, 0, 17], $blocks['Festival'] ?? null, 'the last of its three days');
    }

    public function testUnderAStrictPolicyTheDayKeepsItsHours(): void
    {
        $this->schedule('Salon', '2026-11-12', '2026-11-15', true);
        $this->schedule('Partie', '2026-11-12 19:00', '2026-11-12 22:15');
        $this->open('day', 1200);

        self::assertSame(['Salon' => [0, 0]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column-head', '.phil-calendar__bar']));
        self::assertSame(['Partie' => [0, 0, 19, 22.25]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column', '.phil-calendar__block']));
    }

    /**
     * Each row of the week sizes its own columns: none grows with what it holds.
     */
    public function testALongTitleOrLabelKeepsTheColumnsAligned(): void
    {
        $title = 'Foire au titre bien trop long pour la largeur de ses deux jours';
        $label = 'une étiquette bien trop longue pour la largeur de sa colonne';
        $this->schedule($title, '2026-11-12', '2026-11-13', true, [$label]);
        $this->schedule('Partie', '2026-11-12 19:00', '2026-11-12 22:00', tags: ['rpg']);

        foreach ([1200, 520] as $width) {
            $this->open('week', $width);
            self::assertSame([$title => [3, 4]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column', '.phil-calendar__all-day .phil-calendar__bar']));

            $this->open('day', $width, 'shared="tags"');
            self::assertSame([$title => [1, 1]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column', '.phil-calendar__all-day .phil-calendar__bar']));
            self::assertSame([], $this->client()->executeScript('const left = (shown) => [...document.querySelectorAll(shown)].map((cell) => cell.getBoundingClientRect().left); const columns = left(".phil-calendar__column"); return left(".phil-calendar__column-head").filter((side, index) => Math.abs(side - columns[index]) > 1)'));
        }
    }

    /**
     * Past nine lanes, the place has two digits.
     */
    public function testUnderAStrictPolicyTwelveEventsStandSideBySide(): void
    {
        for ($index = 1; $index <= 12; ++$index) {
            $this->schedule('T'.$index, '2026-11-12 10:00', '2026-11-12 11:00');
        }

        $this->open('day', 1200);

        self::assertSame(range(0, 11), $this->client()->executeScript('const day = document.querySelector(".phil-calendar__column"); const twelfth = day.clientWidth / 12; return [...day.children].filter((block) => Math.abs(block.getBoundingClientRect().width - twelfth) < 1).map((block) => Math.round((block.getBoundingClientRect().left - day.getBoundingClientRect().left) / twelfth)).sort((a, b) => a - b)'));
    }

    public function testUnderAStrictPolicyASharedDayKeepsItsColumns(): void
    {
        $this->schedule('Salon', '2026-11-12', '2026-11-13', true, ['larp']);
        $this->schedule('Partie', '2026-11-12 19:00', '2026-11-12 22:15', tags: ['rpg']);
        $this->open('day', 1200, 'shared="tags"');

        self::assertSame(['Salon' => [0, 0]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column-head', '.phil-calendar__bar']));
        self::assertSame(['Partie' => [1, 1, 19, 22.25]], $this->client()->executeScript(self::PLACED, ['.phil-calendar__column', '.phil-calendar__block']));
    }

    /**
     * @param list<string> $tags
     */
    private function schedule(string $title, string $start, string $end, bool $allDay = false, array $tags = []): void
    {
        $calendar = self::getContainer()->get(Calendar::class);
        self::assertInstanceOf(Calendar::class, $calendar);
        $draft = new EventDraft();
        $draft->title = $title;
        $draft->start = new DateTimeImmutable($start);
        $draft->end = new DateTimeImmutable($end);
        $draft->allDay = $allDay;
        $draft->tags = $tags;
        $draft->timezone = 'America/Toronto';

        $calendar->schedule($draft);
    }

    private function open(string $view, int $width, string $options = ''): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $files = new Filesystem();
        $files->copy(self::UX, $this->directory.'/ux.css');
        $files->copy(PhilCalendarBundle::STYLES_DIR.'/calendar.css', $this->directory.'/calendar.css');
        $files->dumpFile($this->directory.'/index.html', '<!doctype html><html lang="en"><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src file:"><title>Calendar</title><link rel="stylesheet" href="ux.css"><link rel="stylesheet" href="calendar.css"><body>'.$twig->createTemplate(\sprintf('<twig:PhilCalendar:Calendar view="%s" date="2026-11-12" %s />', $view, $options))->render());

        $this->client()->manage()->window()->setSize(new WebDriverDimension($width, 900));
        $this->client()->request('GET', 'file://'.$this->directory.'/index.html');
    }

    private function client(): Client
    {
        self::assertInstanceOf(Client::class, $this->browser);

        return $this->browser;
    }
}
