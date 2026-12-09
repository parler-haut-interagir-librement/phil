<!-- phil-dev source-sha256=e86e178cd836f55a4e833f25ab6f28759402f956800f78ac873cfddbb5cb6540 -->
# Pages

Trois sources produisent les pages du plan de site, dans cet ordre : les routes, les fournisseurs, les écouteurs de
l'événement de remplissage.

## L'option de route

```php
#[Route('/', name: 'home', options: ['sitemap' => true])]
#[Route('/contact', name: 'contact', options: ['sitemap' => [
    'priority' => 0.8,
    'changefreq' => 'never',
    'lastmod' => '2025-02-07 21:00:00',
    'section' => 'pages',
]])]
```

```yaml
generator_names:
    path: /generators/names
    options:
        sitemap: { priority: 0.8, changefreq: yearly, lastmod: '2023-12-19 23:00:00', section: generators }
```

| Clé | Valeur par défaut | |
|---|---|---|
| `priority` | `defaults.priority` | De 0,0 à 1,0, par pas de 0,1 |
| `changefreq` | `defaults.changefreq` | telle que l'écrit le protocole |
| `lastmod` | `defaults.lastmod` | `now`, ou une date lue dans le fuseau horaire de l'horloge |
| `section` | `default_section` | |

`true` prend toutes les valeurs par défaut ; `false`, ou aucune option, laisse la route de côté. La page est l'URL
absolue de la route : la route doit donc produire une URL sans paramètres. Une route qui en a besoin —
`/news/{slug}` — donne ses pages par un fournisseur. Chaque locale d'une route localisée est une page, avec toutes les
locales comme variantes. Chaque route est lue quelle que soit la section demandée, si bien qu'une mauvaise option se
voit tout de suite : une clé inconnue, un mot là où va un nombre, un `changefreq` inconnu, une date qui n'en est pas
une, une route qui a besoin de paramètres — chacune est une `InvalidRouteOption` qui nomme la route.

## Fournisseurs

```php
final readonly class NewsUrlProvider implements UrlProvider
{
    public function __construct(private NewsRepository $news, private UrlGeneratorInterface $urls) {}

    public function provide(UrlContainer $urls, ?string $section): void
    {
        if (null !== $section && 'news' !== $section) {
            return;
        }

        foreach ($this->news->published() as $news) {
            $urls->add(new Url($this->urls->generate('news_show', ['slug' => $news->slug], UrlGeneratorInterface::ABSOLUTE_URL), $news->updatedAt, ChangeFrequency::Never), 'news');
        }
    }
}
```

Un service qui implémente `Phil\Sitemap\UrlProvider` reçoit l'étiquette `phil_sitemap.url_provider` quand il est
autoconfiguré, avec `after: RouteUrlProvider::class`, pour que les pages des routes viennent en premier ; un bundle
étiquette les siens, et nomme `RouteUrlProvider::class` dans le `after` de l'étiquette pour garder cet ordre. Quand on
lui demande une section, un fournisseur peut retourner plus tôt : le conteneur ne garde de toute façon que cette
section.

## L'événement de remplissage

```php
#[AsEventListener]
public function __invoke(PopulateSitemap $event): void
{
    $event->urls->add(new Url('https://example.com/contact'), 'pages');
}
```

`$event->section` est la section demandée, ou `null` pour toutes.

## Les fiches gardées hors des moteurs de recherche

Une page sur une personne — un profil, une fiche d'annuaire, une publication signée d'un nom — reste hors du plan de site
quand cette personne la garde hors des moteurs de recherche. La fiche implémente `HasIndexingConsent` de
phil/indexing-consent (suggéré) : `not_indexed` et `unlisted` laissent sa page de côté, `listed` l'ajoute. Ajoutez une
telle page par la fiche, depuis un écouteur ou depuis un fournisseur :

```php
#[AsEventListener]
public function __invoke(PopulateSitemap $event): void
{
    foreach ($this->members->public() as $member) {
        $event->addRecord($member, new Url($this->urls->generate('member_show', ['slug' => $member->slug], UrlGeneratorInterface::ABSOLUTE_URL)), 'members');
    }
}

// In a provider, which receives the container only:
SitemapRecords::add($urls, $member, new Url($location), 'members');
```

Les deux disent si la page a été ajoutée. Une fiche qui n'implémente pas `HasIndexingConsent` est listée, puisque
personne ne l'a retirée ; sans phil/indexing-consent installé, aucune fiche ne peut se retirer. Une page ajoutée par
`$event->urls->add()` ou `$urls->add()` n'est pas vérifiée : passez la fiche. Laisser la page hors du plan de site
n'empêche pas un moteur de recherche de la trouver par un lien : la page envoie aussi `noindex`, que donne
`Indexing::robots()` pour son en-tête `X-Robots-Tag` ou sa balise `<meta name="robots">`.
