<!-- phil-dev source-sha256=57a86311a5e3d7b6309d7ebbeae0d59d29be2c64b5d2fcc7d63a6ff607c0cb71 -->
# Intégrer une fonctionnalité

## Le widget

Le widget appartient à l'application. Chargez-le à la demande du visiteur — un bouton qui charge le script et ouvre le
formulaire — plutôt que sur chaque page, et sans aucun traceur tiers : la bibliothèque ne suit pas ce que lit le
visiteur et ne tient aucune liste des visiteurs présents sur le site.

- Montrez le formulaire hors ligne quand `isAvailable()` est faux : le message ouvre quand même un clavardage, relayé.
- Au `start()`, gardez le `VisitorPass` dans la session et ne donnez à la page que l'identifiant du clavardage.
- Lisez les messages par `visitorThread()` ; avec les mises à jour Mercure du bundle, la page charge les nouveaux à
  mesure qu'ils arrivent, puisque le visiteur est un participant de la conversation.
- Mettez un limiteur de débit sur les routes qui appellent `start()` et `visitorSay()`, par adresse.

```php
$pass = $chat->start($request->getPayload()->getString('message'), $request->getPayload()->getString('name'));
$session->set('live_chat', [$pass->chat, $pass->token]);
```

## La page de l'équipe

La page de l'équipe liste `queue()`, les clavardages de l'agent par `activeOf()`, et chaque clavardage par le
`ConversationReader` du bundle, qui lit sans vérifier que le lecteur y participe. L'application vérifie que la personne
est un agent avant chacun de ces appels. Écoutez `ChatRequested` pour dire aux agents qu'un visiteur attend, et
`ChatTaken` pour retirer le clavardage de la file des autres.

## Les heures d'ouverture

Implémentez `Contract\AvailabilityInterface` sur les heures d'ouverture de `phil/opening-hours`, et ajoutez un
interrupteur si l'équipe peut fermer le clavardage à la main :

```php
final readonly class StaffHours implements AvailabilityInterface
{
    public function __construct(private OpeningHours $hours, private StaffSwitch $switch) {}

    public function isAvailableAt(DateTimeImmutable $moment): bool
    {
        return $this->switch->isOn() && $this->hours->isOpenAt($moment);
    }
}
```

## Le service d'assistance

Avec `phil/helpdesk-bundle` installé, `HelpdeskHandoff` relaie un clavardage hors ligne au service d'assistance : sa
conversation devient une demande de la file qu'il nomme, par `Helpdesk::adopt()`, sans rien recopier. Les agents de
cette file répondent depuis leur bureau, et le visiteur lit la réponse dans le clavardage ; le demandeur de la demande
est le visiteur du clavardage.

```php
use Phil\LiveChat\HelpdeskHandoff;

$chat = new LiveChat($conversations, $store, $clock, $openingHours, new HelpdeskHandoff($helpdesk, 'support'));
```

Le clavardage reste dans la file quoi que fasse le relais : un agent qui arrive avant la réponse du service
d'assistance le prend comme d'habitude. Le clavardage et la demande sont deux vues d'une même conversation. Ce que le
visiteur répond dans le clavardage ramène la demande aux agents du service d'assistance ; une fois la demande fermée, le
clavardage ne prend plus de messages non plus et lève `ChatNotOpen`, alors qu'un clavardage fermé laisse la demande
ouverte. Sans le service d'assistance, implémentez `Contract\OfflineHandoffInterface` pour prévenir
l'équipe — une notification, un message dans une boîte partagée — avec l'identifiant du clavardage.

## Le courriel de transcription

Implémentez `Contract\TranscriptMailerInterface` avec Symfony Mailer et `PlainTextTranscript` :

```php
final readonly class TranscriptMailer implements TranscriptMailerInterface
{
    public function __construct(private MailerInterface $mailer) {}

    public function send(#[\SensitiveParameter] string $address, Transcript $transcript): void
    {
        $this->mailer->send(new Email()
            ->to($address)
            ->subject('Your chat with us')
            ->text(new PlainTextTranscript(new DateTimeZone('America/Toronto'))->render($transcript)));
    }
}
```

Ne journalisez rien de l'adresse. La bibliothèque compte l'envoi avant d'appeler l'expéditeur : un courriel qui échoue
compte quand même.

## Les tâches planifiées

Appelez `closeIdle()` toutes les quelques minutes et `purge()` une fois par jour, depuis Symfony Scheduler ou une tâche
cron. Chaque appel traite cinq cents clavardages au plus ; rappelez-le tant qu'il rend un lot complet.

## La vie privée

Un clavardage ne contient ni adresse ni compte : un participant créé pour lui, un nom si le visiteur en a donné un, et
l'empreinte d'un jeton. `purge()` rend les clavardages qu'il a retirés : effacez chaque `visitor` des conversations, par
`phil/privacy-bundle` ou une tâche de l'application, pour que ses messages partent avec lui ; un clavardage relayé au
service d'assistance est aussi une demande, dont l'effacement du service d'assistance retire le demandeur. Les
événements ne portent que des identifiants.
