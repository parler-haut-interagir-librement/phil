<!-- phil-dev source-sha256=b32cd2f769e3768db4d4cd5da11eb9868adb94313e795e4bbc26678074bbefcb -->
# Chiffres par jour

`DailyFigures::of()` lit les files qu'une application garde et donne un `DayFigures` pour chaque jour où un billet est
arrivé, dans l'ordre, pour régler la fenêtre de retour et les places d'un appel d'après ce qui s'est passé.

```php
use Phil\VirtualQueue\DailyFigures;

$figures = DailyFigures::of($linesOfTheBooth, new DateTimeZone('America/Toronto'));

$figures[0]->day;             // '2026-12-26'
$figures[0]->noShowShare();   // 0.12
$figures[0]->medianWait;      // 840, in seconds
```

Les jours sont ceux du fuseau horaire donné, et un billet compte le jour de son arrivée, peu importe quand il a pris
fin.

| Chiffre | Compte |
|---|---|
| `joined` | Les billets donnés. |
| `served`, `missed`, `left` | Les billets selon leur fin. Un billet encore en attente ou appelé est seulement dans `joined`. |
| `missedCalls` | Les appels où personne n'est venu, y compris ceux des billets remis en file depuis. |
| `stepsBack` | Les fois où un visiteur a reculé pour avoir plus de temps. |
| `noShowShare()` | Les billets manqués parmi ceux servis ou manqués, de 0 à 1 ; null quand il n'y en a pas. |
| `averageWait`, `medianWait` | Les secondes de l'arrivée à l'appel, ou au service sans appel ; null quand aucune n'a été mesurée. |

Un billet remis en file ou qui a reculé ne compte pas dans les attentes : une partie de son attente vient de son
visiteur.

Beaucoup d'appels manqués et peu de billets manqués disent que les visiteurs viennent, mais en retard : une fenêtre de
retour plus longue leur convient. Beaucoup de billets manqués disent qu'ils ont abandonné : une attente plus courte, ou
plus de rappels.

## L'export

`DailyFigures::csv($figures)` donne les chiffres en CSV, une ligne par jour sous un en-tête :

```text
day,joined,served,missed,left,missed_calls,steps_back,no_show_percent,average_wait_seconds,median_wait_seconds
2026-12-26,412,344,47,18,61,23,12.0,905,840
```

Un chiffre qui n'a pas été mesuré est vide. L'application sert le texte en `text/csv; charset=UTF-8`, au personnel
seulement.

## Vie privée

Les chiffres ne tiennent ni identifiant, ni code, ni heure du jour. Un jour d'un ou deux billets, une attente reste
celle d'une personne que quelqu'un a pu voir dans la file : publiez ces jours regroupés, ou pas du tout. Les chiffres
peuvent être gardés après l'effacement des files dont ils viennent.
