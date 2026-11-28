<!-- phil-dev source-sha256=a92de02dea3e63a660259680a66b47607ee910930a09d04bbcf863981a872f37 -->
# Réparations

Tirer de nouveau après un retrait donnerait un nouveau nom à tout le monde, alors que certains ont déjà acheté un
cadeau. `Repairer` change aussi peu de cadeaux que les règles le permettent et nomme les donneurs concernés dans
`Repair::changedGivers`, par ordre d'octets : seules ces personnes ont à apprendre un nouveau nom.

## Un retrait

`Repairer::withdraw($draw, $participant, $rules, $policy)` retire un participant. Appelons donneur la personne qui lui
offrait, et receveur la personne à qui il offrait. La première des étapes suivantes que les règles permettent est
appliquée :

| Étape | Changement | Donneurs prévenus |
|---|---|---|
| 1 | Le donneur offre au receveur. | le donneur |
| 2 | Quand les deux s'offraient mutuellement, le donneur, resté seul, se glisse entre un autre donneur et le receveur de cet autre donneur. | le donneur et cet autre donneur |
| 3 | Un autre participant se place entre le donneur et le receveur ; le donneur de ce participant prend son ancien receveur. | le donneur, le participant déplacé et son ancien donneur |
| 4 | Sauf si la politique est `SingleCycle`, le donneur et un autre donneur échangent leurs receveurs. | le donneur et cet autre donneur |

Les étapes 1 et 3 gardent le nombre de boucles, si bien qu'une boucle unique le reste ; l'étape 2 joint le donneur resté
seul à une autre boucle ; l'étape 4 joint ou scinde des boucles. Les candidats sont essayés dans un ordre brassé, à
partir du générateur donné ou de la source sécurisée du système, si bien que la réparation ne dit rien du reste du
tirage. Quand aucune étape ne s'applique, ou quand le tirage comptait moins de trois participants, `NoValidDraw::noRepair()`
nomme le participant et l'organisateur tire de nouveau.

## Une arrivée tardive

`Repairer::join($draw, $participant, $rules)` glisse le nouveau participant entre un donneur et le receveur de ce
donneur, là où les règles permettent les deux cadeaux. L'arrivant et ce donneur sont prévenus ; le nombre de boucles ne
change pas. Un tirage qui compte déjà 1 000 participants n'en accepte aucun autre, et un identifiant déjà dans le
tirage est refusé avec `InvalidInput`.

## Les règles pendant les réparations

Passez les mêmes règles que pour le tirage. Une réparation ne vérifie que les cadeaux qu'elle crée : une règle ajoutée
après le tirage qu'un cadeau intact brise n'est pas appliquée par une réparation, et exige un nouveau tirage.
