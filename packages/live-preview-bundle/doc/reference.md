# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\LivePreviewBundle\PhilLivePreviewBundle` | The bundle: its configuration `phil_live_preview` and its services. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewTarget` | A kind of content to preview, written by the application. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewAccess` | Who may preview a content. |
| `Phil\LivePreviewBundle\Application\Contract\PreviewCheck` | Something verified in each page. |
| `Phil\LivePreviewBundle\Application\PreviewMode` | One way to show a content: its page, its card, its email. |
| `Phil\LivePreviewBundle\Application\PreviewRequest` | The mode, the identifier, the input and the locale of a preview. |
| `Phil\LivePreviewBundle\Application\PreviewPage` | The HTML document rendered. |
| `Phil\LivePreviewBundle\Application\PreviewResult` | The page, with what the checks found. |
| `Phil\LivePreviewBundle\Application\CheckResult` | One result of a check. |
| `Phil\LivePreviewBundle\Application\CheckLevel` | How much it matters: error, warning or notice. |
| `Phil\LivePreviewBundle\Application\PageChecks` | Runs the checks on a page, 200 results at most. |
| `Phil\LivePreviewBundle\Application\Previews` | Renders a preview, once the access to it is granted. |
| `Phil\LivePreviewBundle\Application\PreviewTargets` | The targets, by name. |
| `Phil\LivePreviewBundle\Application\PreviewMarkers` | The attributes that lead to a field or a block. |
| `Phil\LivePreviewBundle\Application\Exception\LivePreviewException` | Every exception of the bundle. |
| `Phil\LivePreviewBundle\Application\Exception\InvalidPreview` | A preview asked for or described wrongly. |
| `Phil\LivePreviewBundle\Application\Exception\PreviewNotFound` | No such preview, or no right to it. |
| `Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge` | Too much input, or too long a page: 4 MiB at most. |
| `Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck` | The rules of `phil/accessibility-check`. |
| `Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck` | The presence and length of the title. |
| `Phil\LivePreviewBundle\Infrastructure\DependencyInjection\LivePreviewServices` | The names of the tags, and the services. |
| `Phil\LivePreviewBundle\Infrastructure\Http\FieldTree` | The input read as PHP reads a form. |
| `Phil\LivePreviewBundle\Infrastructure\Http\FrameController` | The empty document of the frame, and its policy. |
| `Phil\LivePreviewBundle\Infrastructure\Http\PreviewController` | The answer to the panel. |
| `Phil\LivePreviewBundle\Infrastructure\Http\Routes` | The names of the routes. |
| `Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess` | The right to edit, or to read, asked of the voters. |
| `Phil\LivePreviewBundle\Infrastructure\Twig\LivePreviewExtension` | The four Twig functions. |
| `Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel` | The panel. |

| Twig function | What it writes |
|---|---|
| `live_preview_panel(target, id, form)` | The panel of a content, or of a new one when `id` is `null`, for the form of this `id` attribute |
| `preview_field(name)` | The attribute that leads to a field |
| `preview_block(id, field = null)` | The attribute that leads to a block, and to its field |
| `is_live_preview()` | Whether a preview is being rendered |
