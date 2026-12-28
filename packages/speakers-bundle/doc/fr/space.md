<!-- phil-dev source-sha256=93f128419b8b6bcaab7f6e9199188d4622a902e2963eb79c4b468de733eb0ac1 -->
# L'espace personnel

## Le lien personnel

```php
$links->send('spring-2027', $ana->id);           // mails a fresh link, through Messenger
$issued = $links->issue('spring-2027', $ana->id); // or gives it to you, to send yourself
$issued->url->toString();
$links->revoke('spring-2027', $ana->id);          // closes every link of this speaker at this event
```

Un lien ouvre l'espace d'une personne à un événement, jusqu'à `links.lifetime` après l'événement, ou après son envoi si
l'événement est fini. Les tables ne gardent son jeton que haché avec une clé : un lien perdu se remplace, il ne se relit
jamais. Les liens déjà envoyés ouvrent jusqu'à leur révocation. Après seize liens, ou quand l'événement est reporté
au-delà de leur expiration, le lien suivant commence une nouvelle série et les précédents se ferment.

Le courriel porte le lien en clair. Quand le Mailer envoie par Messenger, ce qu'il fait par défaut si les deux sont là,
le courriel attend dans le transport de `SendEmailMessage`, et dans celui des messages en échec : gardez-les privés. Le
message de ce bundle, `SendSpeakerLink`, ne porte aucun lien : il est créé au moment d'écrire le courriel.

### Un lien perdu

Sur la page `phil_speakers_link`, une personne donne son adresse et reçoit un nouveau lien pour chaque événement dont le
lien ouvre encore. Un lien que vous n'avez jamais envoyé, que vous avez révoqué ou qui a expiré reste à donner par
vous : la page ne rouvre jamais un espace.

La réponse est la même que l'adresse soit connue ou non, et les limites comptent les deux de la même façon. Envoyez
`SendRequestedLinks` à un transport asynchrone, sinon le temps de réponse de la page peut les distinguer : voir
[Le transport asynchrone](#le-transport-asynchrone).

Chaque demande prend un des seize liens de la série : quelqu'un qui connaît l'adresse d'une personne peut, sur plusieurs
jours, fermer ses anciens liens, avec chaque fois un nouveau dans sa boîte de courriel.

Quiconque a le lien peut agir pour la personne. C'est pourquoi l'espace ne montre ni ne change jamais son adresse : seul
`Speakers::contact()` le fait. La page part avec `Referrer-Policy: no-referrer` et `no-store`. Gardez les paramètres de
l'adresse de cette page hors de vos journaux d'accès.

## Ce qui se change, et jusqu'à quand

| Partie | Jusqu'à |
|---|---|
| Profil, biographie pour l'événement, page publique | La fermeture du lien |
| Titre et description d'une conférence, disponibilités | `editableUntil` de l'événement |
| Diapositives, messages aux inscrits | La fermeture du lien |

Une conférence a une révision : un formulaire ouvert avant le changement de quelqu'un d'autre est refusé, et ce qui y
était écrit y reste, à côté de la conférence telle qu'elle est maintenant. Une personne n'atteint que les conférences
qu'elle donne à l'événement du lien ; toute autre est introuvable.

## Diapositives

Les diapositives sont une adresse Web ou un fichier : PDF, PowerPoint (`.pptx`) ou OpenDocument (`.odp`). Le type se lit
dans le contenu, pas dans le nom, et une présentation avec des macros est refusée. Un fichier est pour les personnes de
la conférence, ou pour tous une fois la conférence publiée ; il part toujours en téléchargement, votre site ne l'affiche
jamais.

Les fichiers vont dans `slides.directory`, que le serveur Web ne doit pas servir. Pour les analyser avec
`phil/upload-scan` :

```php
// config/services.php
$services->set(Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector::class)
    ->args([service(Phil\UploadScan\Contract\Scanner::class), service(Phil\UploadScan\ScanPolicy::class)]);
```

```yaml
# config/packages/phil_speakers.yaml
phil_speakers:
    slides:
        inspector: Phil\SpeakersBundle\Infrastructure\Scan\UploadScanInspector
```

## Les inscrits

Avec un `AttendeeDirectory`, l'espace montre combien de personnes sont inscrites à chaque conférence et les noms des 500
premières, jamais leurs adresses. La personne leur écrit, `messages.per_talk` fois au plus. Chaque inscrit reçoit son
propre courriel, une seule fois, qui nomme la personne et la conférence ; celui dont l'annuaire tait l'adresse n'en
reçoit pas.

Un message compte dès qu'un courriel a pu partir, même quand d'autres échouent : seul celui que la file n'a pas pris est
rendu. Un courriel qui échoue ne retient pas les autres, et Messenger l'essaie de nouveau sans récrire aux personnes déjà
servies.

### Le transport asynchrone

Envoyez tous les messages du bundle à un transport asynchrone :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            async: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            'Phil\SpeakersBundle\Application\Message\*': async
```

Lancez ensuite `php bin/console messenger:consume async`. Sans ce routage, les courriels partent pendant que la personne
attend, un courriel qui échoue lui montre une erreur même si les autres ont reçu le leur, et rien n'est essayé de
nouveau. Gardez ces messages hors d'un bus qui a le middleware `doctrine_transaction` : un échec y reprendrait la trace
de qui a été servi.

### Les vieux messages

Retirez les vieux messages, et la trace de qui les a reçus, par une tâche planifiée :

```php
$messages->purge(new DateTimeImmutable('-1 year')); // AttendeeMessages
```
