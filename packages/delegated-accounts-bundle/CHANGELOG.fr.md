<!-- phil-dev source-sha256=1b65c46970869eeb9f07a662633b95fbeef1a7028f3bb4b2b3c695b12c980cf7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/delegated-accounts-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Refuse `phil/identity-provider-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-22

### Ajouté

- `PhilDelegatedAccountsBundle` et sa configuration `phil_delegated_accounts` : les stockages, la connexion DBAL et
  les noms des tables, l'horloge, la limite de chaîne, les droits retenus, la source des mineurs, la durée de vie d'une
  chaîne et le fournisseur d'identité ; un nom de table, un droit retenu ou une durée de vie qui enfreint sa règle fait
  échouer la construction du conteneur.
- `DelegatedAccounts`, public, construit à partir de la configuration.
- `DbalDelegationStore` : les délégations dans la table `phil_delegation`, celles terminées ou révoquées gardées, les
  instants à la microseconde en entiers, une ligne qui enfreint une règle d'une délégation refusée à la lecture.
- `DbalActingStore` : les comptes pour lesquels agit chaque session dans la table `phil_delegation_session`, indexée
  par le SHA-256 de l'identifiant de session, chaque ligne datée pour la purge.
- `DelegatedAccountsSchemaListener` : les deux tables dans le schéma que génère l'ORM, pour
  `doctrine:migrations:diff`.
- Les stockages en mémoire, ou ceux de l'application, par `store` et `acting_store`.
- `AccountDelegations` : le port `Delegations` de `phil/identity-provider-bundle`, quand il est installé, répondu à
  partir des délégations ; `identity_provider: false` l'écarte.
- `SwitchListeners` : chaque service qui implémente `SwitchListener`, marqué par autoconfiguration, averti quand une
  session change de compte.
- Avec `symfony/console`, `phil:delegated-accounts:purge-sessions` : les chaînes enregistrées depuis plus longtemps que
  `session_lifetime`, 30 jours par défaut, oubliées.
- Une recette Flex qui enregistre le bundle et garde les deux stockages sur la connexion par défaut.
