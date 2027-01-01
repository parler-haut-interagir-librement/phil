<!-- phil-dev source-sha256=f65814c3cd2e09728530fff84ab051eabec471cc297ce2ec542ad23700d4c914 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/account-lifecycle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau :** donnez un journal à `LifecycleRunner`, son dernier argument, et ajoutez
`RunReport::$undelivered` à une alerte qui lit `failures` : un écouteur en panne n'y est plus.

### Sécurité

- Un effacement qui échouait après avoir retiré le compte est repris à la tâche suivante. L'état était retiré parce que
  le compte n'était plus là, et ce que l'effaceur avait laissé restait pour toujours.

### Ajouté

- `RunReport::$undelivered` nomme les comptes dont un écouteur n'a pas pu prendre l'événement, et `LifecycleRunner`
  accepte un journal PSR-3, qui le consigne. Le paquet exige maintenant `psr/log`.

### Modifié

- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine. Les événements
  `AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountReactivated` et `AccountErased` implémentent
  `Phil\Ddd\Event\DomainEvent`, dont `occurredAt()` donne leur `occurredAt`. `InvalidAccount` implémente
  `Phil\Ddd\Exception\DomainError` ; `InvalidPolicy`, `InvalidKeys` et `StaleLifecycleState`, des réglages et une
  écriture concurrente, restent tels quels.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un écouteur en panne ne fait plus du compte un échec de la tâche : l'action était faite, et elle est comptée.

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Une décision périmée n'efface plus un compte réactivé : l'exécuteur effaçait sur une décision prise avant un lien de
  maintien ou une connexion, et ne vérifiait la révision qu'en retirant l'état, après l'effacement. Il réserve
  désormais l'effacement d'abord — l'état enregistré à la nouvelle étape `Stage::Erasing`, sur la révision lue,
  périmé dès que le compte est réactivé —, puis relit le compte, et renonce quand une activité est venue entre-temps.
  Une fois réservé, ni activité, ni exemption, ni lien de maintien ne ramène le compte, et un effacement interrompu
  s'achève au regard suivant ; `LifecycleState::erasing()` donne l'état réservé.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `LifecyclePolicy` : inactivité avant l'avertissement (deux ans par défaut), préavis avant l'effacement (soixante
  jours), jusqu'à 8 rappels du plus loin au plus proche (trente et sept jours), désactivation facultative, mode
  d'effacement (`Delete` par défaut), préavis plus long après la fin d'une relation, avertissement des contacts non
  vérifiés (coupé par défaut) ; durées comparées depuis un instant fixe.
- `Lifecycle::decide()`, pure : préavis compté depuis l'avertissement parti, gardé à la seconde ; rappels manqués
  sautés pour le plus proche ; activité, fin d'une relation ou exemption postérieures à l'avertissement qui réactivent
  le compte jusqu'à son effacement ; comptes silencieux sans contact vérifié, sauf fin de relation ; une action par
  décision, l'effacement d'abord, puis la désactivation, puis un rappel ; prochaine vérification déplacée quand la
  politique a changé.
- `LifecycleRunner` : `run()` sur les états dus puis les comptes inactifs par pages de 100, `$limit` comptes au plus,
  chacun une fois, une source qui n'avance pas son curseur arrêtée ; `process()` après une connexion ; `keepAlive()` en
  POST. Chaque action avant son état, enregistré à la révision lue ; un compte en échec rapporté et rejoué par la tâche
  suivante.
- `KeepAliveTokens` : HMAC-SHA-256 sous contexte, lié au compte et à la seconde de son avertissement, base64url
  canonique de 395 caractères au plus, 1 à 32 clés tournantes de 32 octets ou plus vérifiées en temps constant ; clés
  cachées des vidages, sérialisation PHP refusée.
- `AccountSnapshot`, `LifecycleState`, `Decision`, `Notice`, `KeepAliveClaim`, `RunReport`, `Action`, `Stage`,
  `EraseMode` et `NoticeKind`.
- `Contract\AccountSourceInterface`, `LifecycleStateStoreInterface`, `NoticeSenderInterface`, `EraserInterface`,
  `DeactivatorInterface` et `ExemptionRuleInterface` ; `InMemoryLifecycleStateStore` et `ExemptTags`.
- `AccountSnapshot::$guardians` (8 au plus) et `$wards` (32 au plus), jamais le compte lui-même, et la règle
  d'exemption `SharedGuardianActivity` : l'activité d'un enfant garde ses répondants et l'activité d'un répondant garde
  l'enfant, sans qu'un avertissement déjà parti ne décide ; un compte averti avec le préavis entier une fois le dernier
  compte lié effacé ou inactif ; seule l'activité propre d'un compte compte, sur un seul niveau.
- `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased` et `AccountReactivated`, à identifiants
  seulement.
- `Exception\AccountLifecycleExceptionInterface`, `InvalidPolicy`, `InvalidAccount`, `InvalidKeys` et
  `StaleLifecycleState`.
- La cible de fuzz `keep-alive-token` et le banc `LifecycleBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
