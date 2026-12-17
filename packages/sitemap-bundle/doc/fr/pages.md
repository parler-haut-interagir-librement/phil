<!-- phil-dev source-sha256=13e107adf64bbe20a8ac5a8ba6a5abccd74a60518eef8684720f93cc3788d09b -->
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
| `lastmod` | `defaults.lastmod` | `now`, ou une date lue dans le fuseau horaire de l'horloge ([Dernière modification](#dernière-modification)) |
| `section` | `default_section` | |

`true` prend toutes les valeurs par défaut ; `false`, ou aucune option, laisse la route de côté. La page est l'URL
absolue de la route : la route doit donc produire une URL sans paramètres. Une route qui en a besoin —
`/news/{slug}` — donne ses pages par un fournisseur. Chaque locale d'une route localisée est une page, avec toutes les
locales comme variantes. Chaque route est lue quelle que soit la section demandée, si bien qu'une mauvaise option se
voit tout de suite : une clé inconnue, un mot là où va un nombre, un `changefreq` inconnu, une date qui n'en est pas
une, une route qui a besoin de paramètres — chacune est une `InvalidRouteOption` qui nomme la route.

## Dernière modification

`lastmod` est la date du dernier changement du contenu de la page qui compte pour un lecteur : un nouveau texte, un
nouveau prix, pas un compteur de vues ni un pied de page déplacé. Google ne le lit que s'il se montre exact avec le
temps, et ignore `changefreq` et `priority`, que le bundle écrit encore pour les autres moteurs. Une date qui bouge à
chaque visite du robot apprend à un moteur de recherche à ignorer toutes les dates du site.

Aussi, `lastmod: now` sur une route est le moment où le conteneur a été construit — le dernier déploiement, que
`cache:clear` construit —, dans le fuseau horaire de l'horloge, et non l'heure de la requête : la page d'une route
change avec le code, et deux visites entre deux déploiements lisent la même date, le même XML et le même `ETag`, si bien
que la seconde reçoit un `304`. Un fournisseur donne la date qu'il garde de chaque fiche, son `updatedAt`, jamais
l'heure où il construit le plan de site.

Chaque date s'écrit au format W3C Datetime avec son décalage, celui que demande Google : une page modifiée à 9 h 15 à
Toronto en hiver donne `2026-01-15T09:15:00-05:00`. Une date donnée sans fuseau horaire — `lastmod: '2026-11-01'` — est
lue dans celui de l'horloge.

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

## Les images des dossiers privés

Une image dont le dossier, ou la galerie, devient privé quitte aussitôt le plan de site, même si l'image elle-même est
encore publiée : un service qui implémente `Phil\SitemapBundle\Contract\ImageVisibility` est interrogé sur chaque image
qu'ajoute un fournisseur ou un écouteur, et une image qu'il ne tient pas pour publique est retirée de sa page, qui reste.

```php
final readonly class GalleryImages implements ImageVisibility
{
    public function __construct(private Galleries $galleries) {}

    public function isPublic(string $location): bool
    {
        // Every folder of the path, up to the root: a private parent hides the images of its public children.
        return $this->galleries->isPublicPath(parse_url($location, PHP_URL_PATH));
    }
}
```

Il reçoit l'étiquette `phil_sitemap.image_visibility` par l'autoconfiguration. S'il y en a plusieurs, une image ne reste
que si chacun la tient pour publique. La vérification porte sur les pages de toutes les sources — routes, fournisseurs,
écouteurs, autres bundles —, si bien qu'un fournisseur écrit sans elle ne liste aucune image privée.

## L'événement de remplissage

```php
#[AsEventListener]
public function __invoke(PopulateSitemap $event): void
{
    $event->urls->add(new Url('https://example.com/contact'), 'pages');
}
```

`$event->section` est la section demandée, ou `null` pour toutes.

## Les pages retirées du plan de site mais publiées

Une équipe éditoriale peut garder une page en ligne — une page de campagne atteinte par son lien — tout en la retirant
du plan de site. Sa fiche implémente `Phil\SitemapBundle\Contract\ExcludableFromSitemap`, et `isExcludedFromSitemap()`
donne le choix de l'équipe ; `SitemapRecords::add()` et `PopulateSitemap::addRecord()` laissent la page de côté quand il
vaut `true`. Une route fait de même avec `sitemap: false`, ou sans option.

Le choix n'agit que sur le fichier du plan de site : la page reste publiée, liée et indexable, sans `noindex`. Le
formulaire qui le règle le dit — « Retirer du plan de site : la page reste en ligne et les moteurs de recherche peuvent
encore la trouver par ses liens ». Pour garder une page hors des moteurs de recherche, la fiche implémente plutôt
`HasIndexingConsent` (plus bas).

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
