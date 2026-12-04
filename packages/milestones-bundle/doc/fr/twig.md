<!-- phil-dev source-sha256=e8d207a9e19ebf88d855efa800f4760f8071b5d8652483dbebc3f4196d62678b -->
# Twig

Quand TwigBundle est installé, le bundle enregistre trois fonctions :

| Fonction | Donne |
|---|---|
| `milestones_goal(goalId)` | Le `GoalDefinition` : l'objectif de `phil/milestones`, son début, et `label(milestoneId)`. |
| `milestones_progress(goalId)` | Le `Progress` de l'objectif, tel que `Milestones::progress()` le donne. |
| `milestones_bar(goalId, context = {})` | Le gabarit `@PhilMilestones/progress.html.twig`, rendu. |

```twig
{{ milestones_bar('pledges', {title: 'Our campaign', texts: {next: 'Next stretch goal', reached: 'Unlocked'}}) }}

{% set progress = milestones_progress('pledges') %}
<p>{{ progress.value }} raised, {{ progress.remaining ?? 0 }} to go.</p>
```

## La barre de progression

Le gabarit affiche une section titrée par `title` (l'identifiant de l'objectif par défaut), un élément `<progress>`
vers le prochain palier publié avec son `<label>`, puis la liste des paliers affichés : les publiés, et les cachés une
fois débloqués, chaque palier débloqué marqué `data-unlocked`. Quand aucun palier publié ne reste à atteindre, une
phrase le dit à la place de la barre.

| Variable | Défaut | Sens |
|---|---|---|
| `title` | l'identifiant de l'objectif | Le titre. |
| `texts.next` | `Next milestone` | Les mots avant le libellé du prochain palier. |
| `texts.reached` | `Unlocked` | Les mots à côté d'un palier débloqué. |
| `texts.complete` | `Every published milestone is reached` | La phrase quand aucun palier publié ne reste. |

Les classes (`milestones`, `milestones-title`, `milestones-next`, `milestones-count`, `milestones-list`,
`milestones-item`, `milestones-label`, `milestones-threshold`, `milestones-reached`, `milestones-complete`) ne portent
aucun style à elles. Surchargez le gabarit comme tout gabarit de bundle, dans
`templates/bundles/PhilMilestonesBundle/progress.html.twig`, pour le traduire ou lui donner une autre forme.
