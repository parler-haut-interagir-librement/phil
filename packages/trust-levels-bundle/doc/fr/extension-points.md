<!-- phil-dev source-sha256=484c09a29b3762f051f05e84fbab9b3d93b2439e9f6f2350875ecc70a7078bb6 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner l'activité des membres | Implémentez `Application\Contract\ActivitySourceInterface` et nommez le service sous `evaluation.activity_source` |
| Verrouiller les membres autrement | Créez un alias de `Application\Contract\MemberLocksInterface` vers votre propre service |
| Garder les niveaux ailleurs | Créez un alias de `Phil\TrustLevels\Contract\TrustStoreInterface` vers votre propre service |
| Garder les pseudonymes ailleurs | Créez un alias de `Phil\TrustLevels\Contract\PseudonymStoreInterface` vers votre propre service |
| Décider autrement qui masque un contenu | Créez un alias de `Phil\ModerationBundle\Application\Contract\TrustedHiders` vers votre propre service ; le bundle le garde |
| Réagir à un changement de niveau | Écoutez `Phil\TrustLevels\Event\TrustLevelChanged` ; fixez `notifications.enabled: false` pour remplacer les avis du bundle |
| Rédiger les avis | Traduisez `trust_levels.raised` et `trust_levels.lowered` dans le domaine `phil_notifications`, et résolvez le sujet `trust_level` |
| Répondre autrement aux demandes de vie privée | Fixez `privacy.enabled: false` et étiquetez vos propres `PersonalDataExporter` et `PersonalDataEraser` |
| Journaliser les pseudonymes | Écoutez `Phil\TrustLevels\Event\PseudonymAssumed` et `PseudonymUnmasked` |
| Évaluer depuis votre propre code | Envoyez `Application\Message\EvaluateMember` ou `EvaluateAllMembers`, ou appelez `Application\Evaluations` |
