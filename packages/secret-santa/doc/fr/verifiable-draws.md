<!-- phil-dev source-sha256=a36a14090a7617065117ecc977f5de5951e53e7c369b7e100431f77dcd72b7fc -->
# Tirages vérifiables

Un organisateur qui tire en secret pourrait tirer de nouveau jusqu'à ce que le résultat lui convienne. Un tirage à
germe permet à tous de vérifier ensuite que l'organisateur a tiré une seule fois, à partir d'un germe fixé avant le
tirage.

## Avant le tirage

```php
use Phil\SecretSanta\DrawSeed;

$seed = DrawSeed::generate();              // 32 bytes from the system's secure source
$store->keepSecret($exchangeId, $seed->hex());

$announcement = [
    'commitment' => $seed->commitment(),   // SHA-256 of the seed, safe to publish
    'participants' => $participantIds,
    'rules' => new JsonCodec()->encodeConstraints($rules),
];
```

L'organisateur publie l'engagement avec les participants et les règles : un germe fixé seul lui laisserait quand même
changer la liste jusqu'à ce que le tirage lui convienne.

## Le tirage

```php
$draw = new Drawer()->drawWithSeed($participantIds, $seed, $rules);
```

Les participants sont triés avant le tirage, et le germe alimente `Random\Engine\Xoshiro256StarStar`, dont PHP garde la
suite identique sur toutes les plateformes et versions : le même germe, les mêmes participants, les mêmes règles et la
même politique donnent le même tirage sur tous les serveurs.

## Après les cadeaux

Une fois les cadeaux donnés, l'organisateur révèle le germe. Chacun vérifie alors :

```php
$revealed = DrawSeed::fromHex($publishedSeed);

$revealed->matches($announcement['commitment']);   // the seed is the one committed to, compared in constant time
$again = new Drawer()->drawWithSeed($announcement['participants'], $revealed, $rules);
// $again holds the same gifts as the draw everybody received
```

## Garder le germe secret

Qui détient le germe avant la révélation peut calculer chaque cadeau. Stockez-le aussi secrètement que le tirage
lui-même, et ne le révélez que lorsque la surprise n'importe plus. `DrawSeed` marque ses octets
`#[SensitiveParameter]` et n'affiche que son engagement, si bien qu'une trace d'appels ou un `var_dump()` ne le montre
jamais.

Une réparation après le tirage — un retrait, une arrivée tardive — utilise son propre aléa et ne fait pas partie du
tirage à germe : la vérification ci-dessus vérifie le tirage d'origine, et l'application garde la liste des réparations
qu'elle a faites.
