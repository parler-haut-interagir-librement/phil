<!-- phil-dev source-sha256=a68f8762ef6cf509fd534e2fa2f33f2281f8c2e63fda716b012e1e651bf18de2 -->
# Points d'extension

Ces contrats peuvent changer jusqu'à la 1.0.0.

| Contrat | À quoi il sert | Par défaut |
|---|---|---|
| `SubjectDirectoryInterface` | Quelles contributions un lecteur peut voir, avec leur titre et leur page. | `NoSubjects` : toutes sont cachées. |
| `CurrentMemberInterface` | Qui est connecté. | L'identifiant d'utilisateur du jeton de sécurité. |
| `MemberLocksInterface` | Un changement d'un membre à la fois. | `symfony/lock`. |
| `LedgerTransactionInterface` | Les écritures d'un changement ensemble. | Une transaction de la connexion. |
| `ReputationStoreInterface` | Où le grand livre est gardé, de phil/reputation. | `DbalReputationStore`. |
| `SerialVotesInterface` | Les votes en série que liste la page des modérateurs. | Le grand livre. |

## Événements

Les deux viennent de phil/reputation, et `Recognitions` les envoie après la validation.

| Événement | Quand |
|---|---|
| `ReputationChanged` | Les points d'un membre ont changé. |
| `SerialVotingDetected` | Les reconnaissances du jour d'un pair envers un membre ont été annulées. |

## Gabarits

Remplacez une page dans `templates/bundles/PhilReputationBundle/`, ou donnez votre gabarit dans `pages.layout`.
