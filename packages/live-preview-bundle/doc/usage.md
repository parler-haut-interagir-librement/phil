# Usage

## Describe what is previewed

Write one `PreviewTarget` for each kind of content. It is registered on its own when your services are autoconfigured.

```php
use App\Entity\Article;
use App\Form\ArticleType;
use App\Repository\ArticleRepository;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;

final readonly class ArticlePreview implements PreviewTarget
{
    public function __construct(
        private ArticleRepository $articles,
        private FormFactoryInterface $forms,
        private Environment $twig,
    ) {
    }

    public function name(): string
    {
        return 'article';
    }

    public function modes(): array
    {
        return [
            new PreviewMode('page', new TranslatableMessage('article.preview.page')),
            new PreviewMode('card', new TranslatableMessage('article.preview.card'), checked: false),
        ];
    }

    public function subject(?string $id): ?object
    {
        return null === $id ? new Article() : $this->articles->find($id);
    }

    public function render(object $subject, PreviewRequest $request): PreviewPage
    {
        \assert($subject instanceof Article);
        $article = clone $subject;
        $this->forms->create(ArticleType::class, $article, ['csrf_protection' => false])
            ->submit($request->form('article'));

        return new PreviewPage($this->twig->render('article/'.$request->mode->name.'.html.twig', ['article' => $article]));
    }
}
```

**Nothing may be saved.** Put the input in a copy: a `clone` shares the objects it refers to, so give the class a
`__clone()` that copies the ones the form changes, or build the page from a value object. An object Doctrine manages
and the form changed is saved by the next `flush()`, wherever it comes from.

The form is not valid while someone types: render what is there, and accept an empty title. The files of the form are
not sent, and `submit()` empties their fields: take the saved ones back from `$subject`. Passwords are not sent
either.

An error of your template answers `500`: the panel says the preview was not updated, and keeps the last one.

## Show the panel

Give the form an `id`, and place the panel beside it. `form_start()` takes the `id`: `form()` would write it a second
time, on the element inside the form.

```twig
<div class="phil-live-preview-layout">
    <div>
        {{ form_start(form, {attr: {id: 'article-form'}}) }}
        {{ form_widget(form) }}
        {{ form_end(form) }}
    </div>
    {{ live_preview_panel('article', article.id, 'article-form') }}
</div>
```

Pass `null` in place of the identifier for a new content. An identifier is made of 128 letters, digits, `.`, `:`, `_`
and `-` at most. The layout class sets the two side by side on a wide screen.

The panel offers the modes of the target, the sizes of the configuration, and a window of its own for a second screen.
The page is replaced in place: the scroll stays where it was.

## Lead back to the field

In the templates of the content, mark what a field or a block of the form shows:

```twig
<h1{{ preview_field('article[title]') }}>{{ article.title }}</h1>
<div{{ preview_block(block.id, 'article[body]') }}>…</div>
```

Both write a `data-` attribute while the bundle renders a preview, and nothing on the published page. A click on the
element puts the focus in the field, or in the first of those under its name when it has several, as a date or a list of
choices does. The panel also lists the marked fields as buttons, for people who do not use a mouse. `is_live_preview()`
tells a template it is being previewed. A new block has no identifier yet: pass `null`, and only its field is
marked.

**Never cache what is rendered with these functions**: a fragment kept by `{% cache %}` during a preview would carry
its attributes, and the unsaved text, to the published page. Turn such a cache off when `is_live_preview()` is true.

## Follow the panel in JavaScript

| Event | On | Detail |
|---|---|---|
| `phil--live-preview-bundle--live-preview:locate` | The panel | `{field, block}`, either may be `null`; `preventDefault()` keeps the focus where it is |
| `phil--live-preview-bundle--live-preview:rendered` | The panel | `{document}`, the document of the preview |
| `phil-live-preview:refresh` | The form, sent by you | Asks for a preview, for an editor that sends neither `input` nor `change`, or a field outside the form |

An editor of blocks listens to `locate` to select the block that was clicked.

## What a preview does not do

- No script of the page runs: a carousel or a map stays as the server wrote it. A page of another site it embeds, such
  as a video player, keeps its own scripts. In the window of the preview, a click on it may lead that window elsewhere,
  never the page of the form.
- A `<turbo-stream>` is left out, and a `<turbo-frame>` shows what the server wrote in it, without loading its `src`.
  Any other custom element that the page of the form defines runs there with the code of that page.
- Links and forms of the page do nothing.
- An address relative to the page is read from the address of the frame: write addresses that start with `/`, as
  `path()` and `asset()` do.
