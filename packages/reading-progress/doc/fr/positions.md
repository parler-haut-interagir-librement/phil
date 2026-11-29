<!-- phil-dev source-sha256=f90fa3b749d969030d2c27c13c99f39a267a3730659b0006542cb027da76882c -->
# Documents et positions

## Documents et blocs

Un `Document` est un identifiant et ses `Block` dans l'ordre de lecture. Un bloc est un identifiant et un texte ; son
`length` est son nombre de caractères, en points de code Unicode. La bibliothèque ne garde rien entre les requêtes :
l'application construit le document à partir de son contenu chaque fois.

| Borne | Valeur |
|---|---|
| Un identifiant de document, de bloc ou de lecteur | 1 à 128 lettres, chiffres, `_`, `.`, `:` ou `-`, ne commençant pas par `.`, `:` ou `-` (`Document::ID_PATTERN`) |
| Blocs d'un document | 1 à 20 000 (`Document::MAX_BLOCKS`), identifiants tous différents |
| Caractères d'un document, tous blocs ensemble | au plus 4 000 000 (`Document::MAX_LENGTH`) |
| Octets du texte d'un bloc | au plus 16 000 000 (`Block::MAX_BYTES`), UTF-8 valide |

Un document hors de ces bornes lance `InvalidDocument`.

## Positions

Une `Position` est l'endroit où se trouve un lecteur : l'identifiant du bloc, le décalage dans le texte du bloc en
caractères, et une citation d'au plus 64 caractères du texte à partir de ce décalage (`Position::MAX_QUOTE_LENGTH`).

`Document::positionAt($blockId, $offset)` construit la position que la page rapporte, avec une citation de 32 caractères
prise dans le document lui-même (`Document::QUOTE_LENGTH`) : le serveur se fie plus à son propre texte qu'à une citation
qu'un navigateur envoie. Elle lance `InvalidPosition` pour un bloc que le document ne contient pas ou un décalage hors
du texte du bloc.

Ce que la page rapporte est son choix : le premier bloc en vue au décalage 0 suffit pour la plupart des pages ; une page
qui connaît le caractère en haut de l'écran envoie aussi son décalage. Un navigateur compte les décalages en unités de
code UTF-16, la bibliothèque en points de code : les deux diffèrent seulement pour les caractères hors du plan
multilingue de base, comme les émojis, et la citation corrige la différence une fois la position retrouvée.

## Le pourcentage lu

`Document::percentAt($position)` donne l'avancement d'une position dans le document, en pourcentages entiers arrondis
vers le bas. Chaque bloc pèse son nombre de caractères plus un, de sorte qu'une figure sans légende compte quand même
pour une étape : le premier caractère du document est près de 0 %, et seule la fin du dernier bloc est à 100 %. Un
décalage au-delà du texte de son bloc compte comme la fin du bloc.

## Le temps restant

`Document::charactersAfter($position)` donne les caractères de la position à la fin du document, et
`Document::minutesLeft($position, $charactersPerMinute)` les minutes entières qu'ils demandent à la vitesse du lecteur,
arrondies vers le haut : 0 seulement à la fin. La vitesse va de 1 à 100 000 caractères par minute et vaut 1 000 par
défaut, à peu près le rythme d'un adulte qui lit de la prose en anglais ou en français ; une page laisse le lecteur
régler la sienne.

## Retrouver une position

Une fois le texte modifié, une position stockée peut ne plus désigner les mêmes mots. `Document::locate($position)` la
retrouve et renvoie une `Location` : la position où reprendre, ou aucune, et un `Anchoring`.

| Anchoring | Quand |
|---|---|
| `Exact` | Le bloc contient la citation au décalage stocké, ou la position n'a pas de citation et son décalage tient encore dans le bloc |
| `Moved` | Le bloc contient la citation ailleurs : l'occurrence la plus proche du décalage stocké, la plus tôt en cas d'égalité ; ou le bloc a disparu et un autre bloc contient la citation : le premier dans l'ordre de lecture |
| `Clamped` | Le bloc reste mais ne contient plus la citation, ou est maintenant plus court : le décalage est gardé dans son texte, avec une nouvelle citation à partir de là |
| `Lost` | Ni le bloc ni la citation ne restent : `Location::$position` est nul et `isLost()` est vrai |

```php
$location = $document->locate($stored);

if (!$location->isLost()) {
    // scroll to $location->position->blockId, then to its offset
}
```

Chaque recherche lit le texte d'un bloc, ou de tous les blocs quand le bloc a disparu : son coût croît avec la longueur
du document, dans les bornes ci-dessus.
