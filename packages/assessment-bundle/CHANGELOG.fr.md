<!-- phil-dev source-sha256=8d22de24f7d9259402da2e395d4f4e5c806ce1edf6827b9eaa0e9bec6339f255 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/assessment-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Corrigé

- Une réponse vidée avant l'enregistrement ou l'envoi est retirée. L'ancienne restait enregistrée, était remise et notée,
  et revenait dans l'export de la personne, sans rien dire. Des cases toutes décochées, pour lesquelles un navigateur
  n'envoie rien, se distinguent d'une question que la page n'avait pas par le champ caché `shown[]` : un gabarit à vous
  qui remplace `_question.html.twig` l'ajoute. En mode interactif, un essai déjà fait reste.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Les questions d'un résultat, d'une tentative à corriger et de la page d'une question sont des cartes par leur
  `article`, sans la classe `isCard`. Elles demandent `phil/ux-css` 0.9 : avec une version antérieure, elles perdent
  leur cadre.
- Les avis des pages sont marqués `data-slot="alert"`, sans la classe `isAlert`, que `phil/ux-css` 0.9 n'a plus. Il leur
  faut `phil/ux-css` 0.8 ou plus : avec une version antérieure, ils perdent leur allure.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Exige `phil/assessment` 0.1.2-alpha ; les versions antérieures ne sont plus acceptées.

### Corrigé

- Le test navigateur habille les pages avec la feuille de style de `phil/ux-css`. Il chargeait celle de la page d'essai du
  kit, qui n'habille rien, et trouvait les liens d'un tableau trop petits pour le doigt.

### Sécurité

- Exige `phil/import-wizard` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-22

### Modifié

- Le test navigateur charge la feuille de style du kit UX de sa propre copie de travail, et non plus celle du dépôt
  principal.
- La liste des tentatives à corriger lit chaque question une seule fois, quel que soit le nombre de tentatives qui
  l'ont montrée : elle lisait chaque question de chaque tentative.
- Un test tient la liste des tentatives à corriger à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour
  chaque ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- Les messages des étapes `numeric.converted`, `numeric.dimension`, `numeric.unit_refused` et `ordering.transitions`,
  et du refus `answer.unknown_unit` ; l'unité d'une question numérique à côté de son champ et dans son corrigé.
- `AssessmentTables` et `AssessmentSchemaListener` : les versions des questions et des stimuli, les évaluations, les
  adaptations et les tentatives dans cinq tables ajoutées au schéma que génère l'ORM, les clés et les identifiants
  comparés octet par octet sur MySQL et MariaDB.
- `DbalQuestionBankRepository`, `DbalAssessmentRepository` et `DbalAttemptRepository` : une version écrite une seule
  fois, une tentative écrite par-dessus sa révision pour que deux requêtes ne s'écrasent jamais l'une l'autre, et
  ajoutée sous son numéro parmi les tentatives de la personne, unique avec l'évaluation et la personne, pour que deux
  requêtes qui en commencent une en même temps n'en ajoutent jamais deux.
- `Attempts` : une tentative commencée ou reprise dans les tentatives permises, jamais plus même quand deux requêtes en
  commencent une en même temps (la seconde reprend celle que la première a ajoutée), avec l'adaptation de la personne, ses
  réponses enregistrées comme le dit le comportement, les réponses vides sautées et les réponses refusées signalées par
  position — dont un choix laissé hors du tirage de la tentative —, fermée à l'échéance du serveur après son délai de
  grâce.
- `Marking` et `BankAdministration` : les tentatives notées, les dissertations notées à la main, les tentatives
  terminées et les statistiques des questions ; les documents du format d'échange importés comme nouvelles versions, les
  fichiers CSV de questions prévisualisés puis importés par phil/import-wizard avec les lignes refusées à corriger, de
  1 Mio, 500 lignes et 32 cellules par ligne au plus : un fichier envoyé jamais lu au-delà de 1 Mio et un octet, un
  fichier plus gros refusé en 413 et un fichier incomplet en 422 avant d'être lu, chaque refus traduit.
- `AttemptPresenter`, `AttemptView` et `ItemView` : ce que montrent les écrans, les réponses attendues et la rétroaction
  seulement une fois qu'une réponse est définitive.
- Les écrans de tentative en Twig, des formulaires simples sans JavaScript, le clavier d'abord, avec les classes du kit
  PHIL UX, chaque page dans le gabarit `layout.html.twig` ou celui de l'application nommé par `phil_assessment.layout` ;
  la minuterie Stimulus qui décompte le temps du serveur et ne l'annonce à voix haute qu'à 10, 5 et 1 minute
  et à la fin.
- Les pages des correcteurs et l'administration de la banque : résultats, statistiques, dissertations, versions, imports
  et adaptations.
- `AssessmentVoter`, `AssessmentGuard` et `CsrfProtectionPass` : qui passe, répond, voit les résultats, note et gère ;
  un jeton CSRF sur chaque formulaire ; les pages refusées sans protection CSRF ni Security.
- `AssessmentPrivacy` : les tentatives et les adaptations d'une personne exportées et effacées par les contrats de
  phil/privacy-bundle.
- `phil:assessment:import`, les traductions en anglais et en français, chaque nombre avec une forme pour zéro, et la
  recette Flex.
- Le test de navigateur des écrans à 375 pixels, avec axe-core et la feuille de style du kit PHIL UX.
- La documentation dans `doc/` : installation, configuration, écrans de tentative, notation et administration, stockage
  et vie privée, points d'extension, tests et référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Le tirage et l'ordre d'une question suivent `Attempt::seedFor()`, l'identifiant de la tentative avec celui de la
  question.
- La recette Flex écrit `phil_assessment: ~` et nomme les valeurs par défaut en commentaire, plutôt que de répéter
  `grace_seconds`, `roles.grader` et `roles.manager`.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
