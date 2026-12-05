<!-- phil-dev source-sha256=7ac43bb210cd7d2a1e512e0f187a34dad8e2399397051b2740170ef5fbea320a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `SuggestedEdits` | Le service : suggérer, relire, accepter, refuser, retirer, la file, effacer un membre. |
| `Suggestion` | Une suggestion : cible, auteur, base, texte proposé, découpage, résumé, statut, personne qui relit, raison. |
| `SuggestionStatus` | `Pending`, `Accepted`, `PartlyAccepted`, `Rejected` ou `Withdrawn`. |
| `Target` | Un sujet de l'application et, au choix, un bloc UJO. |
| `Review` | Une suggestion lue contre le texte actuel : ses changements, et le texte fusionné avec ceux gardés. |
| `SuggestedChange` | Un changement, s'il s'applique encore, et où dans le texte actuel. |
| `Acceptance` | Le texte que devient le contenu, les changements faits, et le coauteur à créditer. |
| `Merger` | La fusion à trois, jeton par jeton, sur `phil/text-diff`. |
| `Limits` | Les bornes sur les textes, les suggestions en attente et les modifications cherchées. |
| `Identifier` | Les vérifications d'un membre, d'un résumé et d'une raison. |
| `InMemorySuggestionStore` | Le magasin en mémoire, pour les tests et les scripts. |
| `Contract\SuggestionPolicyInterface` | Qui peut suggérer et qui peut relire. |
| `Contract\SuggestionStoreInterface` | Où vivent les suggestions. |
| `Event\SuggestionSubmitted` | Un membre a suggéré une modification. |
| `Event\SuggestionAccepted` | Une personne qui relit a accepté une suggestion, en entier ou en partie. |
| `Event\SuggestionRejected` | Une personne qui relit a refusé une suggestion. |
| `Event\SuggestionWithdrawn` | Son auteur a retiré une suggestion. |
| `Exception\SuggestedEditsExceptionInterface` | Chaque exception du paquet. |
| `Exception\InvalidSuggestion` | Une valeur hors de ses bornes. |
| `Exception\SuggestionRefused` | Le membre ne peut pas faire ce geste, nommé par `$reason`. |
| `Exception\LimitReached` | Trop de suggestions attendent pour la cible, ou du membre. |
| `Exception\ChangeNotApplicable` | Un changement demandé ne s'applique plus, nommé dans `$changes`. |
| `Exception\UnknownSuggestion` | Aucune suggestion n'a cet identifiant. |
