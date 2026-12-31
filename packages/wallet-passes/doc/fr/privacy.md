<!-- phil-dev source-sha256=8222b22031bf0384589f65948d8e25b0cccaaebcfa11972b8bb4dc7f449cdf14 -->
# Vie privée et limites

## Ce qui part chez qui

La bibliothèque ne garde rien.

| À | Quoi |
|---|---|
| Apple | Le jeton de notification de l'appareil, et une notification vide. Le passe va de votre serveur au téléphone. |
| Google | Tout ce qui est sur la classe et l'objet, message du code-barres compris. Le nom du titulaire seulement si vous le donnez. |

Une personne peut aussi partager les passes entre ses propres appareils par iCloud ou par son compte Google : c'est son
choix.

## Exporter

À une personne qui demande ses données, donnez les passes, le portefeuille de chacun et les dates. Ni le jeton de
notification ni l'identifiant de l'appareil ne se montrent en clair : dites combien d'appareils.

## Effacer

- **Apple** : supprimez les inscriptions et les appareils. Un fichier déjà dans un téléphone ne peut pas être effacé à
  distance.
- **Google** : il n'y a pas de suppression. Appelez `putObject()` avec les mêmes identifiants, sans le nom, et avec
  `ObjectState::Inactive`. `setState()` seul y laisserait le nom.

Un billet vendu peut rester valide ensuite : c'est à l'application d'en décider.

## Limites

- Un téléphone sans réseau peut montrer un vieux billet. **C'est la porte qui décide**, jamais le passe.
- `sharingProhibited` retire le bouton de partage, mais n'empêche ni une copie ni une capture d'écran.
- Une notification d'Apple peut se perdre : le téléphone demande aussi de temps en temps.
- Un compte neuf chez Google est en mode démo, pour ses comptes d'essai seulement.
- Le paquet n'a pas encore été essayé sur un téléphone.

| Quoi | Au plus |
|---|---|
| Une image | 1 Mio |
| Un fichier `.pkpass` | 5 Mio |
| Le message d'un code-barres | 512 octets |
| Les langues d'un texte | 10 |
| Un texte | 4 096 caractères |
| Le numéro de série | 64 caractères |
| Le lien de Google | 1 800 caractères |
