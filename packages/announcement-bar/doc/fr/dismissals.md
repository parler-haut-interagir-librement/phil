<!-- phil-dev source-sha256=00cf7f906c59e6c8ecb92ad8481abf1d617b6ff80665e4809cf56720b5620133 -->
# Fermetures

`Dismissals` contient les annonces qu'un visiteur a fermées, une clé par annonce : `<id>.<fingerprint>`, la version
qu'il a lue. Une annonce dont le texte, le lien ou le niveau change reçoit une nouvelle empreinte et s'affiche de
nouveau.

```php
use Phil\AnnouncementBar\Dismissals;

$dismissals = Dismissals::fromString($request->cookies->getString('announcements'));

// The visitor closes the announcement.
$dismissals = $dismissals->with($board->get('spring-sale'))->prunedTo($board->all());

$response->headers->setCookie(Cookie::create('announcements', $dismissals->toString(), '+1 year'));
```

| Méthode | Donne |
|---|---|
| `none()` | Aucune fermeture |
| `fromString($stored)` | Les fermetures d'un texte conservé |
| `has($announcement)` | Si cette version de l'annonce a été fermée |
| `with($announcement)` | Les fermetures avec cette version fermée, en remplaçant une version antérieure |
| `without($id)` | Les fermetures sans aucune version de l'annonce |
| `prunedTo($announcements)` | Seulement les versions encore publiées, ce qui garde le texte conservé court |
| `keys()` | Les clés, de la plus ancienne à la plus récente |
| `toString()` | Le texte à conserver : les clés réunies par `~` |

Les fermetures sont immuables : chaque méthode donne de nouvelles fermetures.

## Le texte conservé

Les clés sont réunies par `~` : lettres, chiffres, `-`, `.` et `~` seulement, sûrs dans un témoin, une URL et le
stockage du navigateur sans encodage. Cinquante clés au plus sont gardées ; quand une de plus est ajoutée, la plus
ancienne est retirée.

Le texte conservé vient du navigateur : `fromString()` n'échoue donc jamais. Un texte de plus de 4 100 octets ne donne
aucune fermeture, une clé non reconnue est retirée, et quand un identifiant apparaît deux fois, la clé la plus récente
l'emporte. Un témoin endommagé ne fait que réafficher des annonces.

## Où les garder

Une fermeture est une préférence que le visiteur définit, non une mesure de lui. Gardez-la là où l'application garde
ces préférences :

- un témoin de première partie, `HttpOnly` quand le serveur produit le rendu de la barre, `SameSite=Lax`, avec une
  durée de vie que la politique de confidentialité énonce ;
- le `localStorage` du navigateur, quand un contrôleur Stimulus masque la barre côté client ;
- les paramètres du membre, pour qu'une fermeture le suive d'un appareil à l'autre.

Elle n'exige aucun identifiant du visiteur et n'est jamais envoyée à un tiers.
