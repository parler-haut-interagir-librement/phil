<!-- phil-dev source-sha256=5659166660c3423e16d9fc9f6f8c61d7334be78ed2a4c3d74b86a35186537961 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/rules-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Modifié

- **Rupture** : la première révision d'une règle est un nombre au hasard, et non 1 : un formulaire ouvert sur une règle
  supprimée n'écrase plus et ne supprime plus celle qu'on a redéfinie sous son nom. Passez la révision lue, jamais un 1
  écrit en dur. Aucune migration. Un stockage à vous garde la révision que porte la règle ajoutée ; avec Doctrine, une
  colonne de version prend sa valeur par défaut à l'insertion, et la révision s'écrit après.

## 0.1.1-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `PhilRulesBundle` et sa configuration `phil_rules` : les portées, les comparaisons génériques dans chaque portée ou
  dans aucune, les limites de chaque règle, le stockage Doctrine, les règles compilées gardées par requête ; les
  valeurs hors de leurs bornes sont refusées.
- `RuleScopes` : les portées déclarées, chacune avec son registre de types de conditions, une règle lue par rapport à
  sa portée, les types d'une portée décrits pour un éditeur, la forme JSON canonique d'une règle et son empreinte.
- `#[AsConditionType]` et l'étiquette `phil_rules.condition_type` : un type de condition dans les portées nommées, ou
  dans toutes les portées ; une étiquette qui nomme une portée non déclarée arrête la compilation.
- `NamedRule` et son mapping Doctrine : une règle conservée sous un nom ASCII stable dans une portée, avec une
  étiquette facultative, sa définition canonique, son empreinte et une révision augmentée à chaque changement.
- `RuleBook` : des règles définies, révisées et retirées à la révision que l'éditeur a lue, `StaleRule` sinon ; un nom
  gardé dans sa portée ; conserver ce qui l'est déjà ne change rien ; des règles lues et compilées une fois par
  requête, les plus anciennes oubliées au-delà de la capacité, toutes réinitialisées entre les requêtes d'un worker ;
  une règle conservée que sa portée n'accepte plus est lancée comme `BrokenRule`, jamais évaluée.
- `DoctrineNamedRuleRepository` : des changements écrits à la révision lue, par la colonne de version lors d'une
  sauvegarde et par la requête d'un retrait ; un nom pris en premier est refusé ; des pages par ordre de nom.
- Les événements `RuleDefined` et `RuleRemoved`, avec des identifiants seulement.
- `FactProviderInterface`, autoconfigurée, et `ScopeFacts` : les faits de chaque fournisseur joints à ceux de
  l'appelant, un fait donné deux fois est refusé.
- `RuleVoter` : l'attribut `rule:<name>` de la sécurité de Symfony, sur n'importe quel sujet, qui refuse sans lancer
  d'exception une règle inconnue, brisée ou en échec, avec le nom de la règle et les codes de raison des feuilles qui
  ont décidé.
- Les commandes `phil:rules:lint`, `phil:rules:list` et `phil:rules:types`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
