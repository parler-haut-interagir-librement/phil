<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Support;

use DateTimeImmutable;
use Phil\LandingPages\LandingPage;
use Phil\LandingPages\Schedule;
use Phil\LandingPages\Section\Action;
use Phil\LandingPages\Section\Benefit;
use Phil\LandingPages\Section\Benefits;
use Phil\LandingPages\Section\CallToAction;
use Phil\LandingPages\Section\Faq;
use Phil\LandingPages\Section\Form;
use Phil\LandingPages\Section\Hero;
use Phil\LandingPages\Section\Image;
use Phil\LandingPages\Section\Proof;
use Phil\LandingPages\Section\Question;
use Phil\LandingPages\Section\Testimonial;

/**
 * A festival's registration page, with every kind of section and every optional part filled.
 */
final class Pages
{
    public const string FULL_JSON = <<<'JSON'
        {"slug":"festival-2027","title":"Festival 2027","description":"Three days of games in Québec.","sections":[{"kind":"hero","headline":"Play with us","lead":"Three days,\nthree hundred tables.","action":{"label":"Register","href":"#register"},"image":{"src":"/images/hall.jpg","alt":"The main hall","width":1200,"height":600}},{"kind":"proof","title":"They came","testimonials":[{"quote":"The best weekend of the year.","author":"Alex","role":"Organizer"}]},{"kind":"benefits","title":"Why come","benefits":[{"title":"Games","text":"Hundreds of them."}]},{"kind":"call-to-action","title":"Ready?","note":"Until March 1.","action":{"label":"Register","href":"https://example.com/register"}},{"kind":"faq","title":"Questions","questions":[{"question":"Is it free?","answer":"Yes."}]},{"kind":"form","title":"Register","form":"festival-signup"}],"publishedFrom":"2027-01-01T09:00:00-05:00","expiresAt":"2027-03-01T00:00:00-05:00","noindex":true,"afterExpiry":"/festival","campaign":"festival-2027"}
        JSON;

    public static function full(): LandingPage
    {
        return new LandingPage(
            'festival-2027',
            'Festival 2027',
            [
                new Hero('Play with us', "Three days,\nthree hundred tables.", new Action('Register', '#register'), new Image('/images/hall.jpg', 'The main hall', 1200, 600)),
                new Proof([new Testimonial('The best weekend of the year.', 'Alex', 'Organizer')], 'They came'),
                new Benefits([new Benefit('Games', 'Hundreds of them.')], 'Why come'),
                new CallToAction(new Action('Register', 'https://example.com/register'), 'Ready?', 'Until March 1.'),
                new Faq([new Question('Is it free?', 'Yes.')], 'Questions'),
                new Form('festival-signup', 'Register'),
            ],
            'Three days of games in Québec.',
            new Schedule(new DateTimeImmutable('2027-01-01T09:00:00-05:00'), new DateTimeImmutable('2027-03-01T00:00:00-05:00')),
            true,
            '/festival',
            'festival-2027',
        );
    }

    public static function minimal(string $slug = 'launch'): LandingPage
    {
        return new LandingPage($slug, 'Launch', [new Hero('New')]);
    }
}
