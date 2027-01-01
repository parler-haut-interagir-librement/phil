<!-- phil-dev source-sha256=93006fe6c8016634962aff3a4d9b10a79ae6d7fedaacbef7a19d754edd06ddce -->
# Comptoir

Chaque page fonctionne sans JavaScript et au clavier. Un `GET` ne change rien ; chaque geste est un formulaire avec son
jeton, puis une redirection. Un geste refusé montre de nouveau sa page avec les raisons, dans la langue de la page.

| Adresse | Rôle | À quoi elle sert |
|---|---|---|
| `/counter` | counter | Les locations qui partent dans les 24 heures, celles en retard, celles à régler |
| `/rentals` | counter | Les locations d'un état |
| `/rentals/new` | counter | Une nouvelle location, réservée ou seulement retenue |
| `/rentals/{id}` | counter | Une location, et les gestes que permet son état |
| `/rentals/{id}/hand-over` | counter | Les pièces sortent |
| `/rentals/{id}/take-back` | counter | Les pièces reviennent |
| `/equipment/{id}/calendar` | counter | Un mois d'un équipement, jour par jour |
| `/equipment`, `/new-equipment`, `/equipment/{id}` | admin | L'équipement, ses conditions, ses pièces mises de côté |
| `/kits`, `/new-kit`, `/kits/{id}` | admin | Les lots |
| `/my-rentals` | la personne connectée | Ses propres locations, en lecture seule |

## Une nouvelle location

Choisissez de l'équipement ou des lots, deux dates et la personne. Quand une pièce est prise, la page dit laquelle et
donne la prochaine période libre de même durée, jusqu'à 90 jours plus loin ; un bouton la met dans le formulaire. Les
listes montrent les 1 000 premiers équipements et les 1 000 premiers lots, par nom.

## La remise

Laissez les pièces vides pour prendre celles que la liste propose, ou tapez les codes de leurs étiquettes. Quand des
pièces sont encore en remise en état, la page dit jusqu'à quand, et elles ne sortent qu'une fois la case « Remettre
quand même » cochée. Le dépôt, s'il y en a un, est d'abord retenu ou noté.

## Le retour

Chaque article encore sorti a ses nombres : en bon état, abîmé, perdu. Tout est d'abord en bon état ; ce qui reste à
zéro reste sorti. Le même formulaire envoyé deux fois ne compte qu'une fois. Les pièces abîmées sont mises de côté
jusqu'à ce que quelqu'un baisse ce nombre sur la page de l'équipement. Une note dit ce qui ne va pas ; les photos
viendront dans une version suivante.

Un article retourne à sa place habituelle, ou dans le contenant dont l'identifiant est tapé.

## Le règlement

Les frais de retard et les dommages sont pris sur le dépôt, et le reste est rendu. Ce que le dépôt ne couvre pas est
montré comme restant à payer : le bundle ne l'encaisse pas.
