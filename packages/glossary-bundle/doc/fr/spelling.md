<!-- phil-dev source-sha256=d665bf16db8aa896ea97afa9da041be572c3d6957bcede0425e077fabd167ff0 -->
# Graphies à corriger

Un terme liste les graphies qu'une rédaction devrait éviter — `BANQ` pour `BAnQ`. Un brouillon reçoit des
propositions, la rédaction en accepte certaines, et elles sont appliquées :

```php
$scope = $glossary->scope('fr');
$suggestions = $glossary->suggestSpellings($draftHtml, $scope);

foreach ($suggestions as $suggestion) {
    // $suggestion->offset    where it starts, in bytes of the HTML
    // $suggestion->found     what is written there, as "BANQ"
    // $suggestion->preferred the spelling the glossary keeps, as "BAnQ"
    // $suggestion->slug      the slug of its term
}

$html = $glossary->applySpellings($draftHtml, $accepted);
```

## Ce qui est lu

- Une graphie à corriger se compare **telle qu'écrite**, casse comprise : `BANQ` est proposé à la correction, `BAnQ`
  ne l'est pas. Elle est trouvée en mot entier, à travers les mêmes formes du texte HTML que la [liaison](linking.md).
- **Les citations gardent la graphie de leur source** : le contenu de `blockquote`, `q` et `cite` n'est jamais lu, ni
  le code (`code`, `pre`, `kbd`, `samp`, `var`), les contrôles de formulaire, `svg`, `math`, `template`, les éléments
  de texte brut, ou un élément marqué `data-glossary="off"` ; `spelling.skip` ajoute des éléments de l'application.
  Les liens et les titres sont lus.
- Un texte plus long que `linking.max_length`, ou qui n'est pas de l'UTF-8 valide, ne reçoit aucune proposition.

## Appliquer

`applySpellings()` applique les propositions acceptées de la fin du texte vers son début, en écrivant la graphie
retenue échappée pour le HTML. Une proposition dont le texte n'est plus à sa position — le brouillon a changé depuis
la vérification —, ou qui chevauche une proposition déjà appliquée, est laissée de côté.
