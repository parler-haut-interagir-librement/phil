<!-- phil-dev source-sha256=1531082793e6da4d8f10cf5826d64e292d1a9885064a0a788bf7117a4b0ad2f9 -->
# phil/digital-signage

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/digital-signage/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/digital-signage)

**Des écrans d'événement en pages web plein écran : en cours et à suivre par salle depuis un horaire frab, quarts en
poste et à combler, annonces, en direct par Mercure, hors ligne.**

phil/digital-signage est une bibliothèque PHP.

Un écran de l'événement — dans le hall, à la porte d'une salle, au comptoir des bénévoles — est une page web dans un
navigateur en mode kiosque, installée par phil/pwa-bundle : aucun lecteur natif à maintenir, aucun parc d'appareils à
gérer. Chaque écran liste ses zones et les dessine dans cet ordre : l'heure, ce que chaque salle présente maintenant et
ensuite, les postes en cours avec les bénévoles en poste, les postes qui manquent de bénévoles, et les annonces.

Le programme vient de l'horaire que l'événement exporte déjà au format frab, en `schedule.xml` ou en
`schedule.json` : salles, présentations, heures et intervenants, lus dans des bornes, un horaire venu d'un autre
système étant refusé en entier quand une valeur manque ou sort de ses bornes. La couverture des quarts vient des
listes de phil/shifts, ou des données de l'application : les places de chaque poste, celles comblées, et s'il est
critique, pour qu'un poste critique qui manque encore de bénévoles passe en premier. Le nom d'un bénévole n'apparaît
que si l'application le permet ; sa place compte comme comblée dans les deux cas.

Les annonces sont de courts messages montrés entre leur début et leur fin, sur les écrans qu'elles nomment ou sur
tous. Une annonce urgente prend tout l'écran sur chaque écran qu'elle vise, quelles que soient ses zones : une
évacuation, un changement de salle.

Un écran change quand une chose qu'il montre change. La page redemande quand son instantané arrive à échéance — la
prochaine présentation qui commence ou finit, le prochain poste qui commence, la prochaine annonce — et au moins
toutes les cinq minutes ; une mise à jour Mercure la prévient tout de suite quand l'application change un poste ou une
annonce. La mise à jour ne porte qu'une version : la page se recharge par HTTP, si bien qu'aucun nom de bénévole ne
passe par le hub. Quand le réseau tombe, le service worker répond avec la dernière page, l'horloge continue d'avancer,
et l'écran dit à quelle heure il a été mis à jour pour la dernière fois.

Un écran figé ou éteint se remarque sans que personne passe devant : l'application garde l'heure de la dernière demande
de chacun, et l'équipe est prévenue quand l'un d'eux cesse de demander sa page.

## État

| Partie | État |
|---|---|
| L'horaire frab, XML et JSON, lu dans des bornes ; sa cible de fuzz | Implémenté et testé |
| En cours et à suivre par salle | Implémenté et testé |
| Postes en cours, postes à combler, critiques d'abord, dans une fenêtre d'anticipation | Implémenté et testé |
| Listes de phil/shifts lues comme des postes, noms selon le consentement | Implémenté et testé |
| Annonces par écran et par heure, les urgentes prenant tout l'écran | Implémenté et testé |
| Écrans et leurs zones, instantanés avec leur version et leur heure de rafraîchissement | Implémenté et testé |
| La page d'un écran, chaque texte échappé et traduit par l'application | Implémenté et testé |
| Le contrôleur Stimulus : rechargement à l'échéance ou sur avis, horloge, avis hors ligne | Implémenté et testé |
| Mises à jour par Mercure, envoyées seulement quand la version d'un écran a changé | Implémenté et testé |
| La dernière demande de chaque écran, et un avis quand l'un d'eux se tait | Implémenté et testé |
| Les pages des écrans dans la liste de précache de phil/pwa-bundle | Implémenté et testé |
| Routes, gabarit plein écran et feuille de style | Ceux de l'application |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, le contrôleur et la règle du service worker. |
| [Utilisation](doc/fr/usage.md) | L'horaire, les postes, les annonces, un écran, sa page, ses mises à jour et sa surveillance. |
| [Points d'extension](doc/fr/extension-points.md) | Les sources que l'application implémente, et quand elles sont stables. |
| [Tests](doc/fr/testing.md) | Les tests PHP et JavaScript du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/digital-signage
```

```php
use Phil\DigitalSignage\Rendering\ScreenPage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Phil\DigitalSignage\Screen\Zone;

$screen = new Screen('hall', 'Hall', [Zone::Clock, Zone::Programme, Zone::Announcements], [], 'America/Toronto');
$composer = new ScreenComposer($clock, $programmes, $posts, $announcements);

echo new ScreenPage()->render($composer->compose($screen));
```

## Prérequis

PHP 8.5 ou plus récent, avec dom, libxml et mbstring ; phil/pwa-bundle ; une implémentation de psr/clock. phil/shifts
pour lire ses listes, symfony/mercure pour envoyer les mises à jour.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
