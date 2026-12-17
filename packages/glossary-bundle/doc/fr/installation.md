<!-- phil-dev source-sha256=f70009f3d5ef5bda69dca79cc5b5fa87905335ac125450e1fd39015ecf1a0f90 -->
# Installation

```sh
composer require phil/glossary-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\GlossaryBundle\PhilGlossaryBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente, ainsi que l'extension
intl, qui compose les graphies et trie la page du glossaire dans l'ordre alphabétique de sa langue. Les termes sont
gardés par Doctrine ORM 3.8 ; Twig donne le filtre, les fonctions et le gabarit de page.

## La table

Avec DoctrineBundle enregistré, le bundle déclare son entité, `Phil\GlossaryBundle\Domain\Model\Term`, sur la table
`phil_glossary_term` — le préfixe est l'option `table_prefix`. Générez la migration comme pour toute entité :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

| Colonne | Type | Contenu |
|---|---|---|
| `id` | `CHAR(26)` | L'ULID du terme. |
| `glossary` | `VARCHAR(64)` | La clé du glossaire, comme `default`. |
| `locale` | `VARCHAR(16)` | La locale, comme `fr` ou `fr_CA`. |
| `slug` | `VARCHAR(100)` | L'ancre du terme, unique avec le glossaire et la locale. |
| `label` | `VARCHAR(480)` | La graphie que garde le glossaire. |
| `definition` | `TEXT` | La définition, en texte brut. |
| `forms` | `JSON` | Les autres graphies qui mènent au terme. |
| `discouraged` | `JSON` | Les graphies corrigées en libellé. |
| `expansion` | `VARCHAR(480)`, null | Le développement d'un sigle. |
| `case_sensitive` | `BOOLEAN` | Si la casse des graphies compte. |
| `auto_link` | `BOOLEAN` | Si les textes mènent au terme d'eux-mêmes. |
| `updated_at` | `DATETIME` | Quand le terme a changé pour la dernière fois. |

## Une page du glossaire et un premier terme

Les termes mènent à une page de l'application, qui affiche le glossaire avec le gabarit du bundle :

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

Définissez ensuite un terme — depuis une fixture, une commande ou une page d'administration — par `Terms` :

```php
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

$terms->define(GlossaryScope::of('default', 'en'), GlossaryEntry::create(null, 'ISBN', 'The identifier of a book.'));
```

et liez les termes d'un texte : `{{ article.body|glossary_link }}`.
