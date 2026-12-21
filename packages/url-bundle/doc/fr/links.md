<!-- phil-dev source-sha256=c9e6f990b683a13b5022737fabea04ef452fa11e89dcca0d43368f707fea2451 -->
# Liens, redirections et adresses canoniques

## Le champ `LinkType`

`LinkType` règle un lien comme un rédacteur l'entend, vers et depuis un `Link` : son genre, sa valeur, et les attributs
de la balise.

```php
use Phil\UrlBundle\Infrastructure\Form\LinkType;

$builder->add('link', LinkType::class, [
    'kinds' => ['url', 'page'], // every kind by default, in the order of declaration
    'download' => true,         // a checkbox to make the link a download
    'anchor' => true,           // the part after #, letters, digits, - and _
    'rel' => ['sponsored'],     // added to every link of the field: nofollow, sponsored, ugc, external, me
]);
```

| Genre | Valeur | `href` |
|---|---|---|
| `url` | Une adresse web, `https://` ajouté quand le schéma manque | `https://example.com/guide` |
| `email` | Une adresse courriel | `mailto:ada@example.com`, `?`, `#`, `%` et `&` échappés |
| `phone` | Des chiffres, un `+` au début, des espaces, points, traits d'union, parenthèses ; de 3 à 15 chiffres | `tel:+15145550123` |
| `sms` | La même chose | `sms:+15145550123` |
| ceux de l'application | Une page de son contenu, un fichier de sa médiathèque | ce qu'en fait son `LinkKind` |

Le champ offre le texte montré, une nouvelle fenêtre, un titre et un nom pour les lecteurs d'écran. Une valeur qui
n'est pas de son genre — `javascript:alert(1)` comme numéro de téléphone — rend le champ invalide ; une valeur vide
n'est aucun lien. Avec `phil_url.link.strip_tracking`, les adresses web perdent leurs paramètres de pistage.

Une application ajoute un genre par un service qui implémente `LinkKind`, autoconfiguré avec l'étiquette
`phil_url.link_kind` :

```php
use Phil\UrlBundle\Application\Link\LinkKind;

final readonly class PageLink implements LinkKind
{
    public function name(): string { return 'page'; }
    public function label(): string { return 'link.page'; }
    public function href(string $value): ?string { return $this->pages->path($value); }
    public function text(string $value): string { return $this->pages->title($value); }
}
```

## La balise

`link_tag(link)` écrit la balise `<a>` entière, chaque attribut échappé. Une nouvelle fenêtre ajoute
`target="_blank"` et `rel="noopener noreferrer"`, pour que la page ouverte ne puisse ni atteindre celle-ci par
`window.opener` ni apprendre son adresse ; un téléchargement ajoute `download`.

```twig
{{ link_tag(event.link) }}
{# <a href="https://example.com/guide.pdf#p2" target="_blank" rel="noopener noreferrer" title="The guide" download>Guide</a> #}
```

Une adresse web d'un genre international de `phil/url` le porte dans `data-url-type`, la valeur de son
`KnownUrlType` ; un site web, une adresse courriel ou un numéro de téléphone n'en porte aucun. La feuille facultative
`social.css` de `phil/ux-css` peint l'icône d'un tel lien dans la couleur de la marque, sans classe ni attribut
`style` ; le texte du lien garde sa couleur et nomme la plateforme.

```twig
{{ link_tag(member.youtube) }}
{# <a href="https://www.youtube.com/@phil" data-url-type="youtube">YouTube</a> #}
```

## Redirections après un formulaire

Le service `Phil\Url\TrustedRedirects` ne suit une cible que vers l'origine de la page elle-même ou vers les origines
de `phil_url.trusted_origins` ; toute autre reçoit la valeur de repli :

```php
public function login(Request $request, TrustedRedirects $redirects): Response
{
    // ...
    $page = Url::fromString($request->getUri());
    $target = $redirects->targetOr($request->query->getString('next') ?: null, $page, Url::fromString($this->generateUrl('home', [], UrlGeneratorInterface::ABSOLUTE_URL)));

    return $this->redirect($target->toString());
}
```

Voir [Redirections, pistage, campagnes et suffixes publics](https://github.com/parler-haut-interagir-librement/url/blob/main/doc/fr/links-and-redirects.md)
dans `phil/url` pour ce qui est refusé.

## L'adresse canonique sur le domaine de sa langue

Un site avec un domaine par langue les déclare dans `phil_url.locale_origins`. `canonical_url(page, locale)` écrit
l'adresse canonique de la page sur le domaine de cette langue, ses paramètres de pistage et son fragment retirés, quel
que soit le domaine d'où la page a été servie :

```twig
<link rel="canonical" href="{{ canonical_url(app.request.pathInfo, app.request.locale) }}">
<link rel="alternate" hreflang="en" href="{{ canonical_url(sheet.englishPath, 'en') }}">
<link rel="alternate" hreflang="fr" href="{{ canonical_url(sheet.frenchPath, 'fr') }}">
```

Une locale régionale, `fr_CA`, prend le domaine de sa langue quand elle n'en a pas en propre. Une langue sans domaine
donne un texte vide. Le service `LocaleOrigins` donne la même chose en PHP.

## Liens de campagne

`campaign_url` marque les liens du site lui-même pour ses statistiques :

```twig
{{ url('membership')|campaign_url('newsletter', 'email', 'fall-2026') }}
```

## Suffixes publics

Avec `phil_url.public_suffix_list`, le service `Phil\Url\PublicSuffixList` lit la liste que l'application tient à
jour, pour `registrableDomain()` et `sameSite()`.
