<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Infrastructure\Showcase;

use Phil\UxKitBundle\Application\Showcase\RecipeCatalog;
use Phil\UxKitBundle\Application\Showcase\ShowcaseControl;
use Phil\UxKitBundle\Application\Showcase\ShowcaseRecipe;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Markup;

/**
 * The pages of the showcase: the recipes of the kit, each with its examples rendered, the props a reader changes, and
 * the example alone, for the frame whose width the reader changes. They write nothing and read no one.
 */
final readonly class ShowcaseController
{
    public const string INDEX_ROUTE = 'phil_ux_kit_showcase';

    public const string RECIPE_ROUTE = 'phil_ux_kit_showcase_recipe';

    public const string PLAYGROUND_ROUTE = 'phil_ux_kit_showcase_playground';

    public const string FRAME_ROUTE = 'phil_ux_kit_showcase_frame';

    public function __construct(
        private RecipeCatalog $catalog,
        private ExampleRenderer $examples,
        private Environment $twig,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->page('index', ['recipes' => $this->catalog->recipes($request->getLocale())]);
    }

    public function recipe(Request $request, string $recipe): Response
    {
        $found = $this->found($request, $recipe);
        $slugs = $this->catalog->slugs();
        $rank = (int) array_search($recipe, $slugs, true);
        $controls = $found->controls();

        return $this->page('recipe', [
            'recipe' => $found,
            'command' => $this->catalog->command($found),
            'files' => $this->catalog->files($found),
            'previous' => $slugs[$rank - 1] ?? null,
            'next' => $slugs[$rank + 1] ?? null,
            'controls' => [],
            // A recipe that takes the whole page is rendered in the frame alone.
            ...$found->isFramed ? [] : [
                'scene' => $this->examples->render($found, $found->preview, 'example'),
                'usage' => $this->examples->render($found, $found->usage, 'usage'),
                'notes' => $this->notes($found),
            ],
            ...[] === $controls ? [] : [...$this->playgroundOf($found, $controls), 'variants' => $this->variants($found, $controls)],
        ]);
    }

    /**
     * The page the Playground recipe asks for at each choice, `props[variant]=danger` in its query, and the one its
     * button opens where no script runs.
     */
    public function playground(Request $request, string $recipe): Response
    {
        $found = $this->found($request, $recipe);
        $asked = $request->query->all()['props'] ?? null;
        $controls = $found->controls(\is_array($asked) ? $asked : []);

        if ([] === $controls) {
            throw new NotFoundHttpException(\sprintf('The recipe "%s" has no prop to change.', $recipe));
        }

        return $this->page('playground', ['recipe' => $found, ...$this->playgroundOf($found, $controls)]);
    }

    public function frame(Request $request, string $recipe): Response
    {
        $found = $this->found($request, $recipe);

        return $this->page('frame', ['recipe' => $found, 'scene' => $this->examples->render($found, $found->preview, 'frame')]);
    }

    private function found(Request $request, string $recipe): ShowcaseRecipe
    {
        return $this->catalog->recipe($recipe, $request->getLocale()) ?? throw new NotFoundHttpException(\sprintf('The kit has no recipe "%s".', $recipe));
    }

    /**
     * @param list<ShowcaseControl> $controls
     *
     * @return array{controls: list<array{name: string, type: string, values: list<string>, value: string|bool}>, chosen_code: string, chosen_scene: Markup|null}
     */
    private function playgroundOf(ShowcaseRecipe $recipe, array $controls): array
    {
        return [
            'controls' => array_map(static fn (ShowcaseControl $control): array => $control->toPlayground(), $controls),
            'chosen_code' => $recipe->previewWith($controls),
            'chosen_scene' => $this->examples->render($recipe, $recipe->preview, 'playground', $controls),
        ];
    }

    /**
     * @return list<array{markdown: string, preview: string, scene: Markup|null}>
     */
    private function notes(ShowcaseRecipe $recipe): array
    {
        $notes = [];

        foreach ($recipe->notes as $index => $note) {
            $notes[] = [...$note, 'scene' => $this->examples->render($recipe, $note['preview'], 'note-'.$index)];
        }

        return $notes;
    }

    /**
     * The preview with each value of each prop in turn, the others as it gives them.
     *
     * @param list<ShowcaseControl> $controls
     *
     * @return list<array{control: ShowcaseControl, examples: list<array{attribute: string, scene: Markup|null}>}>
     */
    private function variants(ShowcaseRecipe $recipe, array $controls): array
    {
        $variants = [];

        foreach ($controls as $control) {
            $examples = [];

            foreach ($control->prop->choices() as $rank => $choice) {
                $variant = new ShowcaseControl($control->prop, $choice);
                $examples[] = [
                    'attribute' => $variant->attribute(),
                    'scene' => $this->examples->render($recipe, $recipe->preview, $control->prop->name.'-'.$rank, array_map(static fn (ShowcaseControl $other): ShowcaseControl => $other === $control ? $variant : $other, $controls)),
                ];
            }

            $variants[] = ['control' => $control, 'examples' => $examples];
        }

        return $variants;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $template, array $context): Response
    {
        return new Response($this->twig->render('@PhilUxKit/showcase/'.$template.'.html.twig', ['kit' => $this->catalog->name(), ...$context]));
    }
}
