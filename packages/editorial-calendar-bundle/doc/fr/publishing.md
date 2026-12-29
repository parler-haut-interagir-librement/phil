<!-- phil-dev source-sha256=871daed0477b6918ff3525d41b61fe7fb230c292296ae3f890a412e3d8ae2c5b -->
# Publier

## Le service qui publie

Le bundle appelle un `ContentPublisher` de l'application, nommé par l'option `publisher` :

```php
namespace App\Editorial;

use App\Repository\ArticleRepository;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\Contract\ContentPublisher;

final readonly class ArticlePublisher implements ContentPublisher
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    public function publish(PlannedItem $item): void
    {
        $article = $this->articles->find($item->content->id) ?? throw new \RuntimeException('No such article.');
        $article->publish($item->locale);
    }
}
```

Il est appelé dans la transaction qui marque l'élément publié, sur la connexion du gestionnaire d'entités du bundle. Le
bundle enregistre les changements : une entité du même gestionnaire n'a pas besoin de `flush()`. Une exception défait
tout ce que la transaction a fait, pour chaque élément du lot. Ce qui sort de la base de données — un fichier, un
message, une requête à un autre site — n'est pas défait : faites-le dans un écouteur de `ItemStateChanged`, envoyé une
fois que tout est enregistré. Un service qui publie ne vide jamais le gestionnaire d'entités : l'élément ne serait alors
pas marqué publié, et sortirait de nouveau au passage suivant.

Avec `phil/scheduled-transitions-bundle`, ses gestionnaires, `symfony/workflow` compris, peuvent publier à la place. Ils
reçoivent le contenu et la transition `publish`, pas la langue de l'élément :

```yaml
phil_editorial_calendar:
    publisher: Phil\EditorialCalendarBundle\Infrastructure\ScheduledTransitions\TransitionHandlerPublisher
```

Sans service qui publie, « Publier maintenant » note seulement qu'une personne a publié le contenu ailleurs, et rien ne
sort tout seul.

## Au moment prévu

`phil:editorial-calendar:publish` publie ce qui est dû, dans l'ordre des moments, 100 éléments ou lots à la fois ;
`--limit` change ce nombre.

- Un élément sort seul quand il est planifié, que son moment est venu et qu'il n'est dans aucun lot.
- Un lot sort quand son moment est venu et que **chaque** élément est planifié. Un seul élément qui n'est que prêt le
  retient, et le calendrier le montre en retard.
- Deux commandes en même temps ne publient jamais le même élément deux fois sous MySQL, MariaDB et PostgreSQL, qui
  verrouillent sa rangée. SQLite ne verrouille aucune rangée : n'y lancez qu'une commande à la fois.
- Quand un autre changement fait refuser ce verrou par la base de données, comme MariaDB avec son erreur 1020, « Record
  has changed since last read », l'élément ou le lot est relu et la publication continue, sans compter d'échec. Le
  service de publication n'est appelé qu'une fois le verrou obtenu, jamais deux fois pour une même tentative. Dans une
  transaction ouverte par votre code, la `DeadlockException` de DBAL vous parvient : recommencez votre transaction.

## Les échecs

Un échec est écrit au journal, compté, et réessayé au passage suivant, `max_attempts` fois. L'événement
`PublicationFailed` dit si c'était la dernière. L'élément ou le lot reste alors planifié, en retard au calendrier,
jusqu'à ce qu'une personne le change, ce qui remet le compte à zéro.

Un échec qui ferme le gestionnaire d'entités arrête le passage ; le suivant prend le reste. La commande finit alors en
erreur, comme pour tout échec.

## À la main

`Publications::publishItem()` et `publishBatch()` publient maintenant, même avant le moment. Ce qui est publié prend le
moment où il est sorti, un élément comme un lot, et le calendrier le montre là. Un élément qui n'est que prêt peut être
publié à la main ; celui d'un lot ne sort qu'avec son lot.
