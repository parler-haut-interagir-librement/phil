<!-- phil-dev source-sha256=466b547e4c646a96a59e7f225ca3315f77c9ee969abbdb9db4d9864f9af6b211 -->
# phil/announcement-bar

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/announcement-bar/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/announcement-bar)

**Montrez aux visiteurs la seule annonce qui les concerne, au bon moment et sur les bonnes pages, et laissez-les la
fermer jusqu'à ce qu'elle change.**

phil/announcement-bar est une bibliothèque PHP simple pour la barre en haut d'un site : « Ouverture des portes à 9 h
samedi », « Les paiements sont en panne, nous y travaillons », « Membres : le nouvel horaire est publié ». Les
éditeurs rédigent des annonces avec une période, un niveau et un public ; sur chaque page, la bibliothèque choisit
l'annonce que le visiteur doit voir, et se souvient de celles qu'il a fermées. L'application conserve les annonces,
produit le rendu de la barre et garde les fermetures du visiteur.

- **Une annonce à la fois** : le niveau le plus pressant d'abord — urgent, puis avertissement, puis nouvelle —, et à
  l'intérieur d'un niveau, l'ordre que les éditeurs fixent en plaçant chaque annonce avant ou après une autre. Aucun
  carrousel.
- **Datée** : affichée d'un début, inclus, à une fin, exclue ; `nextChange()` donne le prochain instant où la barre peut
  changer, pour qu'une page mise en cache avec elle expire alors.
- **Ciblée** : visiteurs connectés ou invités, titulaires de certains rôles, pages sous certains chemins et pas sous
  d'autres, visiteurs qui lisent dans certaines langues.
- **Fermée jusqu'à ce qu'elle change** : une fermeture est gardée sous l'identifiant de l'annonce et une empreinte de
  son texte, de son lien et de son niveau ; une annonce modifiée s'affiche donc de nouveau. Une annonce qui doit rester
  visible, comme un avis de panne, ne peut pas être fermée.
- **Des fermetures sans pistage** : un court texte d'au plus 50 clés, pour un témoin fonctionnel, le stockage du
  navigateur ou les paramètres du membre, relu dans une limite de taille et sans jamais échouer sur une valeur
  endommagée.
- **Accessible** : chaque niveau donne le rôle ARIA de la barre, `alert` pour une annonce urgente seulement, `region`
  pour les autres.
- **Textes et liens sûrs** : une ligne de texte brut sans caractères de contrôle ni de remplacement bidirectionnel ; un
  lien mène à un chemin du site ou à une adresse `http` ou `https`, jamais à `javascript:`.
- **Sûre en mode worker** : rien n'est gardé hors des valeurs que l'application passe, si bien qu'un seul worker de
  longue durée sert un nombre quelconque de sites.

## État

| Partie | État |
|---|---|
| Annonces, liens, niveaux et périodes | Implémenté et testé |
| Publics : connexion, rôles, chemins, langues | Implémenté et testé |
| Le tableau : ordre par avant et après, choix, prochain changement | Implémenté et testé |
| Fermetures et leur texte conservé | Implémenté et testé, fuzzé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première barre. |
| [Annonces](doc/fr/announcements.md) | Le message, le lien, le niveau, la période et l'empreinte. |
| [Publics](doc/fr/audiences.md) | Qui voit une annonce : connexion, rôles, chemins et langues. |
| [Le tableau](doc/fr/board.md) | L'ordre des éditeurs, l'annonce affichée et la mise en cache. |
| [Fermetures](doc/fr/dismissals.md) | Fermer une annonce, le texte conservé et où le garder. |
| [Rendu](doc/fr/rendering.md) | Le balisage, les rôles et la mise en page d'une barre accessible. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/announcement-bar
```

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Board;
use Phil\AnnouncementBar\Dismissals;
use Phil\AnnouncementBar\Level;
use Phil\AnnouncementBar\Visitor;

$board = new Board([
    new Announcement('doors', 'Doors open at 9 on Saturday.', link: new AnnouncementLink('/schedule', 'See the schedule')),
    new Announcement('outage', 'Payments are down; we are on it.', Level::Urgent, dismissible: false),
]);

$visitor = new Visitor(
    $request->getPathInfo(),
    signedIn: null !== $user,
    roles: $user?->getRoles() ?? [],
    locale: $request->getLocale(),
    dismissals: Dismissals::fromString($request->cookies->getString('announcements')),
);

$announcement = $board->select($visitor, $clock->now());   // the outage: urgent comes first
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, et `phil/url`, qui lit les adresses absolues des liens.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
