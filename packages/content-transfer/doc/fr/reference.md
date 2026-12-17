<!-- phil-dev source-sha256=cf4c9aa2f9ff925cc614da6ed5e0aff6c0840a58f32db10a04a735b56cbb3afb -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Exporter` | Sur le site source : `export()` bâtit un paquet à partir de racines, jusqu'à une profondeur, une limite d'éléments et un budget d'octets. |
| `Planner` | Sur le site cible : `plan()` prévisualise un import selon les règles, sans rien écrire. |
| `Importer` | Sur le site cible : `apply()` exécute un plan en deux passes et donne un rapport. |
| `PackageJson` | `encode()` et `decode()` : un paquet en un seul document JSON, lu sans confiance. |
| `TransferPackage` | Le site source, le moment de l'export, les racines, les éléments et les octets de leurs fichiers ; `item()`, `items()`, `isRoot()`, `addressKeyOf()`, `bytesOf()`, `media()`. |
| `Item` | Un élément : sa référence, ses champs, ses références, son adresse et son fichier média. |
| `ItemRef` | Un élément du site source par type et identifiant ; `fromKey()`, `key()`, `equals()`. |
| `MediaFile` | Le nom, le type, la taille et le SHA-256 d'un fichier média ; `of()`, `matches()`. |
| `Origin` | Le site source : son identifiant et ses adresses de base ; `keyOf()`. |
| `Rules` | Les stratégies par type, par élément et par défaut, et si ce qui a déjà été reçu est gardé ; `defaults()`, `withKind()`, `withItem()`, `keepingExisting()`, `strategyFor()`. |
| `Strategy` | Copier, rattacher, rattacher ou copier, laisser. |
| `Action` | Créer, mettre à jour, garder, lier, laisser, manquant, non résolu ; `arrives()`, `writes()`. |
| `Step` | Une ligne d'un plan ou d'un rapport : un élément, son action, son identifiant sur le site cible ; `withTarget()`. |
| `TransferPlan` | L'aperçu : son paquet, ses étapes et les liens laissés ; `step()`, `count()`. |
| `TransferReport` | Ce qu'un import a fait : ses étapes et les liens laissés ; `targetOf()`, `count()`. |
| `RemainingLink` | Une adresse du site source laissée telle quelle, et l'élément où elle se trouve. |
| `Incoming` | Ce que le site cible reçoit pour créer ou mettre à jour un enregistrement ; `targetOf()`. |
| `LinkRewriter` | Trouve les adresses du site source dans un texte ou des champs, et réécrit celles qui ont une cible ; `rewrite()`, `rewriteFields()`. |
| `Identifier` | Les vérifications des types, identifiants, sites et noms de champs. |
| `InMemoryIdentityMap` | La table des correspondances en mémoire. |
| `Contract\SourceSiteInterface` | Le site source : `load()`, `bytesOf()`. |
| `Contract\TargetSiteInterface` | Le site cible : `exists()`, `find()`, `create()`, `update()`, `addressOf()`. |
| `Contract\IdentityMapInterface` | Ce que le site cible a reçu : `targetOf()`, `remember()`, `forget()`. |
| `Exception\ContentTransferExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidTransfer` | Une valeur refusée : un identifiant, un champ, une adresse, un fichier média, un paquet dont les parties ne s'accordent pas, une racine que le site source n'a pas, un export hors de ses bornes. |
| `Exception\InvalidPackage` | Un document JSON refusé : trop gros, pas du JSON, d'un autre format ou d'une autre version, ou avec une partie hors de ses bornes. |
