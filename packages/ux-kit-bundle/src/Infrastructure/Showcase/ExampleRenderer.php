<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Showcase;

use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Application\Showcase\ExampleCode;
use Phil\UxKitBundle\Application\Showcase\ShowcaseControl;
use Phil\UxKitBundle\Application\Showcase\ShowcaseRecipe;
use Psr\Log\LoggerInterface;
use Throwable;
use Twig\Environment;
use Twig\Markup;

/**
 * Renders an example of a README through Twig, as in an application where the recipe is installed.
 *
 * Twig compiles and keeps a file for every different template: what changes from one rendering to the next, the values
 * of the props and the suffix of the identifiers, is given in variables, so that no request writes a file of its own.
 * The template itself comes from the kit alone, never from a request.
 */
final readonly class ExampleRenderer
{
    /** The attributes that name another element of the example by its identifier, or several. */
    private const string REFERENCES = 'aria-labelledby|aria-describedby|aria-controls|commandfor|popovertarget|list|form';

    public function __construct(
        private Environment $twig,
        private RecipeNames $names,
        private ?string $translationDomain = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The HTML of an example, or null when it does not render: it waits for a variable, a file or a recipe the
     * application does not have.
     *
     * @param string                $suffix   what sets its identifiers and the names of its fields apart from those of the other
     *                                        examples of the page
     * @param list<ShowcaseControl> $controls the values its component takes in place of its own
     */
    public function render(ShowcaseRecipe $recipe, string $code, string $suffix, array $controls = []): ?Markup
    {
        if ('' === $code) {
            return null;
        }

        $attributes = [];
        $values = [];

        foreach ($controls as $control) {
            $attributes[$control->prop->name] = \sprintf(':%1$s="showcase_props.%1$s"', $control->prop->name);
            $values[$control->prop->name] = $control->value;
        }

        foreach ($recipe->props as $prop) {
            // An identifier left to its default would be the same in every example.
            if ('id' === $prop->name && \is_string($prop->default) && !new ExampleCode($code, $recipe->name)->writes('id')) {
                $attributes['id'] = \sprintf('id="%s"', $prop->default);
            }
        }

        $code = implode("\n", array_filter(explode("\n", $code), static fn (string $line): bool => !\in_array(trim($line), $recipe->leftOutLines, true)));
        $code = $this->installed($this->apart(new ExampleCode($code, $recipe->name)->with($attributes)->code));

        try {
            return new Markup($this->twig->createTemplate($code)->render([
                'theme' => 'light',
                'showcase_props' => $values,
                'showcase_suffix' => '-'.$suffix,
                'showcase_domain' => $this->translationDomain,
            ]), $this->twig->getCharset());
        } catch (Throwable $throwable) {
            $this->logger?->info('An example of the recipe {recipe} does not render in this application: {reason}', ['recipe' => $recipe->slug, 'reason' => $throwable->getMessage()]);

            return null;
        }
    }

    /**
     * The suffix after each identifier, each reference to one and each name of a field: two groups of radio buttons of
     * the same name would be one, and keep a single choice.
     */
    private function apart(string $code): string
    {
        preg_match_all('/\s(?:id|for)="([^"{}]+)"/', $code, $matches);
        $identifiers = $matches[1];

        return (string) preg_replace_callback(
            // The tag of a block is left alone: its name is that of a block of the component.
            '#<(?:twig:[A-Z]|(?!twig:)[a-z])[\w:-]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>#',
            static function (array $tag) use ($identifiers): string {
                $written = (string) preg_replace('/\s(?:id|for|name)="[^"{}]+(?=")/', '$0{{ showcase_suffix }}', $tag[0]);

                return (string) preg_replace_callback(
                    '/(\s(?:(?:'.self::REFERENCES.')="|(?:href|source)="\#))([^"{}]+)(?=")/',
                    static fn (array $found): string => $found[1].implode(' ', array_map(
                        static fn (string $identifier): string => \in_array($identifier, $identifiers, true) ? $identifier.'{{ showcase_suffix }}' : $identifier,
                        explode(' ', $found[2]),
                    )),
                    $written,
                );
            },
            $code,
        );
    }

    /**
     * The names of the components as the application installed them, and the domain of the texts to translate.
     */
    private function installed(string $code): string
    {
        $code = (string) preg_replace('#</?twig:(?=[A-Z])#', '$0'.$this->names->name(''), $code);

        return null === $this->translationDomain ? $code : (string) preg_replace('/\|\s*trans\b(?!\s*\()/', '|trans({}, showcase_domain)', $code);
    }
}
