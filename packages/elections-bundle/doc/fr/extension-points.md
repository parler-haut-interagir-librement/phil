<!-- phil-dev source-sha256=f2b99a704c1faa6dfae8c3342ada5d38fef84ba4980bf58a9d1a8aabd6999133 -->
# Points d'extension

## La politique

`Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface` décide qui :

| Méthode | Demandée avant |
|---|---|
| `mayManage(string $member, string $scope)` | de créer, réviser, reprogrammer, annoncer, annuler et supprimer une élection, de disqualifier une candidature, de voir un brouillon |
| `mayStand(string $member, Election $election)` | de se porter candidat : le seuil pour être candidat |
| `mayVote(string $member, Election $election)` | de déposer, modifier ou retirer un bulletin de la primaire ou du scrutin : le seuil pour voter |
| `mayScrutinize(string $member, Election $election)` | de voir le dépouillement une fois le scrutin fermé, et de le publier |

Nommez le service dans `policy`. Quoi qu'il réponde, un membre qui s'est porté candidat à une élection — même retiré ou
disqualifié — ne la gère ni ne la scrute : le bundle le vérifie après la politique. La politique décorée de
phil/poll-bundle la consulte de nouveau avant chaque bulletin.

## Le stockage

`Phil\ElectionsBundle\Domain\Repository\ElectionRepository` garde les élections, leurs candidatures et leurs journaux.
Chaque écriture d'une élection, ou de ses candidatures, est conditionnelle à la révision de l'élection lue avant elle,
et la relève ; les décisions que l'élection a consignées entre-temps s'écrivent avec elle, ou pas du tout : un stockage
de l'application garde ces règles, et passe les tests de contrat du paquet, `RepositoryContract`. Faites de l'interface
un alias du service de l'application pour l'utiliser.

## Les événements

Chaque événement ne porte que des identifiants et est diffusé une fois son écriture faite :

| Événement | Quand |
|---|---|
| `ElectionCreated` | Un brouillon a été créé, dans une portée. |
| `ElectionRevised` | Le titre, la description, les sièges, les questions ou le calendrier ont changé. |
| `ElectionPhaseChanged` | L'élection est passée d'une phase à la suivante : `from` et `to` les nomment. Une primaire sautée ne change pas de phase. |
| `ElectionCancelled` | L'élection a été annulée ; sa primaire et son scrutin, s'ils étaient ouverts, sont supprimés. |
| `ElectionPublished` | Le résultat a été publié ; les candidatures élues sont nommées, dans l'ordre de leur élection. |
| `ElectionDeleted` | L'élection a été supprimée avec ses candidatures, son journal, sa primaire et son scrutin. |
| `CandidacySubmitted` | Un membre s'est porté candidat. |
| `CandidacyRevised` | Un candidat a changé le nom, la déclaration ou les réponses. |
| `CandidacyWithdrawn` | Un candidat s'est retiré. |
| `CandidacyDisqualified` | Un gestionnaire a disqualifié une candidature. |

Écoutez `ElectionPublished` pour donner le rôle de modérateur aux membres des candidatures élues, et
`ElectionPhaseChanged` pour avertir les membres d'une portée que les candidatures, la primaire ou le scrutin sont
ouverts. Les éliminations de la primaire ne diffusent pas d'événement propre : lisez-les dans le journal ou les
candidatures.
phil/poll-bundle diffuse ses propres événements pour les bulletins, en nommant le sondage.

## Le bundle de sondages

Le bundle décore `Phil\PollBundle\Application\Contract\PollPolicy` par `ElectionPollPolicy` : les sondages d'une
élection (`phil_election:<identifiant>`) ne sont créés et gérés que par cette élection, et on y vote pendant qu'ils sont
sa primaire ou son scrutin ouvert et que la politique des élections le permet au membre ; tout autre sondage est laissé
à la politique décorée. Ne désactivez `decorate_poll_policy` que pour la décorer dans l'application, avec les mêmes
règles.

## Stabilité

Le paquet est en alpha : ses classes peuvent changer à chaque version mineure jusqu'à 1.0. La politique, l'interface de
stockage et les événements sont ses points d'extension, et ne changent qu'avec une note au journal des modifications.
