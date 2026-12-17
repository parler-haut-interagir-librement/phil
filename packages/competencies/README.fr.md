<!-- phil-dev source-sha256=5e4754934e04cb08217b31922020178291ee2a7c7a89c40759eb6074f8d6aa04 -->
# phil/competencies

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/competencies/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/competencies)

**Décrivez ce que les gens doivent savoir faire sous forme de référentiels de compétences, suivez ce que chaque
personne maîtrise à partir de ses évaluations, visez dans des plans d'apprentissage les niveaux qu'un rôle demande et
alignez les badges sur les compétences qu'ils reconnaissent — avec des référentiels lus depuis des paquets CASE et des
fichiers CSV.**

phil/competencies est une bibliothèque PHP simple. Un référentiel est un arbre de compétences avec des identifiants
stables, des associations typées entre elles et une échelle de niveaux ; les évaluations viennent d'examens, de cours,
d'évaluateurs ou d'autres systèmes ; la bibliothèque dit, pour une personne, quelles compétences sont maîtrisées et à
quel niveau, et où elle en est dans son plan. Les cours, les certificats, les badges et les rapports lisent les mêmes
référentiels au lieu de tenir chacun sa propre liste de compétences.

- **Un arbre aux identifiants stables** : chaque compétence garde son identifiant d'une version du référentiel à
  l'autre, un code que les gens lisent (`2.1.3`), une description et une adresse facultative ; les sœurs gardent leur
  ordre ; des associations — `precedes`, `exactMatchOf`, `isRelatedTo`, `isPeerOf`, `isPartOf`, `replacedBy` — relient
  les compétences en marge de l'arbre.
- **Des échelles aux niveaux de maîtrise** : de 2 à 20 niveaux ordonnés, les niveaux de maîtrise tout en haut ; le
  niveau qu'une personne détient et le niveau qu'un plan demande sont distincts.
- **Des règles d'agrégation** : un parent est maîtrisé quand tous ses enfants le sont, quand au moins N d'entre eux le
  sont, ou seulement quand il est évalué directement ; l'arbre est lu une seule fois, des feuilles vers la racine.
- **Des preuves, jamais des renseignements personnels** : une évaluation ne contient que des identifiants — la
  compétence, le niveau, l'instant, le genre de preuve, sa source et l'évaluateur — ; un acquis antérieur ne devient
  une évaluation qu'une fois accepté par un réviseur autre que l'apprenant.
- **Des plans d'apprentissage** : des gabarits de cibles, des plans copiés de ces gabarits pour une personne et
  ajustés, une date d'échéance et la progression de chaque cible.
- **Des alignements Open Badges 3.0** : les entrées `alignment` d'une réalisation, `CFItem` pour une compétence venue
  de CASE.
- **CASE et CSV** : un paquet CASE de 1EdTech ou un fichier CSV documenté devient un référentiel ; la lecture du CSV
  est stricte, celle de CASE compte ce que le modèle ne contient pas au lieu de deviner.
- **Borné** : 10 000 compétences, 32 niveaux de profondeur et 50 000 associations par référentiel ; les fichiers sont
  bornés en taille avant d'être lus.

## État

| Partie | État |
|---|---|
| Référentiels, compétences, associations, échelles et règles d'agrégation | Implémenté et testé |
| Évaluations, demandes d'acquis antérieurs et calculateur de maîtrise | Implémenté et testé |
| Gabarits de plans d'apprentissage, plans et leur progression | Implémenté et testé |
| Alignements Open Badges 3.0 | Implémenté et testé |
| Le lecteur CSV et le lecteur CASE | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier référentiel. |
| [Référentiels](doc/fr/frameworks.md) | Compétences, arbre, associations, échelles, règles d'agrégation, bornes. |
| [Maîtrise](doc/fr/proficiency.md) | Évaluations, preuves, acquis antérieurs, le calculateur et ses résultats. |
| [Plans d'apprentissage](doc/fr/learning-plans.md) | Gabarits, plans, cibles et progression. |
| [Alignements Open Badges](doc/fr/open-badges.md) | Les entrées `alignment` d'une réalisation. |
| [Import](doc/fr/importing.md) | Le format CSV, le paquet CASE, ce qui est refusé et ce qui est mis de côté. |
| [Points d'extension](doc/fr/extension-points.md) | Autres sources de lignes, stockage des référentiels et des évaluations, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, les cibles de fuzzing, le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/competencies
```

```php
use Phil\Competencies\Import\CsvFrameworkReader;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\Rating;
use Phil\Competencies\Scale;

$framework = new CsvFrameworkReader()->fromString(<<<'CSV'
    id,parent,code,name,rule
    info,,1,Information literacy,at-least:1
    browse,info,1.1,Browse the web,
    search,info,1.2,Search for information,
    CSV, 'digital-skills', 'Digital skills', Scale::binary());

$proficiencies = new ProficiencyCalculator()->evaluate($framework, [
    new Rating('search', 'proficient', new DateTimeImmutable('2026-11-27T10:00:00+00:00')),
]);

$proficiencies->isProficient('info');   // true: one child is proficient, and the rule asks for one
```

## Prérequis

PHP 8.5 ou une version plus récente, `ext-mbstring`, `phil/import-wizard` (pour lire les fichiers CSV) et `phil/url`
(pour les adresses des compétences).

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
