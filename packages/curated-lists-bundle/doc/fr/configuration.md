<!-- phil-dev source-sha256=692d2a01afb8de0e36a06a59e357725b2e55bf4343d5db9ce04711960cafe689 -->
# Configuration

La configuration du bundle vit sous `phil_curated_lists` :

```yaml
# config/packages/phil_curated_lists.yaml
phil_curated_lists:
    store: doctrine
    connection: default
    table: phil_curated_list
    contribution:
        policy: trust_privilege
        privilege: contribute_to_lists
    item_presenter: App\Lists\ItemPresenter
    pages:
        enabled: true
        layout: 'base.html.twig'
        current_member: null
        directory: App\Lists\Members
        member_finder: App\Lists\MemberFinder
        indexed: false
        per_page: 50
    privacy: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où les listes sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `table` | `phil_curated_list` | La table des listes ; les autres prennent son nom suivi de `_collaborator`, `_entry` et `_owner`. Jusqu'à 40 lettres minuscules, chiffres ou `_`, sans chiffre en tête. |
| `contribution.policy` | `curators_only` | Qui ajoute à une liste ouverte outre ses curateurs : `curators_only` (personne), `any_member`, ou `trust_privilege` (les membres dont le niveau de confiance ouvre `contribution.privilege`, par phil/trust-levels-bundle). |
| `contribution.privilege` | `null` | Le privilège de l'échelle de confiance qui ouvre les listes ouvertes ; exigé par `trust_privilege`. |
| `contribution.service` | `null` | Un service de l'application, un `ContributionPolicyInterface`, qui remplace la règle. |
| `item_presenter` | `null` | Le service qui montre un élément dans un export et sur les pages, un `ItemPresenterInterface` ; avec lui, `MarkdownExport` et `OpmlExport` sont des services publics. |
| `pages.enabled` | `false` | Inscrit [les pages](pages.md), qui exigent `item_presenter` ; leurs routes s'importent à part. |
| `pages.layout` | `@PhilCuratedLists/layout.html.twig` | Le gabarit que les pages étendent, en remplissant ses blocs `title` et `main`. |
| `pages.current_member` | `null` | Le service, un `CurrentMemberInterface`, qui nomme le membre connecté ; sinon, l'identifiant d'utilisateur du jeton de sécurité. |
| `pages.directory` | `null` | Le service, un `MemberDirectoryInterface`, qui donne les noms et les profils ; sinon, les pages montrent des identifiants. |
| `pages.member_finder` | `null` | Le service, un `MemberFinderInterface`, qui trouve le collaborateur que nomme un propriétaire ; sinon, le propriétaire tape un identifiant. |
| `pages.indexed` | `false` | Si les moteurs de recherche peuvent indexer les pages des listes publiques. |
| `pages.per_page` | `50` | Combien d'entrées d'une liste, ou de listes d'un élément, une page montre : de 1 à 200. |
| `privacy` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, s'il est installé, pour le magasin Doctrine. |

Une valeur fautive arrête la construction du conteneur en disant quoi changer ; `trust_privilege` sans
phil/trust-levels-bundle aussi, tout comme les pages sans `item_presenter` ou sans un composant qu'elles demandent.
