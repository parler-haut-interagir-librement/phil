<!-- phil-dev source-sha256=ee9a8376baab884f9251f2b9818049649da4ec9f97b6496de2ce8e952997ccff -->
# Stockage

## Le codec

`LineCodec` encode une file — sa politique, son état et chaque billet — en JSON, et la décode :

```php
use Phil\VirtualQueue\LineCodec;

$codec = new LineCodec();
$json = $codec->encode($line);
$line = $codec->decode($json);
```

Le JSON porte sa version, `"v": 1`, et les heures en horodatages Unix. Le décodage refuse par `InvalidEncoding` :

- plus de 8 Mio, ou plus de 8 niveaux d'imbrication ;
- un membre manquant, inconnu, hors d'ordre ou du mauvais genre ;
- une heure avant 1970 ou après l'an 9999 ;
- une politique, un billet ou une file que la bibliothèque ne construirait pas : un réglage hors de sa plage, des
  heures qui ne correspondent pas à un état, des billets qui ne sont pas numérotés à partir de 1, un groupe qui ne
  correspond pas à un numéro, un groupe de visiteurs ou des remises en file au-delà de la politique.

L'exception précédente de l'exception dit quelle vérification a échoué. Une file de 5 000 billets fait environ 800 Ko
de JSON et se décode en environ 27 ms ; une file de 300 billets, en environ 1,5 ms.

## Deux requêtes à la fois

Une file est un seul état : deux requêtes qui la chargent, la changent et l'enregistrent en même temps perdraient un
des changements. `Line::version()` grandit à chaque changement ; l'application enregistre la file seulement par-dessus
la version qu'elle a chargée, et recommence quand une autre requête a enregistré d'abord :

```sql
UPDATE queue_line SET state = :state, version = :new WHERE id = :id AND version = :loaded
```

Un verrou sur la file, du composant Lock de Symfony par exemple, convient aussi. `Line::restore()` reconstruit une file
à partir de billets que l'application garde dans ses propres rangées, avec les mêmes vérifications que le codec.

## Les codes de billet

`TicketCode::generate()` donne dix caractères de l'alphabet base 32 de Crockford — chiffres et majuscules sans `I`,
`L`, `O` et `U` —, 50 bits de la source aléatoire sûre du système. `TicketCode::normalize()` lit ce qu'un visiteur a
tapé : tirets et espaces retirés, majuscules, `O` lu comme `0`, `I` et `L` comme `1` ; il retourne null pour tout le
reste, et lit au plus 32 octets. `TicketCode::format()` écrit un code en deux groupes de cinq, `7KQ2M-XW9PD`, plus
facile à lire à voix haute.

Un code est la preuve du billet du visiteur : l'application le garde hors des journaux et des adresses que d'autres
voient, et limite les tentatives d'une même adresse pour chercher des codes.
