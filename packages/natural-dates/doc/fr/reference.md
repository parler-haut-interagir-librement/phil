<!-- phil-dev source-sha256=1497adafffbf84c02c1b50566443633ebf0e9120f70b8c440a9373c1a12f19f8 -->
<!-- phil-dev source-sha256=0 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `DateReader` | Lit un texte dans la langue de son contexte ; le français et l'anglais par défaut. |
| `ReadingContext` | Le moment de référence, le fuseau, l'étiquette de langue et la `Preference` d'une lecture. |
| `Preference` | Si une date incomplète penche vers l'avenir ou vers le passé. |
| `Reading` | Le début, la fin exclusive et la précision d'un texte lu ; sa question, son empreinte et sa confirmation. |
| `Precision` | La précision d'une lecture : une minute, un moment de la journée, un jour, des jours, une semaine, un mois, une saison, une année. |
| `ConfirmedDate` | Une lecture que la personne a confirmée, enregistrée comme un tableau et relue strictement. |
| `Season` | Les saisons météorologiques, l'hiver commençant en décembre. |
| `Unit` | Les unités d'un décalage ou d'une période : minute, heure, jour, semaine, fin de semaine, mois, année. |
| `Language` | Une langue que le lecteur lit : ses mots, et sa façon de redire une lecture. |
| `Language\French`, `Language\English` | Les langues lues par défaut. |
| `Word`, `WordKind` | Ce que veut dire un mot d'une langue. |
| `Exception\NaturalDatesException` | Implémentée par chaque exception du paquet. |
| `Exception\UnreadableDate`, `Exception\Problem` | Un texte refusé, avec sa raison et le mot en cause. |
| `Exception\ImpreciseDate` | Une période demandée comme un moment. |
| `Exception\InvalidChoice` | Un jour ou une heure choisis hors de la lecture. |
| `Exception\StaleConfirmation` | Une confirmation donnée pour une autre lecture. |
| `Exception\InvalidStoredDate` | Une date confirmée enregistrée qui enfreint une règle, avec sa clé. |
| `Exception\UnsupportedLanguage` | Une étiquette de langue qu'aucune langue ne lit. |
| `Exception\InvalidLanguage` | Une langue dont le code ou les expressions enfreignent les règles. |
