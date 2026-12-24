<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Integration;

use Phil\TimelineBundle\Application\Chronology;
use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Application\Texts;
use Phil\TimelineBundle\Application\TimelineCatalog;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;
use Phil\TimelineBundle\Integration\Twig\ChronicleExtension;
use Phil\TimelineBundle\Integration\Twig\TimelineExtension;
use Phil\TimelineBundle\Tests\Unit\Fixture\ArraySource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(TimelineExtension::class)]
#[CoversClass(ChronicleExtension::class)]
final class TwigTest extends TestCase
{
    public function testATimelineIsAnOrderedListByEra(): void
    {
        $html = $this->render("{{ timeline('career') }}");

        self::assertStringContainsString('<section class="phil-timeline" id="timeline-career" aria-labelledby="timeline-career-title">', $html);
        self::assertStringContainsString('<h2 id="timeline-career-title">Career &amp; more</h2>', $html);
        self::assertStringContainsString('<section class="phil-timeline__era" id="timeline-career-era-studies">', $html);
        self::assertStringContainsString('<h3>Studies</h3>', $html);
        self::assertStringContainsString('<p class="phil-timeline__era-span">1994 to 1999</p>', $html);
        self::assertStringContainsString('<ol data-slot="timeline" aria-label="Studies">', $html);
        self::assertStringContainsString('<li data-slot="timeline-item" id="timeline-career-entered-thesis" data-thread="work" data-place="quebec">', $html);
        self::assertStringContainsString('<time data-slot="timeline-date" datetime="1998-06">June 1998</time>', $html);
        self::assertStringContainsString('<p class="phil-timeline__title"><strong><a href="/thesis?a=1&amp;b=2">A thesis &lt;b&gt;</a></strong></p>', $html);
        self::assertStringContainsString('<p class="phil-timeline__thread">Thread: Work</p>', $html);
        self::assertStringContainsString('<p class="phil-timeline__place">Place: Québec</p>', $html);
        self::assertStringContainsString('<p>On &lt;timelines&gt;</p>', $html);
        self::assertStringContainsString('<h3>Outside the periods</h3>', $html);
        self::assertStringContainsString('<span data-slot="timeline-date">1820s</span>', $html);
        self::assertStringContainsString('<p class="phil-timeline__title"><strong>The 1820s</strong></p>', $html);
        self::assertStringContainsString('<span data-slot="timeline-date">2001 to 2003</span>', $html);
        self::assertStringNotContainsString('phil-timeline__truncated', $html);
        self::assertStringNotContainsString('Thread: Talks', $html);
        self::assertLessThan(strpos($html, 'Outside the periods'), strpos($html, 'Studies'));
        self::assertStringContainsString('<section class="phil-timeline__era" id="timeline-career-era-empty">', $html);
        self::assertStringNotContainsString('aria-label="Empty"', $html);
    }

    public function testATimelineByThread(): void
    {
        $html = $this->render("{{ timeline('career', {by: 'thread', level: 3, title: 'My path'}) }}");

        self::assertStringContainsString('<h3 id="timeline-career-title">My path</h3>', $html);
        self::assertStringContainsString('<section class="phil-timeline__lane" data-thread="work">', $html);
        self::assertStringContainsString('<h4>Work</h4>', $html);
        self::assertStringContainsString('<section class="phil-timeline__lane" data-thread="talks">', $html);
        self::assertStringContainsString('<section class="phil-timeline__lane">', $html);
        self::assertStringContainsString('<h4>Other entries</h4>', $html);
        self::assertStringContainsString('<ol data-slot="timeline" aria-label="Other entries">', $html);
        self::assertStringNotContainsString('phil-timeline__era', $html);
    }

    public function testATimelineWithoutErasIsOneList(): void
    {
        $html = $this->render("{{ timeline('plain', {level: 9}) }}");

        self::assertStringContainsString('<h6 id="timeline-plain-title">Plain</h6>', $html);
        self::assertStringContainsString('<ol data-slot="timeline" aria-label="Plain">', $html);
        self::assertStringContainsString('<p class="phil-timeline__truncated">Only the first 1 entries are shown.</p>', $html);
        self::assertStringNotContainsString('phil-timeline__era', $html);
        self::assertStringNotContainsString('<h7', $html);
    }

    public function testAnEmptyTimelineSaysSo(): void
    {
        $html = $this->render("{{ timeline('empty', {level: 0}) }}");

        self::assertStringContainsString('<h1 id="timeline-empty-title">Empty</h1>', $html);
        self::assertStringContainsString('<p>Nothing on this timeline yet.</p>', $html);
        self::assertStringNotContainsString('<ol', $html);
    }

    public function testATimelineByEraWithEveryEntryInAnEra(): void
    {
        $html = $this->render("{{ timeline('eras') }}");

        self::assertStringNotContainsString('Outside the periods', $html);
        self::assertStringContainsString('since 2000', $html);
    }

    public function testAWrongLayoutIsReadAsByEra(): void
    {
        self::assertStringContainsString('phil-timeline__era', $this->render("{{ timeline('career', {by: 'place'}) }}"));
    }

    public function testTheChronicleGathersEntriesByPlace(): void
    {
        $html = $this->render("{{ timeline_chronicle('career') }}");

        self::assertStringContainsString('<section class="phil-timeline phil-timeline--chronicle" id="chronicle-career" aria-labelledby="chronicle-career-title">', $html);
        self::assertStringContainsString('<h2 id="chronicle-career-title">Career &amp; more</h2>', $html);
        self::assertStringContainsString('<section class="phil-timeline__place-group" id="chronicle-career-place-quebec" data-place="quebec" data-latitude="46.81" data-longitude="-71.21">', $html);
        self::assertStringContainsString('<section class="phil-timeline__place-group" id="chronicle-career-place-home" data-place="home">', $html);
        self::assertStringContainsString('<h3>Québec</h3>', $html);
        self::assertStringContainsString('<li data-slot="timeline-item" id="chronicle-career-entered-thesis" data-thread="work" data-place="quebec">', $html);
        self::assertStringContainsString('<h3>Without a place</h3>', $html);
        self::assertStringNotContainsString('id="timeline-', $html);
        self::assertStringNotContainsString('phil-timeline__truncated', $html);
    }

    public function testTheChronicleTakesItsOptions(): void
    {
        $html = $this->render("{{ timeline_chronicle('plain', {level: 4, title: 'Where'}) }}");

        self::assertStringContainsString('<h4 id="chronicle-plain-title">Where</h4>', $html);
        self::assertStringContainsString('<p class="phil-timeline__truncated">Only the first 1 entries are shown.</p>', $html);
        self::assertStringContainsString('<h5>Without a place</h5>', $html);
        self::assertStringContainsString('<p>Nothing on this timeline yet.</p>', $this->render("{{ timeline_chronicle('empty') }}"));
        self::assertStringNotContainsString('Nothing on this timeline', $html);
    }

    public function testViewsDatesAndTextsAreGivenToTemplates(): void
    {
        $html = $this->render("{{ timeline_view('career').items|length }}|{{ timeline_chronicle_view('career').places|length }}|{{ '1820~'|timeline_date }}|{{ '1820~'|timeline_date('fr') }}|{{ timeline_text('timeline.thread', {'%thread%': 'X'}) }}|{{ timeline_span(date, date) }}|{{ timeline_span(date) }}|{{ timeline_span(date, null, 'fr') }}|{{ timeline_span(date, open: true) }}|{{ timeline_span(date, date, open: true) }}");

        self::assertSame('4|2|c. 1820|vers 1820|Thread: X|1820|1820|1820|since 1820|1820', $html);
    }

    public function testASpanIsWrittenInTheLocaleAsked(): void
    {
        $extension = $this->extension();

        self::assertSame('1994 au 1999', $extension->span(FuzzyDate::parse('1994'), FuzzyDate::parse('1999'), 'fr'));
        self::assertSame('vers 1820', $extension->date(FuzzyDate::parse('1820~'), 'fr'));
        self::assertSame(2, TimelineExtension::level('3'));
        self::assertSame(3, TimelineExtension::level(3));
    }

    private function extension(): TimelineExtension
    {
        $writer = new DateWriter();

        return new TimelineExtension($this->chronology(), $writer, new Texts());
    }

    private function render(string $template): string
    {
        $chronology = $this->chronology();
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PhilTimeline');

        $twig = new Environment(new ChainLoader([new ArrayLoader(['page.html.twig' => $template]), $loader]), ['strict_variables' => true]);
        $twig->addExtension(new AttributeExtension(TimelineExtension::class));
        $twig->addExtension(new AttributeExtension(ChronicleExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            TimelineExtension::class => static fn (): TimelineExtension => new TimelineExtension($chronology, new DateWriter(), new Texts()),
            ChronicleExtension::class => static fn (): ChronicleExtension => new ChronicleExtension($chronology),
        ]));

        return $twig->render('page.html.twig', ['date' => FuzzyDate::parse('1820')]);
    }

    private function chronology(): Chronology
    {
        $quebec = new Place('quebec', 'Québec', 46.81, -71.21);
        $catalog = new TimelineCatalog([
            new Timeline('career', 'Career & more', ['entered'], [new Thread('work', 'Work'), new Thread('talks', 'Talks')], [
                new Era('studies', 'Studies', FuzzyDate::parse('1994'), FuzzyDate::parse('1999')),
                new Era('empty', 'Empty', FuzzyDate::parse('1900'), FuzzyDate::parse('1901')),
            ]),
            new Timeline('plain', 'Plain', ['plain'], maxEntries: 1),
            new Timeline('empty', 'Empty', ['none']),
            new Timeline('eras', 'Eras', ['plain'], [], [new Era('all', 'All', FuzzyDate::parse('2000'))]),
        ]);

        return new Chronology($catalog, [
            new ArraySource('entered', [
                new Entry('thesis', 'A thesis <b>', FuzzyDate::parse('1998-06'), thread: 'work', summary: 'On <timelines>', url: '/thesis?a=1&b=2', place: $quebec),
                new Entry('twenties', 'The 1820s', FuzzyDate::parse('182X')),
                new Entry('job', 'A job', FuzzyDate::parse('2001'), FuzzyDate::parse('2003'), thread: 'work', place: new Place('home', 'Home')),
                new Entry('same', 'Same', FuzzyDate::parse('2004'), FuzzyDate::parse('2004'), thread: 'other'),
            ]),
            new ArraySource('plain', [new Entry('p1', 'P1', FuzzyDate::parse('2001')), new Entry('p2', 'P2', FuzzyDate::parse('2002'))]),
            new ArraySource('none', []),
        ]);
    }
}
