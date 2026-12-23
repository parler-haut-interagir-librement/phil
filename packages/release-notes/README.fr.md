<!-- phil-dev source-sha256=331e75abc2313ff95fae259c2f4268ae929497779d1807de3d28ff7301622e33 -->
# phil/release-notes

**Les notes de version qu'annoncent les migrations Doctrine, gardées pour un panneau « Quoi de neuf » dans
l'application, avec une pastille de non-lus par membre et le journal des modifications tiré des mêmes notes.**

phil/release-notes s'appuie sur `phil/migration`, où chaque migration écrit les notes du changement qu'elle apporte.
Son `RecordingPublisher` est l'éditeur de l'annonceur de cette librairie : les messages de ses transports
d'enregistrement sont lus ligne par ligne et gardés comme notes, tandis que ceux des autres transports — les canaux de
clavardage — passent à l'éditeur qu'il enveloppe. Les notes d'une même source vont ainsi au clavardage et au panneau.

- Une note est un élément de liste Markdown, précédé au besoin de sa **catégorie** — `[new]`, `[improved]`,
  `[fixed]` — et de son **public** — `[admins]` — : `* [fixed] [admins] L'export des membres garde les accents.` Une
  note sans étiquette est nouvelle et destinée à tous les membres. Son texte peut porter du Markdown, un lien vers la
  documentation ou vers une vidéo de démonstration. `[admins]` n'écarte une note que du panneau des membres et du flux :
  un canal de clavardage reçoit toutes les notes, n'y écrivez donc rien de confidentiel.
- `WhatsNew` donne les **dernières notes** dans la langue du lecteur et pour son public, les plus récentes d'abord ;
  les administrateurs lisent aussi les notes des membres.
- La **pastille de non-lus** compte les notes annoncées depuis la dernière lecture du membre. Ce moment est gardé dans
  les réglages du membre, jamais une liste des notes qu'il a ouvertes : rien ne le suit note par note.
- `Changelog` écrit une **section à la manière de Keep a Changelog** à partir des mêmes notes, groupées par catégorie.
- La même note annoncée deux fois le même jour — une exécution rejouée, deux canaux d'une même langue — est gardée une
  fois.

C'est une librairie PHP pure sur `phil/migration` et `psr/clock`. Les notes et les moments de lecture des membres vivent
derrière deux interfaces, en mémoire pour les tests. Le panneau, sa pastille et sa page appartiennent à l'application
ou à un bundle.

## État

| Partie | État |
|---|---|
| `NoteLine` : un élément de liste lu strictement, sa catégorie et son public, son texte de 1 000 caractères au plus | Implémenté et testé |
| `RecordingPublisher` sur `phil/migration`, les autres transports transmis | Implémenté et testé |
| `WhatsNew` : dernières notes par langue et par public, compte des non-lus, marquage comme lu | Implémenté et testé |
| `Changelog` : une section Keep a Changelog tirée des notes | Implémenté et testé |
| `Feed\ReleaseNotesFeed` : les notes pour les membres comme flux de `phil/feed-bundle` | Implémenté et testé |
| Magasin et marques de lecture en mémoire | Implémenté et testé |
| Une cible de fuzz sur la lecture des notes | Implémenté et testé |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et branchement de l'éditeur dans `phil/migration`. |
| [Quoi de neuf](doc/fr/whats-new.md) | Écrire des notes, ce qui est gardé, le panneau, la pastille, le journal des modifications et le flux. |
| [Points d'extension](doc/fr/extension-points.md) | Le magasin et les marques de lecture qu'une application implémente, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et tester du code qui lit les notes. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/release-notes
```

```php
// In a migration of phil/migration:
$this->note(['fr' => '* [fixed] Les dates passées sont refusées.', 'en' => '* [fixed] Dates in the past are refused.']);
```

```php
$publisher = new RecordingPublisher($store, ['release_notes_fr' => 'fr', 'release_notes_en' => 'en'], $clock, new ChatterPublisher($chatter));
$announcer = new Announcer([
    new Channel('release_notes_fr', 'fr', maxLength: 100_000),
    new Channel('release_notes_en', 'en', maxLength: 100_000),
    new Channel('discord_releases', 'fr', title: '# A new release is online{counter}'),
], $publisher, $logger);

$whatsNew = new WhatsNew($store, $markers, $clock);
$whatsNew->unread('member-42', 'fr', Audience::Members); // 1
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, `phil/migration` et `psr/clock` ; `phil/feed-bundle` pour le
flux.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
