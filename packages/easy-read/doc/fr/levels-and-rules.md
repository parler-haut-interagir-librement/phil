<!-- phil-dev source-sha256=111ad56ccac01081026617d97a37c6328338eb8c4929b321530630885d591596 -->
# Niveaux et règles

## Deux niveaux

| Niveau | Selon | Pour | Validé par |
|---|---|---|---|
| `Level::PlainLanguage` | ISO 24495-1:2023, CAN-ASC-3.1:2025 | Le grand public : des lecteurs qui trouvent, comprennent et utilisent le texte du premier coup | Un réviseur |
| `Level::EasyRead` | Les règles européennes du facile à lire d'Inclusion Europe | Des lecteurs qui ont une déficience intellectuelle ou des difficultés d'apprentissage | Un réviseur et des lecteurs à qui le texte s'adresse |

Les deux restent à part : un texte en langage clair n'est pas un texte facile à lire, et seule une version en facile à
lire validée par ses lecteurs peut porter le logo du facile à lire, comme l'exigent les règles d'Inclusion Europe
(`Version::mayCarryEasyReadLogo()`). Un contenu a au plus une version validée par niveau et par langue.

## Le public

Chaque version nomme son `Audience` : une description de ses lecteurs, comme « parents d'un nouvel élève » ou « adultes
qui apprennent le français », et de 1 à 20 obstacles entre eux et la source, comme « phrases longues », « termes
juridiques » ou « le français n'est pas leur langue première ». CAN-ASC-3.1 et ISO 24495-1 partent tous deux de là,
avant d'écrire un mot ; les relecteurs lisent le texte en regard de ce public.

## Les règles

Le vérificateur fait tourner des règles mesurables, chacune pointant une phrase ou un paragraphe, à la manière d'un
correcteur de style comme Vale. Aucun indice de lisibilité unique ne décide : les formules faites pour l'anglais, comme
celle de Flesch, ne valent pas pour le français, et savoir si les lecteurs comprennent leur revient. Les règles lisent
la langue de la version, `fr` de `fr-CA`.

| Règle | Trouve | Langage clair | Facile à lire | Langues |
|---|---|---|---|---|
| `sentence-length` | Les phrases plus longues que la limite, en mots | 25 | 15 | Toutes |
| `paragraph-length` | Les paragraphes plus longs que la limite, en phrases ou en lignes | 6 | 5 | Toutes |
| `long-words` | Les mots dont une suite de lettres dépasse la limite, chacun une fois | 15 | 12 | Toutes |
| `passive-voice`, hors des règles par défaut | Une forme d'« être » ou de « to be » suivie d'un participe | Oui | Oui | Français, anglais |
| `capitals` | Les mots en majuscules, chacun une fois | Sigles jamais expliqués | Tous | Toutes |
| `numbers-as-words` | Les nombres écrits en lettres, comme « trois » ou « three » | Non | Oui | Français, anglais |
| `special-characters` | Le point-virgule, `&`, `%`, `§`, `#`, `*`, les points de suspension et les crochets ou parenthèses | Non | Oui | Toutes |

Comment le texte est lu :

- Les **paragraphes** sont séparés par une ligne vide. **Chaque ligne** d'un paragraphe est lue à part, puisqu'un texte
  facile à lire met une idée, ou un élément d'une liste, par ligne.
- Une **phrase** finit par « . », « ! », « ? » ou « … », un guillemet ou une parenthèse fermante permis après, avant
  une espace. Une abréviation comme « M. » finit aussi une phrase, ce qui penche vers des phrases plus courtes.
- Un **mot** est une suite de lettres et de chiffres avec les apostrophes et les traits d'union qu'elle contient :
  « l'école » et « c'est-à-dire » sont un mot chacun. Un mot long se mesure par sa plus longue suite de lettres :
  « l'administration » en compte 14.
- Un sigle est **expliqué** en langage clair quand le texte le place quelque part à côté d'une parenthèse, comme dans
  « Agence du revenu du Canada (ARC) » ou « ARC (Agence du revenu du Canada) ». Le facile à lire trouve tous les mots en
  majuscules, expliqués ou non.
- La **voix passive** est une heuristique sur la forme des mots : les verbes de mouvement qui prennent « être » (« il
  est parti ») et les adjectifs qui finissent comme un participe sont trouvés aussi, et une justification les garde. Des
  mots courants qui ont seulement l'air d'un participe, comme « ici », « petit », « open » ou « often », sont laissés de
  côté. Elle reste hors des règles par défaut pour cette raison : une application qui la veut ajoute
  `Rule\PassiveVoice` à sa propre liste.
- Les **nombres en lettres** laissent de côté « un », « une » et « one », qui sont aussi des articles et des pronoms,
  et « neuf », qui veut aussi dire « nouveau ». Une partie d'un nombre composé compte, comme dans « vingt-deux ».

## Le rapport

`Checker::check()` et `EasyRead::check()` donnent un `Report` :

- `findings` : chaque `Finding` avec sa règle, son paragraphe et sa phrase comptés à partir de 1 (la phrase 0 pour un
  paragraphe entier), un extrait d'au plus 80 caractères et, pour une règle qui mesure, la mesure et la limite
  dépassée ;
- `rules()`, les règles qui ont trouvé quelque chose, dans l'ordre ; `findingsOf()`, ce qu'a trouvé une règle ;
  `isClean()` ;
- `paragraphs`, `sentences`, `words` et `meanSentenceLength()`, des mesures pour la personne qui écrit, jamais des
  critères ;
- `truncated`, vrai quand le texte a donné plus de 1 000 constats : le reste n'est pas gardé.

## Changer les règles

`Checker` prend la liste des règles à faire tourner, dans l'ordre. Passez les règles par défaut avec d'autres limites,
laissez-en une de côté, ajoutez `Rule\PassiveVoice`, ou ajoutez une règle du style maison qui implémente
`Contract\RuleInterface` :

```php
use Phil\EasyRead\Checker;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\Limits;
use Phil\EasyRead\Rule\SentenceLength;

$checker = new Checker([
    new SentenceLength(new Limits(20, 12)),
    new Capitals(),
    $houseStyle,
]);
```

L'identifiant d'une règle compte de 1 à 40 lettres minuscules, chiffres ou `-`, unique parmi les règles du
vérificateur ; les constats le portent, et une justification le nomme.
