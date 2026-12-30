<!-- phil-dev source-sha256=9d505e8bff21287eccbd15da0b63126a8d1a2979e4cb62fdd86b9dba0af51795 -->
# Détecter les doublons

## Fiches

Un `Record` est ce que le détecteur lit d'une entité : l'identifiant que l'application lui donne, de 1 à 255 octets
d'UTF-8 sans caractère de contrôle, et ses champs, chacun un texte UTF-8 ou null. Un nom de champ fait 1 à 64 lettres
ASCII, chiffres, `_`, `.` ou `-`, et commence par une lettre, pour que PHP n'en fasse jamais une clé entière.
L'application construit la fiche depuis son entité, avec les champs que ses règles nomment, déjà mis en forme : un
numéro de téléphone en E.164 par `phil/phone`, une adresse par `phil/address`, une date en `AAAA-MM-JJ`.

## Règles, niveaux et poids

Une `Rule` dit comment un champ pèse. Ses **normaliseurs** mettent les deux valeurs dans la forme qu'elle compare ; sa
**similarité** donne un nombre de 0 à 1 ; ses **niveaux**, de 2 à 8, du plus strict au plus lâche, découpent ce nombre en
degrés d'accord. Le dernier niveau commence à 0 et pèse un désaccord.

Un `Level` tient, à partir d'une similarité de `atLeast`, deux chances : `m`, que deux fiches d'une même chose
s'accordent à ce point, et `u`, que deux fiches de choses différentes le fassent. Son poids est de log2(m / u) bits. Un
niveau courant entre doublons et rare autrement pèse lourd ; un désaccord pèse d'ordinaire contre. Chaque bit double la
cote que les deux fiches soient la même chose.

```php
// A name: close enough, rather close, or not.
new Rule('name', new JaroWinkler(), [
    new Level(0.95, 0.90, 0.01),  // +6.5 bits
    new Level(0.85, 0.06, 0.05),  // +0.3 bits
    new Level(0.0, 0.04, 0.94),   // -4.6 bits
], [new Casefold(), new StripAccents()]);

// An e-mail address: the same, or not.
Rule::agreement('email', new Exact(), m: 0.9, u: 0.0001, normalizers: [new Casefold()]);
```

`Rule::agreement()` construit les deux niveaux d'un oui ou non : l'accord à partir de `atLeast`, 1 par défaut, avec m
et u, et le désaccord en dessous avec 1 - m et 1 - u.

Choisissez m d'après les doublons déjà trouvés — à quelle fréquence leurs adresses courriel sont les mêmes — et u
d'après la fréquence à laquelle deux fiches prises au hasard s'accordent : environ 1 / 50 pour un prénom, 1 / 100 000
pour une adresse courriel. Les poids restent lisibles : c'est ce que voit la personne qui tranche.

Un champ qui manque à une fiche ou aux deux ne pèse rien, ni pour ni contre : une adresse courriel absente n'est pas une
preuve. Une valeur qui n'est que de l'espace une fois normalisée compte comme absente.

## Similarités

| Similarité | Donne | Pour |
|---|---|---|
| `Exact` | 1 si les deux valeurs sont les mêmes, octet pour octet, sinon 0 | Identifiants, codes postaux, dates, adresses courriel |
| `Levenshtein` | 1 moins la distance d'édition, en caractères, sur la longueur la plus grande | Valeurs courtes aux fautes de frappe |
| `JaroWinkler` | Jaro, relevé par un préfixe commun de quatre caractères au plus au-dessus de 0,7 | Noms |
| `Trigram` | La part des suites de trois caractères en commun (Jaccard), avec marges | Valeurs plus longues : rues, titres |
| `TokenSet` | La part des mots en commun (Jaccard) | Noms d'organismes, titres dont les mots bougent |

Chacune compte des caractères, pas des octets, donne la même chose dans les deux sens et 1 pour une valeur avec
elle-même.

## Normaliseurs

| Normaliseur | Fait |
|---|---|
| `Casefold` | Minuscules, espaces rognés, chaque suite d'espaces réduite à un seul |
| `StripAccents` | Les marques combinantes retirées : « Hélène » devient « Helene » ; « ß » et « ø » restent |
| `DigitsOnly` | Les seuls chiffres ASCII : « +1 (514) 555-0199 » devient « 15145550199 » |

Ils s'appliquent dans l'ordre où la règle les donne.

## Verdicts

`Thresholds` fait du score un `Verdict` : à partir de `duplicate` (10 bits par défaut), `Duplicate` ; à partir de
`review` (4 bits), `Review` ; en dessous, `Distinct`. Aucun verdict ne fusionne quoi que ce soit.

```php
$comparison = $detector->compare($left, $right);

$comparison->score;            // the sum of the weights, in bits
$comparison->verdict;          // Verdict::Review
$comparison->fields;           // one FieldScore per rule: outcome, similarity, level, weight
$comparison->agreements();     // the fields for the match, the strongest first
$comparison->contradictions(); // the fields against it, the strongest first
$comparison->probability(0.001); // the chance of a duplicate, when 1 pair in 1 000 is one
```

Montrez les contradictions à côté d'un doublon proposé : deux personnes du même nom nées à dix ans d'écart, c'est ce
qu'une personne doit voir avant de fusionner.

## Candidats d'une fiche

Pendant qu'une fiche s'écrit, l'application cherche quelques fiches semblables — par `phil/search-bundle`, par SQL — et
demande :

```php
$candidates = $detector->candidatesFor($draft, $lookAlikes);
```

Il répond les doublons et les paires à revoir, du score le plus haut au plus bas, sans la fiche elle-même ni les paires
écartées.

## Balayages et blocage

Un balayage trouve les doublons d'un ensemble — après une importation, une fois la nuit :

```php
$result = $detector->scan($records);

$result->duplicates(); // the pairs from the duplicate threshold, the highest score first
$result->toReview();   // the pairs between both thresholds
$result->compared;     // the pairs compared
$result->oversized;    // the blocks left out, by key, with their size
$result->withheld;     // the sensitive fields its blocking keys could not read
$result->isComplete(); // whether every pair the blocking keys asked for was compared
```

Seules les fiches qui partagent une **clé de blocage** sont comparées, chaque paire une fois. `FieldValue` prend la
valeur normalisée d'un champ pour clé, `FieldPrefix` ses premiers caractères ; implémentez `BlockingKeyInterface` pour
une autre, comme un code phonétique. Plusieurs clés attrapent ce qu'une seule manque : une paire qui diffère par son
code postal peut partager les premières lettres de son nom. Sans clé, toutes les fiches sont dans un seul bloc.

Les bornes de `Limits` empêchent un balayage de tenir un worker : 100 000 fiches lues, 500 fiches dans un bloc,
200 000 paires comparées, 1 000 caractères dans une valeur. Un bloc plus gros que la borne est laissé de côté et nommé
dans `oversized` : sa clé est trop courante pour dire quoi que ce soit, choisissez-en une plus fine. Quand la borne sur
les paires arrête le balayage, `truncated` vaut vrai.

## Paires écartées

Quand une personne dit que deux fiches ne sont pas la même chose, l'application écarte la paire ; elle n'est plus
jamais proposée, quel que soit son score :

```php
$dismissedPairs->dismiss('42', '97');
$dismissedPairs->restore('42', '97'); // proposed again
$dismissedPairs->forget('97');        // every pair of a record merged or erased
```

`InMemoryDismissedPairs` les garde en mémoire ; une application les garde dans sa base de données en implémentant
`DismissedPairsInterface`.

## Champs sensibles

Une règle construite avec `sensitive: true` — une date de naissance, un numéro d'assurance maladie — n'est pas lue à
moins que l'appel dise que l'appelant le peut :

```php
$detector->compare($left, $right, sensitive: $user->mayReadBirthDates());
```

Non lue, son `FieldScore` dit `FieldOutcome::Sensitive` et ne pèse rien.

Un balayage prend le même argument, et ses clés de blocage le suivent aussi : sans la permission, chacune reçoit les
fiches sans leurs champs sensibles. Une clé sur une date de naissance ne regroupe alors personne, le balayage nomme le
champ dans `withheld` et n'est pas complet. `withheld` connaît les champs de `FieldValue` et de `FieldPrefix`, pas ceux
que lit une clé à vous. Gardez une clé de blocage sur un champ que tout le monde peut lire, sinon les paires que seul le
champ sensible rapproche sont manquées.

## Les événements, par exemple

Deux événements sont sans doute les mêmes quand ils ont lieu au même endroit, commencent à la même minute et ont des
titres proches :

```php
$detector = new DuplicateDetector([
    Rule::agreement('venue', new Exact(), 0.95, 0.01),
    Rule::agreement('start', new Exact(), 0.9, 0.001),  // 2026-12-04T19:30
    Rule::agreement('title', new Trigram(), 0.85, 0.02, atLeast: 0.6, normalizers: [new Casefold(), new StripAccents()]),
], new Thresholds(12.0, 6.0), [new FieldValue('start')]);
```
