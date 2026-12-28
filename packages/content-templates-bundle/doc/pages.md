# Picking a template

The page `phil_content_templates_choose`, at `/{purpose}`, lists the global templates of a purpose;
`phil_content_templates_choose_in`, at `/{purpose}/{type}/{id}`, the templates of a container and the global ones. The
purpose is `content`, `support-reply` or `moderation-reply`:

| Path, under the prefix | Lists |
|---|---|
| `/content` | The global templates of new content. |
| `/content/book/42` | The templates of book 42, then the global ones. |
| `/support-reply/queue/billing` | The canned replies of the billing queue, then the global ones. |

The page is a GET: it changes nothing. An unknown purpose, or a container whose type or identifier the library refuses,
is a 404.

## Who may pick

The page asks the application's voter for the attribute `PHIL_CONTENT_TEMPLATES_CHOOSE` on the `Scope` — the
container, or the global scope —, and refuses with a 403 when it is not granted. Without a voter that grants it, the
page is closed:

```php
final class TemplateVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return ChooseController::ATTRIBUTE === $attribute && $subject instanceof Scope;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $subject->isGlobal() || $this->books->canWrite($token->getUser(), $subject->id);
    }
}
```

## Side by side

The templates are listed as the library offers them: the container's own first, then the global ones, each group by
label. The default template is marked. One is selected — the one `?template=` names when it is offered there, else the
default, else the first — and shown beside the list:

- its preview, from `TemplateRenderer::preview()`: each field written as its label between brackets, each variable the
  application does not give as its path between brackets, `{{ today }}` in the timezone of `chooser.timezone`, in the
  locale of the request;
- its fields, each with its prompt, the required ones marked;
- its guiding questions, which are never written into the content.

The preview is the template's text, shown as text: Markdown, HTML and UJO alike are never rendered on this page, so a
template never runs a script there.

## Using the template picked

With `chooser.use_route`, the page links to the application's route, given `template`, `purpose`, `type` and `id`; the
application then fills the template with `TemplateLibrary::use()` in its own form. Without it, the page shows no link.

## Overriding the page

The page extends `chooser.layout`, which defines the blocks `title` and `content_templates`. The bundle's templates,
`@PhilContentTemplates/layout.html.twig` and `@PhilContentTemplates/choose.html.twig`, are overridden in
`templates/bundles/PhilContentTemplatesBundle/`. In the second, `preview` is the text shown and `preview_lang` the
language tag of the preview, or null when the text serves every language: write it as the `lang` of its element. The
texts of the page are in the translation domain `phil_content_templates`, in English and French.
