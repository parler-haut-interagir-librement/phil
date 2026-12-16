<!-- phil-dev source-sha256=23b51ebc58cbe0f13d37888b6e17c88e74052f6f91a03d0d7097fb721f9155b7 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder le fuseau du compte | Enregistrez sur votre compte, par son nom, le `DateTimeZone` que rend `TimeZoneOffer::accept()` |
| Retenir une proposition refusée | Gardez un indicateur sur le compte ou dans un témoin, et passez-le à `TimeZoneOffer::shouldOffer()` |
| Écrire des heures plus courtes ou plus longues | Construisez `LocalTimeFormatter` avec d'autres cas de `FormatStyle` ; le contrôleur les suit |
| Formuler les heures | Placez les parties de `FormattedTime` dans vos propres gabarits et traductions, « chez vous » compris |
| Styler ce qu'écrivent les contrôleurs | Balisez les cibles à votre guise ; les contrôleurs ne remplissent que leur texte et `hidden` |
