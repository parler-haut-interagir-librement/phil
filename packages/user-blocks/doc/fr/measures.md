<!-- phil-dev source-sha256=0a3c34e3eb2b0207c94a95f7cea5d5154ba913ab91bb7e0f2b39a556c7c39970 -->
# Mesures

Un membre — le **propriétaire** — prend une mesure contre une **cible** : un membre, un groupe ou un domaine. Il détient
au plus une mesure par cible ; en prendre une autre remplace la première.

## Sourdine, ignorement, blocage

Chaque mesure contient la précédente.

| Mesure | Notifications de la cible | Contenu de la cible | Interactions |
|---|---|---|---|
| `RestrictionLevel::Mute` | Aucune | Montré | Permises |
| `RestrictionLevel::Ignore` | Aucune | Masqué | Les messages directs de la cible au propriétaire sont refusés |
| `RestrictionLevel::Block` | Aucune | Masqué | Toute interaction entre les deux est refusée, dans les deux sens |

```php
$blocks->mute('ada', 'bob');
$blocks->ignore('ada', 'bob', until: new DateTimeImmutable('+30 days'));
$blocks->block('ada', 'bob');
```

Les interactions sont celles de `Interaction` : une mention, une réponse, une réaction, un message direct, un
abonnement, une invitation. Un blocage les refuse toutes, peu importe qui agit : le membre bloqué ne peut pas répondre
au propriétaire, et le propriétaire ne peut pas lui répondre tant que le blocage tient.

Un membre ne se met jamais en sourdine, ne s'ignore jamais et ne se bloque jamais lui-même : `SelfRestrictionRefused`.

## Groupes et domaines

Un groupe nomme un lieu où du contenu est publié : une section de forum, un groupe, un espace, un canal. Un domaine est
l'hôte d'un lien, ou du serveur d'où vient un auteur ; il vaut pour tous les hôtes en dessous, si bien que mettre
`example.com` en sourdine met `news.example.com` en sourdine, et non `badexample.com`.

```php
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\Url\Url;

$blocks->restrict('ada', Target::group('forum/off-topic'), RestrictionLevel::Ignore);
$blocks->restrict('ada', Target::domain('example.com'), RestrictionLevel::Mute);
$blocks->restrict('ada', Target::domainOf(Url::fromString($link)), RestrictionLevel::Ignore);
```

Un groupe ou un domaine est mis en sourdine ou ignoré, jamais bloqué : il n'y a personne à qui refuser une
interaction. Un domaine est un hôte sous sa forme ASCII, lu en minuscules sans son point final ; une adresse donnée en
texte est d'abord lue par `phil/url`, comme le fait `Target::domainOf()`, jamais analysée à la main.

## La durée d'une mesure

Une mesure dure pour de bon, ou jusqu'à un moment après maintenant, exclu. Une mesure terminée n'est plus lue, mais
reste dans le magasin jusqu'à ce que `purgeExpired()` la retire, ce qu'appelle une tâche planifiée ; elle n'envoie
rien.

## Limites

Un membre détient au plus 10 000 restrictions, les terminées comprises tant qu'elles ne sont pas purgées : une de plus
est refusée avec `RestrictionLimitReached`. Remplacer une mesure que le membre détient déjà est toujours permis.

## Ce que voit le propriétaire

`restrictionsOf()` donne les mesures actives du propriétaire, dans l'ordre où elles ont été prises, d'un genre de cible
ou de tous, pour sa page de réglages et l'exportation de ses données. `restrictionOn()` donne celle qu'il détient sur
une cible, s'il y en a une. `lift()` retire une mesure et dit s'il y en avait une.

La cible n'en voit jamais rien : ne montrez ni un compte des membres qui bloquent quelqu'un, ni un indice qu'une mesure
existe.
