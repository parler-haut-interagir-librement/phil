<!-- phil-dev source-sha256=864722258b6e440d3c4dcfa4f6b1c6d159f7596f471ea99459420a2bc7f08da0 -->
# Mémoire de traduction

`Memory\TranslationMemory` propose ce qui a déjà été traduit pour une nouvelle source.

```php
$memory = new TranslationMemory($store, minimum: 0.7, limit: 5, shortlist: 50);

foreach ($memory->lookup('The quick brown fox!', LanguageTag::of('en'), LanguageTag::of('fr')) as $match) {
    printf("%s %d%% %s\n", $match->kind->value, $match->percent(), $match->unit->target);
}
// fuzzy 95% Le renard brun rapide
```

## Correspondances

| Sorte | Trouvée par | Score |
|---|---|---|
| `exact` | La même empreinte de source : le même texte, aux espaces près | 1, moins la pénalité |
| `fuzzy` | Un texte brut proche | Du minimum à 0,99, moins la pénalité |

Une correspondance approximative est trouvée en trois étapes :

1. **Longueurs.** Le score de deux textes est `1 - distance / length of the longer` : un texte de `n` caractères ne
   peut donc atteindre le minimum `m` que contre des textes de `⌈n·m⌉` à `⌊n/m⌋` caractères. Le stockage ne donne que
   ceux-là.
2. **Trigrammes.** Les candidats sont triés par le coefficient de Dice de leurs trigrammes de caractères (lus en
   minuscules, bordés d'une espace), et les `shortlist` meilleurs sont conservés.
3. **Levenshtein.** Chacun reçoit un score selon la distance de Levenshtein entre les points de code des deux textes
   bruts. Quand les deux textes contiennent au plus 256 caractères différents (presque toujours), chaque caractère est
   écrit sur un octet et la fonction `levenshtein()` de PHP compte les modifications. Sinon, la table est calculée dans
   une bande aussi large que la distance que permet le minimum, et abandonnée dès qu'une ligne entière la dépasse.

Les mêmes mots avec d'autres balises obtiennent 0,99. Les correspondances viennent
de la meilleure à la moins bonne, une par texte cible (la meilleure), et au plus `limit`. Un minimum de 1 ne garde que
les correspondances exactes. `MemoryMatch::percent()` donne le score en pourcentage entier arrondi vers le bas, comme
l'affichent les outils de traduction.

Une variante régionale lit aussi les unités de son parent : une recherche pour `fr-CA` donne les unités `fr-CA` et `fr`,
une unité `fr-CA` avant une unité `fr` de même score. Le cinquième argument de la mémoire, `Variants`, nomme les
variantes (`fr-CA` et `en-CA` par défaut, `Variants::none()` pour aucune). Voir [Variantes régionales](variants.md).

### Le même contexte d'abord

Un texte court se traduit souvent d'une façon dans un menu et d'une autre dans une adresse. Nommez l'endroit, quand la
mémoire apprend et quand elle est interrogée :

```php
$memory->learn($segment, $english, $french, origin: 'page:42', context: 'menu:label');

$matches = $memory->lookup('Home', $english, $french, context: 'menu:label');
$matches[0]->sameContext;   // true: this translation was written for a menu label
```

Les correspondances exactes de ce contexte viennent avant toute autre, quel que soit leur score ; entre des
correspondances approximatives, le contexte ne fait que départager une égalité. Le nom est à vous : le type d'un bloc et
son champ conviennent à un texte répété d'une page à l'autre, la clé d'un segment à un texte recherché là où il était.

### Les traductions moins sûres

Le score perd une pénalité quand la traduction vient d'une source moins sûre, pour qu'une correspondance exacte que
personne n'a vérifiée ne s'affiche pas à 100 % :

| `MemoryUnit::$reliability` | Donnée par | Pénalité par défaut |
|---|---|---|
| `Reviewed` | `learn()`, pour un segment révisé | 0 |
| `Unreviewed` | `learn()`, pour un segment traduit | 0,05 |
| `Imported` | `TmxReader`, sauf indication contraire | 0,1 |
| `null` | Une unité dont la fiabilité est inconnue | 0 |

```php
$memory = new TranslationMemory($store, penalties: new Penalties(unreviewed: 0.02, imported: 0.2));
```

`Penalties::none()` note toutes les sources de la même façon. `MemoryMatch::$penalty` contient ce que le score a perdu,
et `$kind` reste `exact` pour une même source. Le minimum s'applique avant la pénalité : une pénalité abaisse une
correspondance, elle n'en cache jamais une.

`Similarity` est public : `distance()`, `score()`, `trigrams()` et `dice()` servent à toute comparaison de textes.

## Unités et stockages

Une `MemoryUnit` associe une source dans une langue à sa cible dans une autre, et dit d'où elle vient (un document, un
fichier) dans `origin`, l'endroit pour lequel elle a été écrite dans `context`, et si elle a été vérifiée dans
`reliability`. Les deux textes sont en HTML en ligne et doivent contenir des mots. L'unité connaît l'empreinte
de sa source, son texte brut et sa longueur en caractères.

Un `MemoryStore` répond à deux questions (`exact()`, les unités d'une paire de langues et d'une empreinte, et
`candidates()`, celles dont la source brute a une longueur comprise entre deux bornes) et conserve les unités avec
`add()`. Une unité de mêmes langues, de même empreinte et de même contexte remplace la précédente : la traduction la
plus récente l'emporte. `InMemoryStore` les garde dans un tableau ; il est dénombrable. Le stockage d'une application
sur sa base de données indexe la paire de langues avec l'empreinte, et avec la longueur. Il garde le contexte dans la
clé d'une unité, et sa fiabilité ; un stockage qui ne garde ni l'un ni l'autre fonctionne quand même, sans
correspondance du même contexte ni pénalité.

## Apprendre

```php
$memory->learn($segment, LanguageTag::of('en'), LanguageTag::of('fr'), origin: 'page:42');
```

Un segment est conservé quand il est traduit ou révisé et que sa source et sa cible contiennent toutes deux des mots ;
`learn()` dit s'il l'a été.
