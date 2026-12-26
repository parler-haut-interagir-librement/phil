<!-- phil-dev source-sha256=3b9a0e683683ab09f8d1a2f3c48d9596607fc1db1095b450c4077cef75127937 -->
# Stockage

## Colonnes d'une entrée

Une entrée correspond à six colonnes, toutes des valeurs aptes à une base de données :

| Colonne | Type | Valeurs |
|---|---|---|
| `id` | texte | 1 à 128 lettres ASCII, chiffres, `_`, `.`, `:` ou `-`, commençant par une lettre ou un chiffre |
| `pattern` | texte | 1 à 200 caractères pour des mots, 1 à 500 octets pour une expression régulière |
| `kind` | texte | `words` ou `regex` (`PatternKind`) |
| `action` | texte | `block`, `hold`, `flag`, `censor`, `replace`, `link` ou `tag` (`Action`) |
| `argument` | texte, nullable | le remplacement, l'adresse ou l'étiquette, selon l'action |
| `case_sensitive` | booléen | faux par défaut |

Les mots permis sont une liste de motifs de mots, et les réglages d'évasion quatre booléens. Une liste compte jusqu'à
10 000 entrées et 10 000 mots permis.

## Le codec JSON

`JsonCodec` encode toute une liste (entrées, mots permis, réglages d'évasion) en un objet JSON versionné, pour une
colonne de réglages, un fichier ou une exportation d'un site vers un autre :

```json
{"v":1,"evasion":{"leetspeak":true,"repeats":true,"lookalikes":true},"allowed":["scunthorpe"],
 "entries":[{"id":"12","pattern":"fuck","kind":"words","action":"block","argument":null,"caseSensitive":false}]}
```

`"spacedLetters":true` s'ajoute aux réglages d'évasion quand ce réglage est activé, et est omis sinon.

```php
use Phil\WatchedWords\JsonCodec;

$codec = new JsonCodec();
$settings->watchList = $codec->encode($list);
$list = $codec->decode($settings->watchList);
```

L'encodage écrit chaque champ, valeurs par défaut comprises, de sorte qu'une liste stockée se lit pareil après une mise
à niveau. Le décodage refuse tout sauf une liste de la version 1 : un champ manquant ou inconnu, un champ du mauvais
type, une entrée que la bibliothèque refuserait, du JSON imbriqué plus profondément qu'une liste. Il lit au plus 4 Mo
par défaut (`new JsonCodec($maxBytes)` accepte de 64 octets à 64 Mo) et lance `Exception\InvalidEncoding`, dont
l'exception précédente dit ce qui n'allait pas.

## Garder un scanner compilé

Compiler une liste de mille entrées prend quelques millisecondes. Dans un *worker* à longue durée de vie, gardez le
`Scanner` dans un service et reconstruisez-le quand la liste change : sur un événement qu'envoie la page de réglages,
ou en comparant un numéro de version stocké avec la liste. Sous PHP-FPM, le construire à chaque requête coûte ces
quelques millisecondes ; mettez la liste encodée en cache, et construisez le scanner à partir d'elle.
