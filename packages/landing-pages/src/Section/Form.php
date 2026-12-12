<?php

declare(strict_types=1);

namespace Phil\LandingPages\Section;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;

/**
 * A form of the site, named by its handle and shown by the application's FormEmbedder, such as one of
 * phil/forms-bundle: the page keeps no form of its own, so answers land where every other form's do.
 */
final readonly class Form implements Section
{
    public string $form;

    public ?string $title;

    /**
     * @param string $form the handle of the form, such as "volunteer-signup"
     *
     * @throws InvalidLandingPage when the handle is not lowercase letters, digits, "-" and "_"
     */
    public function __construct(string $form, ?string $title = null)
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $form)) {
            throw InvalidLandingPage::because('The handle of a form is up to 100 lowercase letters, digits, "-" and "_".');
        }

        $this->form = $form;
        $this->title = Text::optional($title, 'The title of a form section');
    }

    public function kind(): SectionKind
    {
        return SectionKind::Form;
    }

    public function texts(): array
    {
        return null === $this->title ? [] : [$this->title];
    }

    public function itemCount(): int
    {
        return 0;
    }
}
