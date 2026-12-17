# Installation

```sh
composer require phil/glossary-bundle
```

Then register the bundle in `config/bundles.php`:

```php
Phil\GlossaryBundle\PhilGlossaryBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2.2 or later, and the intl extension, which composes the spellings and
sorts the glossary page in the alphabetical order of its language. The terms are kept by Doctrine ORM 3.8; Twig gives
the filter, the functions and the page template.

## The table

With DoctrineBundle registered, the bundle maps its entity, `Phil\GlossaryBundle\Domain\Model\Term`, to the table
`phil_glossary_term` — the prefix is the `table_prefix` option. Generate the migration as for any entity:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

| Column | Type | Holds |
|---|---|---|
| `id` | `CHAR(26)` | The ULID of the term. |
| `glossary` | `VARCHAR(64)` | The glossary key, as `default`. |
| `locale` | `VARCHAR(16)` | The locale, as `fr` or `fr_CA`. |
| `slug` | `VARCHAR(100)` | The anchor of the term, unique with the glossary and the locale. |
| `label` | `VARCHAR(480)` | The spelling the glossary keeps. |
| `definition` | `TEXT` | The definition, plain text. |
| `forms` | `JSON` | The other spellings that link to the term. |
| `discouraged` | `JSON` | The spellings corrected into the label. |
| `expansion` | `VARCHAR(480)`, null | The expansion of an abbreviation. |
| `case_sensitive` | `BOOLEAN` | Whether the case of the spellings counts. |
| `auto_link` | `BOOLEAN` | Whether texts link to the term on their own. |
| `updated_at` | `DATETIME` | When the term last changed. |

## A glossary page and a first term

The terms link to a page of the application, which renders the glossary with the bundle's template:

```php
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class GlossaryController
{
    public function __construct(private Environment $twig)
    {
    }

    #[Route('/{_locale}/glossary', name: 'app_glossary')]
    public function __invoke(): Response
    {
        return new Response($this->twig->render('glossary.html.twig'));
    }
}
```

```twig
{# templates/glossary.html.twig #}
{{ glossary_page(context: {title: 'Glossary'}) }}
<script type="application/ld+json">{{ glossary_json_ld('Glossary') }}</script>
```

```yaml
# config/packages/phil_glossary.yaml
phil_glossary:
    page:
        route: app_glossary
        locale_parameter: _locale
```

Then define a term — from a fixture, a command or an administration page — through `Terms`:

```php
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

$terms->define(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'ISBN', 'The identifier of a book.'));
```

and link the terms of a text: `{{ article.body|glossary_link }}`.
