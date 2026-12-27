<!-- phil-dev source-sha256=c57000394d717c8dc2873fad9172c458cd0c3f691b62c8def118a97d44edbd10 -->
# Le registre

Chaque reconnaissance, correction et « pas utile » est une `Entry` du registre du membre. Les points s'y lisent à
chaque fois, jamais stockés.

## Reconnaître une contribution

```php
$change = $reputation->recognize('helpful', $peer, $author, 'answer:42');
```

Le type nomme l'une des règles ; le pair est le membre qui reconnaît, l'auteur celui qui gagne ; le sujet nomme ce qui
a été reconnu — `answer:42`, `course/intro-php/review/7` — en 1 à 191 lettres, chiffres, `.`, `_`, `:`, `/` ou `-`.
Un membre est un identifiant stable de l'application, jamais une adresse courriel.

- Un pair donne un type de reconnaissance **une fois par sujet** : le même appel de nouveau ne change rien. Un pair
  peut donner plusieurs types sur le même sujet — `helpful` puis `accepted` — et reconnaître plusieurs sujets.
- **Personne ne reconnaît sa propre contribution** : `SelfRecognitionRefused`.
- L'appel donne un `ReputationChange` — de, à, `delta()`, la cause — quand les points ont bougé, et `null` quand ils
  n'ont pas bougé : une fois le plafond de la journée atteint, ou quand le vote en série a annulé la reconnaissance.

Qui peut reconnaître — un niveau de confiance, un membre du cours — est la décision de l'application, prise avant
qu'elle appelle.

## Retirer une reconnaissance

```php
$reputation->retract('helpful', $peer, $author, 'answer:42');
```

L'entrée est supprimée, et avec elle exactement ce qu'elle a donné. Une reconnaissance que le plafond avait retenue ce
jour-là compte à sa place, de sorte que les points peuvent ne pas bouger du tout. Retirer ce qui n'a jamais été donné
ne change rien.

## Comment les points se lisent

Le registre se lit dans l'ordre où il a été enregistré, jour après jour, dans le fuseau horaire des règles :

1. Un membre commence aux points de départ.
2. Chaque journée ajoute ses points plafonnés, jusqu'au plafond quotidien, dans l'ordre où ils sont arrivés ; puis ses
   points non plafonnés et ses corrections.
3. À la fin de chaque journée, le total est relevé au plancher s'il y est tombé sous.

Le plancher s'applique jour après jour : un membre corrigé sous le plancher se tient au plancher, et gagne à partir de
là le lendemain, non à partir d'une dette.

`standingOf()` donne les points, les points plafonnés comptés aujourd'hui et ceux que le plafond laisse encore gagner
aujourd'hui au membre ; `pointsOf()` donne les points seuls. La lecture est un seul passage sur les entrées du membre.

## Le vote en série

Quand les reconnaissances qu'un pair donne au même membre dans une journée atteignent le seuil du vote en série,
toutes les reconnaissances de la journée entre eux sont **annulées** : elles restent dans le registre, ne comptent
rien, et apparaissent comme annulées dans l'historique. Un événement `SerialVotingDetected` — le votant, le membre, le
jour et le nombre d'annulations — est diffusé une fois, pour que la modération avertisse le votant. Les
reconnaissances suivantes de ce pair à ce membre le même jour sont enregistrées annulées. Le lendemain repart à neuf.

L'annulation est automatique parce qu'elle retire seulement des points que les votes ont donnés ; toute sanction du
votant passe par une personne.

## Les corrections

```php
$reputation->correct($member, -50, $moderator, 'Answers copied from another site');
```

Un modérateur corrige une réputation à la main, à la hausse ou à la baisse, de 1 à 100 000 points, avec une raison de
1 à 500 caractères montrée dans l'historique du membre. Une correction compte hors plafond et ne fait jamais tomber
le membre sous le plancher ; chacune est sa propre entrée. Personne ne corrige sa propre réputation.

Un formulaire peut partir deux fois, par un double clic : donnez à `correct()` une clé du formulaire comme dernier
argument, `once`, et la même correction renvoyée sous cette clé rend `null` et n'enregistre rien.

Seule une correction abaisse une réputation. Un signalement n'enlève jamais de points de lui-même : la modération
décide, et corrige s'il le faut.

## Pas utile

```php
$reputation->markNotHelpful($peer, $author, 'answer:42');
$reputation->withdrawNotHelpful($peer, $author, 'answer:42');

$reputation->notHelpfulOf($author); // ['answer:42' => 3]
```

Un pair qui trouve une contribution pas utile le dit en privé à son auteur, une fois par sujet. Cela ne vaut aucun
point, reste hors de l'historique et ne compte jamais dans le vote en série. `notHelpfulOf()` donne, par sujet,
combien de pairs l'ont dit : pour les yeux de l'auteur seulement.

## L'historique

```php
foreach ($reputation->historyOf($member, 50) as $line) {
    // $line->type, ->kind, ->subject, ->points, ->counted, ->annulled, ->reason, ->at
}
```

L'historique donne de 1 à 500 lignes, du plus récent au plus ancien : chaque reconnaissance et chaque correction avec
les points demandés et ceux qui ont compté — moins une fois le plafond atteint, aucun si annulée — et la raison d'une
correction. Il ne nomme jamais le pair qui a reconnu : il explique le nombre, il n'expose pas les votants.

## Oublier un compte

```php
$changes = $reputation->forgetVoter($member);   // what the member gave
$reputation->forgetMember($member);             // what the member received
```

Quand un compte est effacé, `forgetVoter()` supprime chaque reconnaissance et chaque « pas utile » que le membre a
donnés, et donne les changements des membres dont les points ont bougé ; les corrections qu'il a faites comme
modérateur restent, puisqu'elles appartiennent au dossier du membre corrigé. `forgetMember()` supprime tout le registre
du membre.
