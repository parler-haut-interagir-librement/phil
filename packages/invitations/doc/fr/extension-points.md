<!-- phil-dev source-sha256=146c6057923fb61efe12b08b25f3f6cd809aafe876b8898df39f2ae73e4c6995 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les invitations ailleurs | Implémenter `Contract\InvitationStoreInterface`, chaque changement atomique, et le passer à `Invitations`. |
| Nommer les tables | Passer les noms en deuxième et troisième arguments de `DbalInvitationStore`. |
| Changer les limites | Passer une `InvitationPolicy` ; un appel à `invite()`, `share()` ou `resend()` peut demander sa propre validité. |
| Faire tourner la clé | Passer la nouvelle clé en premier au `TokenHasher` de `phil/access-links`, les anciennes après elle. |
| Pointer les liens ailleurs | Passer le `LinkFormat` de `phil/access-links` avec la page et le paramètre. |
| Figer le temps ou les tirages | Passer une horloge PSR-20 et un `Random\Randomizer`. |
| Appliquer ce que donne l'acceptation | Lire `AcceptedInvitation::grant()` et appliquer son rôle et ses groupes quand `isNew` est vrai. |
