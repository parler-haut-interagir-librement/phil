<!-- phil-dev source-sha256=43dcf565b19694fd8c161af33aacb0b7626688328d24d55b5142ffaaa1e89621 -->
# phil/url

**Des adresses Web comme des valeurs normalisées, avec leur genre détecté : Facebook, YouTube, Mastodon, un site Web.**

`phil/url` lit une adresse absolue `http` ou `https` en un `Url` comme un navigateur la lit, par l'analyseur d'URL du
WHATWG de PHP, normalisé : hôte en minuscules, port par défaut retiré, noms d'hôte internationaux en punycode, les
segments `.` et `..` résolus, et une forme `display()` telle que les gens la lisent. Les genres
d'adresse sont des cas d'enum qui implémentent `UrlType`, chacun avec sa propre règle : une page Facebook est une
adresse sur `facebook.com`. `KnownUrlType` contient 26 genres internationaux, de Facebook et YouTube jusqu'à Mastodon
sur n'importe quel serveur et à un simple site Web. `UrlTypes` détecte le genre d'une adresse parmi les ensembles
d'enums qu'un champ accepte, et `CookielessVideo` change une vidéo YouTube ou Vimeo en son lecteur qui n'écrit aucun
témoin de connexion. `ServiceUrl` lit l'adresse d'un service que l'application exécute à côté d'elle,
`http://whisper:8080`, pour les hôtes qu'elle déclare dans `ServiceHosts`. **Il ne fait pas** de requête vers les adresses, ne suit pas les redirections, ne vérifie
pas qu'une page existe et ne contient pas les genres d'une région.

Il s'adresse aux applications où des gens entrent des liens vers leurs profils et leurs sites : un répertoire, une page
de membre, une liste d'événements. Les genres d'une région, comme un registre des entreprises ou un portail
gouvernemental, appartiennent à l'application, dans sa propre enum, acceptée à côté de `KnownUrlType`. La détection
prend le premier cas qui accepte, ensemble par ensemble : les cas précis passent donc en premier et les cas fourre-tout
en dernier.

`phil/url` est une bibliothèque PHP simple basée sur `ext-mbstring`, `symfony/polyfill-intl-idn` et `phil/enums`, dont l'`EnumSet` porte
les genres acceptés. Dans une application Symfony, utilisez `phil/url-bundle` : un champ de formulaire qui détecte le
genre, la contrainte `UrlOfType`, un type de colonne Doctrine et des filtres Twig. La conception repose sur des types
valeurs et des enums : un `TypedUrl` est une adresse avec son genre, et un genre est n'importe quel cas de n'importe
quelle enum qui dit s'il accepte une adresse.

## État

| Partie | État |
|---|---|
| `Url` : analyse, normalisation, hôtes internationaux, affichage, références résolues | Implémenté et testé |
| `UrlType`, et `KnownUrlType` : 26 genres internationaux | Implémenté et testé |
| `TypedUrl`, et `UrlTypes` : détection du genre parmi des ensembles d'enums | Implémenté et testé |
| `CookielessVideo` : lecteurs YouTube et Vimeo sans témoins | Implémenté et testé |
| `ServiceUrl` et `ServiceHosts` : adresses de service sur des hôtes déclarés | Implémentés et testés |
| `TrustedRedirects` : redirections après un formulaire, vers le site et les origines de confiance seulement | Implémenté et testé |
| `withoutTracking()`, `withCampaign()` : paramètres de pistage retirés, paramètres de campagne ajoutés | Implémentés et testés |
| `PublicSuffixList` : suffixes publics et domaines enregistrables, tirés de la liste que tient l'application | Implémenté et testé |
| Exceptions sous une seule interface `UrlException` | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis et installation. |
| [Adresses](doc/fr/addresses.md) | `Url` : ce qui est accepté, comment c'est normalisé et affiché, les références résolues. |
| [Adresses de service](doc/fr/service-addresses.md) | `ServiceUrl` et `ServiceHosts` : les adresses des propres services d'une application, sur les hôtes qu'elle déclare. |
| [Redirections, pistage, campagnes et suffixes publics](doc/fr/links-and-redirects.md) | `TrustedRedirects` contre les redirections ouvertes, `withoutTracking()`, `withCampaign()`, `PublicSuffixList`, et ce que coûte la normalisation. |
| [Genres](doc/fr/kinds.md) | `UrlType`, les genres internationaux, ceux de l'application, la détection parmi des ensembles d'enums, les lecteurs vidéo sans témoins. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les arguments et les données qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests de la bibliothèque et son seuil de mutation. |
| [Référence](doc/fr/reference.md) | Chaque type de la bibliothèque, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/url
```

```php
use Phil\Enums\Collection\EnumSet;
use Phil\Url\KnownUrlType;
use Phil\Url\UrlTypes;

$social = EnumSet::of(KnownUrlType::class, KnownUrlType::Facebook, KnownUrlType::Instagram);

$typed = UrlTypes::type('https://www.instagram.com/shop', $social);
$typed->type;              // KnownUrlType::Instagram
$typed->url->display();    // "instagram.com/shop"
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring` ; `phil/enums` 0.3 et `symfony/polyfill-intl-idn`. `ext-intl` est suggérée :
elle convertit les hôtes internationaux plus vite que le polyfill, et son vérificateur d'usurpation permet à `display()` de
les montrer dans leurs propres lettres ; sans elle, ils sont montrés en ASCII. Voir [l'installation](doc/fr/installation.md).

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et le
[code de conduite](CODE_OF_CONDUCT.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
