<!-- phil-dev source-sha256=54d633b24d193ded8854d170ac23595063bc4bf68dfcaa3c29694a3ac212d997 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `TrustLevels` | Le service : `stateOf()`, `levelOf()`, `allows()`, `require()`, `isNewcomer()`, `evaluate()`, `grant()`, `restrict()`, `release()`. |
| `TrustLadder` | Les niveaux dans l'ordre et les privilèges qu'ils ouvrent ; `default()`, `fromArray()`, `allows()`, `privilegesAt()`, `minimumFor()`. |
| `Level` | Un échelon : ce qui y mène, ce qui le garde, son délai de grâce, s'il est accordé à la main seulement. |
| `Requirement`, `RequirementKind` | Une condition sur l'activité : un compte d'au moins ou d'au plus une valeur, ou une ancienneté d'au moins une durée. |
| `Activity` | La date d'inscription du membre et les comptes des actes que l'application a mesurés. |
| `Privilege` | Les noms des privilèges de l'échelle par défaut. |
| `TrustState` | Où se tient un membre : niveau, depuis quand, depuis quand il n'est plus gardé, l'épingle. |
| `Pin`, `PinKind` | Un niveau fixé à la main : un octroi (plancher) ou une restriction (plafond), par qui, pourquoi, quand. |
| `TrustChange`, `ChangeReason` | Un changement de niveau, les privilèges ouverts et fermés, et pourquoi. |
| `Pseudonyms` | Les pseudonymes des membres de confiance : `mask()` et `unmask()`. |
| `Pseudonym`, `PseudonymRecord` | Un identifiant dans un contexte ; qui le porte, depuis quand. |
| `Duration` | Les durées ISO 8601 de la configuration, bornées à dix ans. |
| `Identifier` | Les vérifications des membres, des noms, des contextes et des raisons. |
| `Contract\TrustStoreInterface`, `InMemoryTrustStore` | Où les niveaux sont gardés. |
| `Contract\PseudonymStoreInterface`, `InMemoryPseudonymStore` | Où les pseudonymes sont consignés. |
| `Event\TrustLevelChanged` | Distribué après l'enregistrement d'un changement de niveau. |
| `Event\PseudonymAssumed`, `Event\PseudonymUnmasked` | Distribués quand un pseudonyme est porté la première fois, et chaque fois qu'il est levé. |
| `Exception\TrustLevelsExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidTrustLevel`, `InvalidTrustLadder` | Une valeur ou une configuration refusée. |
| `Exception\PrivilegeMissing`, `UnknownPseudonym` | Un privilège que le niveau n'ouvre pas ; un identifiant qu'aucun membre ne porte là. |
