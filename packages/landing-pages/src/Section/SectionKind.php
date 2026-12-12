<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

/**
 * The ready-made sections a page is composed of, in the order the administration chooses: no free layout, so that the
 * page keeps the site's theme, its mobile view and its accessibility.
 */
enum SectionKind: string
{
    case Hero = 'hero';
    case Proof = 'proof';
    case Benefits = 'benefits';
    case CallToAction = 'call-to-action';
    case Faq = 'faq';
    case Form = 'form';
}
