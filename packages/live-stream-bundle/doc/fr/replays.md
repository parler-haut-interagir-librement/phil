<!-- phil-dev source-sha256=53df37ca9f0f4af1c38adae97199411ea9ba553a2d9a7273d00ddb2213485a72 -->
# Rediffusions et sous-titres

## La chronologie d'un enregistrement

`MediaPlaylistReader::read()` lit une liste de lecture HLS dans un `Recording` : la place et la durée de chaque segment
d'après son `EXTINF`, les segments déclarés manquants par `EXT-X-GAP`, l'instant du début d'après le premier
`EXT-X-PROGRAM-DATE-TIME`, et si la liste est fermée par `EXT-X-ENDLIST`. Une liste multivariante est refusée : lisez
une de ses listes de médias. Une liste fait au plus 4 Mio et 100 000 segments, chacun d'au plus un jour ; chaque refus
est une `InvalidPlaylist` qui nomme la ligne.

```php
$recording = $reader->read($playlist);

$recording->gaps();            // [Gap(750000, 762000)]: two missing segments of 6 s from 12 min 30 s, as one
$recording->resumeFrom(750000); // 762000, the first recorded moment after the interruption
```

Montrez les trous à qui publie la rediffusion, et proposez de reprendre au premier moment enregistré.

## Un lien vers un moment

Une partie manquante garde sa durée dans la chronologie, pour qu'un moment de la diffusion reste à la même place dans
la rediffusion. `Recording::offsetAt($instant)` place un instant de l'horloge, le moment où une question a été posée
par exemple, dans un enregistrement daté ; `Recording::timeFragment()` écrit le fragment de média qui ouvre la
rediffusion à cet endroit :

```php
$offset = $recording->offsetAt($question->askedAt);              // 780000, 13 minutes in
$link = $replayUrl.'#'.Recording::timeFragment($offset);         // …#t=780
```

`offsetAt()` renvoie null pour un enregistrement non daté, ou un instant en dehors de lui.

## Le rendu de sous-titres

`CaptionSegmenter::segments($track, $segmentDuration, $total)` découpe une piste de sous-titres de `phil/timed-text` en
fichiers WebVTT d'un rendu de sous-titres HLS, chacun avec son `X-TIMESTAMP-MAP`. Une réplique qui chevauche une
frontière est répétée dans chaque segment où elle s'affiche, pour qu'une personne qui arrive en cours de route lise la
réplique en train d'être dite, même quand un long silence la suit ; les lecteurs écartent les répétitions, qui portent
le même minutage et le même texte.

`CaptionSegmenter::playlist($total, $segmentDuration, 'subs/{n}.vtt', $ended)` écrit la liste de lecture du rendu :
une liste `EVENT` pendant que la diffusion est en ondes, une liste `VOD` fermée après.
