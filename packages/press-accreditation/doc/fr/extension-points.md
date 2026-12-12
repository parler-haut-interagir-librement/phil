<!-- phil-dev source-sha256=4294d89d9556978bfc1f46d10768261832fedbbcd18824fda47e44e78cb512c4 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ranger un bureau | Gardez `PressDeskJson::encode()` dans une colonne JSON, à côté de l'identifiant de l'événement et du dernier jour que lit la purge |
| Questionner les médias | Bâtissez le formulaire d'après l'`AccreditationPolicy` du bureau, et donnez sa réponse à `submit()` |
| Annoncer la décision | Lisez la dernière `Step` de la demande : son statut et sa `Reason`, dans la langue de l'application |
| Imprimer les badges | Rendez `badges()` avec phil/paged-media ou les gabarits de l'application |
| Ouvrir la trousse de presse | Demandez `hasAccess()` avant que phil/press-kit-bundle la serve |
| Purger après l'événement | Lancez `isDueForPurge()` selon un horaire, avec l'horloge de l'application, et rangez `purged()` |
| Remettre à une personne ses données | Donnez-lui `request()` ; effacez-les avec `withoutRequest()` |
