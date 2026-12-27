<!-- phil-dev source-sha256=7c01c0e9622d014466a3fe5e287617da350c39e9542a33c04db7c211a8c6a81a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\LivePreviewBundle\PhilLivePreviewBundle` | Le bundle : sa configuration `phil_live_preview` et ses services. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewTarget` | Une sorte de contenu à montrer, écrite par l'application. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewAccess` | Qui peut voir l'aperçu d'un contenu. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewCheck` | Quelque chose à vérifier dans chaque page. |
| `Phil\LivePreviewBundle\Application\PreviewMode` | Une façon de montrer un contenu : sa page, sa carte, son courriel. |
| `Phil\LivePreviewBundle\Application\PreviewRequest` | Le mode, l'identifiant, la saisie et la langue d'un aperçu. |
| `Phil\LivePreviewBundle\Application\PreviewPage` | Le document HTML rendu. |
| `Phil\LivePreviewBundle\Application\PreviewResult` | La page, avec ce que les vérifications ont trouvé. |
| `Phil\LivePreviewBundle\Application\CheckResult` | Un résultat d'une vérification. |
| `Phil\LivePreviewBundle\Application\CheckLevel` | Son importance : erreur, avertissement ou remarque. |
| `Phil\LivePreviewBundle\Application\PageChecks` | Exécute les vérifications sur une page, 200 résultats au plus. |
| `Phil\LivePreviewBundle\Application\Previews` | Rend un aperçu, une fois l'accès accordé. |
| `Phil\LivePreviewBundle\Application\PreviewTargets` | Les cibles, par nom. |
| `Phil\LivePreviewBundle\Application\PreviewMarkers` | Les attributs qui mènent à un champ ou à un bloc. |
| `Phil\LivePreviewBundle\Application\Exception\LivePreviewException` | Toutes les exceptions du bundle. |
| `Phil\LivePreviewBundle\Application\Exception\InvalidPreview` | Un aperçu mal demandé ou mal décrit. |
| `Phil\LivePreviewBundle\Application\Exception\PreviewNotFound` | Aucun aperçu, ou aucun droit de le voir. |
| `Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge` | Trop de saisie, ou une page trop longue : 4 Mio au plus. |
| `Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck` | Les règles de `phil/accessibility-check`. |
| `Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck` | La présence et la longueur du titre. |
| `Phil\LivePreviewBundle\Infrastructure\DependencyInjection\LivePreviewServices` | Les noms des étiquettes, et les services. |
| `Phil\LivePreviewBundle\Infrastructure\Http\FieldTree` | La saisie lue comme PHP lit un formulaire. |
| `Phil\LivePreviewBundle\Infrastructure\Http\FrameController` | Le document vide du cadre, et sa politique. |
| `Phil\LivePreviewBundle\Infrastructure\Http\PreviewController` | La réponse au panneau. |
| `Phil\LivePreviewBundle\Infrastructure\Http\Routes` | Les noms des routes. |
| `Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess` | Le droit de modifier, ou de lire, demandé aux voters. |
| `Phil\LivePreviewBundle\Infrastructure\Twig\LivePreviewExtension` | Les quatre fonctions Twig. |
| `Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel` | Le panneau. |

| Fonction Twig | Ce qu'elle écrit |
|---|---|
| `live_preview_panel(target, id, form)` | Le panneau d'un contenu, ou d'un nouveau quand `id` est `null`, pour le formulaire de cet attribut `id` |
| `preview_field(name)` | L'attribut qui mène à un champ |
| `preview_block(id, field = null)` | L'attribut qui mène à un bloc, et à son champ |
| `is_live_preview()` | Si un aperçu est en cours de rendu |
