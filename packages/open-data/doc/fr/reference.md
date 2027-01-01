<!-- phil-dev source-sha256=f204251f39f47a7fe6ed064bb11f90b7465554be2c0de5cdbf8d903fd7a29568 -->
<!-- phil-dev source-sha256=0 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `OpenData` | Publie les versions datées des jeux déclarés, les retire, revoit les agrégats selon le registre des anonymisations, liste ce qui est publié |
| `Dataset` | Un jeu de faits (`nonPersonal()`) ou un agrégat de renseignements personnels (`aggregate()`) : identifiant, textes, licence, champs, ligne du registre et seuil |
| `Field` | Une colonne : nom, type, titre et description ; vérifie et écrit ses cellules |
| `FieldType` | `string`, `integer`, `number`, `boolean` ou `date`, comme les nomme le Table Schema |
| `Licence` | Les licences ouvertes, par identifiant SPDX, avec leur titre et leur adresse |
| `Source` | Si les lignes viennent de renseignements personnels |
| `AnonymizationStatus` | `Anonymised`, `ReassessmentDue`, `NotAnonymised` ou `Unknown` |
| `Version` | Un instantané daté : son CSV, son SHA-256, sa taille, ses lignes, ses comptes supprimés, les jours des versions qu'elle a retirées, et son retrait |
| `PublishedDataset` | Un jeu avec sa dernière version encore publiée et le jour de la plus ancienne |
| `Withdrawal` | Un jeu retiré avec ses versions, la raison et le statut qui l'a causé |
| `SmallCellSuppression` | Supprime les petits nombres, puis les comptes qui les trahiraient, dans le tableau ou à côté de ses versions antérieures |
| `EarlierCounts` | Les comptes que montre une version antérieure, lus dans son fichier |
| `Csv` | Écrit un tableau en CSV RFC 4180, cellules texte neutralisées contre les formules, et le relit |
| `DataPackage` | Le `datapackage.json` d'une version (Frictionless Data Package 2.0) |
| `DcatCatalog` | Le catalogue DCAT 3 du site, en JSON-LD |
| `SchemaOrgDataset` | Le nœud `Dataset` de schema.org d'une page, pour phil/structured-data |
| `AbsoluteUrl` | Vérifie qu'une adresse est une URL http ou https absolue |
| `Contract\VersionStore` | Où les versions sont gardées, retirées comprises |
| `Contract\AnonymizationStatuses` | Lit le statut d'une ligne du registre des anonymisations un jour donné |
| `Contract\DatasetUrls` | Les adresses de la page, du fichier CSV et du `datapackage.json` d'un jeu |
| `InMemoryVersionStore`, `InMemoryAnonymizationStatuses` | Magasins pour les tests et les scripts |
| `Exception\OpenDataException` | Toutes les exceptions du paquet |
| `Exception\InvalidOpenData` | Un jeu, un champ, une cellule, une ligne ou une adresse qui enfreint une règle de sa forme |
| `Exception\PublicationRefused` | Un jeu inconnu, un jour déjà publié, passé ou à venir, un agrégat dont l'anonymisation n'est pas établie ou dont une version antérieure trahit un petit compte sans le montrer, ou une version retirée décrite |
