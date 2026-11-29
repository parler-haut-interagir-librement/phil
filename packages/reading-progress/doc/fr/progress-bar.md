<!-- phil-dev source-sha256=61a9aebcfb668192bf3d4e13d01a1b1e25147d5cd58e84d0b8265db2536bdb79 -->
# Barre de progression

Une barre de lecture qui se remplit au défilement de la page n'a pas besoin de JavaScript : une animation pilotée par le
défilement la déplace, et le navigateur l'exécute hors du fil principal. Le paquet ne fournit aucune feuille de style ;
une application copie cette recette dans la sienne.

```html
<div class="reading-progress" aria-hidden="true"></div>
```

```css
.reading-progress {
    position: fixed;
    inset-block-start: 0;
    inset-inline: 0;
    block-size: 0.25rem;
    background: currentColor;
    transform: scaleX(0);
    transform-origin: left center;
    animation: reading-progress linear both;
    animation-timeline: scroll(root block);
}

.reading-progress:dir(rtl) {
    transform-origin: right center;
}

@keyframes reading-progress {
    to {
        transform: scaleX(1);
    }
}

@supports not (animation-timeline: scroll()) {
    .reading-progress {
        display: none;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reading-progress {
        display: none;
    }
}
```

- La barre est décorative : `aria-hidden="true"` la garde hors des technologies d'assistance, qui lisent plutôt le
  pourcentage en mots.
- Un navigateur sans animations pilotées par le défilement n'affiche aucune barre plutôt qu'une barre bloquée à 0.
- Un lecteur qui demande de réduire les animations ne voit aucune barre, comme pour toute autre animation liée au
  défilement ; une application dont le propre réglage force la réduction des animations, comme un attribut
  `data-motion="reduce"`, la cache aussi sous ce réglage.
- La barre suit le défilement de la page, pas la progression stockée : elle montre où est le lecteur, pas jusqu'où il
  est allé.

## Le pourcentage en mots

Là où la page montre jusqu'où le lecteur est allé, comme dans une liste de chapitres, elle écrit le pourcentage stocké
en mots, avec un élément `<progress>` quand une barre aide :

```html
<p>
    <progress max="100" value="64" aria-labelledby="chapter-3-read"></progress>
    <span id="chapter-3-read">64 % read</span>
</p>
```

La valeur est `Progress::$furthestPercent` ; les mots sont traduits par l'application.
