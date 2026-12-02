<!-- phil-dev source-sha256=00fe3d971253f8bb4e0356e7aed43f8f9fa6c0ef9dc9e4ef1c29e563ecd931a7 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Reputation` | Le service : `standingOf()`, `pointsOf()`, `recognize()`, `retract()`, `correct()`, `markNotHelpful()`, `withdrawNotHelpful()`, `notHelpfulOf()`, `historyOf()`, `forgetVoter()`, `forgetMember()`. |
| `ReputationRules` | Les types de reconnaissance, les points de départ, le plancher, le plafond quotidien, le seuil du vote en série, le fuseau horaire ; `default()`, `fromArray()`, `kind()`. |
| `RecognitionKind` | Une façon dont les pairs reconnaissent une contribution, ses points et si elle compte dans le plafond. |
| `Entry`, `EntryType` | Une ligne du registre : une reconnaissance, une correction ou un « pas utile », annulé ou non. |
| `Standing` | Les points d'un membre, les points plafonnés comptés aujourd'hui et ceux qui restent. |
| `HistoryLine` | Une ligne de l'historique lisible : points demandés et comptés, sans le pair. |
| `ReputationChange` | Un changement de points et sa cause ; `delta()`. |
| `ReputationMetric` | La réputation comme métrique d'une activité de `phil/trust-levels`. |
| `Identifier` | Les vérifications des membres, des types, des sujets et des raisons. |
| `Contract\ReputationStoreInterface`, `InMemoryReputationStore` | Où le registre est gardé. |
| `Event\ReputationChanged` | Diffusé après que les points d'un membre ont changé. |
| `Event\SerialVotingDetected` | Diffusé quand les reconnaissances d'une journée entre deux membres sont annulées. |
| `Exception\ReputationExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidReputation`, `InvalidReputationRules` | Une valeur ou une configuration refusée. |
| `Exception\SelfRecognitionRefused` | Un membre a reconnu, corrigé ou marqué sa propre contribution. |
