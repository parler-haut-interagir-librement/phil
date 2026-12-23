<!-- phil-dev source-sha256=ac30b618e8521c9b10793c6f726719447a8e0e577a369737b55f1cda9d3012fc -->
# Redirections, pistage, campagnes et suffixes publics

## Redirections de confiance

Un formulaire qui envoie son visiteur ailleurs une fois envoyé — une page de connexion avec `?next=/compte`, un
formulaire de contact avec un `_target_path` — ne doit pas suivre n'importe quelle adresse que porte la requête : c'est
la redirection ouverte dont se sert un message d'hameçonnage pour emprunter le nom du site (OWASP ASVS 5.1.5).
`TrustedRedirects` ne suit une cible que vers l'origine de la page elle-même ou vers les origines auxquelles
l'application fait confiance :

```php
use Phil\Url\TrustedRedirects;
use Phil\Url\Url;

$redirects = new TrustedRedirects(['https://shop.example.com']);
$page = Url::fromString('https://example.com/login');

$redirects->target('/account', $page);                     // https://example.com/account
$redirects->target('https://shop.example.com/cart', $page); // https://shop.example.com/cart
$redirects->target('https://evil.example/', $page);        // null
$redirects->target('//evil.example/', $page);              // null
$redirects->targetOr($next, $page, Url::fromString('https://example.com/')); // the target, or the home page
```

La cible est résolue par rapport à la page exactement comme le navigateur résout l'en-tête `Location` ; les ruses qui
passent un `str_starts_with($target, '/')` naïf sont donc prises : `//evil.example`, `/\evil.example`, une tabulation ou
un saut de ligne entre les barres obliques, `javascript:`, `data:`. `https:evil.example` est un chemin relatif pour un
navigateur, et reste sur le site. Une origine se compare en entier — schéma, hôte et port — : `https://example.com` ne
fait confiance ni à `http://example.com` ni à `https://shop.example.com`. Une origine de confiance ne nomme ni chemin, ni
requête, ni fragment. `trusts()` répond pour une adresse absolue seule, pour un `Access-Control-Allow-Origin` ou un
`postMessage`.

## Paramètres de pistage

`withoutTracking()` retire d'une adresse ses paramètres de pistage, pour un lien enregistré dans une fiche : un lien
gardé dans la page d'un membre ne doit pas porter le pistage de quiconque l'a partagé.

```php
Url::fromString('https://example.com/news?id=42&utm_source=newsletter&fbclid=IwAR0')->withoutTracking();
// https://example.com/news?id=42
```

La liste, `TrackingParameters`, est la nôtre et courte : les paramètres de campagne `utm_*` et les identifiants de clic
des grands réseaux publicitaires et des outils d'envoi (`fbclid`, `gclid`, `msclkid`, `mc_eid`…), jamais un paramètre
dont un site a besoin pour montrer sa page. Les noms se comparent en minuscules, leurs échappements décodés. Tout autre
paramètre reste tel qu'écrit, dans son ordre ; les vides entre deux `&` partent avec ceux du pistage. Une adresse sans
paramètre de pistage est rendue telle quelle. Une application ajoute ses propres noms avec
`TrackingParameters::with('ref')`, ou remplace la liste avec `new TrackingParameters($names, $prefixes)`.

## Liens de campagne

L'inverse, pour les liens du site lui-même : `withCampaign()` marque une adresse des cinq paramètres `utm_*` que lisent
Google Analytics, Plausible et Matomo.

```php
use Phil\Url\Campaign;

$url->withCampaign(new Campaign('newsletter', 'email', 'fall-2026', content: 'button'));
// https://example.com/inscription?lang=fr&utm_source=newsletter&utm_medium=email&utm_campaign=fall-2026&utm_content=button
```

Les paramètres `utm_*` déjà présents sont remplacés, les autres gardés devant eux, le fragment gardé après. Les valeurs
sont rognées et en minuscules, pour que `Newsletter` et `newsletter` comptent comme une seule source ; la source, le
support et le nom sont exigés, aucun de plus de 100 caractères, aucun avec un caractère de contrôle. Une adresse marquée
de plus de 2048 caractères est refusée.

## Suffixes publics

`PublicSuffixList` lit la liste des suffixes publics de Mozilla, que l'application télécharge de
<https://publicsuffix.org/list/public_suffix_list.dat> et tient à jour : le paquet n'en livre aucune copie, qui vieillirait
entre deux sorties.

```php
use Phil\Url\PublicSuffixList;

$suffixes = PublicSuffixList::fromFile('var/public_suffix_list.dat');
$suffixes->publicSuffix(Url::fromString('https://shop.example.co.uk/'));      // co.uk
$suffixes->registrableDomain(Url::fromString('https://shop.example.co.uk/')); // example.co.uk
$suffixes->registrableDomain(Url::fromString('https://co.uk/'));              // null
$suffixes->sameSite(Url::fromString('https://ada.github.io/'), Url::fromString('https://eve.github.io/')); // false
```

Les règles s'appliquent comme le dit l'algorithme de la liste : la règle la plus longue l'emporte, un joker `*.ck`
correspond à une étiquette, une exception `!www.ck` l'emporte sur toute règle et rend sa première étiquette, et un hôte
qu'aucune règle ne couvre a sa dernière étiquette pour suffixe. Les sections ICANN et privée comptent toutes deux :
`github.io` est un suffixe, deux de ses pages sont donc deux sites. `isOn()` compare des domaines tels qu'écrits ;
`sameSite()` est la vérification à employer quand deux hôtes doivent appartenir à un même propriétaire.

Lire la liste entière, environ 10 000 règles, prend à peu près 2,6 ms ; une question qu'on lui pose, environ 1,5 µs.
Gardez une seule `PublicSuffixList`, en service, construite seulement quand une page en a besoin.

## Mesure de la normalisation

Le banc d'essai `UrlBench::benchImport` lit et nettoie les adresses d'une importation : hôtes simples et
internationaux, majuscules, ports par défaut, segments de points, paramètres de pistage. Sur une machine de développement
Apple Silicon, avec `ext-intl`, une adresse typique prend environ 1,5 µs à lire et 2,6 µs à lire et à nettoyer ; un hôte international
environ 2 µs ; une requête de 100 paramètres environ 11 µs à lire et 51 µs à nettoyer. Une importation de 100 000 liens
y passe bien moins d'une seconde : ni cache ni `league/uri` n'est nécessaire. Voir
[testing.md](testing.md#bancs-dessai).
