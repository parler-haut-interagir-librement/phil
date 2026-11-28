<!-- phil-dev source-sha256=294e105867242adb7019b198149ac5e99da6962bc78ae4f4ed4b48006244bb84 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Scheduler` | Applique une révision, donne l'aperçu des quatre réponses, donne la probabilité de rappel, fait oublier une carte, rejoue des journaux. |
| `ReviewQueue` | Ordonne les cartes d'une séance : l'apprentissage, puis les révisions échues dont l'oubli est le plus probable, puis les cartes nouvelles. |
| `Fsrs` | Les formules FSRS-6 : rappel, intervalle, stabilité et difficulté initiales et suivantes. |
| `Parameters` | Les poids, la rétention visée, l'intervalle maximal, les étapes, la dispersion et l'interrupteur du même jour, vérifiés. |
| `Card` | Le calendrier d'une carte : état, date d'échéance, stabilité, difficulté, dernière révision, étape, révisions et oublis. |
| `CardState` | Nouvelle, en apprentissage, en révision ou en réapprentissage. |
| `Rating` | Again, Hard, Good ou Easy, valant de 1 à 4. |
| `Memory` | Une stabilité et une difficulté. |
| `ReviewOutcome` | La carte après une révision, son journal, et l'attente avant son échéance. |
| `ReviewLog` | Une révision : carte, réponse, instant, états, jours écoulés, date d'échéance, mémoire, durée. |
| `JsonCodec` | Les cartes et les journaux vers et depuis du JSON versionné, chaque champ vérifié. |
| `Fuzz\FuzzSourceInterface` | D'où vient la dispersion d'un intervalle. |
| `Fuzz\HashedFuzz` | La dispersion par défaut, à partir d'une empreinte de la carte et de son numéro de révision. |
| `Exception\SpacedRepetitionExceptionInterface` | Toute exception du paquet. |
| `Exception\InvalidInput` | Une valeur jamais acceptée. |
| `Exception\InvalidEncoding` | Une carte ou un journal stockés que le codec refuse. |
