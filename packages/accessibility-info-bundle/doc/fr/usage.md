<!-- phil-dev source-sha256=4830974297aa85eb720751562ebd8d879e2dc4e6b2c5fe149494ea536220d847 -->
# Utilisation

## Publier les renseignements

L'application écrit les renseignements de chaque lieu ou événement sous une clé — 1 à 64 lettres minuscules, chiffres
ou `-` — par `InfoStore` :

```php
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

$infos->save(InfoKey::of('salon-2026'), $info); // un AccessibilityInfo de phil/accessibility-info
```

La page publique est alors servie à `/accessibility-info/salon-2026` en anglais et à `/infos-accessibilite/salon-2026`
en français : le résumé pour les fauteuils roulants, les interruptions en cours ou annoncées d'abord, puis chaque
morceau que demande CAN-ASC-5.2.1 et que les renseignements contiennent. Les textes de l'organisation gardent leurs
sauts de ligne ; un plan ou une photo n'est lié que si sa référence est une adresse `https://` ou un chemin du site. La
page porte la description schema.org du lieu — un `Event` dans un `Place` pour un événement — avec ses valeurs
`amenityFeature`.

## La page des organisateurs

`/accessibility-info/salon-2026/organizer` (`/infos-accessibilite/salon-2026/organisation`) énumère ce que la norme
demande de publier et qui manque encore, chacun avec son paragraphe, comme `13.2 a) i` pour le plan. Symfony Security
décide qui l'ouvre : l'attribut configuré, `ROLE_ADMIN` par défaut, est vérifié sur la clé avant que les renseignements
soient cherchés, si bien qu'un refus ne dit pas si la clé existe. La page n'est jamais mise en cache.

## Les besoins d'accès des participants

Avec `access_needs.enabled`, l'application garde ce que chaque participant déclare avoir besoin — des soutiens des
renseignements, une personne de soutien, une note dans ses propres mots — par `AccessNeedsVault`, depuis son propre
formulaire d'inscription :

```php
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;

$vault->declare($key, $user->getUserIdentifier(), AccessNeeds::of([Feature::QuebecSignLanguage], supportPerson: true, note: 'Première rangée'));
$vault->of($key, $user->getUserIdentifier());       // ce qu'il a déclaré, pour le lui montrer de nouveau
$vault->withdraw($key, $user->getUserIdentifier()); // ne déclarer aucun besoin les retire aussi
```

Les besoins sont scellés avant d'atteindre le magasin, liés à la clé et au participant : une valeur scellée copiée dans
une autre rangée ne s'ouvre pas. La page des organisateurs les ouvre tous, compte chaque élément et le met en regard des
renseignements : fourni, sur demande et à organiser, ou pas offert du tout. Le coffre ne vérifie pas qui l'appelle ;
l'application l'appelle pour le participant lui-même, et seule la page des organisateurs lit les besoins de tous.

La note peut contenir des détails de santé : l'application ne garde les besoins que le temps que l'événement l'exige et
les retire ensuite, comme le dit sa politique de confidentialité.

Quand phil/privacy-bundle est installé, `AccessNeedsPrivacy` se joint aux demandes d'accès et d'effacement d'une
personne, sans rien configurer : il donne chaque besoin que le participant a déclaré, et les supprime tous, comme module
`accessibility_info`. La personne est l'identifiant de participant avec lequel l'application déclare. Les besoins qui ne
s'ouvrent plus sont nommés par leur clé dans l'export, et supprimés comme les autres. Sans ce bundle, appelez
`$vault->everythingOf()` et `$vault->forget()`.
