<!-- phil-dev source-sha256=57936df194ea6821abb43339665bb7a5ca302826992cefa3f5a22eaf091dfb7b -->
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

`Evasion` porte quatre réglages : les trois premiers sont activés par défaut, `spacedLetters` est éteint.
`Evasion::none()` les désactive tous.

| Réglage | Lit | Comme |
|---|---|---|
| `leetspeak` | `0` `1` `!` `3` `4` `@` `5` `$` `7` | `o` `i` `i` `e` `a` `a` `s` `s` `t` |
| `repeats` | une lettre répétée de suite | une seule suite de cette lettre |
| `lookalikes` | les lettres cyrilliques et grecques dessinées comme des lettres latines | la lettre latine |
| `spacedLetters` | trois lettres ou plus, une à la fois, séparées par des espaces ou des points | le mot qu'elles épellent |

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

### Les lettres espacées

```php
new WatchList($entries, $allowed, new Evasion(spacedLetters: true));
```

`f u c k`, `f.u.c.k` et `f. u. c. k` correspondent alors à une entrée `fuck`, et l'occurrence couvre toute la suite,
séparateurs compris. Les autres réglages s'appliquent aux lettres : `$ h ! 7` correspond à `shit`.

- Le mot est comparé en entier, comme tout autre : `c l a s s` ne correspond pas à `ass`. Là où le séparateur change,
  chaque côté est lu aussi comme un mot : `f u c k  y o u` correspond à `fuck`. De même pour ce qui reste sans un `a`, un
  `i`, un `o` ou un `y` à l'un des bouts : `a f u c k` correspond.
- Un mot permis reste permis quand il est épelé.
- Une suite sans aucune lettre, comme `4 5 5`, n'est jamais lue comme du leetspeak, et un saut de ligne termine une
  suite.
- Une expression n'est pas cherchée parmi les mots épelés.

Le réglage est éteint par défaut parce que des initiales se lisent de la même façon : avec une entrée `ass`, `A. S. S.`
correspond. Préférez l'action `hold` ou `flag` pour les entrées d'un site qui l'active. Son coût croît avec la longueur
du texte, si longues que soient les suites de lettres.

## Ce qui n'est pas déjoué

- **Les lettres séparées par d'autres signes** : `f-u-c-k` et `f_u_c_k` ne sont pas lus, même avec `spacedLetters` ; sans
  lui, `f u c k` est quatre mots, que surveille une expression `f u c k`.
- **Les mots collés à d'autres** : `fuckface` est un seul mot ; surveillez-le avec un joker, `fuck*`.
- **Le sens** : le scanner compare des lettres, pas des intentions. Il ne connaît pas les synonymes et ne distingue pas
  une insulte de sa discussion ; les entrées de rétention laissent ce jugement à une personne.
- **Les images et les liens** : seul le texte fourni est balayé.

Les expressions régulières sont comparées au texte tel que tapé et ne replient rien : une expression gère ses propres
variantes.
