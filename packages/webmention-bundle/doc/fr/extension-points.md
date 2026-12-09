<!-- phil-dev source-sha256=52631f2e0fc18fc19326495d9e34d11ecd4b009cb4bb7a03856268528f615655 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| N'accepter des mentions que pour certaines pages | Implémenter `Application\Contract\TargetPolicy` et y faire pointer l'alias de votre service ; le `HostTargetPolicy` du bundle accepte toute page de `hosts` |
| Montrer ou retenir les mentions autrement | Implémenter `Application\Contract\ApprovalPolicy` et y faire pointer l'alias de votre service ; le `TrustedSources` du bundle montre celles de `trusted_sources` |
| Garder les mentions ailleurs | Implémenter `Domain\Contract\MentionStore` et y faire pointer l'alias de votre service |
| Recevoir autrement que par la route | Appeler `Receiver::receive()` |
| Vérifier depuis une file | Appeler `Verifier::verify()` pour une mention, ou `verifyDue()` |
| Montrer et modérer | Appeler `Mentions::shownFor()`, `held()`, `decide()` et `forget()` |
| Envoyer | Appeler `Sender::send()`, `sendFor()` ou `targets()` |

Un magasin garde une mention par paire de source et de cible, donne celles qui sont dues et celles d'une cible ou d'un
statut, la plus ancienne reçue d'abord, et compte celles qui sont dues. Une politique d'approbation n'est consultée que
tant qu'aucun modérateur n'a décidé.
