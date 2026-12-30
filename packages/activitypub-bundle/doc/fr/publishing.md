<!-- phil-dev source-sha256=311bdfdb3723df1bfbb09564fb493223fdc874960fa670f87c813c4f5c62d441 -->
# Publier et suivre

## Les textes

`Publisher` publie un `Note`, un `Article` ou une `Page` d'un acteur du site :

```php
use Phil\ActivitypubBundle\Domain\NoteType;
use Phil\ActivitypubBundle\Domain\ValueObject\Note;

$alice = $actors->byUsername('alice');
$note = new Note(
    $publisher->address($alice),
    $alice->actor->id,
    NoteType::Note,
    '<p>Bonjour !</p>',
    $clock->now(),
    cc: [$alice->actor->followers->value],
    locale: 'fr-CA',
);
$publisher->create($alice, $note);
```

Le texte est gardé, servi à son adresse, listé dans la boîte d'envoi de son acteur quand il est public, et livré aux
abonnés. `update()` le remplace, `delete()` laisse un Tombstone à son adresse. Un texte est public, sauf si `to` dit autre
chose ; celui dont `to` et `cc` ne nomment ni le public ni les abonnés ne va qu'aux acteurs donnés à `create()`. Il ne peut
pas passer de public à privé : supprimez-le et publiez-en un autre.

Pour répondre à quelqu'un ou le mentionner, nommez-le dans `inReplyTo`, `to` et `mentions`, et donnez-le à la méthode, qui
lui livre aussi le texte : `$publisher->create($alice, $reply, [$bob])`. Donnez-le encore à `update()` et à `delete()`.

Le contenu est du HTML que l'application a écrit ou nettoyé ; le bundle l'envoie tel quel.

## Les réponses reçues

`ReplyReceived` remet une réponse dont le `inReplyTo` est une adresse d'un des `hosts` : une page, ou un texte du
`Publisher`. Son contenu est le HTML d'un inconnu : modérez-le, et nettoyez-le avec `symfony/html-sanitizer` avant de le
montrer. Ne montrez sur la page qu'une réponse dont `isPublic()` est vrai : une autre n'a été écrite que pour ses
destinataires. Une réponse que son auteur a changée arrive de nouveau, `updated` ; une réponse supprimée arrive en
`Delete`, par `ActivityReceived`. Quand l'auteur a disparu, `RemoteActorGone` le dit : effacez ce que l'application a
gardé de lui.

## Suivre

```php
$bob = $finder->find('@bob@remote.example');
$follows->follow($alice, $bob);
$follows->unfollow($alice, $bob->id);
```

`ActorFinder` lit `@nom@hôte`, et `!groupe@hôte` pour un groupe de Lemmy ou de Mbin, par WebFinger. L'hôte vient d'un
membre et chaque recherche fait des requêtes à d'autres serveurs : bornez combien de fois on peut chercher. Un abonnement
compte une fois que l'autre acteur l'a accepté, `Following::$accepted`.

## Approuver les abonnés

Un acteur fait avec `manuallyApprovesFollowers: true` paraît verrouillé sur les autres serveurs. `FollowRequested` dit
qu'un abonnement attend, et `Followers` y répond :

```php
foreach ($followers->pending($alice) as $request) {
    $followers->accept($alice, $request->follower->actor); // or reject()
}
```

## Les groupes

Lemmy et Mbin lisent un groupe comme un acteur du type `Group` qui annonce ce que ses membres écrivent (FEP-1b12). Rien
ne s'annonce tout seul : appelez `GroupRelay` une fois l'activité modérée.

```php
#[AsEventListener]
public function __invoke(ActivityReceived $event): void
{
    $group = $this->actors->byUsername('jdr');

    if ($group instanceof LocalActor && $this->moderation->accepts($event->activity) && $this->relay->canAnnounce($group, $event->activity)) {
        $this->relay->announce($group, $event->activity);
    }
}
```

Un `Create` est annoncé deux fois : en entier, pour Lemmy et Mbin, et par son adresse, pour Mastodon. Un `Announce` n'est
jamais annoncé de nouveau. Annoncez aussi les `Update` et les `Delete` des membres : une livraison qui attend encore ne
ramène alors plus l'ancien texte.

Une activité reçue dans l'`Announce` d'un groupe d'un autre serveur n'est que la parole de ce groupe : rien n'y prouve qui
l'a écrite.

## Les votes

`Votes` envoie les votes pour et contre des membres à l'auteur d'un objet, ou à son groupe, seulement quand
`federate_votes` est activé. Tout serveur qui reçoit un vote lit qui a voté : dites-le d'abord aux membres. `undo()` part
toujours, pour les votes envoyés avant que l'option soit désactivée.

## Les clés

`KeyRing` fait la clé d'un acteur la première fois que `LocalActors` la demande, et scelle la privée avec `key_secret`.
Il demande `store: doctrine` : dans le stockage `memory`, chaque processus fait sa propre clé, qu'aucun autre serveur ne
peut vérifier.
Remplacez-la à intervalles réguliers, ou tout de suite après une fuite :

```sh
bin/console phil:activitypub:rotate-key alice
```

La nouvelle clé a un nouvel identifiant, l'ancienne est effacée, et les serveurs des abonnés reçoivent un `Update` de
l'acteur. Les livraisons en attente partent signées par la nouvelle clé.

## Les pages

Avec `pages.actor`, le bundle écoute `phil/publishing` : une page mise en ligne est annoncée, une page qui revient changée
est mise à jour, une page retirée est supprimée. Une page que les moteurs de recherche ne peuvent pas indexer n'est pas
annoncée. Un service `PageNotes` écrit le texte, ou renvoie `null` pour laisser une page de côté. Un échec est journalisé
et n'empêche jamais la page d'être publiée.

## La page de partage

Avec `share.enabled`, un bouton mène à une page qui demande son serveur au lecteur et lui montre le lien qui partage
l'adresse depuis ce serveur :

```twig
{{ include('@PhilActivitypub/share_button.html.twig', {url: url('app_article', {slug: article.slug}), title: article.title}, with_context = false) }}
```

Seules les adresses des `hosts` se partagent. Le site ne redirige jamais de lui-même vers le serveur, et ne garde pas ce
que le lecteur a écrit, qu'il reçoit par `POST`, hors des adresses que gardent les journaux. Le bouton nomme l'hôte où
mène le lien, et un formulaire envoyé par un autre site est refusé par `403`. Un gabarit à vous met la variable `host`,
pas `server`, dans le texte du bouton.

## Le départ d'un acteur

Quand un membre désactive la fédération, `Departure::announce()` demande aux serveurs de ses abonnés, et des acteurs
qu'il suit, d'effacer l'acteur. Appelez-le pendant que `LocalActors` renvoie encore l'acteur, dont la clé signe les
livraisons ; une fois qu'elles sont parties, cessez de le renvoyer et appelez `Departure::erase()`, qui efface ses
abonnés, ses abonnements, ses textes et ses clés. Aucun serveur ne peut être forcé d'effacer ce qu'il a reçu.

Avec `delivery: messenger`, les textes de l'acteur qui attendent encore cessent de partir dès l'appel de `announce()`,
sans attendre `erase()` ; ceux qu'un groupe relaie aussi. Seule l'annonce part. La marque qui les retient reste dans
`phil_activitypub_objects` jusqu'à `erase()` : un acteur qui revient n'envoie rien avant l'effacement de ses données.
