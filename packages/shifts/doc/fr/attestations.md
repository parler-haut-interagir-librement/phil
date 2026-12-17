<!-- phil-dev source-sha256=b0477c48773915ce1c7431614ae6fc87845263832e755fab63924208904e8893 -->
# Attestations et vérification des antécédents

Un rôle peut demander à un bénévole plus que le rôle lui-même : une carte de premiers soins, un certificat d'hygiène
alimentaire et, pour un rôle qui se fait auprès de mineurs, une vérification des antécédents. `Clearance\Requirements`
dit ce que chaque rôle demande ; la liste des `Attestation` du bénévole et son `BackgroundCheck` y répondent. Un quart
qui n'exige aucun rôle, ou un rôle qui n'est listé nulle part, ne demande rien.

## Ce qui est gardé

Une `Attestation`, c'est un bénévole, un type — `first-aid-card`, un identifiant en minuscules — et deux instants :
quand elle a été délivrée et quand elle expire. Ni le document ni son numéro ne sont gardés : un coordonnateur l'a vu,
et c'est tout ce qu'un quart demande.

Un `BackgroundCheck`, c'est un bénévole, l'instant de la vérification et son `CheckResult`, `Cleared` ou `NotCleared`,
et rien d'autre : ni le rapport, ni ce qu'il a trouvé, ni qui l'a fait. La durée de validité d'une vérification relève
de la politique, pas de la vérification, pour qu'une politique plus stricte s'applique aussitôt aux vérifications déjà
consignées.

## Les exigences

```php
use Phil\Shifts\Clearance\Requirements;

$requirements = new Requirements(
    attestations: ['first-aid' => ['first-aid-card'], 'kids-corner' => ['food-handling']],
    rolesWithMinors: ['kids-corner'],
    checkMonths: 36,
    noticeDays: 30,
);

$requirements->of($shift);                                // ['food-handling', 'background-check']
$requirements->missing($shift, $attestations, $check);    // what the volunteer lacks
$requirements->assertCleared($shift, $attestations, $check);
```

| Limite | Valeur |
|---|---|
| Un rôle | Les règles d'un rôle de quart. |
| Un type d'attestation | Les règles d'un identifiant de quart ; `background-check` est réservé à la vérification. |
| `checkMonths` | 1 à 120 mois de validité d'une vérification, 36 par défaut. |
| `noticeDays` | 1 à 365 jours avant une expiration pour en donner l'avis, 30 par défaut. |

Ce que le quart demande doit valoir pour **toute sa fenêtre** :

- une attestation délivrée au plus tard au début du quart et qui expire à sa fin ou après ;
- une vérification faite au plus tard au début, `Cleared`, dont les mois de validité atteignent la fin.

`assertCleared()` lève une `ShiftRefused` avec `shift.background_check_required` quand la vérification manque, n'est
pas favorable ou est trop ancienne, sinon `shift.attestation_required` quand une attestation manque. La vérification
est signalée d'abord, puisque c'est celle qu'un coordonnateur ne peut régler sur place.

`Roster` ne lit pas les exigences : une application appelle `assertCleared()` avant d'inscrire un bénévole, de
l'affecter ou de lui laisser prendre un échange. phil/shifts-bundle le fait à chaque chemin, affectation par un
coordonnateur comprise.

## Expiration et avis

`notices()` donne un `ExpiryNotice` pour chaque attestation, et chaque vérification **favorable**, encore valide
maintenant et qui expire dans les jours d'avis : le bénévole, le type — `background-check` pour une vérification — et
l'instant. Un écouteur envoie le message ; l'avis ne contient aucune adresse.

Une attestation expire à son `expiresAt` ; une vérification à `expiryOf()`, son instant plus les mois de la politique.
Une fois expirées, ni l'une ni l'autre ne comptent pour un quart, et un magasin les purge : `checksExpiredBy()` donne
l'instant auquel, ou avant lequel, une vérification a expiré.
