<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tabs, Accordion, Carousel.
 */
#[CoversNothing]
final class InteractiveRecipesTest extends KitTestCase
{
    public function testTwoGroupsOfTheSameTabsAreToldApartByTheirIdentifier(): void
    {
        $html = $this->render('<twig:Tabs id="view" defaultValue="a"><twig:Tabs:List aria-label="V"><twig:Tabs:Trigger value="a">A</twig:Tabs:Trigger></twig:Tabs:List><twig:Tabs:Content value="a">1</twig:Tabs:Content></twig:Tabs>');

        self::assertMatchesRegularExpression('/<button type="button" id="view-tab-a" [^>]*aria-controls="view-tab-a-description"/', $html);
        self::assertMatchesRegularExpression('/<div id="view-tab-a-description" [^>]*aria-labelledby="view-tab-a"/', $html);
        self::assertStringContainsString('id="view"', $html);
    }

    public function testTabs(): void
    {
        self::assertSame(
            '<div data-slot="tabs" data-tabs-active-tab-value="a" data-orientation="horizontal" data-controller="tabs"><div data-slot="tabs-list" role="tablist" aria-orientation="horizontal" data-variant="default" aria-label="V"><button type="button" id="tab-a" data-slot="tabs-trigger" data-tabs-target="trigger" data-tab-id="a" role="tab" aria-controls="tab-a-description" aria-selected="true" tabindex="0" data-active="true" data-action="click-&gt;tabs#open keydown-&gt;tabs#move">A</button><button type="button" id="tab-b" data-slot="tabs-trigger" data-tabs-target="trigger" data-tab-id="b" role="tab" aria-controls="tab-b-description" aria-selected="false" tabindex="-1" data-active="false" data-action="click-&gt;tabs#open keydown-&gt;tabs#move">B</button></div><div id="tab-a-description" data-slot="tabs-content" data-tabs-target="tab" data-tab-id="a" role="tabpanel" aria-labelledby="tab-a" tabindex="0" data-active="true" data-state="active" class="isCurrent">1</div><div id="tab-b-description" data-slot="tabs-content" data-tabs-target="tab" data-tab-id="b" role="tabpanel" aria-labelledby="tab-b" tabindex="0" data-active="false" data-state="inactive">2</div></div>',
            $this->render('<twig:Tabs defaultValue="a"><twig:Tabs:List aria-label="V"><twig:Tabs:Trigger value="a">A</twig:Tabs:Trigger><twig:Tabs:Trigger value="b">B</twig:Tabs:Trigger></twig:Tabs:List><twig:Tabs:Content value="a">1</twig:Tabs:Content><twig:Tabs:Content value="b">2</twig:Tabs:Content></twig:Tabs>'),
        );
    }

    public function testVerticalTabsAndTheLineVariant(): void
    {
        $html = $this->render('<twig:Tabs orientation="vertical"><twig:Tabs:List variant="line">x</twig:Tabs:List></twig:Tabs>');

        self::assertStringContainsString('data-orientation="vertical"', $html);
        self::assertStringContainsString('aria-orientation="vertical" data-variant="line"', $html);
    }

    public function testAnAccordionOnDetailsAndSummaryWithoutAScript(): void
    {
        self::assertSame(
            '<div id="f" data-slot="accordion"><details data-slot="accordion-item" data-value="a" name="f" open><summary id="f-a-trigger" data-slot="accordion-trigger">A</summary><div id="f-a-content" data-slot="accordion-content" role="region" aria-labelledby="f-a-trigger">1</div></details><details data-slot="accordion-item" data-value="b" name="f" inert>x</details></div>',
            $this->render('<twig:Accordion id="f" defaultValue="a"><twig:Accordion:Item value="a"><twig:Accordion:Trigger>A</twig:Accordion:Trigger><twig:Accordion:Content>1</twig:Accordion:Content></twig:Accordion:Item><twig:Accordion:Item value="b" :disabled="true">x</twig:Accordion:Item></twig:Accordion>'),
        );
    }

    public function testAnAccordionOfSeveralOpenItemsIsNotExclusive(): void
    {
        $html = $this->render('<twig:Accordion id="f" :multiple="true" :defaultValue="[\'a\', \'b\']"><twig:Accordion:Item value="a">x</twig:Accordion:Item><twig:Accordion:Item value="b">y</twig:Accordion:Item><twig:Accordion:Item value="c" :open="true">z</twig:Accordion:Item><twig:Accordion:Item value="d">w</twig:Accordion:Item></twig:Accordion>');

        self::assertStringNotContainsString(' name=', $html);
        self::assertSame(3, substr_count($html, ' open>'));
        self::assertStringContainsString('<details data-slot="accordion-item" data-value="d">', $html);
    }

    public function testAnAccordionOpensNothingByDefaultAndWritesTheAttributesGiven(): void
    {
        $html = $this->render('<twig:Accordion id="f" class="isWide" data-test="1"><twig:Accordion:Item value="a" class="i"><twig:Accordion:Trigger class="t">A</twig:Accordion:Trigger><twig:Accordion:Content class="c">1</twig:Accordion:Content></twig:Accordion:Item><twig:Accordion:Item value="b">y</twig:Accordion:Item></twig:Accordion>');

        self::assertStringNotContainsString(' open', $html);
        self::assertStringNotContainsString(' inert', $html);
        self::assertStringNotContainsString('controller', $html);
        self::assertStringContainsString('<div id="f" data-slot="accordion" class="isWide" data-test="1">', $html);
        self::assertStringContainsString('<details data-slot="accordion-item" data-value="a" name="f" class="i">', $html);
        self::assertStringContainsString('<summary id="f-a-trigger" data-slot="accordion-trigger" class="t">', $html);
        self::assertStringContainsString('role="region" aria-labelledby="f-a-trigger" class="c">', $html);
    }

    public function testAnAccordionOpensTheValueGivenAloneNotAPrefixOfIt(): void
    {
        $html = $this->render('<twig:Accordion id="f" defaultValue="ab"><twig:Accordion:Item value="a">x</twig:Accordion:Item><twig:Accordion:Item value="ab">y</twig:Accordion:Item></twig:Accordion>');

        self::assertStringContainsString('data-value="a" name="f">', $html);
        self::assertStringContainsString('data-value="ab" name="f" open>', $html);
    }

    public function testACarouselScrollsWithoutItsController(): void
    {
        $html = $this->render('<twig:Carousel label="Photos"><twig:Carousel:Content><twig:Carousel:Item>1</twig:Carousel:Item></twig:Carousel:Content><twig:Carousel:Previous /><twig:Carousel:Next /></twig:Carousel>');

        self::assertStringStartsWith('<div role="region" aria-roledescription="carousel" data-slot="carousel" data-orientation="horizontal" data-align="center" data-carousel-orientation-value="horizontal" data-carousel-options-value="{&quot;align&quot;:&quot;center&quot;,&quot;loop&quot;:false}" data-carousel-autoplay-value="0" data-carousel-pause-label-value="Pause" data-carousel-play-label-value="Play" data-carousel-slide-label-value="{index} of {count}" class="hasCenteredSlides" aria-label="Photos" data-controller="carousel" data-action="keydown-&gt;carousel#handleKeydown', $html);
        self::assertStringContainsString('<div data-slot="carousel-content" data-carousel-target="viewport" role="group" aria-label="Photos" tabindex="0" data-action="scroll->carousel#update:passive"><div data-slot="carousel-track"><div role="group" aria-roledescription="slide" data-slot="carousel-item">1</div></div></div>', $html);
        self::assertStringContainsString('data-slot="carousel-previous" class="isOutline hasIcon isIconOnly isSmall" type="button" hidden="" data-carousel-target="previous" data-action="click-&gt;carousel#scrollPrev"><span aria-hidden="true">&lsaquo;</span><span class="isVisuallyHidden">Previous slide</span></button>', $html);
        self::assertStringContainsString('data-carousel-target="next" data-action="click-&gt;carousel#scrollNext"><span aria-hidden="true">&rsaquo;</span><span class="isVisuallyHidden">Next slide</span></button>', $html);
        self::assertStringNotContainsString('carousel-toggle', $html);
    }

    /**
     * Each slide is named by its position (WAI-ARIA APG, carousel): by the template when the item knows it, else by the
     * controller; a name of its own wins.
     */
    public function testASlideIsNamedByItsPositionOrByItsOwnName(): void
    {
        $html = $this->render('<twig:Carousel slideLabel="Diapositive {index} sur {count}"><twig:Carousel:Content><twig:Carousel:Item :index="2" :count="5">2</twig:Carousel:Item><twig:Carousel:Item label="Le phare" :index="3" :count="5">3</twig:Carousel:Item><twig:Carousel:Item aria-label="Le port" :index="4" :count="5">4</twig:Carousel:Item><twig:Carousel:Item :index="5">5</twig:Carousel:Item></twig:Carousel:Content></twig:Carousel>');

        self::assertStringContainsString('data-carousel-slide-label-value="Diapositive {index} sur {count}"', $html);
        self::assertStringContainsString('<div role="group" aria-roledescription="slide" data-slot="carousel-item" aria-label="Diapositive 2 sur 5">2</div>', $html);
        self::assertStringContainsString('data-slot="carousel-item" aria-label="Le phare">3</div>', $html);
        self::assertStringContainsString('data-slot="carousel-item" aria-label="Le port">4</div>', $html);
        self::assertStringContainsString('data-slot="carousel-item">5</div>', $html);
        self::assertStringContainsString('aria-label="1 of 2"', $this->render('<twig:Carousel><twig:Carousel:Item :index="1" :count="2">1</twig:Carousel:Item></twig:Carousel>'));
        self::assertStringContainsString('aria-label="1 of 2"', $this->render('<twig:Carousel:Item :index="1" :count="2">1</twig:Carousel:Item>'));
    }

    public function testTheTextsOfACarouselAndItsPauseButton(): void
    {
        $html = $this->render('<twig:Carousel :autoplay="4000" :loop="true" pauseLabel="Arrêter" playLabel="Lire" roleDescription="carrousel" orientation="vertical" align="start" :options="{loop: false}"><twig:Carousel:Item roleDescription="diapositive">1</twig:Carousel:Item><twig:Carousel:Next text="Suivante" variant="ghost" size="sm" /></twig:Carousel>');

        self::assertStringContainsString('aria-roledescription="carrousel"', $html);
        self::assertStringContainsString('aria-roledescription="diapositive"', $html);
        self::assertStringContainsString('data-carousel-autoplay-value="4000"', $html);
        self::assertStringContainsString('data-orientation="vertical" data-align="start"', $html);
        self::assertStringContainsString('{&quot;align&quot;:&quot;start&quot;,&quot;loop&quot;:false}', $html);
        self::assertStringContainsString('>Suivante<', $html);
        self::assertStringContainsString('data-slot="carousel-toggle"', $html);
        self::assertStringContainsString('data-carousel-target="toggle" data-action="click-&gt;carousel#toggleAutoplay">Arrêter</button>', $html);
    }
}
