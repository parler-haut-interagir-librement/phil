<!-- phil-dev source-sha256=7715901949b7cd3c67e6b7d2776f58dcda503fd3d4bd3f99e73779c6d8b5e583 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/delegated-accounts-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
