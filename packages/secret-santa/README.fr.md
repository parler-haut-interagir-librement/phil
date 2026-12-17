<!-- phil-dev source-sha256=dae9e79c151e6f374b38d8ee92976325b8f38af011c4e2bb6ec10741186cb11e -->
# phil/secret-santa

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/secret-santa/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/secret-santa)

**Un échange de cadeaux équitable : des tirages qui séparent les foyers et les paires de l'an dernier, en une seule
boucle, vérifiables par un germe, rapiécés quand quelqu'un se retire.**

phil/secret-santa est une bibliothèque PHP sans dépendances. Elle décide qui offre un cadeau à qui dans un échange —
une famille, un bureau, un club, les invités d'un événement — selon les règles que fixe l'organisateur, et garde le
tirage équitable quand la liste change après coup.

- **Des règles que les gens demandent vraiment** : un donneur écarté d'un receveur, deux personnes écartées l'une de
  l'autre, tout un foyer, un couple ou une équipe écartés dans une seule règle, les cadeaux de l'an dernier non
  répétés. Personne ne se tire jamais soi-même.
- **Une seule boucle** : par défaut, tous les cadeaux s'enchaînent en une chaîne passant par tout le monde ; aucun
  petit groupe ne s'offre des cadeaux entre ses seuls membres et personne n'offre à la personne qui lui offre.
  Plusieurs boucles restent possibles quand les règles n'en laissent pas une seule, ou quand l'organisateur le préfère.
- **Un refus clair** : des règles qui laissent quelqu'un sans personne à qui offrir, ou sans personne de qui recevoir,
  nomment cette personne ; des règles qui ne laissent aucun tirage complet le disent, preuve à l'appui, au lieu de
  boucler sans fin.
- **Uniforme quand c'est possible** : un tirage est un brassage vérifié contre les règles, donc chaque boucle unique
  permise est également probable ; seules des règles si serrées que des centaines de brassages échouent se rabattent
  sur un appariement, qui trouve quand même un tirage dès qu'il en existe un.
- **Vérifiable par tous** : l'organisateur publie l'engagement SHA-256 d'un germe secret avant de tirer et révèle le
  germe ensuite ; le même germe, les mêmes participants et les mêmes règles donnent le même tirage sur tous les
  serveurs, si bien que personne n'a pu tirer de nouveau jusqu'à ce que le résultat lui convienne.
- **Des réparations qui touchent peu** : un retrait ou une arrivée tardive change un à trois cadeaux, et le résultat
  nomme les donneurs à prévenir ; tous les autres gardent leur nom.
- **Privé par conception** : un tirage ne contient que des identifiants — jamais de noms, d'adresses ni de listes de
  souhaits — et `receiverOf()` donne à chaque donneur son propre receveur sans montrer le reste à personne.
- **Borné** : jusqu'à 1 000 participants et 100 000 règles ; mille participants se tirent en moins d'un dixième de
  seconde. Chaque service ne garde aucun état, sûr dans un *worker* de longue durée.
- **JSON versionné** : les tirages et les règles s'encodent en petits objets JSON avec leur version, et le décodage
  vérifie chaque champ, dans une limite de taille.

## État

| Partie | État |
|---|---|
| Règles : paires interdites, groupes écartés, cadeaux de l'an dernier | Implémenté et testé |
| Tirage d'une seule boucle, d'une préférence pour une seule, ou de tout tirage complet | Implémenté et testé |
| Tirages à germe, vérifiables | Implémenté et testé |
| Retraits et arrivées tardives | Implémenté et testé |
| Le codec JSON des tirages et des règles | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier tirage. |
| [Tirage](doc/fr/drawing.md) | Les règles, les boucles, comment un tirage se trouve, et quand il n'y en a pas. |
| [Tirages vérifiables](doc/fr/verifiable-draws.md) | S'engager sur un germe, le révéler, tirer de nouveau pour vérifier. |
| [Réparations](doc/fr/repairs.md) | Les retraits et les arrivées tardives, et qui apprend un nouveau nom. |
| [Stockage](doc/fr/storage.md) | Le codec JSON, les colonnes, et garder un tirage privé. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajuster, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/secret-santa
```

```php
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\Drawer;

$rules = Constraints::none()
    ->keepApart('ana', 'ben')                 // a couple
    ->keepApart('chloe', 'david', 'emma')     // a household
    ->avoidRepeating($lastYear);              // last year's draw, if any

$draw = new Drawer()->draw(['ana', 'ben', 'chloe', 'david', 'emma', 'felix'], $rules);

$draw->receiverOf('ana');   // the one name Ana should see
$draw->isSingleCycle();     // true: one loop through everybody
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
