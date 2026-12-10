<!-- phil-dev source-sha256=d316afdc8f21f59e5a5e115fae3d4798b8cef2743bcf0556aa8050948eebdc55 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/easy-read` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- `Rule\PassiveVoice` sort des règles par défaut de `Checker` : elle trouve les verbes de mouvement qui prennent
  « être », comme « il est parti ». Une application qui la veut l'ajoute à sa propre liste de règles.
- La cible de fuzz `easy-read-check` fait tourner la voix passive à côté des règles par défaut.

## 0.1.0-alpha - 2026-12-09

### Ajouté

- `EasyRead`, le service : `fingerprint()`, `draft()`, `revise()`, `check()`, `submit()`, `review()`, `withdraw()`,
  `version()`, `versionsOf()`, `current()`, `exportOf()`, `forgetContent()` et `forgetMember()` ; de 1 à 20
  approbations de lecteurs pour une version en facile à lire, des lectures de 1 à 1 000.
- `Level` : le langage clair, selon ISO 24495-1:2023 et CAN-ASC-3.1:2025, et le facile à lire, selon les règles du
  facile à lire d'Inclusion Europe ; `requiresPanel()`.
- `Status` : brouillon, en relecture, validée, remplacée et retirée ; `isClosed()`.
- `Audience`, les lecteurs à qui s'adresse une version et de 1 à 20 obstacles entre eux et la source, exigés de chaque
  version.
- `Version`, une version gardée : son identifiant, un ULID, son contenu, son niveau, sa langue, son public, son texte,
  l'empreinte de la source à partir de laquelle elle est écrite, son auteur, son réviseur et sa déclaration, son statut
  et ses moments, ses justifications, ses relectures et son retrait ; `isAssisted()`, `isWrittenFrom()`,
  `mayCarryEasyReadLogo()`, `approvals()`, `isWrittenBy()`, `involves()`, `with()`, `withoutMember()`, `toArray()`.
- `Review` et `ReviewerRole` : la relecture d'un réviseur ou d'un lecteur, avec son approbation et son commentaire.
- `ContentRef`, un contenu de l'application par type et identifiant, jamais copié.
- `Checker`, qui fait tourner des règles mesurables plutôt qu'un indice de lisibilité unique, et prend les règles
  propres à l'application ; `Report`, ses constats, au plus 1 000, et les mesures du texte ; `Finding`, avec sa place
  et son extrait.
- `Document` et `Sentence` : des paragraphes séparés par une ligne vide, chaque ligne lue à part, des phrases et des
  mots.
- `Contract\RuleInterface` et les règles `Rule\SentenceLength`, `Rule\ParagraphLength`, `Rule\LongWords`,
  `Rule\PassiveVoice`, `Rule\Capitals`, `Rule\NumbersAsWords` et `Rule\SpecialCharacters`, avec `Rule\Limits` par
  niveau ; la voix passive et les nombres en lettres lisent le français et l'anglais.
- `Text` et `Identifier`, les contrôles des lignes, des textes, des membres, des versions, des langues et des
  empreintes.
- `Contract\EasyReadStoreInterface` et `InMemoryEasyReadStore`.
- Les événements `VersionDrafted`, `VersionValidated` et `VersionWithdrawn`, avec des identifiants seulement.
- Les exceptions `InvalidVersion`, `VersionNotFound`, `ChecksNotPassed`, `NotAllowed` et `WrongStatus`, sous
  `Exception\EasyReadExceptionInterface`.
- La cible de fuzz `easy-read-check` et le banc `EasyReadBench`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
