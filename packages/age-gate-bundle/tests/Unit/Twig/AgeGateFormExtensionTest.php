<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Twig;

use Phil\AgeGate\AgeBracket;
use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AssuranceMethod;
use Phil\AgeGateBundle\Infrastructure\Twig\AgeGateFormExtension;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(AgeGateFormExtension::class)]
final class AgeGateFormExtensionTest extends TestCase
{
    public function testTheFormOffersEveryBracketAndChoosesNone(): void
    {
        $site = new Site();
        $form = new Crawler($site->forms->form($site->twig))->filter('form.phil-age-gate');

        self::assertSame('/age/declaration', $form->attr('action'));
        self::assertSame('post', $form->attr('method'));
        self::assertSame('How old are you?', $form->filter('legend')->text());
        self::assertSame(['Under 14', '14 to 17', '18 and over'], $form->filter('label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame(['0-13', '14-17', '18+'], $form->filter('input[type=radio][name=age_bracket][required]')->each(static fn (Crawler $input): ?string => $input->attr('value')));
        self::assertCount(0, $form->filter('input[checked]'));
        self::assertSame('/tables/7?seats=4', $form->filter('input[name=_target]')->attr('value'));
        self::assertTrue($site->guard->isTrusted((string) $form->filter('input[name=_token]')->attr('value')));
        self::assertSame('Continue', $form->filter('button[type=submit]')->text());
        self::assertSame('The range you choose, how it was given and the time of your answer are kept for this visit; never your date of birth.', $form->filter('p')->text());
    }

    public function testTheFormIsTranslated(): void
    {
        $site = new Site('fr', brackets: new AgeBrackets(13, 14, 16, 18));
        $form = new Crawler($site->forms->form($site->twig));

        self::assertSame('Quel âge avez-vous ?', $form->filter('legend')->text());
        self::assertSame(
            ['Moins de 13 ans', '13 ans', 'De 14 à 15 ans', 'De 16 à 17 ans', '18 ans et plus'],
            $form->filter('label')->each(static fn (Crawler $label): string => $label->text()),
        );
        self::assertSame('Continuer', $form->filter('button')->text());
        self::assertSame('La tranche choisie, la façon dont elle a été donnée et l’heure de la réponse sont gardées le temps de la visite ; jamais votre date de naissance.', $form->filter('p')->text());
    }

    public function testATargetOutsideTheSiteBecomesTheHomePage(): void
    {
        $site = new Site(uri: 'http://localhost//elsewhere.example/');

        self::assertSame('/', new Crawler($site->forms->form($site->twig))->filter('input[name=_target]')->attr('value'));
    }

    public function testOutsideARequestTheFormComesBackHome(): void
    {
        $site = new Site();
        $routes = new RouteCollection();
        $routes->add('phil_age_gate_declaration', new Route('/age/declaration'));

        $forms = new AgeGateFormExtension($site->check, $site->guard, new UrlGenerator($routes, new RequestContext()), new RequestStack());

        self::assertSame('/', new Crawler($forms->form($site->twig))->filter('input[name=_target]')->attr('value'));
    }

    public function testOnceTheVisitorAnsweredTheFormIsGone(): void
    {
        $site = new Site();
        $site->check->declare('18+');

        self::assertSame('', $site->forms->form($site->twig));
    }

    public function testAThresholdAddedAfterTheAnswerLeavesItUndeterminedWithoutTheForm(): void
    {
        $site = new Site(brackets: new AgeBrackets(14, 18));
        $site->store->save(new AgeSignal(AgeBracket::fromKey('14+'), AssuranceMethod::SelfDeclaration, $site->clock->now()));

        self::assertSame('undetermined', $site->decisions->decision(18));
        self::assertSame('allowed', $site->decisions->decision(14));
        self::assertSame('', $site->forms->form($site->twig));
    }

    public function testEachBracketIsWorded(): void
    {
        self::assertSame([
            ['key' => '0-0', 'message' => 'bracket.under', 'parameters' => ['%age%' => 1]],
            ['key' => '1-1', 'message' => 'bracket.exactly', 'parameters' => ['%age%' => 1]],
            ['key' => '2-17', 'message' => 'bracket.between', 'parameters' => ['%minimum%' => 2, '%maximum%' => 17]],
            ['key' => '18+', 'message' => 'bracket.over', 'parameters' => ['%minimum%' => 18]],
        ], AgeGateFormExtension::choices(new AgeBrackets(1, 2, 18)));
    }
}
