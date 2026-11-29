<!-- phil-dev source-sha256=0d698f9aa3db91e16626642cd8c1917f6554df92173301855645f5dd4a8f3e6a -->
# Évasion

Avant de comparer une entrée de mots, le scanner replie de la même façon chaque mot du texte et du motif, de sorte
qu'un motif écrit simplement attrape les graphies que les gens emploient pour échapper à un filtre.

## Toujours repliés

- **La casse**, par le repliement de casse d'Unicode : `Straße` se lit `strasse`.
- **Les formes de compatibilité** : les lettres pleine chasse `Ｆｕｃｋ`, les lettres mathématiques `𝐟𝐮𝐜𝐤` et les
  ligatures comme `ﬁ` se lisent comme des lettres simples.
- **Les accents et les marques combinantes** : `fück` se lit `fuck`.
- **Les caractères de format invisibles** : une espace de largeur nulle ou un trait d'union conditionnel à l'intérieur
  d'un mot est écarté, de sorte que `f​uck` se lit `fuck`.

## Réglages

`Evasion` porte trois réglages, tous activés par défaut ; `Evasion::none()` les désactive.

| Réglage | Lit | Comme |
|---|---|---|
| `leetspeak` | `0` `1` `!` `3` `4` `@` `5` `$` `7` | `o` `i` `i` `e` `a` `a` `s` `s` `t` |
| `repeats` | une lettre répétée de suite | une seule suite de cette lettre |
| `lookalikes` | les lettres cyrilliques et grecques dessinées comme des lettres latines | la lettre latine |

Avec `repeats`, chaque lettre d'un motif exige au moins autant de copies de suite que le motif en compte : `fuck`
correspond à `fuuuuck`, et `cool` correspond à `cooool` mais pas à `col`. Avec un joker entre deux copies d'une même
lettre, une suite de cette lettre est lue comme une seule unité : `s*s` exige deux suites distinctes de `s`.

```php
use Phil\WatchedWords\Evasion;

new WatchList($entries, $allowed, new Evasion(leetspeak: true, repeats: true, lookalikes: false));
```

Désactivez `lookalikes` sur un site qui écrit en cyrillique ou en grec et qui surveille rarement des mots de ces
écritures avec des motifs latins : le repliement s'applique au texte et aux motifs de la même façon, de sorte qu'un
motif russe correspond toujours à un texte russe dans les deux cas, mais qu'un motif latin pourrait alors correspondre
à un mot russe dessiné pareil.

## Ce qui n'est pas déjoué

- **Les lettres espacées ou pointées** : `f u c k` et `f.u.c.k` sont quatre mots. Surveillez-les avec une expression,
  `f u c k`, ou une expression régulière.
- **Les mots collés à d'autres** : `fuckface` est un seul mot ; surveillez-le avec un joker, `fuck*`.
- **Le sens** : le scanner compare des lettres, pas des intentions. Il ne connaît pas les synonymes et ne distingue pas
  une insulte de sa discussion ; les entrées de rétention laissent ce jugement à une personne.
- **Les images et les liens** : seul le texte fourni est balayé.

Les expressions régulières sont comparées au texte tel que tapé et ne replient rien : une expression gère ses propres
variantes.
