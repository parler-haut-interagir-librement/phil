<!-- phil-dev source-sha256=878d8d6abbbd5e6e32f96d5613d0db55efcf94b1c5600ee3696b5aea4bc9b0ab -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/rules-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
