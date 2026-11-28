<!-- phil-dev source-sha256=8ae1740134b4c3e23797791e85b899ce15bbe579cf9775623f33dc50b1091ec1 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Story` | Une histoire à embranchements : identifiant, révision, titre, départ, nœuds et variables, vérifiés ensemble. |
| `Node` | Un passage ou une fin : corps, titre, étiquettes, choix, effets à l'entrée, résultat. |
| `NodeKind` | Passage ou fin. |
| `Choice` | Une sortie d'un nœud : libellé, cible, condition, usage unique, affichage verrouillé, repli, effets. |
| `WhenLocked` | Cacher un choix verrouillé, ou l'afficher verrouillé. |
| `Effect` | Un changement de variable : fixer une valeur ou ajouter à un entier. |
| `EffectKind` | Fixer ou ajouter. |
| `Limits` | Les bornes des histoires, des lectures et des sources. |
| `Navigator` | Démarre une lecture, liste les choix ouverts, en prend un, adopte une lecture d'une révision antérieure. |
| `Reading` | Où en est un lecteur : nœud, variables, visites, choix utilisés, pas, derniers pas. |
| `Step` | Un choix pris : le nœud quitté, le choix, le nœud où l'on entre. |
| `ChoiceOption` | Un choix tel que le voit le lecteur : ouvert ou verrouillé, avec le résultat de sa condition. |
| `ReadingFacts` | Les faits qu'une condition lit : ceux de la lecture, puis ceux de l'application. |
| `Check\GraphChecker` | Trouve les impasses, les nœuds inatteignables, les pièges, les blocages, les faits inconnus, les fins manquantes et les boucles. |
| `Check\Report` | Les constats d'une vérification, les erreurs d'abord. |
| `Check\Finding` | Un constat : genre, nœuds, choix, sujet. |
| `Check\FindingKind` | Ce qui a été trouvé, avec sa gravité. |
| `Check\Severity` | Erreur, avertissement ou avis. |
| `Json\StoryReader` | Lit strictement la forme JSON versionnée d'une histoire. |
| `Json\StoryWriter` | Écrit la forme JSON versionnée d'une histoire, et son empreinte. |
| `Json\ReadingCodec` | Les lectures vers et depuis du JSON versionné. |
| `Twee\TweeReader` | Lit une source Twee 3 en une histoire. |
| `Twee\TweeImport` | L'histoire lue depuis Twee, et les notes de ce qui a été laissé de côté. |
| `Twee\TweeWriter` | Écrit une histoire en Twee 3. |
| `Canvas\CanvasExporter` | La carte d'une histoire comme document JSON Canvas 1.0. |
| `Exception\StoryGraphException` | Chaque exception du paquet. |
| `Exception\InvalidStory` | Une histoire refusée. |
| `Exception\InvalidReading` | Une lecture refusée, ou celle d'une autre histoire ou révision. |
| `Exception\ChoiceUnavailable` | Un choix non ouvert là où en est la lecture, avec sa raison. |
| `Exception\InvalidTwee` | Une source Twee refusée, ou une histoire que Twee ne peut exprimer. |
| `Exception\LimitExceeded` | Une borne franchie. |
| `Exception\InvalidLimit` | Une borne hors de son intervalle. |
