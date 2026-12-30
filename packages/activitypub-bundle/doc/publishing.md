# Publishing and following

## Texts

`Publisher` publishes a `Note`, an `Article` or a `Page` of an actor of the site:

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

The text is kept, served at its address, listed in the outbox of its actor when it is public, and delivered to the
followers. `update()` replaces it, `delete()` leaves a Tombstone at its address. A text is public unless `to` says
otherwise; one whose `to` and `cc` name neither the public nor the followers goes only to the actors given to `create()`.
It cannot change from public to private: delete it and publish another.

To answer or mention someone, name them in `inReplyTo`, `to` and `mentions`, and give them to the method, which delivers
the text to them too: `$publisher->create($alice, $reply, [$bob])`. Give them again to `update()` and `delete()`.

The content is HTML that the application wrote or cleaned; the bundle sends it as it is.

## Replies received

`ReplyReceived` hands a reply whose `inReplyTo` is an address of one of the `hosts`: a page, or a text of the
`Publisher`. Its content is the HTML of a stranger: moderate it, and clean it with `symfony/html-sanitizer` before
showing it. Show on the page only a reply whose `isPublic()` is true: another one was written to its readers alone. A
reply its author changed arrives again, `updated`; one deleted arrives as a `Delete`, by `ActivityReceived`. When the
author is gone, `RemoteActorGone` says so: erase what the application kept of them.

## Following

```php
$bob = $finder->find('@bob@remote.example');
$follows->follow($alice, $bob);
$follows->unfollow($alice, $bob->id);
```

`ActorFinder` reads `@name@host`, and `!group@host` for a group of Lemmy or Mbin, by WebFinger. The host comes from a
member and each search makes requests to other servers: bound how often one may search. A follow counts once the other
actor accepted it, `Following::$accepted`.

## Approving followers

An actor made with `manuallyApprovesFollowers: true` shows as locked on the other servers. `FollowRequested` says that a
follow waits, and `Followers` answers it:

```php
foreach ($followers->pending($alice) as $request) {
    $followers->accept($alice, $request->follower->actor); // or reject()
}
```

## Groups

Lemmy and Mbin read a group as an actor of the type `Group` that announces what its members write (FEP-1b12). Nothing is
announced by itself: call `GroupRelay` once the activity is moderated.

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

A `Create` is announced twice: whole, for Lemmy and Mbin, and by its address, for Mastodon. An `Announce` is never
announced again. Announce the `Update` and the `Delete` of the members too: a delivery still waiting then no longer brings
the former text back.

An activity received inside the `Announce` of a group of another server is that group's word: nothing in it proves who
wrote it.

## Votes

`Votes` sends the likes and dislikes of the members to the author of an object, or to its group, only when
`federate_votes` is on. Any server that receives a vote reads who voted: tell the members first. `undo()` always leaves,
for the votes sent before the option was turned off.

## Keys

`KeyRing` makes the key of an actor the first time `LocalActors` asks for it, and seals the private one with `key_secret`.
It needs `store: doctrine`: in the `memory` store, each process makes a key of its own, which no other server can check.
Replace it on a schedule, or at once after a leak:

```sh
bin/console phil:activitypub:rotate-key alice
```

The new key has a new id, the old one is erased, and the followers' servers receive an `Update` of the actor. The
deliveries that wait leave signed by the new key.

## Pages

With `pages.actor`, the bundle listens to `phil/publishing`: a page that goes online is announced, one that comes back
changed is updated, one that goes offline is deleted. A page that search engines may not index is not announced. A
`PageNotes` service writes the text, or returns `null` to leave a page out. A failure is logged and never keeps the page
from being published.

## The share page

With `share.enabled`, a button leads to a page that asks the reader for their server and shows them the link that shares
the address from it:

```twig
{{ include('@PhilActivitypub/share_button.html.twig', {url: url('app_article', {slug: article.slug}), title: article.title}, with_context = false) }}
```

Only the addresses of the `hosts` are shared. The site never redirects to the server by itself, and does not keep what
the reader typed, which it receives by `POST`, out of the addresses that logs keep. The button names the host the link
leads to, and a form that another site sends is refused with `403`. A template of your own puts
the variable `host`, not `server`, in the text of the button.

## The departure of an actor

When a member turns federation off, `Departure::announce()` asks the servers of its followers, and of the actors it
follows, to erase the actor. Call it while `LocalActors` still returns the actor, whose key signs the deliveries; once
they have left, stop returning it and call `Departure::erase()`, which erases its followers, follows, texts and keys. No
server can be forced to erase what it received.

With `delivery: messenger`, the texts of the actor that still wait stop leaving as soon as `announce()` is called,
without waiting for `erase()`; so do those a group relays. Only the announcement leaves. The mark that holds them back
lies in `phil_activitypub_objects` until `erase()`: an actor that comes back sends nothing before its data are erased.
