<!-- phil-dev source-sha256=3d48160b1b94b9c46146dcfa79645a654cf78b223a9608c1e140cf4d4bd36054 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/incident-mode` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Corrigé

- Un incident dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un :
  l'écart était d'une heure.

## 0.2.1-alpha - 2026-12-08

Pour mettre à jour : élargissez la colonne `id` de `phil_incident_activation` à un `VARCHAR(36)`, avec la migration
qu'écrit `doctrine:migrations:diff` ; les lignes déjà là gardent leurs 32 caractères. Mettez aussi
`phil/incident-mode-bundle` à jour vers la 0.1.4-alpha, dont les pages routent les nouveaux identifiants.

### Modifié

- `Activation::start()` identifie une activation par un UUID v7 de `symfony/uid`, désormais requis, sous la forme
  RFC 9562 en minuscules (36 caractères, ordonnés par moment de début) au lieu de 32 caractères hexadécimaux
  aléatoires. `Activation::ID_LENGTH` devient 36 et la colonne `id` de `phil_incident_activation` un `VARCHAR(36)` ;
  les 32 caractères d'une activation commencée avant sont toujours lus, `Activation::ID_PATTERN` acceptant les deux.
- Entre en conflit avec `phil/incident-mode-bundle` en deçà de la 0.1.4-alpha, dont les pages ne routent que les 32
  caractères.
- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6).

## 0.2.0-alpha - 2026-11-15

### Ajouté

- `IncidentRestrictions` : si une restriction s'applique maintenant à un membre — elle s'applique quand un incident la
  suspend, sauf si la restriction est l'une de celles dont la configuration épargne les membres établis et que le membre
  en est un ; `read-only` n'épargne un membre que si elle est elle-même épargnée ; un visiteur, un membre nul, n'est
  jamais épargné. Les restrictions épargnées sont vérifiées comme des noms de restriction à la construction.
- `Contract\EstablishedMembers`, qui est un membre établi, par l'identifiant de l'application sous forme de chaîne, et
  `NoEstablishedMembers`, la valeur par défaut qui ne tient personne pour établi.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Restriction` : une chose qu'un incident suspend, par nom ; les plus courantes en constantes ; `read-only` couvrant
  toute restriction, celles de l'application comprises.
- `Duration`, d'une minute à quatre-vingt-dix jours : aucun incident ne dure sans fin.
- `Preset` et `Presets` : des restrictions nommées avec une durée proposée et une durée maximale ; cinq préréglages
  intégrés — suspendre les inscriptions, les invitations, les nouveaux messages, toute nouvelle contribution, lecture
  seule — ; ceux de l'application ajoutés, remplaçant un préréglage intégré à sa place, ou en écartant un.
- `Actor`, un identifiant stable qui refuse une adresse courriel.
- `Activation` et `LiftReason` : un incident en vigueur de son début jusqu'à sa fin ou à sa levée, ses restrictions
  copiées du préréglage.
- `IncidentMode` : `start()` avec une durée requise bornée par le préréglage, `extend()` dans cette borne, `lift()`,
  `liftIfDue()` et `liftExpired()` inscrivant l'échéance une seule fois, `isSuspended()`, `suspended()`, `inForceNow()`,
  le journal ; rien n'est gardé entre les appels.
- Les événements `IncidentStarted`, `IncidentExtended` et `IncidentLifted`, chacun envoyé une seule fois.
- `Contract\ActivationStore` avec une levée et une prolongation conditionnelles, `InMemoryActivationStore`.
- `Dbal\DbalActivationStore`, `Dbal\IncidentTables` et `Dbal\IncidentSchemaListener` : une table sur PostgreSQL, MySQL,
  MariaDB ou SQLite, ses moments en UTC, ajoutée au schéma que génère l'ORM.
- `Contract\LiftScheduler`, `NoLiftScheduler`, et `Messenger\MessengerLiftScheduler` avec `LiftIncident`, différé
  jusqu'à la fin, et `LiftExpiredIncidents`, le balayage récurrent, avec leurs *handlers*.
- Les acteurs retrouvés et oubliés, pour l'export et l'effacement des données personnelles.
- Un banc d'essai de la vérification que fait une page.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, et la documentation dans `doc/`.
