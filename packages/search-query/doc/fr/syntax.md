<!-- phil-dev source-sha256=7ccc42e4044883712f187ad2bd61d5a3ce2acf90082f0e171ba5325dc17618b9 -->
# Syntaxe

Ce qu'une personne peut taper. Un document est trouvé quand il répond à tout ce qui est demandé, et à rien de ce qui est
exclu.

## Mots et phrases

| Tapé | Trouvé |
|---|---|
| `dice solo` | les documents qui ont les deux mots |
| `"solo game"` | la phrase exacte |
| `-kids` | les documents sans le mot |
| `-"solo game"` | les documents sans la phrase |

- Les guillemets `“ ”`, `„ “` et `« »`, que les téléphones et les traitements de texte mettent à la place des droits,
  s'emploient de la même façon.
- Un accent tapé en un ou en deux points de code est le même : certains claviers, et les noms de fichiers de macOS,
  écrivent « é » en deux. Un accent oublié donne une autre lettre : `des` ne demande pas `dés`.
- Entre guillemets, `\"` est un guillemet et `\\` une barre oblique inverse.
- Un trait d'union n'exclut qu'au début d'un mot : `role-playing` est un seul mot.
- Ce qui touche une partie exclue, sans espace, est exclu aussi : `-"solo"game` ne demande ni l'une ni l'autre partie.
- Après un filtre exclu, une virgule et une espace continuent d'exclure : `-tag:dice, solo` exclut aussi le mot `solo`.
  Un filtre ou une étiquette après la virgule est demandé, et `tag:dice, solo` demande le mot.
- Les virgules, les points-virgules, les points d'interrogation, les points d'exclamation et les points de suspension
  à la fin d'un mot sont laissés de côté, comme la ponctuation seule. `C++` et `#dnd` sont gardés entiers.

## Filtres

Un filtre est le nom d'un champ, un deux-points et une valeur, sans espace.

| Tapé | Trouvé |
|---|---|
| `tag:dice` | les documents qui ont cette valeur |
| `tag:dice tag:solo` | qui ont les deux : toutes |
| `tag:dice,solo` | qui ont l'une ou l'autre : au moins une |
| `-tag:dice,solo` | qui n'ont ni l'une ni l'autre : aucune |
| `tag:"board games"` | une valeur avec une espace, une virgule ou un deux-points se met entre guillemets |

Seuls les champs qu'une application déclare sont des filtres. Tout autre nom est un mot, deux-points compris. Quand il
est à une ou deux lettres d'un champ, une remarque suggère ce champ, pour les cinq
premiers noms inconnus.

### Valeurs selon la sorte de champ

| Sorte | Tapé | Lu |
|---|---|---|
| Texte | `tag:dice` | le texte, avec sa casse |
| Choix | `type:Page` | une des valeurs déclarées, peu importe la casse |
| Oui ou non | `solo:yes`, `solo:no` | aussi `true`, `on`, `1`, `oui`, `vrai`, `false`, `off`, `0`, `non`, `faux` |
| Nombre | `price:5`, `price:>5`, `price:5..10`, `price:5..` | un intervalle ; décimales après un point, six au plus |
| Date | `date:2026-12-24`, `date:2026-12`, `date:2026` | les jours de la période |
| Chemin | `in:guides/setup` | l'emplacement, et ce qui est dessous |

La virgule sépare toujours des valeurs : `price:5,50` demande 5 ou 50, et cinq et demi s'écrit `price:5.5`.

Les dates prennent les mêmes comparaisons que les nombres, sur des périodes entières : `date:>2026` commence le
1er janvier 2027, et `date:<=2026-03` finit le 31 mars. `today`, `yesterday` et `tomorrow` sont aussi des dates, comme
`aujourd'hui`, `hier` et `demain`.

Un champ oui ou non a une seule valeur, comme une option telle que `sort:date`, qui est donnée une fois et jamais
exclue.

## Étiquettes

Quand une application les allume, les étiquettes vont entre crochets. Leurs noms sont libres.

| Tapé | Trouvé |
|---|---|
| `[draft]` | les documents qui ont cette étiquette |
| `[status=ready]`, `[status!=ready]` | sa valeur est celle-ci, ou une autre |
| `[level>5]`, `[level<=5]` | sa valeur, comparée comme un nombre |
| `[author~phil]` | sa valeur contient ce texte |
| `[=ready]` | les documents dont une étiquette a cette valeur |
| `-[draft]` | les documents qui ne l'ont pas |

## Erreurs

| Tapé | Lu |
|---|---|
| `"solo type:page` | le guillemet jamais fermé est ignoré : le mot `solo` et le filtre `type:page` |
| `tag:« solo` | le guillemet jamais fermé est ignoré, avec l'espace qui le suit : le filtre `tag:solo` |
| `type:pge dice` | le filtre est laissé de côté : le mot `dice` |
| `type:page,pge` | la valeur est laissée de côté : `type:page` |
| `type: page` | le filtre n'a pas de valeur : le mot `page` |

Chacune est signalée avec sa place. Un texte au-delà d'une limite est lu jusqu'à elle ; la ponctuation
seule après le dernier mot ne compte pas.
