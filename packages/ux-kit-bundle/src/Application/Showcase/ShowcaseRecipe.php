<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application\Showcase;

/**
 * A recipe as its page shows it, its examples closed: no window open, nothing played as the page loads.
 */
final readonly class ShowcaseRecipe
{
    /**
     * @param string                                         $slug              the directory of the recipe
     * @param string                                         $name              its component
     * @param string                                         $locale            the language of its examples and notes
     * @param string                                         $descriptionLocale the language of its description
     * @param list<array{markdown: string, preview: string}> $notes
     * @param list<string>                                   $requires          the recipes installed with it
     * @param list<ShowcaseProp>                             $props
     * @param bool                                           $isWide            whether it needs the width of the page
     * @param bool                                           $isFramed          whether it takes the whole page, which shows it in a frame then
     * @param list<string>                                   $leftOutLines      the lines of its examples the site cannot render
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $type,
        public string $description,
        public string $preview = '',
        public string $usage = '',
        public string $locale = 'en',
        public string $descriptionLocale = 'en',
        public array $notes = [],
        public array $requires = [],
        public array $props = [],
        public bool $isWide = false,
        public bool $isFramed = false,
        public array $leftOutLines = [],
    ) {
    }

    /**
     * The props a reader may change in the preview, each on the value it has there, or on the one asked for when it is
     * one of its choices; anything else asked for is ignored. None for a recipe shown in a frame.
     *
     * @param array<array-key, mixed> $asked the texts of a form, by prop
     *
     * @return list<ShowcaseControl>
     */
    public function controls(array $asked = []): array
    {
        $code = new ExampleCode($this->preview, $this->name);
        $controls = [];

        foreach ($this->isFramed ? [] : $this->props as $prop) {
            $control = $code->control($prop);

            if ($control instanceof ShowcaseControl) {
                $text = $asked[$prop->name] ?? null;
                $controls[] = (\is_string($text) ? $prop->control($text) : null) ?? $control;
            }
        }

        return $controls;
    }

    /**
     * The code of the preview with these controls, untouched where they keep its values.
     *
     * @param list<ShowcaseControl> $controls
     */
    public function previewWith(array $controls): string
    {
        $code = new ExampleCode($this->preview, $this->name);
        $attributes = [];

        foreach ($controls as $control) {
            if ($code->control($control->prop)?->value !== $control->value) {
                $attributes[$control->prop->name] = $control->shortAttribute();
            }
        }

        return $code->with($attributes)->code;
    }
}
