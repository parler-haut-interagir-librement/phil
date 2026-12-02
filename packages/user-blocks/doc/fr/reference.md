<!-- phil-dev source-sha256=1212de14b41cdc6f861de50c0477c2f1e65484d51c8893b310e20c836eaa0c7e -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `UserBlocks` | Le service : `mute()`, `ignore()`, `block()`, `restrict()`, `lift()`, `restrictionOn()`, `restrictionsOf()`, `addFilter()`, `updateFilter()`, `removeFilter()`, `filtersOf()`, `canInteract()`, `recipientsToNotify()`, `notifies()`, `viewerFilter()`, `forgetMember()`, `purgeExpired()`. |
| `RestrictionLevel` | Sourdine, ignorement ou blocage ; `hides()`, `refuses()`. |
| `Target`, `TargetKind` | Ce que vise une mesure : un membre, un groupe ou un domaine ; `domainOf()` pour une adresse lue par `phil/url`. |
| `Restriction` | Une mesure qu'un propriétaire détient sur une cible, depuis un moment, jusqu'à un autre ou pour de bon ; `isActiveAt()`. |
| `Interaction` | Ce qu'un membre fait envers un autre : une mention, une réponse, une réaction, un message direct, un abonnement, une invitation. |
| `FilterDefinition` | Ce qu'un membre demande d'un filtre de mots-clés ; `fromArray()`, `toArray()`, `appliesIn()`. |
| `Keyword` | Un mot ou une expression que cherche un filtre, comme mot entier ou n'importe où. |
| `KeywordFilter` | Un filtre enregistré, ses mots-clés compilés une fois ; `matches()`, `isActiveAt()`. |
| `Context`, `FilterAction` | Où un filtre s'applique, et s'il avertit ou masque. |
| `Content` | Un élément de contenu tel que les mesures le lisent : son auteur, son texte, ses groupes et ses domaines. |
| `ViewerFilter` | Les mesures et les filtres d'un membre compilés pour une requête ; `decide()`, `notifies()`, `isEmpty()`. |
| `Verdict`, `Visibility`, `HiddenBecause` | Comment un membre voit un élément de contenu, et pourquoi. |
| `Identifier` | Les vérifications des membres, des groupes et des domaines. |
| `Contract\UserBlocksStoreInterface`, `InMemoryUserBlocksStore` | Où les mesures et les filtres sont gardés. |
| `Event\RestrictionAdded`, `Event\RestrictionLifted` | Envoyés après qu'une mesure est prise, changée ou levée, avec des identifiants seulement. |
| `Exception\UserBlocksExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidUserBlock` | Une valeur, un filtre, un moment ou une mesure refusés. |
| `Exception\SelfRestrictionRefused` | Un membre a visé une mesure contre lui-même. |
| `Exception\RestrictionLimitReached` | Un membre détient le maximum de restrictions ou de filtres que la bibliothèque garde pour un membre. |
