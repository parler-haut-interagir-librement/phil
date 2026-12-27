<!-- phil-dev source-sha256=19cd20db68802b79ccc8782fc8521c6514f8a18e6f0da0de5f0012ca14ef34ba -->
# phil/virtual-queue

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/virtual-queue/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/virtual-queue)

**Laissez les visiteurs faire la file d'un kiosque ou d'une activité depuis leur téléphone : appels à tour de rôle ou
par groupe d'embarquement, fenêtre de retour, et attente estimée sur le rythme réel.**

phil/virtual-queue est une bibliothèque PHP simple. Un visiteur balaie un code à un kiosque, à un manège ou à une table
de démonstration, reçoit un billet et s'éloigne ; le personnel appelle les groupes suivants quand il y a de la place,
chaque visiteur appelé a une fenêtre de retour pour revenir, et chacun voit sa place et une attente estimée qui suit le
rythme réellement mesuré. La bibliothèque tient les règles et l'état d'une file ; l'application la stocke, l'affiche et
envoie les messages.

- **Des billets sans compte** : un code court de dix caractères, 50 bits aléatoires, qu'un visiteur lit sur un écran,
  tape sur un téléphone ou balaie depuis un code QR ; les fautes de frappe comme `O` pour `0` sont pardonnées.
- **Des appels par places** : le personnel appelle autant de groupes qu'il y a de places libres, dans l'ordre ; un
  groupe trop grand attend l'appel suivant, ou laisse les groupes plus petits derrière lui combler les places quand le
  personnel le demande. Un billet peut aussi être appelé hors de son tour.
- **Des groupes d'embarquement** : quand la demande dépasse ce qu'une journée peut servir, les billets tombent dans des
  groupes de taille fixe que le personnel ouvre l'un après l'autre.
- **Une fenêtre de retour** : un visiteur appelé a un temps donné pour venir ; passé ce temps, le billet est manqué, et
  le personnel peut le remettre dans la file avec son numéro, autant de fois que la politique le permet.
- **Plus de temps** : un visiteur qui n'est pas prêt recule derrière les groupes suivants et garde son billet, sans
  passer par le personnel.
- **Des attentes estimées** : les groupes devant multipliés par le rythme mesuré sur les groupes servis pendant la
  dernière demi-heure, ou par le temps de service configuré tant que trop peu l'ont été.
- **Des rappels** : la file liste les visiteurs dont le tour approche — quelques groupes devant, ou quelques minutes —,
  une fois chacun, pour que l'application les avise.
- **Sûr à stocker** : une file s'encode en JSON versionné, décodé dans une limite de taille et de profondeur, chaque
  membre vérifié ; sa version permet à l'application de l'enregistrer seulement par-dessus l'état qu'elle a chargé.
- **Sûr en mode worker** : rien n'est gardé hors de la file, donc un seul worker de longue durée sert n'importe quel
  nombre de files.

## État

| Partie | État |
|---|---|
| Les politiques, les billets et leurs états | Implémenté et testé |
| L'arrivée, l'appel par places, le service, le départ | Implémenté et testé |
| Les groupes d'embarquement | Implémenté et testé |
| La fenêtre de retour, les billets manqués et les remises en file | Implémenté et testé |
| Les reculs | Implémenté et testé |
| Les estimations d'attente et les rappels | Implémenté et testé |
| Les chiffres par jour, avec leur export CSV | Implémenté et testé |
| Les codes de billet | Implémenté et testé |
| Le codec JSON d'une file | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première file. |
| [Appels](doc/fr/calls.md) | L'arrivée, les appels par places, les groupes, la fenêtre de retour, le service et le départ. |
| [Estimations et rappels](doc/fr/estimates.md) | Comment les attentes sont estimées et quand les visiteurs reçoivent un rappel. |
| [Chiffres par jour](doc/fr/figures.md) | La part des absents et les attentes réelles, avec un export CSV. |
| [Stockage](doc/fr/storage.md) | Le codec JSON, les versions, les verrous et les codes de billet. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/virtual-queue
```

```php
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\QueuePolicy;
use Phil\VirtualQueue\TicketCode;

$line = new Line(new QueuePolicy(capacity: 400, maxPartySize: 6, returnWindow: 600));

// A visitor scans the booth's code.
$ticket = $line->join(TicketCode::generate(), partySize: 3, now: $clock->now());
$line->estimate($ticket->id, $clock->now())->minutes();   // 0: nobody is ahead

// The staff have eight seats free.
foreach ($line->callNext(8, $clock->now()) as $called) {
    $bus->dispatch(new TicketCalled($called->id));
}

$line->serve($ticket->id, $clock->now());
```

## Prérequis

PHP 8.5 ou une version plus récente, et rien d'autre.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
