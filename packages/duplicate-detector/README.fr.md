<!-- phil-dev source-sha256=3f4629b9d136d267a68ed04e147ef5aa2ca67be19c7283b5eb3a5722fbe94d1e -->
# phil/duplicate-detector

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/duplicate-detector/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/duplicate-detector)

**Trouve les fiches qui décrivent la même personne, le même lieu ou le même événement, pèse chaque champ en bits pour
dire pourquoi, et prépare leur fusion pour qu'une personne l'approuve.**

phil/duplicate-detector compare les fiches champ par champ, comme le modèle de Fellegi et Sunter du rapprochement
d'enregistrements : chaque champ a une **règle** — ses normaliseurs, sa similarité et ses niveaux d'accord —, et chaque
niveau pèse log2(m / u) **bits**, où m est la chance que deux fiches d'une même chose s'accordent à ce point et u la
chance que deux fiches de choses différentes le fassent. Les poids s'additionnent en un **score**, et deux seuils en
font un **verdict** : `Duplicate`, `Review` ou `Distinct`. La personne voit la part de chaque champ : ceux qui parlent
pour le rapprochement et les **contradictions** qui le freinent.

Il ne fusionne jamais de lui-même. Un doublon est proposé ; `MergePlanner` prépare la fusion champ par champ, garde ce
que les fiches partagent, montre où elles diffèrent, laisse une personne choisir la valeur qui l'emporte, et garde les
fiches d'origine entières pour que l'application consigne la fusion et puisse l'annuler.

Un balayage ne compare que les fiches qui partagent une **clé de blocage** — un code postal, les premières lettres d'un
nom —, jamais chaque fiche avec toutes les autres, dans des bornes sur les fiches, la taille d'un bloc et les paires
comparées. Les paires qu'une personne a **écartées** ne sont plus jamais proposées. Un champ **sensible**, comme une
date de naissance, n'est lu que si l'appelant dit qu'il le peut.

C'est une bibliothèque PHP sur `ext-intl` et `ext-mbstring`.

## État

| Partie | État |
|---|---|
| Règles par champ pesées en bits, niveaux de Fellegi et Sunter, un score et trois verdicts | Implémenté et testé |
| Cinq similarités : exacte, Levenshtein, Jaro-Winkler, trigrammes, ensembles de mots | Implémenté et testé |
| Trois normaliseurs : casse et espaces, accents, chiffres | Implémenté et testé |
| La part de chaque champ montrée : accords, contradictions, champs absents et sensibles, probabilité depuis un a priori | Implémenté et testé |
| Candidats d'une fiche ; balayage par clés de blocage, borné, blocs laissés de côté nommés | Implémenté et testé |
| Paires écartées, plus jamais proposées ; magasin en mémoire | Implémenté et testé |
| Un plan de fusion pour une personne : valeurs gardées, conflits, choix, fiches d'origine gardées | Implémenté et testé |
| Un magasin Doctrine des paires écartées, des écrans de revue, l'application d'une fusion dans Symfony | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction du détecteur. |
| [Détecter les doublons](doc/fr/detecting.md) | Règles, niveaux et poids, similarités, normaliseurs, verdicts, candidats, balayages, blocage, paires écartées, champs sensibles. |
| [Fusionner](doc/fr/merging.md) | Le plan de fusion, les conflits et les choix, et ce que l'application applique. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui détecte. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/duplicate-detector
```

```php
use Phil\DuplicateDetector\DuplicateDetector;
use Phil\DuplicateDetector\Level;
use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use Phil\DuplicateDetector\Record;
use Phil\DuplicateDetector\Rule;
use Phil\DuplicateDetector\Similarity\Exact;
use Phil\DuplicateDetector\Similarity\JaroWinkler;

$names = [new Casefold(), new StripAccents()];
$detector = new DuplicateDetector([
    new Rule('name', new JaroWinkler(), [new Level(0.95, 0.9, 0.01), new Level(0.85, 0.06, 0.05), new Level(0.0, 0.04, 0.94)], $names),
    Rule::agreement('email', new Exact(), 0.9, 0.0001, normalizers: [new Casefold()]),
]);

$comparison = $detector->compare(
    new Record('42', ['name' => 'Hélène Côté', 'email' => 'h.cote@example.org']),
    new Record('97', ['name' => 'HELENE COTE', 'email' => 'H.Cote@example.org']),
);

$comparison->score;            // 19.6 bits
$comparison->verdict;          // Verdict::Duplicate
$comparison->contradictions(); // []
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-intl` et `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
