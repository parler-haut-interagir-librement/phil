<!-- phil-dev source-sha256=81fa43c0822cec4466ea25083797966b4540d9e5594826a19717b58b1fc47920 -->
# Annonces

Une `Announcement` est un message de la barre. C'est une valeur : une modification construit une nouvelle annonce avec
le même identifiant, que `Board::replace()` met à la place de l'ancienne.

```php
use Phil\AnnouncementBar\Announcement;
use Phil\AnnouncementBar\AnnouncementLink;
use Phil\AnnouncementBar\Level;

$announcement = new Announcement(
    id: 'new-hours',
    message: 'From May 1, the front desk opens at 10.',
    level: Level::Info,
    link: new AnnouncementLink('/hours', 'See the new hours'),
    startsAt: new DateTimeImmutable('2027-04-20 08:00', $zone),
    endsAt: new DateTimeImmutable('2027-05-08 00:00', $zone),
    dismissible: true,
);
```

## L'identifiant

Choisi par l'application et stable pendant qu'on modifie l'annonce : lettres ASCII minuscules, chiffres et traits
d'union intérieurs, 64 au plus, comme `spring-sale-2027` ou le numéro d'une ligne de base de données. Il nomme
l'annonce dans le tableau et dans les fermetures du visiteur.

## Le message

Une ligne de texte brut, 280 caractères au plus une fois rogné : une barre tient une ligne sur un grand écran et deux
ou trois sur un téléphone. Les caractères de contrôle, les sauts de ligne ainsi que les imbrications, remplacements et
isolats bidirectionnels sont refusés, car ils peuvent faire lire un texte autrement que ce qu'il dit ; les écritures
de droite à gauche sont les bienvenues. Le texte n'est pas du balisage : l'application l'échappe comme n'importe quel
autre texte, ce que Twig fait par défaut.

## Le lien

`AnnouncementLink` contient une cible et un libellé de 80 caractères au plus.

- Une cible qui commence par une seule `/` est un chemin du site, gardé tel quel, requête et fragment compris ; une
  barre oblique inverse ou une espace est refusée.
- Toute autre cible doit être une adresse `http` ou `https` absolue. `phil/url` la lit comme un navigateur et la
  normalise : `HTTPS://Example.ORG:443/notice` devient `https://example.org/notice`. `external` est alors vrai, pour
  une application qui signale ces liens.
- `javascript:`, `data:`, `mailto:`, `//host` et `/\host` sont refusés.

## Le niveau

`Level` dit à quel point une annonce est pressante.

| Niveau | Pour | Rôle ARIA |
|---|---|---|
| `Info` | Une nouvelle ou un rappel : une vente, une ouverture, une nouvelle fonctionnalité | `region` |
| `Warning` | Ce qui peut changer ce que fait le visiteur : un retard, un entretien planifié | `region` |
| `Urgent` | Ce que le visiteur doit savoir tout de suite : une panne, une annulation, un avis de sécurité | `alert` |

`precedes()` ordonne les niveaux : urgent avant avertissement, avertissement avant info. Le tableau s'en sert pour
choisir.

## La période

`startsAt` et `endsAt` sont des instants facultatifs. L'annonce est en vigueur de son début, inclus, à sa fin, exclue ;
une fin qui ne suit pas le début est refusée. `isLiveAt($now)` dit si elle est en vigueur.

## Fermable ou non

Une annonce fermable disparaît pour le visiteur qui l'a fermée. Une annonce qui doit rester visible, comme un avis de
panne, définit `dismissible: false` : elle s'affiche quoi que le visiteur ait fermé auparavant.

## L'empreinte

`fingerprint()` donne seize chiffres hexadécimaux d'une empreinte SHA-256 de ce que lit le visiteur : le niveau, le
message, la cible et le libellé du lien. La période, le public et l'identifiant ne la changent pas : déplacer la fin
d'une annonce ne la fait pas revenir chez les visiteurs qui l'ont fermée, alors que la reformuler le fait.
`dismissalKey()` donne `<id>.<fingerprint>`, la clé sous laquelle une fermeture est gardée.
