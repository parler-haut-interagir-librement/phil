<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Rendering;

use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Announcement\Priority;
use Phil\DigitalSignage\Coverage\Coverage;
use Phil\DigitalSignage\Coverage\Post;
use Phil\DigitalSignage\Programme\RoomNow;
use Phil\DigitalSignage\Programme\Talk;
use Phil\DigitalSignage\Rendering\ScreenPage;
use Phil\DigitalSignage\Rendering\ScreenTexts;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\Snapshot;
use Phil\DigitalSignage\Screen\Zone;
use Phil\DigitalSignage\Tests\Support\Make;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScreenPage::class)]
#[CoversClass(ScreenTexts::class)]
final class ScreenPageTest extends TestCase
{
    public function testThePageDrawsTheZonesInTheOrderOfTheScreen(): void
    {
        $talk = new Talk('1', 'Rust & <PHP>', 'Hall "A"', Make::at('14:00'), Make::at('15:00'), speakers: ['Ada', 'Grace']);
        $snapshot = new Snapshot(
            new Screen('hall', 'Hall', Zone::cases(), [], 'America/Toronto'),
            Make::at('14:30'),
            Make::at('14:35'),
            [new RoomNow('Hall "A"', $talk, null), new RoomNow('Hall B', null, Make::talk('2', 'Hall B', '16:00', '17:00', 'Close'))],
            new Coverage(
                [new Post('door', 'Door', Make::at('14:00'), Make::at('16:00'), 3, 2, false, 'Main entrance', ['Ada', 'Lin']), Make::post('bar', '14:00', '15:00')],
                [new Post('aid', 'First aid', Make::at('15:00'), Make::at('16:00'), 2, 0, true), new Post('door', 'Door', Make::at('14:00'), Make::at('16:00'), 3, 2)],
            ),
            [new Announcement('a', "Lunch <now>, it's served")],
        );

        $html = new ScreenPage()->render($snapshot, 'https://hub.example/.well-known/mercure?topic=a&b');
        $c = 'data-phil--digital-signage--screen';

        self::assertSame(
            '<main class="phil-signage-screen" data-screen="hall" data-controller="phil--digital-signage--screen"'
            .' '.$c.'-version-value="'.$snapshot->version.'"'
            .' '.$c.'-generated-at-value="2026-07-04T14:30:00+00:00"'
            .' '.$c.'-refresh-at-value="2026-07-04T14:35:00+00:00"'
            .' '.$c.'-time-zone-value="America/Toronto"'
            .' '.$c.'-language-value="en"'
            .' '.$c.'-updates-url-value="https://hub.example/.well-known/mercure?topic=a&amp;b">'
            .'<p class="phil-signage-status" role="status" '.$c.'-target="status" data-template="Offline — last updated at {time}" hidden></p>'
            .'<section class="phil-signage-zone phil-signage-zone--clock" aria-label="Time"><time class="phil-signage-clock" '.$c.'-target="clock" datetime="2026-07-04T14:30:00+00:00">10:30</time></section>'
            .'<section class="phil-signage-zone phil-signage-zone--programme"><h2>Now and next</h2><ul>'
            .'<li class="phil-signage-room"><h3>Hall &quot;A&quot;</h3>'
            .'<p class="phil-signage-now"><strong>Now</strong> <time datetime="2026-07-04T14:00:00+00:00">10:00</time>–<time datetime="2026-07-04T15:00:00+00:00">11:00</time> <span class="phil-signage-title">Rust &amp; &lt;PHP&gt;</span> <span class="phil-signage-speakers">Ada, Grace</span></p>'
            .'<p class="phil-signage-next"><strong>Next</strong> Nothing else today</p></li>'
            .'<li class="phil-signage-room"><h3>Hall B</h3>'
            .'<p class="phil-signage-now"><strong>Now</strong> Nothing under way</p>'
            .'<p class="phil-signage-next"><strong>Next</strong> <time datetime="2026-07-04T16:00:00+00:00">12:00</time>–<time datetime="2026-07-04T17:00:00+00:00">13:00</time> <span class="phil-signage-title">Close</span></p></li>'
            .'</ul></section>'
            .'<section class="phil-signage-zone phil-signage-zone--on-duty"><h2>On duty</h2><ul>'
            .'<li class="phil-signage-post phil-signage-post--missing"><time datetime="2026-07-04T14:00:00+00:00">10:00</time>–<time datetime="2026-07-04T16:00:00+00:00">12:00</time> <span class="phil-signage-title">Door</span> <span class="phil-signage-location">Main entrance</span> <span class="phil-signage-places">2 of 3</span> <span class="phil-signage-names">Ada, Lin</span></li>'
            .'<li class="phil-signage-post phil-signage-post--filled"><time datetime="2026-07-04T14:00:00+00:00">10:00</time>–<time datetime="2026-07-04T15:00:00+00:00">11:00</time> <span class="phil-signage-title">Post bar</span> <span class="phil-signage-places">2 of 2</span></li>'
            .'</ul></section>'
            .'<section class="phil-signage-zone phil-signage-zone--missing-shifts"><h2>Shifts to fill</h2><ul>'
            .'<li class="phil-signage-post phil-signage-post--critical"><time datetime="2026-07-04T15:00:00+00:00">11:00</time>–<time datetime="2026-07-04T16:00:00+00:00">12:00</time> <span class="phil-signage-title">First aid</span> <strong class="phil-signage-critical">Critical</strong> <span class="phil-signage-places">2 missing</span></li>'
            .'<li class="phil-signage-post phil-signage-post--missing"><time datetime="2026-07-04T14:00:00+00:00">10:00</time>–<time datetime="2026-07-04T16:00:00+00:00">12:00</time> <span class="phil-signage-title">Door</span> <span class="phil-signage-places">1 missing</span></li>'
            .'</ul></section>'
            .'<section class="phil-signage-zone phil-signage-zone--announcements"><h2>Announcements</h2><ul><li>Lunch &lt;now&gt;, it&apos;s served</li></ul></section>'
            .'</main>',
            $html,
        );
    }

    public function testEmptyZonesSayWhatIsMissing(): void
    {
        $snapshot = new Snapshot(new Screen('desk', 'Desk', [Zone::Announcements, Zone::MissingShifts, Zone::OnDuty, Zone::Programme]), Make::at('14:30'), Make::at('14:35'));

        $html = new ScreenPage()->render($snapshot);

        self::assertStringContainsString('data-phil--digital-signage--screen-updates-url-value="">', $html);
        self::assertStringEndsWith(
            '<section class="phil-signage-zone phil-signage-zone--announcements"><h2>Announcements</h2></section>'
            .'<section class="phil-signage-zone phil-signage-zone--missing-shifts"><h2>Shifts to fill</h2><p class="phil-signage-empty">Every shift is filled</p></section>'
            .'<section class="phil-signage-zone phil-signage-zone--on-duty"><h2>On duty</h2><p class="phil-signage-empty">No post under way</p></section>'
            .'<section class="phil-signage-zone phil-signage-zone--programme"><h2>Now and next</h2><p class="phil-signage-empty">Nothing under way</p></section>'
            .'</main>',
            $html,
        );
    }

    public function testAnUrgentAnnouncementIsShownAlone(): void
    {
        $snapshot = new Snapshot(new Screen('hall', 'Hall', Zone::cases()), Make::at('14:30'), Make::at('14:35'), takeover: new Announcement('fire', 'Leave <now>', Priority::Urgent));

        self::assertStringEndsWith(
            'hidden></p><section class="phil-signage-takeover" role="alert"><p>Leave &lt;now&gt;</p></section></main>',
            new ScreenPage()->render($snapshot),
        );
    }

    public function testTheWordsAndTheTimeFormatAreTheApplications(): void
    {
        $texts = new ScreenTexts(
            language: 'fr',
            timeFormat: 'G \h i',
            clock: 'Heure',
            programme: 'En cours',
            now: 'Maintenant',
            next: 'Ensuite',
            nothingNow: 'Rien',
            nothingNext: 'Plus rien',
            onDuty: 'En poste',
            filledPlaces: '{filled} sur {capacity}',
            missingShifts: 'Quarts à combler',
            missingPlaces: 'il en manque {count}',
            critical: 'Essentiel',
            announcements: 'Annonces',
            lastUpdated: 'Hors ligne depuis {time}',
        );
        $snapshot = new Snapshot(
            new Screen('hall', 'Hall', Zone::cases(), [], 'Europe/Paris'),
            Make::at('08:05'),
            Make::at('08:10'),
            [new RoomNow('A', null, null)],
            new Coverage([Make::post('bar', '08:00', '09:00', 2, 1, true)], [Make::post('bar', '08:00', '09:00', 2, 1, true)]),
        );

        $html = new ScreenPage($texts)->render($snapshot);

        foreach (['-language-value="fr"', 'data-template="Hors ligne depuis {time}"', 'aria-label="Heure"', '>10 h 05</time>', '<h2>En cours</h2>', '<strong>Maintenant</strong> Rien', '<strong>Ensuite</strong> Plus rien', '<h2>En poste</h2>', '1 sur 2', '<h2>Quarts à combler</h2>', '>Essentiel</strong>', 'il en manque 1', '<h2>Annonces</h2>'] as $part) {
            self::assertStringContainsString($part, $html);
        }

        $empty = new ScreenTexts(nobodyOnDuty: 'Personne', nothingMissing: 'Tout est comblé');
        $html = new ScreenPage($empty)->render(new Snapshot(new Screen('hall', 'Hall', [Zone::OnDuty, Zone::MissingShifts]), Make::at('08:05'), Make::at('08:10')));
        self::assertStringContainsString('>Personne</p>', $html);
        self::assertStringContainsString('>Tout est comblé</p>', $html);
    }
}
