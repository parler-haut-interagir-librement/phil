<!-- phil-dev source-sha256=73a2ba142c600a76d52a5222cbbf2d272ad816cb3e1294ceb16b2aedd39c3c51 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `DisplayTimeZone` | Le fuseau dans lequel le serveur écrit une heure : celui du compte, sinon de l'événement, sinon du site. |
| `LocalTimeFormatter` | Écrit une heure par ICU, et les attributs avec lesquels le navigateur la réécrit. |
| `DisplayedTime` | L'instant en UTC, l'heure montrée, celle du visiteur à côté, et les attributs du `<time>`. |
| `FormattedTime` | Une heure dans un fuseau : son texte, le nom, l'abréviation et la ville du fuseau. |
| `FormatStyle` | Quelle part d'une date ou d'une heure écrire, nommée comme `Intl.DateTimeFormat` la nomme. |
| `EventTime` | Le début d'un événement : un instant, le fuseau de son lieu ou de son organisateur, et sa participation. |
| `Attendance` | En personne, où l'heure du lieu compte, ou en ligne. |
| `ReportedTimeZone` | Lit le fuseau que signale un navigateur, un nom IANA seulement. |
| `TimeZoneOffer` | S'il faut proposer le fuseau du navigateur, et le fuseau à enregistrer une fois que le visiteur accepte. |
| `Exception\TimezoneDisplayException` | Toute exception que lève la bibliothèque. |
| `Exception\InvalidTimeZone` | Un fuseau envoyé qui n'est pas un nom de fuseau IANA. |

| Contrôleur | Rôle |
|---|---|
| `phil--timezone-display--local-time` | Réécrit un `<time>` dans le fuseau du navigateur ; pour un événement en personne, ajoute l'heure du navigateur à côté de celle du lieu. |
| `phil--timezone-display--browser-time-zone` | Remplit le fuseau du navigateur dans le formulaire de la proposition, et le montre. |
