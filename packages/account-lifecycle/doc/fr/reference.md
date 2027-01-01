<!-- phil-dev source-sha256=72ed8b00eccedc235cb5f6b55a7c38b4aaf758f11b31e44efe61a1501c4e9ffb -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `LifecyclePolicy` | Les durées : inactivité, préavis, jusqu'à 8 rappels, désactivation, mode d'effacement, préavis après une relation. |
| `Lifecycle` | La décision pure : `decide()` et `deactivateAt()`. |
| `LifecycleRunner` | Exécute les décisions : `run()`, `process()` et `keepAlive()`. |
| `AccountSnapshot` | Ce que le cycle de vie lit d'un compte : dernière activité, contact vérifié, fin de la dernière relation, étiquettes, répondants, enfants dont il répond. |
| `LifecycleState` | Où en est un compte averti : étape, avertissement, effacement, rappels traités, prochaine vérification, révision. |
| `Decision` | Une action, l'état qui suit, la prochaine vérification, le rappel. |
| `Action` | `None`, `Warn`, `Remind`, `Deactivate`, `Erase` et `Reactivate`. |
| `Stage` | `Warned`, `Deactivated` et `Erasing`, une fois l'effacement réservé par l'exécuteur. |
| `EraseMode` | `Delete`, le défaut, et `Anonymize`. |
| `Notice` et `NoticeKind` | Un avertissement ou un rappel à envoyer, avec son jeton de maintien. |
| `KeepAliveTokens` et `KeepAliveClaim` | Les jetons du lien de maintien, et ce que dit un jeton vérifié. |
| `RunReport` | Ce qu'une tâche a fait : comptes regardés, actions, échecs, parcours complet ou non, et comptes dont un écouteur n'a pas pu prendre l'événement. |
| `ExemptTags` | Une règle d'exemption sur les étiquettes de l'instantané. |
| `SharedGuardianActivity` | Une règle d'exemption qui partage l'activité entre le compte d'un enfant et ceux de ses répondants. |
| `InMemoryLifecycleStateStore` | Les états en mémoire. |
| `Contract\AccountSourceInterface` | Les comptes de l'application. |
| `Contract\LifecycleStateStoreInterface` | Où se gardent les états. |
| `Contract\NoticeSenderInterface` | Envoie les avis. |
| `Contract\EraserInterface` | Efface un compte. |
| `Contract\DeactivatorInterface` | Désactive et réactive un compte. |
| `Contract\ExemptionRuleInterface` | Tient un compte hors du cycle de vie. |
| `Event\AccountWarned`, `ReminderSent`, `AccountDeactivated`, `AccountErased`, `AccountReactivated` | Les événements PSR-14, à identifiants seulement. |
| `Exception\AccountLifecycleExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidPolicy`, `InvalidAccount`, `InvalidKeys`, `StaleLifecycleState` | Ce qui peut mal tourner. |
