<!-- phil-dev source-sha256=10c818d42a4e6f2688cfd2a9722d07c97356395e0411a2cf208224e56fedb855 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\WikiBundle\PhilWikiBundle` | Le bundle : sa configuration `phil_wiki`, ses services et le mapping de ses entités. |
| `Application\Pages` | Créer, modifier, enregistrer automatiquement, restaurer, renommer, déplacer, protéger, classer et supprimer des pages. |
| `Application\WikiPages` | Ouvrir une page, ses ancêtres et enfants, rétroliens, derniers changements, catégories, orphelines, pages voulues et suggestions. |
| `Application\Revisions` | L'historique d'une page et la comparaison de deux révisions. |
| `Application\WikiMaintenance` | Les révisions d'un compte effacé données au membre de remplacement. |
| `Application\PageView` | Une page telle qu'un lecteur l'ouvre : la page, sa dernière révision, son niveau et le slug d'où elle a été redirigée. |
| `Application\Levels` | La plus grande profondeur de l'arbre et les noms de ses premières profondeurs. |
| `Application\Content` | Le contenu vérifié et écrit par `phil/ujo`, ses champs de texte et ses liens. |
| `Application\WikiAccess` | Le magasin, la politique et les vérifications que partagent les services. |
| `Application\Contract\WikiPolicyInterface` | Qui fait quoi dans un wiki. |
| `Application\Contract\PageUrlsInterface` | Les adresses des pages, et de la création d'une page manquante. |
| `Application\Linking\TitleLinker` | Les titres des autres pages liés dans le texte d'une page, proposés puis appliqués. |
| `Application\Linking\LinkProposal` | Un titre trouvé dans une page, pas encore lié. |
| `Application\Linking\TitleMatcher` | Les titres trouvés dans du HTML en ligne, de façon bornée. |
| `Application\Linking\HtmlRuns` | Les passages de texte d'un HTML en ligne où un lien peut aller. |
| `Application\Linking\WikiLinkRenderer` | Les liens `[[ ]]` d'un HTML rendu changés en ancres. |
| `Domain\Identifier` | Les règles de chaque valeur que garde le paquet. |
| `Domain\Slugs` | Le slug d'un titre. |
| `Domain\LinkSyntax` | Les liens `[[ ]]` d'un texte, de façon bornée. |
| `Domain\Model\Page`, `Revision`, `Link`, `Redirect`, `Category` | Les entités, mappées par attributs. |
| `Domain\ValueObject\WikiLink`, `WantedPage` | Un lien lu dans un texte ; un titre lié qu'aucune page ne porte. |
| `Domain\Enum\WikiAction` | Ce que la politique peut refuser. |
| `Domain\Event\PageCreated`, `PageRevised`, `PageMoved`, `PageProtected`, `PageDeleted`, `PageRevisionErased` | Les événements, identifiants seulement. |
| `Domain\Exception\WikiExceptionInterface` | Chaque exception du paquet : `InvalidWiki`, `ActionNotAllowed`, `PageConflict`, `MoveRefused`, `PageNotFound`, `RevisionNotFound`, `RevisionErased`. |
| `Domain\Contract\WikiRepositoryInterface` | Où le wiki est gardé. |
| `Domain\Contract\PageLockInterface` | Un magasin qui verrouille une page pendant qu'elle est enregistrée. |
| `Infrastructure\Doctrine\DoctrineWikiRepository` | Le wiki dans Doctrine, écrit à chaque modification. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Memory\InMemoryWikiRepository` | Le wiki en mémoire, pour les tests. |
| `Infrastructure\Policy\OpenWikiPolicy` | La politique quand l'application n'en nomme aucune. |
| `Infrastructure\Routing\RouterPageUrls` | Les adresses à partir de deux routes de l'application. |
| `Integration\EditLock\WikiBlockStore` | Le magasin de blocs de `phil/edit-lock-bundle` pour les pages. |
| `Integration\EditLock\BlockPlacement` | Où va un bloc enregistré dans le contenu d'une page. |
| `Integration\PageProtection\ProtectedWikiPolicy` | La politique après les protections de `phil/page-protection`, et le sujet d'un titre gardé de la création. |
| `Integration\PageProtection\WikiViewersInterface` | Le `Viewer` de `phil/content-access` en tant que lequel un membre est jugé. |
| `Integration\PageProtection\MemberViewers` | Les lecteurs par défaut : un membre sans rôle, ou un visiteur anonyme. |

Les espaces de noms ci-dessus sont sous `Phil\WikiBundle\`.
