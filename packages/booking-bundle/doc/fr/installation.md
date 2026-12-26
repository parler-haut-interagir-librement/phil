<!-- phil-dev source-sha256=072f259777a31b643ddf9cd8f528c694f8eb6d84e4d9192dfa412c3f769375d3 -->
# Installation

```sh
composer require phil/booking-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_booking.yaml`, qui active la
[page de réservation](page.md) sans aucun type, et `config/routes/phil_booking.yaml`. Sans Flex, inscrivez le bundle
après `phil/reservation-bundle` dans `config/bundles.php` :

```php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente. Chaque type de
rendez-vous nomme une ressource de `phil/reservation-bundle` : créez-la d'abord, avec ses heures, ses tampons, sa
grille et ses rappels, puis copiez son identifiant dans la configuration.

Le bundle décrit quatre tables, `phil_booking_appointment`, `phil_booking_link`, `phil_booking_proposal` et
`phil_booking_package` : créez-les avec `bin/console doctrine:migrations:diff`. La page de réservation demande
aussi TwigBundle et `twig/extra-bundle`, ses routes, ses fichiers publics et deux commandes
[à planifier](page.md#la-mettre-en-place).
