<!-- phil-dev source-sha256=3ef5cff88f14a0674f765f8e48859836ee83fcfdb22cf40b6a8054269251c1ec -->
# phil/easy-read

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/easy-read/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/easy-read)

**Des versions en langage clair et en facile à lire d'un contenu, écrites pour un public nommé, vérifiées par des règles
mesurables, et validées par un réviseur et par leurs lecteurs.**

phil/easy-read garde les versions plus simples d'une page, d'une leçon, d'un avis ou de tout contenu de l'application,
à deux niveaux tenus à part :

- **Langage clair**, selon ISO 24495-1:2023 et CAN-ASC-3.1:2025, la norme de langage clair de Normes d'accessibilité
  Canada : un texte que ses lecteurs visés trouvent, comprennent et utilisent du premier coup. Un réviseur le valide.
- **Facile à lire**, selon les règles européennes du facile à lire et à comprendre (FALC) d'Inclusion Europe : phrases
  courtes, une idée par ligne, des chiffres, ni majuscules ni caractères spéciaux, pour des lecteurs qui ont une
  déficience intellectuelle ou des difficultés d'apprentissage. Il n'est validé qu'une fois relu par des lecteurs à qui
  il s'adresse, et c'est alors seulement qu'il peut porter le logo du facile à lire.

Une version part de son **public** : à qui elle s'adresse, et ce qui sépare ces lecteurs de la source, comme le demande
CAN-ASC-3.1 avant d'écrire un mot. Des **règles mesurables** vérifient ensuite le texte, comme le fait un correcteur de
style, plutôt qu'un seul indice de lisibilité, que les formules faites pour l'anglais ne donnent pas pour le français :
la longueur des phrases et des paragraphes, les mots longs, les mots en majuscules et, en facile à lire, les nombres en
lettres et les caractères spéciaux, avec la voix passive à ajouter. Ce qu'une règle trouve encore est révisé ou
**justifié** avant que la version soit soumise. Des **relectures** la valident ; l'auteur d'un texte ne le relit
jamais. Un outil peut rédiger le brouillon quand sa déclaration est nommée, mais seules des personnes le valident. Une
version validée garde **l'état de la source** à partir duquel elle a été écrite : une page sait quand la source a
changé depuis.

C'est une bibliothèque PHP sur `psr/clock`, `psr/event-dispatcher` et `symfony/uid`. Les versions vivent dans un
magasin derrière une seule interface, en mémoire pour les tests et les scripts. Elle ne garde aucun état entre deux
appels et tourne dans un *worker*. Les formulaires, les pages, les tables de la base de données et qui fait partie d'un
groupe de lecteurs relèvent de l'application ou d'un bundle.

## État

| Partie | État |
|---|---|
| Deux niveaux, langage clair et facile à lire, tenus à part | Implémenté et testé |
| Le public et ses obstacles, exigés de chaque version | Implémenté et testé |
| Sept règles mesurables avec des limites par niveau, en français et en anglais, avec une cible de fuzz | Implémenté et testé |
| Un vérificateur qui prend les règles propres à l'application, et son rapport avec les mesures du texte | Implémenté et testé |
| Brouillons, révisions, soumission avec une justification pour chaque règle qui trouve encore quelque chose | Implémenté et testé |
| Relectures par un réviseur et par des lecteurs, refus avec un commentaire, validation, logo du facile à lire | Implémenté et testé |
| Brouillons d'un outil nommés par leur déclaration ; auteurs et réviseurs du texte ne le relisent jamais | Implémenté et testé |
| L'état de la source : une version écrite à partir d'un état plus ancien n'est pas courante | Implémenté et testé |
| Remplacement, retrait avec sa raison, événements avec des identifiants seulement | Implémenté et testé |
| L'export des données d'un membre ; l'oubli d'un contenu ou d'un membre | Implémenté et testé |
| Magasin en mémoire | Implémenté et testé |
| Un bundle Symfony : magasin Doctrine, formulaires, la version à côté de sa source dans Twig | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du service. |
| [Niveaux et règles](doc/fr/levels-and-rules.md) | Les deux niveaux, le public, chaque règle et ses limites, et le rapport. |
| [Déroulement](doc/fr/workflow.md) | Du brouillon à la version validée : justifications, relectures, outils, la source, les données d'un membre. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les règles, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui emploie des versions. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/easy-read
```

```php
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\InMemoryEasyReadStore;
use Phil\EasyRead\Level;
use Phil\EasyRead\ReviewerRole;
use Symfony\Component\Clock\NativeClock;

$easyRead = new EasyRead(new InMemoryEasyReadStore(), new NativeClock());
$page = new ContentRef('page', '42');

$version = $easyRead->draft('ana', $page, EasyRead::fingerprint($source), Level::EasyRead, 'fr', new Audience(
    'Parents of a new pupil',
    ['Long sentences', 'French is not their first language'],
), "Vous recevez une lettre.\nLisez la lettre.");

$easyRead->check($version->id)->rules();   // the rules that still find something
$easyRead->submit($version->id);
$easyRead->review('editor-1', $version->id, ReviewerRole::Editor, true);
$easyRead->review('reader-1', $version->id, ReviewerRole::Panel, true);

$easyRead->current($page, Level::EasyRead, 'fr', EasyRead::fingerprint($source))?->mayCarryEasyReadLogo(); // true
```

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
