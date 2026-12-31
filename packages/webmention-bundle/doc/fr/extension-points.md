<!-- phil-dev source-sha256=5bfd29525e20feb57538957211b286cf1fffc647e61df8880fed1a6f38fc06c7 -->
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
| Montrer et modérer | Appeler `Mentions::shownFor()`, `threadsFor()`, `held()`, `decide()` et `forget()` |
| Réagir quand une mention attend, est montrée ou est retirée | Écouter `Application\Event\MentionHeld`, `MentionShown` ou `MentionWithdrawn` |
| Changer les réponses d'une page en commentaires | Implémenter `Infrastructure\Comments\CommentSubjects` et le nommer dans `comments.subjects` |
| Nommer les auteurs de ces commentaires | Appeler `MentionAuthors::name()` depuis l'`AuthorDirectory` de `phil/comments-bundle` |
| Effacer les mentions écartées depuis une file | Appeler `Retention::purge()` |
| Trouver les mentions d'un membre dans les demandes de `phil/privacy-bundle` | Implémenter `Application\Contract\MentionSubjects` et le nommer dans `privacy.subjects` |
| Envoyer | Appeler `Sender::send()`, `sendFor()` ou `targets()` |

Un magasin garde une mention par paire de source et de cible, les donne toutes par identifiant, page par page, donne
celles d'une cible ou d'un statut, la plus ancienne reçue d'abord, et celles qui sont dues selon leur dernière tentative
ou leur réception, écrit chaque tentative avant que sa source soit lue, compte celles qui sont dues, et purge les
rejetées et les disparues fixées avant un moment, jamais une redevenue due. Une politique d'approbation n'est consultée
que tant qu'aucun modérateur n'a décidé. Un `CommentSubjects` répond `null` pour une page dont les réponses restent des
mentions.
