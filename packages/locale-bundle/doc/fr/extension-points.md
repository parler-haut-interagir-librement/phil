<!-- phil-dev source-sha256=21666d30cc270c42a1588b4ad1ab3cad3307f9236a3fa277c9dd2ee5c61123f8 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

| Pour | Faites |
|---|---|
| Lire la langue ailleurs | Implémentez `LocaleSource` et nommez le service dans `phil_locale.sources` |
| Traduire un slug dans les adresses du sélecteur | Implémentez `LocalizedRouteParameters` |
| Garder la langue sur l'entité d'utilisateur de l'application | Mettez `account_table: false`, implémentez `AccountLocaleRepository` et faites-en un alias de votre service |
| Nommer le compte autrement que par l'identifiant de l'utilisateur Symfony | Implémentez `CurrentAccount` et faites-en un alias de votre service |
| Agir quand un visiteur choisit une langue | Écoutez `LocaleChosen` : la langue, et le compte ou `null` ; une exception va au journal, et le choix demeure |
| Changer le balisage | Remplacez `@PhilLocale/switcher.html.twig` ou `@PhilLocale/offer.html.twig`, ou écrivez-le à partir de `phil_locale_links()` |

## Des slugs traduits

Le sélecteur change le `_locale` de la route en cours et garde ses autres paramètres. Quand un paramètre est traduit lui
aussi, dites comment. Chaque service qui implémente le port est interrogé, sans étiquette à ajouter quand les services
sont configurés automatiquement :

```php
use Phil\LocaleBundle\Application\Contract\LocalizedRouteParameters;
use Phil\LocaleDimensions\Locale;

final readonly class ArticleSlugs implements LocalizedRouteParameters
{
    public function __construct(
        private ArticleRepository $articles,
    ) {
    }

    public function translate(string $route, array $parameters, Locale $locale): ?array
    {
        if ('article_show' !== $route) {
            return $parameters;
        }

        $slug = $this->articles->slugIn($parameters['slug'], $locale->value);

        return null === $slug ? null : ['slug' => $slug] + $parameters;
    }
}
```

`null` dit que la page n'existe pas dans la langue : le sélecteur l'omet.

## Une source

Une source rapporte les langues qui lui ont été demandées, telles qu'écrites ; le bundle trouve la plus proche que sert
le site.

```php
use Phil\LocaleBundle\Application\Contract\LocaleSource;
use Symfony\Component\HttpFoundation\Request;

final readonly class KioskSource implements LocaleSource
{
    public function name(): string
    {
        return 'kiosk';
    }

    public function requested(Request $request): array
    {
        $language = $request->headers->get('X-Kiosk-Language');

        return null === $language ? [] : [$language];
    }

    public function vary(): array
    {
        return ['X-Kiosk-Language'];
    }

    public function needsAuthentication(): bool
    {
        return false;
    }
}
```

Une source qui lit l'utilisateur renvoie `true` de `needsAuthentication()` : elle est interrogée une fois le pare-feu
passé.
