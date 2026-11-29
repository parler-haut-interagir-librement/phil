<!-- phil-dev source-sha256=daddd4e4292add8f9ca9d63182bef29323b69d107eba0990d61b1b891a20fe09 -->
# Le tableau

Un `Board` contient les annonces d'un site dans l'ordre des éditeurs : chacune est placée avant ou après une autre,
jamais par un numéro, ce qui garde l'ordre cohérent quand des annonces vont et viennent.

```php
use Phil\AnnouncementBar\Board;

$board = new Board($announcementsInOrder);

$board->add($closingEarly, before: 'new-hours');
$board->add($newsletter, after: 'spring-sale');
$board->add($welcome);                       // at the end
$board->move('welcome', before: 'closing-early');
$board->replace($editedSpringSale);          // in its place
$board->remove('newsletter');
```

`InvalidPlacement` refuse un identifiant que le tableau contient déjà ou ne connaît pas, une annonce placée à la fois
avant et après une autre ou par rapport à elle-même, et un tableau de plus de 500 annonces. Un changement refusé laisse
le tableau tel qu'il était. L'application conserve l'ordre à sa manière, par exemple une colonne de position réécrite
à partir de `all()`.

## Quelle annonce est affichée

`select($visitor, $now)` donne l'annonce que la barre affiche, ou null : parmi celles que le visiteur peut voir — en
vigueur à `$now`, dans son public, et non fermées par lui dans leur version actuelle —, la première du niveau le plus
pressant. Une annonce urgente passe avant un avertissement et un avertissement avant une nouvelle, où qu'elles se
trouvent dans le tableau ; à l'intérieur d'un niveau, l'ordre du tableau décide.

`shown($visitor, $now)` donne toutes les annonces que le visiteur peut voir, dans le même ordre, pour une page qui
liste les avis ou une barre qui les empile.

Les deux font un seul passage sur le tableau, que sa limite de 500 annonces borne.

## La mise en cache

La barre dépend du temps et du visiteur. `nextChange($now)` donne le prochain instant après `$now` où une annonce
commence ou se termine, ou null : une page ou un fragment mis en cache avec la barre expire alors, et un tableau mis
en cache pour tous les visiteurs est reconstruit alors.

```php
$next = $board->nextChange($clock->now());
$response->setExpires($next ?? $clock->now()->modify('+1 hour'));
```

Une page mise en cache pour tout le monde ne peut pas contenir une barre qui dépend des rôles ou des fermetures du
visiteur : produisez le rendu de la barre à part, par un fragment ESI, un cadre Turbo ou un Live Component, ou faites
varier le cache selon ce qu'elle lit.
