<!-- phil-dev source-sha256=aa8cf8089c1da84822d42d8a26d985dab0d7434cb8a9a54df5c7f762d6f04108 -->
# La file

## Cibles

Une cible est ce qui peut être signalé : un message de forum, un commentaire, une réaction, une annonce, un message, un
profil. Chacune est désignée par une `TargetReference` — un type tel que `forum.post`, et l'identifiant du contenu dans
ce type. Le paquet qui détient le contenu implémente `ModerationTarget` :

```php
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;

final readonly class ListingTarget implements ModerationTarget
{
    public function type(): string
    {
        return 'listing';
    }

    public function describe(string $id): ?TargetView
    {
        $listing = $this->listings->find($id);

        return null === $listing ? null : new TargetView($listing->title, $listing->summary, '/listings/'.$id, $listing->owner);
    }

    public function apply(string $id, DecisionAction $action): void
    {
        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->listings->publish($id),
            DecisionAction::Hide => $this->listings->hide($id),
            DecisionAction::Remove => $this->listings->remove($id),
            default => null,
        };
    }
}
```

L'autoconfiguration enregistre le service. Le paquet garde son contenu et sa visibilité ; le bundle ne lit jamais ses
tables. `apply()` doit être idempotente : une décision peut être rejouée.

## Signalements

`Reports::report($target, $reason, $comment)` dépose le signalement du membre connecté. La raison est l'un des codes
configurés, le commentaire compte jusqu'à 1 000 caractères. **Un membre signale une cible une seule fois tant qu'elle
est ouverte** : un second signalement rend le premier. Un signalement sur un type qu'aucun paquet n'a enregistré est
refusé avec `UnknownTarget` ; celui d'un visiteur, ou celui dont la raison est hors du catalogue, avec
`ModerationRefused`.

Chaque signalement garde sa source : `member`, `watched_words`, `sandbox`, `trusted_hide` ou `review_threshold`
([Crochets](hooks.md)).

## La file unique

`ModerationQueue::items($limit, $offset)` donne les cibles qui ont des signalements ouverts, le signalement le plus
ancien d'abord, avec leur nombre, leur premier et leur dernier moment, leurs raisons et leurs sources, chacune une fois.
Un modérateur voit les types que son rôle couvre ; un membre qui n'est pas modérateur ne voit rien. `entry($target)`
donne une cible telle qu'un modérateur l'examine : ce que son paquet en dit, ses signalements ouverts et son
historique. Les cibles qu'un modérateur a ajournées attendent hors de la file jusqu'à leur date.

## Signalements ajournés

`Deferrals::defer($target, $motive, $resumeAt)` met de côté les signalements ouverts d'une cible jusqu'à une date, avec
le motif — attendre un tribunal, la réponse de l'auteur, la fin d'un événement. La cible quitte la file, ses
signalements restent ouverts, et elle revient d'elle-même à la date venue : un ajournement n'est pas un rejet. Le motif
est exigé, jusqu'à 500 caractères ; la date est à venir, dans les 90 jours, pour qu'aucun signalement ne soit enterré.
Une cible sans signalement ouvert, ou d'un type que le rôle du modérateur ne couvre pas, est refusée avec
`ModerationRefused`.

Une cible a un seul ajournement, le dernier remplaçant le précédent. `resume($target)` la ramène aussitôt ; une décision
sur la cible, ou son masquage pour examen, met aussi fin à l'ajournement. `on($target)` donne l'ajournement encore en
cours, et `pending($limit)` ceux des types que couvre le rôle du modérateur, la reprise la plus proche d'abord.

## Rôles

La configuration énumère les rôles dans l'ordre ; le membre courant agit sous le premier dont l'attribut de sécurité lui
est accordé. Un rôle avec `types` décide sur ces types seulement, et ne voit qu'eux dans la file.

## Décisions

`Decisions::decide($target, $action, $publicReason, $note, $public, $grounds)` est la décision d'un modérateur :

| Action | Ce qu'on demande au paquet de la cible |
|---|---|
| `Dismiss` | Rien ; le contenu reste tel quel |
| `Approve` | Publier un contenu retenu |
| `Hide` | Cacher le contenu au public |
| `Restore` | Montrer de nouveau un contenu masqué |
| `Remove` | Retirer le contenu |
| `Warn` | Rien ; l'auteur est averti |

La décision garde le modérateur, le rôle, la raison que montre le journal public (jusqu'à 500 caractères), la note que
seule la modération lit (jusqu'à 2 000), et l'auteur que le paquet de la cible a désigné à ce moment. Elle ferme chaque
signalement ouvert sur la cible et met fin à son ajournement. Un membre qui n'est pas modérateur, ou dont le rôle ne
couvre pas le type, est refusé avec `ModerationRefused`. `on($target)` et `about($author)` donnent l'historique, le plus
récent d'abord.

`Hide`, `Remove` et `Warn` restreignent l'auteur : **une telle décision sur un contenu qui a un auteur s'accompagne
d'un exposé des motifs**, et ses `Grounds` — une raison, les faits, une disposition — sont obligatoires et vérifiés
avant que l'action soit appliquée ([Exposés des motifs](statements-of-reasons.md)).

## Événements

| Événement | Quand |
|---|---|
| `ReportFiled` | Un signalement a été déposé, par un membre ou par le bundle |
| `DecisionTaken` | Un modérateur a décidé |
| `ContentHeld` | Un contenu attend la modération : un premier message, ou un texte que les mots surveillés ont retenu |
| `ContentHiddenByMember` | Un membre de confiance a masqué un contenu |
| `StatementIssued` | Un exposé des motifs a été émis à l'auteur d'un contenu restreint, après `DecisionTaken` |
| `ContentHeldForReview` | Assez de membres ont signalé un contenu pour qu'il soit masqué jusqu'à l'examen de la modération |
| `ReportsDeferred` | Un modérateur a mis de côté les signalements d'une cible jusqu'à une date |
| `AppealFiled` | Un membre a contesté une décision qui l'a restreint |
| `AppealResolved` | Un autre rôle a tranché une contestation ; après `DecisionTaken` quand il a rétabli le contenu |

Ils sont répartis dans le processus, avec le signalement, la décision ou l'exposé ; un écouteur qui envoie un message ne
porte que leurs identifiants.
