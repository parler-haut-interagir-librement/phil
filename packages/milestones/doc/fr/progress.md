<!-- phil-dev source-sha256=65dfa2e7687efb816f4b9deb7d6501fdf2becea5bcc37d78e17c5c6db9ef5c82 -->
# Progression

`Goal::progress($value, $unlocks)` donne un `Progress` : où en est le but avec son compteur à une valeur. Il ne change
rien ; la page d'un but en construit un par requête.

| Méthode | Donne |
|---|---|
| `reached()` | Les jalons dont le compteur atteint le seuil, débloqués ou non |
| `unlocked()` | Les jalons débloqués, dans l'ordre du but |
| `awaitingApproval()` | Les jalons par administration atteints et encore verrouillés, pour la page des administrateurs |
| `visible()` | Ce que voit le public : les jalons publiés, et les jalons cachés une fois débloqués |
| `next()` | Le premier jalon publié que le compteur n'a pas atteint et qui est encore verrouillé, ou null |
| `remaining()` | Ce qu'il manque encore au compteur pour atteindre `next()`, ou null |
| `percentToNext()` | La distance du compteur à `next()`, de 0 à 99, ou null |
| `rewards()` | Les jalons débloqués dont la récompense tient maintenant |
| `isComplete()` | Si chaque jalon du but est débloqué |

Les déblocages d'identifiants que le but ne porte pas, comme après le retrait d'un jalon, sont ignorés.

## La page d'un but

```php
$progress = $goal->progress($total, Unlocks::fromString($row->unlocks));

foreach ($progress->visible() as $milestone) {
    $unlocked = $progress->unlocks->isUnlocked($milestone->id);
    // render the milestone's title from the application's storage, marked unlocked or not
}

if (null !== $next = $progress->next()) {
    // "{remaining} to go", and a progress bar at {percent} %
    $remaining = $progress->remaining();
    $percent = $progress->percentToNext();
}
```

Une barre de progression est un élément `<progress>`, ou un élément avec `role="progressbar"` et ses `aria-valuenow`,
`aria-valuemin` et `aria-valuemax`, accompagné d'un texte qui dit la même chose, afin que la progression se lise sans la
barre.
