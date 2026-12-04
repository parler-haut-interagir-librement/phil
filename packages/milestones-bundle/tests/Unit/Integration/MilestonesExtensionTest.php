<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Unit\Integration;

use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Integration\Twig\MilestonesExtension;
use Phil\MilestonesBundle\Tests\Unit\Fixture\Goals;
use Phil\MilestonesBundle\Tests\Unit\Fixture\InMemoryGoalStates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

#[CoversClass(MilestonesExtension::class)]
final class MilestonesExtensionTest extends TestCase
{
    private Milestones $milestones;

    private Environment $twig;

    protected function setUp(): void
    {
        $this->milestones = new Milestones(Goals::catalog(), new InMemoryGoalStates(), new MockClock('2026-12-01 15:00:00 UTC'));
        $files = new FilesystemLoader();
        $files->addPath(\dirname(__DIR__, 3).'/templates', 'PhilMilestones');

        $this->twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'own.html.twig' => '{{ milestones_goal("pledges").label("hundred") }}: {{ milestones_progress("pledges").value }}',
                'bar.html.twig' => '{{ milestones_bar("pledges") }}',
                'titled.html.twig' => '{{ milestones_bar("pledges", {title: "Pledges <b>", texts: {next: "Prochain palier", reached: "Débloqué"}}) }}',
            ]),
            $files,
        ]), ['strict_variables' => true, 'autoescape' => 'html']);
        $extension = new MilestonesExtension($this->milestones);
        $this->twig->addExtension(new AttributeExtension(MilestonesExtension::class));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([MilestonesExtension::class => static fn (): MilestonesExtension => $extension]));
    }

    private function squeeze(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', $html) ?? '');
    }

    public function testATemplateOfTheApplicationReadsTheGoalAndItsProgress(): void
    {
        $this->milestones->add('pledges', 42);

        self::assertSame('A hundred: 42', $this->twig->render('own.html.twig'));
    }

    public function testTheBarShowsTheNextMilestoneAndThoseShown(): void
    {
        $this->milestones->add('pledges', 120);

        $html = $this->squeeze($this->twig->render('bar.html.twig'));

        self::assertStringContainsString('<section class="milestones" aria-labelledby="milestones-pledges">', $html);
        self::assertStringContainsString('<h2 id="milestones-pledges" class="milestones-title">pledges</h2>', $html);
        self::assertStringContainsString('<label for="milestones-pledges-bar">Next milestone: approved</label>', $html);
        self::assertStringContainsString('<progress id="milestones-pledges-bar" max="200" value="120">60 %</progress>', $html);
        self::assertStringContainsString('<span class="milestones-count">120 / 200</span>', $html);
        self::assertStringContainsString('<li class="milestones-item" data-unlocked> <span class="milestones-label">A hundred</span> <span class="milestones-threshold">100</span> <span class="milestones-reached">Unlocked</span> </li>', $html);
        self::assertStringContainsString('<li class="milestones-item"> <span class="milestones-label">approved</span>', $html);
        self::assertStringNotContainsString('secret', $html);
    }

    public function testTheBarShowsAHiddenMilestoneOnceUnlockedAndTheEndOfThePublishedOnes(): void
    {
        $this->milestones->add('pledges', 1_000);

        $html = $this->squeeze($this->twig->render('bar.html.twig'));

        self::assertStringContainsString('<span class="milestones-label">secret</span>', $html);
        self::assertStringContainsString('<p class="milestones-complete">Every published milestone is reached</p>', $html);
        self::assertStringNotContainsString('<progress', $html);
    }

    public function testTheBarTakesItsTitleAndItsWordsEscaped(): void
    {
        $this->milestones->add('pledges', 100);

        $html = $this->squeeze($this->twig->render('titled.html.twig'));

        self::assertStringContainsString('>Pledges &lt;b&gt;</h2>', $html);
        self::assertStringContainsString('Prochain palier: approved', $html);
        self::assertStringContainsString('<span class="milestones-reached">Débloqué</span>', $html);
        self::assertSame(MilestonesExtension::TEMPLATE, '@PhilMilestones/progress.html.twig');
    }
}
