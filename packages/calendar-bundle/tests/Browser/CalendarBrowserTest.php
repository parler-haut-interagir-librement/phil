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

        $calendar = self::getContainer()->get(Calendar::class);
        self::assertInstanceOf(Calendar::class, $calendar);

        foreach (['Festival' => ['2026-11-09 10:00', '2026-11-11 17:00'], 'A' => ['2026-11-10 09:00', '2026-11-10 10:00'], 'B' => ['2026-11-10 11:00', '2026-11-10 12:00'], 'C' => ['2026-11-10 13:00', '2026-11-10 14:00'], 'D' => ['2026-11-10 15:00', '2026-11-10 16:00']] as $title => [$start, $end]) {
            $draft = new EventDraft();
            $draft->title = $title;
            $draft->start = new DateTimeImmutable($start);
            $draft->end = new DateTimeImmutable($end);
            $draft->timezone = 'America/Toronto';
            $calendar->schedule($draft);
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

    private function open(string $view, int $width): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $files = new Filesystem();
        $files->copy(self::UX, $this->directory.'/ux.css');
        $files->copy(PhilCalendarBundle::STYLES_DIR.'/calendar.css', $this->directory.'/calendar.css');
        $files->dumpFile($this->directory.'/index.html', '<!doctype html><html lang="en"><meta charset="utf-8"><title>Calendar</title><link rel="stylesheet" href="ux.css"><link rel="stylesheet" href="calendar.css"><body>'.$twig->createTemplate(\sprintf('<twig:PhilCalendar:Calendar view="%s" date="2026-11-12" />', $view))->render());

        $this->client()->manage()->window()->setSize(new WebDriverDimension($width, 900));
        $this->client()->request('GET', 'file://'.$this->directory.'/index.html');
    }

    private function client(): Client
    {
        self::assertInstanceOf(Client::class, $this->browser);

        return $this->browser;
    }
}
