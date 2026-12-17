<!-- phil-dev source-sha256=f6a2d175f035df7ee308ada9959806bc87ee162da2d6dd6785bc2734c46e1a70 -->
# phil/content-transfer

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-transfer/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-transfer)

**Déplacer du contenu entre des sites avec ses médias et ses liens : un paquet vérifié, un aperçu avant l'import, des
liens réécrits, une mise à jour plutôt qu'une copie au second envoi.**

phil/content-transfer déplace du contenu entre deux sites bâtis sur la même application, ou sur deux applications qui
s'entendent sur les éléments : une page avec ses images, son auteur et les pages qu'elle lie, un chapitre de jeu avec
ses cartes, une section de wiki. Le site source exporte un paquet ; le site cible en prévisualise l'import, puis
l'importe.

- **Un paquet avec ses médias et ses liens** : les éléments choisis, ceux vers lesquels ils pointent, suivis jusqu'à
  la profondeur demandée, et les octets de chaque fichier média, vérifiés contre sa taille et son SHA-256. Un seul
  document JSON : le fichier qu'un site écrit et qu'un autre lit, ou la réponse de l'API du site source.
- **Un aperçu avant toute écriture**, élément par élément : créé, mis à jour, gardé, lié à ce que le site cible a déjà,
  laissé, manquant ou non résolu, avec les liens qui pointeront encore vers le site source.
- **Des identifiants stables** : le site cible retient, pour chaque site source, lequel de ses enregistrements vient de
  quel élément. Un deuxième transfert du même contenu le met à jour au lieu de le copier deux fois, et un import arrêté
  à mi-chemin, refait, reprend où il en était.
- **Un choix par type et par élément** : le copier, le rattacher à l'enregistrement du site cible — un auteur, un
  terme —, le rattacher ou le copier, ou le laisser.
- **Des liens réécrits** dans chaque chaîne des champs, quel que soit le format du texte : une adresse du site source
  devient l'adresse de l'élément sur le site cible ; celle qui n'y a pas d'élément reste telle quelle et est signalée.

La bibliothèque ne lit aucune base de données : le **site source** de l'application donne ses enregistrements comme
éléments, et son **site cible** trouve, crée et met à jour ses propres enregistrements à partir d'eux, derrière deux
interfaces. Vérifier qui peut exporter ou importer, aller chercher un paquet dans l'API d'un autre site, et vérifier
les octets d'un fichier média avant de les servir reviennent à l'application.

C'est une bibliothèque PHP sur `phil/url`, qui lit chaque adresse comme un navigateur, et `psr/clock`. Elle ne garde
aucun état entre deux appels et tourne dans un worker.

## État

| Partie | État |
|---|---|
| Les éléments, leurs champs, références, adresses et fichiers médias, vérifiés | Implémenté et testé |
| Des paquets dont les parties s'accordent ; l'export depuis le site source jusqu'à une profondeur choisie | Implémenté et testé |
| Le document JSON, écrit et lu sans confiance, dans ses bornes | Implémenté et testé |
| Des règles par type et par élément : copier, rattacher, rattacher ou copier, laisser ; garder ce que le site cible a déjà reçu | Implémenté et testé |
| L'aperçu, et l'import en deux passes, avec la table des correspondances | Implémenté et testé |
| Les liens du site source réécrits ou signalés, dans chaque chaîne des champs | Implémenté et testé |
| Table des correspondances en mémoire ; cibles de fuzz pour les paquets et les liens ; un banc d'essai | Implémenté et testé |
| Un bundle Symfony : table des correspondances Doctrine, pages d'export et d'import, import tiré de l'API d'un autre site | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction des services. |
| [Transferts](doc/fr/transfers.md) | Éléments, paquets, règles, aperçu, import, liens, bornes et confiance. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et les arguments qu'une application choisit ou implémente. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, ses cibles de fuzz et son banc d'essai, et comment tester du code qui transfère du contenu. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/content-transfer
```

```php
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exporter;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Origin;
use Phil\ContentTransfer\PackageJson;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;
use Symfony\Component\Clock\NativeClock;

// On the source site.
$origin = new Origin('site-a.example', ['https://site-a.example']);
$package = new Exporter($sourceSite, new NativeClock())->export($origin, [new ItemRef('page', '42')]);
$json = PackageJson::encode($package);

// On the target site.
$package = PackageJson::decode($json);
$rules = Rules::defaults()->withKind('author', Strategy::Attach);
$plan = new Planner($targetSite, $identities)->plan($package, $rules);

$plan->count(Action::Create);      // shown to the editor before importing
$report = new Importer($targetSite, $identities)->apply($plan);
$report->targetOf(new ItemRef('page', '42'));
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring` et `ext-sodium`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
