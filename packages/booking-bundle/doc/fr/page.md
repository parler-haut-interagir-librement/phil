<!-- phil-dev source-sha256=ea0efa133c2200b2ef03b16421b15756ebad2d660327f47d5751d15a41b09a9b -->
# La page de réservation

La page laisse un visiteur choisir un départ libre et le réserver, sans compte et sans JavaScript. D'autres sites
peuvent la montrer dans un cadre. Elle est éteinte tant que `phil_booking.page` n'est pas activé.

## La mettre en place

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    page:
        types:
            consultation:
                label: Consultation
```

```yaml
# config/routes/phil_booking.yaml
phil_booking:
    resource: '@PhilBookingBundle/config/routes.php'
    prefix: /booking
```

La recette Flex écrit les deux fichiers. Créez les tables avec vos migrations, installez les fichiers publics avec
`bin/console assets:install`, et planifiez deux commandes : `phil:reservation:expire-holds` toutes les quelques minutes,
qui libère les départs dont le dépôt n'a pas été payé, et `phil:booking:purge` une fois par jour, qui efface les noms,
les adresses et les notes des anciens rendez-vous.

La page est alors à `/booking/consultation`. Elle liste les départs libres de sept jours à l'heure de la ressource,
jusqu'à un an d'avance. Un départ pris pendant que le formulaire se remplissait est refusé avec sa raison, et ce qui
était écrit reste. Un rendez-vous se déplace vers une heure qui ne chevauche pas la sienne : celles qui la chevauchent
ne sont pas listées.

| Route | Adresse sous le préfixe |
|---|---|
| `phil_booking_page` | `/{type}` |
| `phil_booking_appointment` | `/appointment/{reservation}/{signature}` |
| `phil_booking_calendar` | `/appointment/{reservation}/{signature}/appointment.ics` |
| `phil_booking_cancel`, `phil_booking_move`, `phil_booking_pay` | `/appointment/{reservation}/{signature}/cancel`, `/move`, `/pay` |
| `phil_booking_proposal` | `/proposal/{proposal}/{signature}` |

La page étend sa propre petite mise en page, ou le gabarit nommé par `layout`, qui définit les blocs `title` et
`content`. Les gabarits se remplacent comme ceux de tout bundle, sous `templates/bundles/PhilBookingBundle/`.

## Dans un autre site

Nommez le site dans `embed_origins` ; le navigateur y montre la page dans un cadre, et nulle part ailleurs.

```yaml
phil_booking:
    page:
        embed_origins: ['https://example.org']
```

```html
<script src="https://booking.example.com/bundles/philbooking/embed.js" defer></script>

<phil-booking src="https://booking.example.com/booking/consultation" label="Book a consultation">
    <a href="https://booking.example.com/booking/consultation">Book a consultation</a>
</phil-booking>
```

L'élément crée un cadre aussi haut que la page. Le lien à l'intérieur reste pour qui n'a pas JavaScript. La page
n'ouvre aucune session : son formulaire est protégé par la vérification CSRF sans état de Symfony, et le visiteur est
anonyme dans un cadre.

## Après la réservation

Le visiteur arrive sur la page du rendez-vous, dont l'adresse est signée : qui la possède peut ouvrir le rendez-vous,
alors ne l'envoyez qu'à la personne qui a réservé. Elle donne un fichier iCalendar une fois le rendez-vous réservé, et
permet de déplacer ou d'annuler selon la politique, avec un motif facultatif. `continue_url` ajoute un lien à suivre. Le
bundle n'envoie aucun message : écoutez `AppointmentBooked` et `AppointmentCancelled`.

```php
use Phil\BookingBundle\Application\{GuestBookings, GuestLinks};
use Phil\BookingBundle\Domain\Event\AppointmentBooked;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class SendConfirmation
{
    public function __construct(private GuestBookings $bookings, private GuestLinks $links)
    {
    }

    public function __invoke(AppointmentBooked $event): void
    {
        $guest = $this->bookings->get($event->reservationId);
        $address = $this->links->appointment($guest->reservation);
        // Send $address to $guest->email.
    }
}
```

Un organisateur annule par `$bookings->cancel($reservation, byOrganiser: true)` et note une absence par
`$bookings->noShow($reservation)`. Utilisez-les pour un rendez-vous de la page plutôt que `Appointments`, qui ne sait
rien de son dépôt ni de son forfait.

## Liens privés

Un type avec `private: true` ne s'ouvre que par un lien privé ou une proposition. Un lien a une expiration et un nombre
d'usages ; une réservation en prend un, rendu quand son dépôt n'est jamais payé.

```php
$link = $invitations->link('consultation', new DateTimeImmutable('+7 days'), maxUses: 1);
$address = $links->privatePage($link);

$invitations->revoke($link->id);
```

## Heures proposées

Proposez jusqu'à 20 départs à une personne, qui en réserve un par une adresse signée. Les heures ne sont pas retenues :
celles prises entre-temps ne sont plus listées. La proposition se ferme quand une heure est réservée, quand elle expire
ou quand elle est retirée.

```php
$proposal = $invitations->propose('consultation', [$monday, $tuesday], new DateTimeImmutable('+3 days'), minutes: 60);
$address = $links->proposal($proposal);
```

## Dépôts

Un type avec un `deposit` est retenu, et non réservé, tant que le dépôt n'est pas payé. Le service nommé dans
`deposits` implémente `AppointmentDeposits` : `pay()` rend l'adresse où le visiteur paie, `refund()` rend l'argent.
Quand votre fournisseur de paiement confirme le paiement, appelez `depositPaid()` ; le rappeler ne nuit pas.

```php
$booked = $bookings->depositPaid($reservation);
```

Si la retenue a expiré entre-temps, le rendez-vous est réservé quand son heure est encore libre, et remboursé sinon.
L'usage du lien privé, rendu avec la retenue, n'est pas repris. Quand le paiement et une annulation se croisent au même
instant, l'un des deux lève l'`OptimisticLockException` de Doctrine : rappelez `depositPaid()`, quel que soit celui des
deux, et le rendez-vous finit réservé et payé, ou annulé et remboursé. Un remboursement qui échoue pendant une
annulation est noté au journal, et le dépôt reste `paid` : rappelez `depositPaid()` pour le reprendre. Un dépôt tient
lieu de frais : il est gardé passé le préavis et pour une absence ; un type avec dépôt ne déclare donc ni `late_fee` ni
`no_show_fee`.

## Forfaits de séances

Avec `phil_booking.packages: true` et `phil/commerce-stored-value-bundle`, une personne paie plusieurs séances
d'avance. Vendez le forfait une fois sa commande payée ; la même référence ne vend jamais deux fois. De
deux appels au même instant, le second échoue sur la référence unique : refait, il rend le forfait.

```php
use Phil\BookingBundle\Application\SessionPackages;
use Phil\Money\{Currency, Money};

$package = $packages->sell($user->id(), 10, Money::of(6000, Currency::of('CAD')), ['consultation'], reference: 'order-1042-1');
$packages->left($package); // 10
```

La page offre les forfaits de la personne connectée, que le service nommé dans `holder`, une implémentation de
`CurrentHolder`, identifie. Une séance est rendue quand le rendez-vous est annulé à temps ou par l'organisateur.

## Questions

Avec `phil/forms-bundle`, `form` nomme le formulaire dont les questions sont posées avec le nom et l'adresse. Les
réponses sont gardées par ce bundle, et retirées si la réservation échoue. La preuve de travail de
`phil/spam-protection-bundle` n'est pas demandée ici, puisque la page fonctionne sans script : la limite par réseau et
le jeton CSRF protègent les questions comme le reste du formulaire. Tant que ce formulaire est fermé, le type ne se
réserve pas sur la page.

## Vie privée et limites

Le bundle garde le nom, l'adresse et la note de chaque rendez-vous jusqu'à `retention_days` après sa fin. Avec
`phil/privacy-bundle`, ils entrent dans l'export et l'effacement des données d'une personne, demandés par l'identifiant
de `holder` ou, pour un visiteur qui n'était pas connecté, par l'adresse. Les forfaits restent. C'est à
`phil/reservation-bundle`, depuis sa 0.3.0-alpha, d'exporter et d'effacer l'identifiant porté par la réservation : quel
que soit celui des deux bundles qui passe en premier, les rendez-vous de l'identifiant sont supprimés. Avec
`phil_booking.analytics_site`, les annulations sont comptées dans `phil/analytics-bundle` par l'événement
`appointment_cancelled`, avec les dimensions `reason`, `type` et `by`, que le site déclare ; rien de la personne n'est
envoyé.

Un réseau réserve au plus 10 fois en 10 minutes par défaut. Les adresses sont signées par des clés dérivées de
`secret` : le changer ferme toutes les adresses données.
