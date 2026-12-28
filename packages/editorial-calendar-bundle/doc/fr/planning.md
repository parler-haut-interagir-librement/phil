<!-- phil-dev source-sha256=6a90ab98cbeaf9aff4ef4cc25eaa16f45c001536b7874f453241a70074709e21 -->
# Planifier

## Qui voit, planifie et publie

Trois attributs sont demandés aux voters de l'application. Sans un voter qui les connaît, personne ne voit le
calendrier.

| Attribut | Sujet | Ce qu'il permet |
|---|---|---|
| `PHIL_EDITORIAL_VIEW` | aucun | Voir toutes les pages. Sans lui, elles répondent 404. |
| `PHIL_EDITORIAL_PLAN` | un `PlannedItem`, ou rien pour ouvrir le formulaire d'un nouveau | Prévoir, modifier, déplacer, supprimer. |
| `PHIL_EDITORIAL_PUBLISH` | un `PlannedItem` | Planifier, publier, retirer ce qui est publié. |

Ce qui est planifié sort tout seul, donc planifier, c'est publier : un élément planifié ou publié, et un lot qui en
contient un, ne sont changés que par qui a le troisième droit. Un élément qui n'est pas prêt retient son lot : le
retirer, le supprimer ou le sortir d'un lot qui en contient un planifié demande aussi ce droit. Son texte se change
encore, et son état se mène jusqu'à prêt, avec le deuxième droit seulement.

```php
namespace App\Security;

use Phil\EditorialCalendarBundle\Infrastructure\Security\VotersAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class EditorialVoter extends Voter
{
    public function __construct(private AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [VotersAccess::VIEW, VotersAccess::PLAN, VotersAccess::PUBLISH], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->decisions->decide($token, [VotersAccess::PUBLISH === $attribute ? 'ROLE_CHIEF_EDITOR' : 'ROLE_EDITOR']);
    }
}
```

Un voter peut juger selon la section, l'auteur ou le contenu de l'élément. Un nouvel élément est jugé tel qu'il serait
enregistré. Un changement est jugé sur l'élément d'avant et sur celui d'après, et une autre section ou un autre auteur
ne rend pas un élément publiable par qui ne pouvait pas le publier : qui publie seulement `sports` n'y déplace pas un
élément de `news` pour le publier.

La section et l'auteur sont ce qu'une personne a écrit : ils ne disent pas à qui est le contenu. Quand certains contenus
ne sont pas à publier par tout le monde, jugez aussi `$item->content`, pour les deux droits.
`IdeaContent::is($item->content)` dit qu'un élément n'en a pas encore.

Les pages vérifient ces droits ; les services, non. Vérifiez-les vous-même, par `EditorialRights`, avant d'appeler
`EditorialPlanner` ou `Publications` pour une personne. `plan()` et `edit()` prennent, en dernier argument, une fonction
qui reçoit l'élément à enregistrer et lance une exception pour le refuser :

```php
$planner->edit($id, $revision, $input, function (PlannedItem $was, PlannedItem $edited) use ($rights): void {
    if (!$rights->mayReplace($was, $edited)) {
        throw new AccessDeniedException();
    }
});
```

Pour un élément d'un lot, ou qui en rejoint un, ces droits
dépendent des autres éléments du lot : donnez la révision de ce lot, lue avant eux, en dernier argument de `moveTo()`,
`remove()`, `joinBatch()` ou `leaveBatch()`. Un lot modifié depuis est alors refusé comme périmé.

## Un élément

Un élément commence comme une idée. Son contenu est une référence, `article:42`, laissée vide tant qu'il n'existe pas :
l'élément ne peut alors pas devenir prêt. Son auteur ou autrice est un identifiant stable, jamais une adresse courriel.

```php
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendarBundle\Application\ItemInput;

$item = $planner->plan(new ItemInput('Spring programme', 'fr-CA', 'user-12'));
$item = $planner->edit($item->id, 1, new ItemInput('Spring programme', 'fr-CA', 'user-12', 'page:7', new DateTimeImmutable('2027-03-01 09:00')));
$item = $planner->moveTo($item->id, 2, ItemState::Drafting);
$item = $planner->moveTo($item->id, 3, ItemState::Ready);
```

Chaque changement nomme la révision sur laquelle il est fait, qui augmente à chaque changement : lisez-la sur l'élément
avant le suivant. Quand quelqu'un d'autre a changé l'élément depuis, il est refusé comme périmé et rien n'est
enregistré.

| De | Vers |
|---|---|
| Idée | En rédaction, retiré |
| En rédaction | Idée, prêt, retiré |
| Prêt | En rédaction, planifié, publié, retiré |
| Planifié | Prêt, publié, retiré |
| Publié | Retiré |
| Retiré | Idée |

Un lien de votre application ouvre le formulaire d'un nouvel élément déjà rempli :

```twig
<a href="{{ path('phil_editorial_item_new', {content: 'article:42', title: article.title, date: '2027-03-01'}) }}">Plan</a>
```

## Un lot

Un lot commence sur la page de son premier élément, prend au plus 100 éléments encore à publier et leur donne son
moment, ou aucun pour être publié à la main. Un élément est dans un lot au plus.

Un élément sorti de son lot garde le moment du lot. S'il était planifié, il redevient seulement prêt, pour ne pas sortir
tout seul. Un lot laissé vide est supprimé.

## Le calendrier

Un mois, une semaine ou un jour, dans le fuseau horaire du calendrier, jours de 23 et de 25 heures compris. Le filtre
garde un auteur ou une autrice, une rubrique ou un état, et laisse de côté les transitions prévues ailleurs. Un élément
en retard est un élément dont le moment est passé et qui n'est pas sorti.

Sous les jours, la page liste ce qui est à vérifier dans la période : un contenu prévu deux fois dans une langue, un
élément prévu et pas prêt et, quand la [configuration](configuration.md) le demande, des publications trop rapprochées
et de longs trous.

Un élément déplacé à un autre jour garde son heure locale. Une heure que les horloges sautent au printemps est refusée.
