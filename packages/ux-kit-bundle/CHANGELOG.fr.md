<!-- phil-dev source-sha256=033a8eda947140033a6837bbfa61fcd0a56290bda5df6fb94b652c94d35c99b3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/ux-kit-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.11.1-alpha.

### Modifié

- Les exigences de développement acceptent `phil/almanac` 0.3, la version mineure qu'ouvre sa branche principale, en plus
  de 0.2.
- `BrowserTestCase` saute les essais d'une suite, avec la raison, quand aucune session de Chrome ne démarre ; avant,
  ils échouaient. Mettez `failOnSkipped="true"` dans la configuration d'une suite de navigateur, pour qu'une exécution
  qui n'a rien vérifié ne soit pas un succès.
- Exige `symfony/filesystem` `^8.2.3`, jusqu'ici une dépendance de développement.

### Corrigé

- `Celebration` joue de nouveau une fois ses sons activés : une méthode de son contrôleur, `context()`, était cachée par
  le `context` que Stimulus pose sur chaque contrôleur. Activer les sons, puis chaque célébration, levait « this.context
  is not a function », sans rien dessiner ni dire le message, y compris celles que demandent `Podium` et `ScratchCard`.
  La méthode s'appelle `audioContext()`. Une copie de la recette prend le nouveau contrôleur.
- Le guide d'installation dit que `ux:install` a besoin de `symfony/http-client` pour télécharger le kit, et montre
  comment installer plusieurs recettes, que la commande prend une à la fois.
- `phil:ux-kit:migrate-images` échappait deux fois ce qu'un gabarit avait déjà échappé : `&amp;` devenait `&amp;amp;`
  dans un texte de remplacement, et une adresse perdait ses paramètres. Une valeur qui contient un bloc Twig, ou les
  deux sortes de guillemets, est maintenant laissée à réécrire à la main.
- `phil:ux-kit:migrate-images --write` pouvait laisser la moitié d'un gabarit quand le disque était plein, après avoir
  dit qu'il était réécrit. Un gabarit est maintenant écrit à côté de celui qu'il remplace, puis renommé par-dessus, ses
  droits et un lien symbolique vers lui gardés. Celui qui ne peut pas être écrit reste entier et est nommé, les autres
  sont réécrits, et la commande échoue.
- `Rating` : une note entre deux étoiles, comme 2,5, est proposée et cochée dans un formulaire, où elle se perdait à
  l'envoi ; avec `required`, le choix « aucune étoile » n'est plus offert, car il laissait passer 0 ; en lecture
  seule, les étoiles montrent la demie la plus proche, trois pour 2,99.
- `Celebration` : une seconde célébration ne fait plus perdre le message de la première, ni la révélation d'un
  roulement de tambour : ils sont dits ensemble ; un message donné deux fois est dit chaque fois ; les célébrations se
  font aussi discrètes quand le stockage de session est plein ; avec `autoplay` et un premier message vide, le suivant
  s'affiche sans JavaScript.
- `Celebration` finit après sa `duration` sur un appareil lent aussi, où elle durait jusqu'à plusieurs fois plus
  longtemps : une image compte pour le temps qu'elle a pris, et les pièces avancent autant. Le temps où l'onglet est
  caché ne compte toujours pas.
- `Carousel` : le bouton pressé jusqu'à la dernière diapositive garde le focus, qui retournait en haut de la page. Il est
  `aria-disabled` plutôt que `disabled` : une règle ou un essai à vous sur `:disabled` prend `[aria-disabled="true"]`.
  Une copie de la recette prend le nouveau contrôleur.
- `phil:ux-kit:migrate-images` double la barre oblique inverse d'un texte, qu'un composant lit comme un échappement :
  `C:\new` la perdait.
- `ThemeSwitcher` : quand le navigateur refuse le stockage, le thème choisi est gardé quand le sélecteur revient dans
  la même page, par exemple après une visite Turbo. Un stockage vidé dans un autre onglet, par `localStorage.clear()`,
  redonne aussitôt le schéma du système.
- `StickyHeader` : quand la barre grandit, dans une fenêtre plus étroite ou au zoom, l'élément qui a le focus est
  ramené hors de dessous.
- `image_check()` signale un texte de remplacement fait seulement d'espaces.
- `Image`, `Picture` et `Figure` gardent le `lang` reçu : il va au texte de remplacement, à la légende, au crédit, à
  la licence et à la description, mais pas aux mots des catalogues.
- `NumberInput` : avec `step="any"`, les boutons ajoutent ou retirent un, jusqu'à la limite, alors qu'ils ne faisaient
  rien. Un bouton qui n'a plus de pas à donner le dit, comme `+` à 24 pour 12 à 30 par 12, et n'envoie plus `input` et
  `change` pour rien. Il est `aria-disabled` plutôt que `disabled`, et garde le focus, qu'il perdait en atteignant la
  limite : une règle à vous sur `:disabled` prend aussi `[aria-disabled="true"]`. Une copie de la recette prend le
  contrôleur et son noyau, où `stepped()` remplace `blocked()`.
- `ErrorSummary` : un lien ne laisse plus le focus hors de l'écran quand le contrôle est loin sous la légende de son
  ensemble.
- `Video` : une piste donnée deux fois est écrite une seule fois, et une seule piste est celle par défaut ; une langue
  privée, comme `x-elvish` ou `fr-x-joual`, est gardée.

## 0.11.0-alpha - 2026-12-26

### Modifié

- **Rupture.** Les fonctions et les constantes qu'un contrôleur du kit exportait sont dans le noyau à côté de lui :
  `moved` dans `tabs_core.js`, `iso`, `parse` et `weeks` dans `date_picker_core.js`, `hiddenAfter` dans
  `sticky_header_core.js`, et ainsi de suite ; `stored()` de `ThemeSwitcher` prend une fonction qui donne le stockage,
  puis la clé. La copie d'une recette prend ensemble son contrôleur et son noyau. Rien ne change dans la page.
- **Rupture.** Les mots d'`Image`, de `Picture`, de `Lightbox`, de `Gallery`, de `Video`, de `Carousel`, de
  `ReactionPicker`, de `Podium`, de `ScratchCard`, d'`AnimatedHeadline`, de `Celebration` et de `SeasonalDecor` viennent
  aussi des catalogues `phil_ux_kit` : plus aucune recette n'écrit d'anglais dans une page en français. Leurs props,
  `closeLabel`, `descriptionLabel`, `slideLabel`, `counter` et les autres, valent `null` par défaut ; les mots anglais ne
  changent pas. La création d'une image est dite dans la langue de la page (`Créé à l’aide de l’IA générative`), comme ce
  qu'un carrousel et ses diapositives sont annoncés être, et le nom d'un `Carousel:Item` hors d'un `Carousel`. Le
  contrôleur d'`AnimatedHeadline` ne tient plus de texte anglais : un gabarit à soi lui donne `pauseLabel` et
  `playLabel`. Ces recettes exigent `symfony/translation`, le bundle enregistré et `symfony/ux-twig-component` `^3.9` ;
  celles qui ont un contrôleur, `symfony/stimulus-bundle` `^3.9` ; `Image`, `phil/ux-kit-bundle` `^0.11`, dont les
  catalogues tiennent ses mots.

- Les diapositives de `Carousel` défilent dans un groupe qui porte son nom et prend le focus, ce que la région ne fait
  plus : les flèches le font défiler même sans le contrôleur (WCAG 2.1.1). Une copie de la recette prend `Carousel` et
  `Carousel:Content` ensemble.
- **Rupture.** `RelativeTime` écrit le moment en entier par ICU, dans la langue de la page : `dateStyle`, `timeStyle` et
  `timezone` remplacent `format`, qui écrivait `Y-m-d H:i`. Elle n'écrit plus ni classe ni `title` : une fois le temps
  écoulé écrit, la date le suit en texte caché. Le contrôleur lit le `lang` le plus proche et prend ses mots du noyau
  `relative_time_core.js`. La recette exige `twig/intl-extra`.
- **Rupture.** `Dialog`, `Sheet` et `Lightbox` ne se ferment plus au clic en dehors, qui pouvait perdre ce qu'ils
  contiennent : `closedby="closerequest"` par défaut, et `closedby="any"` avec `isLightDismiss`.
- **Rupture.** `Field:Error` et l'erreur de `LoginForm` ne prennent plus `role="alert"` : une erreur rendue avec la page
  se lit par son contrôle, qui la nomme ; une page qui en écrit une plus tard lui donne le rôle.
- **Rupture.** `Popover`, `DropdownMenu` et son sous-menu, `Tooltip` et `DatePicker` sont placés par la seule feuille de
  style, par le CSS d'ancrage, contre le bouton qui les a ouverts : les contrôleurs ne calculent plus de place, et
  `placement()`, `sideClasses()`, `data-placed` et les écouteurs de `scroll` et de `resize` disparaissent. `side` et
  `align` deviennent des classes, `isTop`, `isStart`, `isAlignedEnd`…, qui exigent `phil/ux-css` `^0.9` : une copie d'une
  recette prend ensemble ses gabarits, ses contrôleurs et la feuille de style. Un panneau qu'aucun côté de l'écran ne
  contient, et tous ceux d'un navigateur sans ancres, se pose au bas de l'écran.
- **Rupture.** `side="left"` et `side="right"` de `Popover`, de `DropdownMenu` et de `Tooltip` sont le début et la fin du
  sens de lecture, comme pour `Sheet` : de droite à gauche, `left` est à droite.
- **Rupture.** `Tooltip` n'a plus de cible `content` ni `arrow`, plus de valeur `contentSelector` ni `arrowSelector`, et
  sa flèche plus d'identifiant.
- Chaque recette exige `symfony/ux-twig-component` et `symfony/stimulus-bundle` en `^3.9`, et le kit `phil/ux-css` en
  `^0.9` : `^0.6.3` écartait toutes les versions depuis la 0.7. Le bundle exige l'extension `intl` de PHP.
- **Rupture.** Les recettes n'écrivent plus de classe pour ce que la feuille de style lit de l'élément ou du
  `data-slot` : `Image`, `Table`, `Collapsible`, un `Separator` horizontal, une `Card` de taille normale et les parties
  de `Card`, `Dialog`, `AlertDialog`, `Sheet`, `LoginForm` et `SignupForm` perdent les leurs, dont le journal de
  `phil/ux-css` donne les noms et ce qui les remplace. Une page stylée par l'une d'elles lit plutôt l'élément ou le
  `data-slot`. Une copie de recette installée plus tôt garde son apparence avec `phil/ux-css` 0.9 : ses éléments et ses
  `data-slot` sont les mêmes. `LoginForm` et `SignupForm` sont à réinstaller : leurs parties n'avaient pas de
  `data-slot`.
- **Rupture.** Les recettes n'écrivent plus de classe pour un composant ou une partie que son `data-slot` nomme déjà :
  les [notes de mise à niveau](https://github.com/ph-il/ux-css/blob/main/UPGRADE.fr.md) de `phil/ux-css` les listent,
  composant par composant. Les tonalités, les tailles, les apparences, les côtés et les états restent des classes, et
  les `data-slot` ne changent pas. Les recettes et `phil/ux-css` 0.9 vont ensemble : installez de nouveau les copies,
  les gabarits, les contrôleurs et les cœurs d'une recette d'un coup.
- **Rupture.** Le contrôleur de `DatePicker` donne aux cellules qu'il crée le `data-slot` `date-picker-day` et
  `date-picker-weekday`, et celui de `FileInput` donne à chaque fichier de sa liste `file-input-item` : les attributs
  `data-date-picker-day-class`, `data-date-picker-weekday-class` et `data-file-input-item-class` disparaissent.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Ajouté

- Un noyau en JavaScript pur pour chaque recette à comportement, sans Stimulus ni dépendance, qui reçoit en arguments ce
  qu'il lui faut : ce que fait une touche, où va le focus, ce qui est gardé des fichiers donnés. Le contrôleur le branche
  sur la page ; un autre framework ou un composant web peut prendre le noyau seul.
- `assets/listbox_core.js` et `assets/toolbar_core.js` : les touches et les déplacements d'une liste à choix simple et
  d'une barre d'outils, pour un éditeur, en attendant leurs recettes.
- `phil_ux_kit()`, le nom d'un composant du kit pour les gabarits d'un bundle, dans le sous-dossier de la configuration
  `ux_toolkit` ou de `phil_ux_kit.components.subdirectory` ; une seule fonction à la place de la copie que tenait chaque
  bundle.
- Un bundle déclare les recettes qu'appellent ses gabarits sous `extra.phil-ux-kit.recipes` de son `composer.json`. À la
  construction du conteneur, un avertissement donne celles que l'application n'a pas installées, les paquets qui les
  appellent et les commandes `ux:install` à copier ; `phil_ux_kit.recipes.check` le coupe.
- `@PhilUxKit/layout.html.twig`, la page qu'étendent les gabarits d'un bundle : la feuille de style, le lien vers le
  contenu et `main`, dans la langue de la requête, sans style à elle.
- La recette `Link` : `isExternal` et `isWanted` disent en mots cachés qu'un lien ouvre une nouvelle fenêtre ou que sa
  page est encore à créer ; `isInline` à faux pour un lien seul.
- La recette `Highlight`, le filtre `highlight_terms` et le noyau `highlight_core.js` : les mots cherchés dans des
  éléments `mark`, quels que soient leur casse, leurs accents et leurs ligatures.
- Les filtres `signed`, `value_change`, `number_compact`, `bytes` et `duration_long`, écrits par ICU.
- Le `component.json` de chaque recette : ses props, ses variantes, son contrôleur, ses messages, son accessibilité, ses
  états, ses cas limites, ses tests et ses défauts connus, vérifié contre ses gabarits.
- La cible de navigateurs des recettes, Baseline « newly available », dans le guide d'installation.
- axe-core audite chaque recette dans les tests navigateur, et de nouveau le contraste de chaque texte sous le pointeur,
  enfoncé et au focus ; la suite vérifie aussi les états en couleurs forcées. L'apparence suit `phil/ux-css` 0.9.
- La recette `Playground` : un exemple dont le lecteur change les propriétés, que le serveur rend de nouveau à chaque
  choix, par un bouton sans script.
- Le `component.json` d'une recette dit `"required": true` pour une propriété sans valeur par défaut.
- La recette `Preview`, pour les pages qui montrent des composants : une scène, claire ou sombre à part de la page, et son
  code à copier ; avec `src`, une page du site dans un cadre redimensionné par trois boutons, au clavier ou par
  glissement. Le noyau `preview_core.js` ne sait rien du cadre, pour un autre séparateur.
- `ThemeSwitcher` avec `isScoped` : le schéma d'une partie de la page, clair ou sombre, sur l'élément dont l'identifiant
  est `scope`, sans rien garder dans le navigateur.
- [La vitrine](doc/fr/showcase.md) : les pages des recettes, éteintes par défaut, leurs routes importées par
  l'application. Chaque recette a son exemple rendu, ses variantes, son bac à sable, ses props et ses fichiers, lus
  dans son README et ses manifestes ; la section `showcase` d'un `component.json` dit ce que la page ne peut pas
  deviner.
- La prop `lang` de `Preview` et de `Playground`, la langue de la scène, et le bloc `body` de
  `@PhilUxKit/layout.html.twig`, tout le contenu de `body`.
- [Défauts à ne pas reprendre](doc/fr/pitfalls.md), ce que les kits de composants ratent souvent et les règles de
  celui-ci ; un test écarte `innerHTML` et ses semblables de chaque script du kit.

### Retiré

- **Rupture.** La recette `FloatingLabel` : l'étiquette d'un champ reste au-dessus de lui.
- **Rupture.** La recette `ChartJs`, qui amenait le script d'un tiers : `Chart` et `Sparkline` dessinent sans lui, et
  `phil/svg-chart` au serveur.

### Corrigé

- `DatePicker` prend un jour que le calendrier n'a pas, comme `2026-02-30`, pour aucune date, au lieu du 2 mars.
- `BrowserTestCase::open()` montre une page qui bouge, quoi que la machine ou Panther dise de `prefers-reduced-motion` :
  lancée sans `PANTHER_NO_REDUCED_MOTION`, une suite échouait sur tout ce qu'elle voulait voir bouger. Un test qui veut
  le mouvement réduit le demande par `emulate()`, nouvelle dans la classe comme `command()`, qu'une suite n'écrit plus
  elle-même : une méthode privée de l'un de ces noms, dans une classe qui l'étend, est à retirer.
- `RelativeTime` qui dépasse sa `limit` pendant que la page est ouverte remontre la date ; elle gardait le dernier temps
  écoulé.
- Les jours d'`ActivityCalendar` ne répètent plus leur étiquette dans un `title`.
- Les exemples d'`AlertDialog` nomment une variante que `Button` a, `danger` : ils échouaient avec `destructive`.
- Deux `Tabs` aux mêmes valeurs dans une page ne partagent plus les identifiants de leurs onglets et de leurs panneaux,
  une fois que chacun a son `id`.
- Un `Tooltip` et un sous-menu ouvert suivent ce qui les a ouverts pendant que la page défile ; ils restaient où il était.

## 0.10.0-alpha - 2026-12-22

### Ajouté

- La recette `Time` : une date, une heure ou les deux, écrites en entier par ICU dans la langue de la page
  (`format_datetime` de `twig/intl-extra`) dans les styles de `dateStyle` et `timeStyle`, dans un `time` dont le
  `datetime` est l'instant, ou le jour pour une date seule, sans classe, habillé par la base de `phil/ux-css` ; jamais
  de `Y-m-d` ni de `H:i` écrits à la main. `hasZone` nomme le fuseau après l'heure, en court ou en long ; `locale` écrit
  une autre langue, dans `lang`. Avec `isLocal`, le contrôleur `time` réécrit le moment dans le fuseau du navigateur et
  dit que c'est l'heure du lecteur ; sans script, l'heure du serveur reste, son fuseau nommé. Ses mots viennent du noyau
  `time_core.js`, sans Stimulus ni DOM, testé seul. Rien n'est écrit pour un moment manquant. Le `component.json` de la
  recette décrit ses props, ses états, ses cas limites et ses tests.
- Les catalogues du domaine `phil_ux_kit`, en anglais et en français, sous `translations/` : le bundle donne les mots
  des recettes à l'application, qui remplace n'importe lequel dans son propre catalogue. `Time` est la première à s'en
  servir, par `|trans`.
- Le `component.json` de `Button` et d'`Alert`, vérifiés contre leurs gabarits comme celui de `Time`.
- La page des tests navigateur montre chaque couleur et chaque apparence de `Button`, chaque `Alert` avec et sans rôle,
  et `Time`, son contrôleur enregistré : axe-core les audite dans chaque mode, contre WCAG 2.2 A et AA, et la suite
  vérifie les rôles des alertes, leur habillage sans classe, et un bouton occupé qui garde son focus.

### Modifié

- **Rupture.** Les mots de `Dialog`, `Sheet`, `Breadcrumb`, `SkipLink`, `ThemeSwitcher`, `CopyButton`, `Spinner`,
  `AutosaveStatus`, `Tag`, `NumberInput`, `FileInput`, `ColorPicker`, `DatePicker` et `Rating` viennent des catalogues
  `phil_ux_kit`, en anglais et en français, par `|trans`, pour qu'une page en français ne lise plus `Close` ni
  `Previous month` : leurs props, `closeLabel`, `label`, `starLabel` et les autres, valent `null` par défaut. Les mots
  anglais ne changent pas. La note de `Rating` s'écrit dans la langue de la page (`3,5 sur 5`), et les noms des bouts
  d'une plage de `DatePicker` dans celle de ses dates, `locale` ; son contrôleur ne contient plus de texte anglais. Ces
  recettes exigent `symfony/translation`, le bundle enregistré, sans lequel la clé du message s'écrit, et
  `symfony/ux-twig-component` `^3.9` ; celles qui ont un contrôleur, `symfony/stimulus-bundle` `^3.9`.
- **Rupture.** Les mots de `Pagination` viennent des catalogues `phil_ux_kit`, en anglais et en français, par `|trans` :
  `label` et `text` valent `null` par défaut, et la recette exige `symfony/translation` et le bundle. En anglais, les
  liens se lisent `Previous page` et `Next page` plutôt que `Go to previous page` et `Go to next page`.
  `Pagination:Previous` et `Pagination:Next` sans `href`, ou avec un `href` nul ou vide, écrivent `role="link"` et
  `aria-disabled="true"` : le bout de la liste garde sa place, hors du focus. La recette exige
  `symfony/ux-twig-component` `^3.9`, et son `component.json` la décrit.
- **Rupture.** `Select` est l'élément `select` du navigateur, personnalisable là où `phil/ux-css` active
  `appearance: base-select` : la liste faite d'une bulle, son `select` caché et le contrôleur `select` disparaissent,
  comme les parties `Select:Trigger`, `Select:Value`, `Select:Content`, `Select:Group`, `Select:Label`, `Select:Item` et
  `Select:Separator` et les props `id`, `name`, `value`, `disabled`, `required` et `open`, devenues des attributs du
  `select`. Ses options sont `Select:Option`, choisie par `selected`, et `Select:OptGroup` ; `size="sm"` écrit
  `data-size="sm"` et aucune classe. Dans un `Field` avec `for`, il prend l'identifiant et les liens du champ. La
  recette exige `symfony/ux-twig-component` `^3.9` seul, et son `component.json` la décrit.
- **Rupture.** `Accordion` garde un seul élément ouvert par le `name` que partagent ses `details`, l'accordéon exclusif
  du navigateur, sans script (DA-09) : le contrôleur `accordion` disparaît, avec les flèches, Début et Fin qu'il
  ajoutait entre les résumés ; Tab passe de l'un à l'autre, Entrée et Espace les ouvrent. La prop `orientation`, qui ne
  guidait que ces touches, disparaît aussi. L'accordéon et ses parties n'écrivent plus ni classe ni attribut Stimulus,
  habillés par leur `data-slot` dans `phil/ux-css` ; `data-disabled` disparaît, l'élément désactivé reste `inert`. La
  recette n'exige plus que `symfony/ux-twig-component` `^3.9`, et son `component.json` la décrit.
- **Rupture.** `Button` prend le vocabulaire partagé des couleurs dans `variant` : `primary` (par défaut), `secondary`,
  `success`, `warning`, `danger` et `neutral`. `destructive` devient `danger` et `default` devient `primary`, sans
  alias : une valeur inconnue fait échouer le rendu là où Twig est strict. `outline`, `ghost` et `link` restent dans
  `variant` jusqu'à ce qu'elles deviennent des props à elles. Le bouton principal n'écrit aucune classe, habillé par son
  élément ; un lien garde `isButton`. `data-variant` et `data-size` disparaissent. `loading` écrit `aria-busy="true"`
  seul, sans `isLoading`, et le bouton reste actif. `AlertDialog:Action` est `primary` par défaut.
- **Rupture.** `Alert` prend le vocabulaire partagé des couleurs dans `variant` : `neutral` (par défaut), `primary`,
  `secondary`, `success`, `warning` et `danger` ; `destructive` devient `danger` et `default` devient `neutral`, sans
  alias. Elle ne prend plus de rôle d'elle-même : un avis rendu avec la page se lit dans son fil, la page donnant
  `role="status"` à un avis écrit plus tard et `role="alert"` seulement à un avis urgent. L'alerte et ses parties sont
  habillées par leur `data-slot`, sans `isAlert`, `isAlertTitle`, `isAlertDescription` ni `isAlertAction` ;
  `data-variant` disparaît.
- Les manifestes de `Button`, d'`Alert` et de `Time` exigent `symfony/ux-twig-component`, et `Time`
  `symfony/stimulus-bundle`, en `^3.9`.
- Le test de la page des tests navigateur admet une partie habillée par son élément, un bouton, ou par son `data-slot`.
- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Retiré

- **Rupture.** La recette `NativeSelect`, fondue dans `Select` : `NativeSelect`, `NativeSelect:Option` et
  `NativeSelect:OptGroup` deviennent `Select`, `Select:Option` et `Select:OptGroup`, et leurs `data-slot` `select`,
  `select-option` et `select-optgroup`.
- Le kit compagnon `phil/ux-kit-shadcn`, abandonné : le kit ne promet plus les props et les contrôleurs du kit Shadcn,
  seulement ses noms ; les bundles PHIL ne dessinent qu'avec ce kit.

### Corrigé

- `LoginForm` ne prend plus le focus par défaut : il reste au début de la page, où le lien d'évitement est le premier
  arrêt du clavier (WCAG 2.4.1) ; `:autofocus="true"` le met dans le formulaire, dans une page qui n'est que le
  formulaire. Le test navigateur de `SkipLink` échouait au premier Tab, le focus déjà sur le mot de passe du formulaire
  de la page.
- `BrowserTestCase::open()` vide le stockage de session de la page avant la suivante : ce qu'une page compte, comme les
  célébrations de la session, ne passe plus d'un test à l'autre. Le test des effets dessinés depuis la vague joue
  chacun en entier : dès la quatrième d'une session, quelques réactions ou mains pouvaient entrer dans le cadre moins
  longtemps qu'une lecture du canevas ne dure, ou pas du tout, et il dépassait son délai une fois sur trois.
- `phil:ux-kit:migrate-images` montre un élément avec ses accents entiers : dans un processus qui avait réglé une locale
  UTF-8 sous macOS, le deuxième octet de `à` était lu comme une espace, et la ligne affichée n'était pas de l'UTF-8
  valide.
- Une fête dont le fuseau diffère de celui de l'horloge commence à son minuit autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- L'origine d'un `srcset` et `phil:ux-kit:migrate-images` coupent aux seules espaces de HTML, nommées, quelle que soit
  la locale : dans un processus qui avait réglé une locale UTF-8 sous macOS, `\s` lisait le deuxième octet de `à` comme
  une espace, si bien que `/à//tracker.example.com/a.jpg` contenait l'adresse d'un autre hôte et était refusé, et qu'une
  valeur sans guillemets contenant `à` était coupée et son image laissée sans proposition. L'espace insécable n'est pas
  non plus une espace de HTML.

## 0.9.1-alpha - 2026-12-18

### Ajouté

- Le `for` de `Field` relie le champ d'un `NumberInput`, d'un `ColorPicker`, d'un `FileInput` ou d'un `DatePicker`, les
  deux champs d'une plage de même, et le déclencheur d'un `Select` : chacun prend l'identifiant, sauf si son `id` est
  donné, et le `aria-describedby` et le `aria-invalid` du champ. Un `RadioGroup` prend `aria-describedby` et
  `aria-invalid`, et chacun de ses boutons radio sans `id` prend `<for>-<value>`, celui du premier étant la clé d'un
  `ErrorSummary`.
- La page des tests navigateur montre un `ErrorSummary` au-dessus d'un champ de chaque contrôle que `for` relie,
  qu'axe-core audite dans chaque mode ; ses liens mettent le focus sur le premier bouton radio d'un groupe et sur le
  déclencheur d'un select.

### Modifié

- Le paquet s'appelle désormais `phil/ux-kit-bundle`, comme le disent sa classe `PhilUxKitBundle` et son type
  `symfony-bundle` : son espace de noms est `Phil\UxKitBundle\`, et le kit s'installe avec
  `--kit=github.com/parler-haut-interagir-librement/ux-kit-bundle`. Les recettes, la configuration `phil_ux_kit` et la
  commande `phil:ux-kit:migrate-images` gardent leurs noms. `phil/ux-kit` ne sort plus ; il n'y a pas d'alias.
- `ErrorSummary` porte la classe `isErrorSummary` de phil-ux, son titre `isErrorSummaryTitle`, au lieu de
  `isAlert isDanger` et de `isAlertTitle` : le résumé garde la tonalité du danger et montre son anneau de focus dès
  qu'un script lui donne le focus, même après un clic.
- L'`id` de `DatePicker` et de `Select` est facultatif : le `for` d'un `Field` autour, sinon `date-picker` et `select`.
- L'archive garde `tests/`, que nomme l'autoload-dev de `composer.json`, comme l'exige `phil-dev check-packages` ; le
  README montre le badge OpenSSF Scorecard.
- `AutosaveStatus` vise le contrôleur `phil--forms-autosave-bundle--autosave` de `phil/forms-autosave-bundle`,
  le nouveau nom de `phil/forms-autosave`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Corrigé

- `manifest.json` exige `phil/ux-css:^0.6.3@dev`, la version qui apporte `isErrorSummary` : `^0.5@dev` tenait le kit
  aux versions 0.5 de phil-ux, sans les classes des recettes ajoutées depuis, comme `isSeasonalDecor`.
- `Video` écrit entre parenthèses le `??` qui trouve sa piste par défaut : Twig 3.15 rend obsolète un `??` sans
  parenthèses à côté d'un autre opérateur, dont la précédence change dans Twig 4. Un test analyse chaque gabarit des
  recettes et échoue sur toute dépréciation de Twig.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.

## 0.9.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-image`, `symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles
  les composants répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- La recette `SkipLink` : un lien qui passe les blocs répétés sur chaque page, vers `#main` par défaut, premier du corps
  et caché jusqu'à ce que le clavier l'atteigne, avec la classe `isSkipLink` de phil-ux (WCAG 2.4.1).
- Chaque diapositive d'un `Carousel` est nommée par sa position, « 2 of 5 » (WAI-ARIA Authoring Practices, carrousel) :
  `slideLabel` sur `Carousel` porte le modèle, `{index}` et `{count}` remplacés ; un `Carousel:Item` qui a `index` et
  `count` est nommé par le modèle, les autres par le contrôleur `carousel` une fois connecté ; `label` sur l'élément, ou
  un `aria-label` écrit par l'application, l'emporte.

## 0.8.0-alpha - 2026-12-08

### Ajouté

- `Field` lie ses parties à son contrôle avec `for` : `Field:Label` pointe vers lui, `Field:Description` et
  `Field:Error` prennent les identifiants `<for>-description` et `<for>-error`, et un `Input`, un `Textarea`, un
  `NativeSelect`, une `Checkbox` ou un `Switch` à l'intérieur prend l'identifiant, `aria-describedby` nommant la
  description quand `described` est posé et l'erreur tant qu'`invalid` l'est, et `aria-invalid` (WCAG 1.3.1, 3.3.1). Ce
  qu'écrit l'application l'emporte.
- La recette `ErrorSummary` : les erreurs d'un formulaire rassemblées au-dessus de lui, chacune un lien vers son
  contrôle, qui reçoit le focus une fois montrée ; son contrôleur `error-summary` donne le focus au contrôle d'un lien
  et fait défiler la légende de son groupe, ou sinon son libellé, jusqu'à la vue.
- `ux_image_props(src, options)` dans Twig : les `src`, `srcset`, `sizes`, `sources`, `width`, `height`, `layout` et
  `fit` des recettes `Image`, `Picture` et `Hero` à partir du moteur de `symfony/ux-image` 3.8, expérimental : son
  fournisseur, ses préréglages, sa qualité, ses formats et ses largeurs, une source de chaque type pour un `Picture`, un
  `format` épinglé pour une `Image`, et `priority` pour l'image principale d'une page, chargée tout de suite et
  préchargée. Les recettes gardent leur balisage fait de classes, sans l'attribut `style` qu'écrivent les composants de
  Symfony et que laisse tomber un `Content-Security-Policy` strict. La largeur et la hauteur sont exigées, données ou
  fixées par un préréglage ; la fonction dit quand Symfony UX Image manque. `UxImageProps` donne les mêmes props en
  PHP.

### Modifié

- Les dépendances de développement comprennent `symfony/ux-image` 3.8, qui est suggéré.
- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.
- `seasonal_decor()` sans moment lit le service `clock`, et non plus l'heure du système : `Festivities` reçoit une
  horloge PSR-20 en dernier, facultative, le `Clock::get()` de Symfony à défaut. `psr/clock` et `symfony/clock` sont
  exigés.

### Corrigé

- Un `Timeline:Item` d'une journée entière écrit le jour de sa date dans le fuseau horaire de cette date, sans la
  convertir dans le fuseau horaire de Twig : `2026-03-01` reste le 1er mars dans `datetime` et dans son texte, là où un
  fuseau horaire de Twig à l'est de celui de PHP montrait le 28 février.

## 0.7.1-alpha - 2026-11-26

### Ajouté

- La recette `SeasonalDecor` : un décor pour les fêtes, dessiné sur la page quelques secondes sur un canevas, puis
  disparu, une image fixe là où le mouvement est réduit : `snow`, `hearts`, `clovers`, `eggs`, `bats`, `leaves`,
  `petals`, `lanterns`, `maple-leaves` et `fleurs-de-lis` ; et `poppy`, un coquelicot fixé dans un coin, jamais animé,
  pour un jour du souvenir. Décoratif et caché des lecteurs d'écran ; un bouton le ferme, retenu pour la fête dans le
  stockage local ; avec `eggs`, des œufs se cachent dans les éléments marqués `data-egg-nest` pour une chasse jouée à la
  souris ou au clavier, comptés dans une région annoncée polie et retenus de page en page, le dernier célébré ; les
  touches de `code`, le code Konami par défaut, jouent la `Celebration` de la page. Rien qu'un décor sobre là où la
  personne a choisi `data-celebrations="none"`.
- `seasonal_decor()` dans Twig, et `Festivities` en PHP : la fête d'un jour, tirée des règles de phil/almanac dans
  `phil_ux_kit.seasonal.holidays`, une fête sobre d'abord, puis la première de la liste, son décor et un identifiant
  pour son année ; le décor saisonnier est désactivé jusqu'à ce que `phil_ux_kit.seasonal.enabled` l'active. Neuf fêtes
  par défaut : les fêtes d'hiver, le Nouvel An lunaire, la Saint-Valentin, la Saint-Patrick, le printemps, Pâques,
  l'automne, l'Halloween et le jour du Souvenir.
- La recette `Podium` : les trois premiers d'un classement sur leurs marches, dans leur ordre pour les lecteurs d'écran
  et côte à côte à l'écran, montant l'un après l'autre, le gagnant en dernier, quand le podium entre dans la vue ou par
  son action ; puis son message est dit et, avec `effect`, la `Celebration` de la page joue. Debout dès le départ là où
  le mouvement est réduit.
- La recette `ScratchCard` : un prix décidé par le serveur sous une couche peinte sur un canevas et grattée à la
  souris, au doigt ou au stylet, ou dévoilée tout de suite par son bouton, au clavier ; cachée des lecteurs d'écran et
  du clavier tant qu'elle est couverte, puis dite dans une région annoncée polie et recevant le focus, et, avec
  `effect`, célébrée.
- Dans le README de `Celebration`, les exemples que rend une démo : une galerie, un bouton pour chacun des effets, rien
  ne jouant avant qu'on en presse un ; le bouton et les mots tour à tour comme exemples vivants aussi.
- Huit effets de `Celebration` : `wave`, les enfants de `focus`, ou de `main`, soulevés l'un après l'autre par l'API
  Web Animations, rien de dessiné ; `rocket`, qui décolle de sous `focus` avec une traînée d'étincelles ; `rainbow`,
  dessiné d'un bord à l'autre ; `drum-roll`, ses baguettes frappant avant des étincelles sur `focus`, son message dit
  quand le roulement finit ; `applause`, des mains qui applaudissent ; `reactions`, la réaction de la prop `reaction`,
  d'un paramètre ou d'un événement qui tombe en pluie ; `shapes`, des confettis dans les images de la prop `shapes` ; et
  `mascot`, l'image de la prop `mascot`, ou une petite figure, qui traverse l'écran en sautillant. Les images se
  chargent une fois, en bitmaps que peint le *worker*, et `autoplay` les attend.
- Des sons pour `Celebration`, faits par l'API Web Audio sans fichier : avec `sounds`, un bouton les active et les
  désactive, `aria-pressed`, gardé dans le stockage local ; muets jusque-là, jamais avant un geste sur la page, et aucun
  là où la personne a choisi `data-celebrations="none"`. Un carillon, ou des pops, un roulement et une cymbale, des
  applaudissements ou un souffle selon l'effet.
- `vibrate` sur `Celebration` : une courte vibration, 600 millisecondes au plus, là où `navigator.vibrate()` existe et
  que quelque chose est dessiné.
- `celebrate()` et `CelebrationStream::render()` reçoivent une `reaction`, écrite comme attribut du flux.

### Modifié

- L'`effect` de `Celebration` nomme ses dix-neuf valeurs dans son type, `'confetti'|'fireworks'|…|'mascot'`, pour
  qu'une démo ou un bac à sable offre chacune d'elles.

## 0.7.0-alpha - 2026-11-25

### Ajouté

- Sur `Celebration` : le choix de chaque personne, `data-celebrations` sur la racine ou un ancêtre, `all` par défaut,
  `discreet`, 30 % des morceaux pendant 60 % de la durée, ou `none`, le message seul, en plus du mouvement réduit ; son
  README montre le choix de phil/settings-bundle qui l'écrit. Les célébrations d'une session de l'onglet lassent : les
  trois premières en entier, les trois suivantes avec la moitié de leurs morceaux, les autres discrètes, comptées dans
  le stockage de session ou par la page. Un appareil de quatre cœurs ou moins, de deux gigaoctets ou moins, ou qui
  économise les données dessine moins de morceaux.
- Sur `Celebration` : `messages`, des mots dits tour à tour quand il n'y a pas de `message`, un au hasard chaque fois,
  jamais le même deux fois de suite ; `celebration_messages()` en donne huit dans la langue de la requête, anglais ou
  français.
- Sur `Celebration` : les couleurs du thème relues quand le jeu de couleurs ou un attribut de la racine change pendant
  qu'elle joue ; le canevas remis à un *worker* comme `OffscreenCanvas` et peint hors du fil principal là où le
  navigateur le permet, `celebration_worker.js` à côté du contrôleur, sur la page sinon.
- `celebrate()` dans Twig, et `CelebrationStream` en PHP : un `<turbo-stream action="celebrate">` qui joue la
  `Celebration` de la page avec un message, un effet et un focus, dans une réponse Turbo Stream, sur un sujet Mercure ou
  dans la page, pour qu'un bundle célèbre sans JavaScript ; le contrôleur le rend avec Turbo, et joue sans lui les flux
  déjà dans la page.
- Sur `Celebration` : neuf effets, `lasers`, des rayons fins qui montent du bas par vagues à une demi-seconde
  d'intervalle, chacun apparaissant en fondu et pivotant d'au plus un demi-tour par seconde, jamais un remplissage de
  l'écran, sous les trois flashs de WCAG 2.3.1 ; `balloons` et `bubbles`, qu'un clic fait éclater ; `shooting-stars` ;
  `streamers` ; `coins`, qui rebondissent ; `aurora`, un voile calme ; `spotlight`, la page assombrie autour de ce que
  nomme `focus` ; et `trophy`, qui descend là où le nomme `focus`.

### Modifié

- La page de recettes des suites de navigateur, `RecipesPage`, copie chaque module à côté des contrôleurs, pour qu'un
  contrôleur importe les siens.
- Les dépendances de développement prennent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac à
  sable publiés le 2026-11-24.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.6.0-alpha - 2026-11-24

### Ajouté

- Sur `DatePicker` : `range`, deux champs de date du navigateur, le début et la fin, chacun sous son libellé,
  `startLabel` et `endLabel`, la fin nommée par `endName` et donnée par `endValue`, qui fonctionnent seuls sans
  JavaScript, le `min` de la fin gardé au début par le gabarit et par le contrôleur ; le bouton ouvre deux mois côte à
  côte, empilés là où l'écran est étroit, le premier jour choisi étant le début et le second la fin, échangés quand la
  fin vient d'abord, la plage prévisualisée sous le pointeur et le focus, chacun de ses jours `aria-selected`, son
  premier et son dernier jour nommés avec `rangeStartLabel` et `rangeEndLabel` et le début annoncé par une région
  annoncée ; le clavier du sélecteur de date de WAI-ARIA passe d'un mois à l'autre, inversé de droite à gauche. Stylé
  par `hasRange`, `isDatePickerPart`, `isDatePickerMonths` et `isDatePickerCalendar` de phil-ux 0.6.
- La recette `ThemeSwitcher` : le choix du jeu de couleurs, clair, sombre ou celui du système, trois boutons radio
  `isToggle` dans un groupe `isThemeSwitcher` nommé par sa légende, caché jusqu'à ce que le contrôleur
  `theme-switcher` s'exécute ; le choix gardé dans le `localStorage` du navigateur sous `storageKey`, écrit sur la
  racine comme `data-theme`, retiré pour celui du système, suivi depuis un autre onglet, annoncé par
  `theme-switcher:change`. `ThemeSwitcher:Script`, dans l'en-tête, écrit le jeu enregistré avant le premier rendu, pour
  que la page ne clignote jamais dans l'autre ; son texte ne change jamais, permis par son empreinte ou par le nonce de
  la requête.
- La recette `StickyHeader` : un `header` de classe `isStickyHeader` en haut de l'écran, le contrôleur
  `sticky-header` gardant `--phil-sticky-header-size` sur la racine à sa hauteur, que lit la marge de défilement, pour
  que les ancres et le focus s'arrêtent sous lui. Avec `hideOnScroll`, il glisse hors de vue pendant que le lecteur
  défile vers le bas et revient quand il remonte ; caché, il est `inert` et marqué `data-hidden`, ses liens hors
  d'atteinte. Il ne glisse jamais hors de vue là où le mouvement est réduit ni tant qu'il contient le focus.
- La recette `Timeline` : un `ol` de classe `isTimeline` et ses entrées `Timeline:Item`, chacune un `time` et son
  contenu, la date au jour ou au moment, dans le format donné ou comme libellé.
- La recette `FloatingLabel` : un champ, ou un texte de plusieurs lignes, dont le `label` se tient dans le contrôle
  vide et monte au-dessus de lui une fois que le contrôle contient une valeur ou a le focus, sans mouvement là où le
  mouvement est réduit.

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut avec un crochet synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node déprécie (DEP0205).
- La suite de navigateur audite avec axe-core 4.14.1, qui ne rapporte plus `target-size` là où une cible est assez
  espacée.
- Exige la dernière version mineure de chaque dépendance (`twig/twig` 3.31) et de chaque dépendance de développement
  (`symfony/ux-twig-component` 3.8, `liip/imagine-bundle` 2.19, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).

## 0.5.0-alpha - 2026-11-12

### Ajouté

- Sur `Image` et `Picture` : `captionPosition`, `below` par défaut, ou `overlay`, qui pose la légende, son crédit, sa
  licence et sa création sur le pied de l'image sur un voile assez sombre pour un texte clair quelle que soit l'image,
  la figure de classe `hasOverlayCaption`, aussi large que son image, une description restant sous les deux ;
  `Image:Figure` la reçoit.
- Sur `Image` et `Picture` : `frame`, un cadre tiré des jetons de phil-ux, des mots séparés par des espaces, `rounded`
  (`hasRounded`), `framed` (`hasFramed`) et `raised` (`hasRaised`), ou `token` (`hasToken`), l'image couvrant une boîte
  carrée recadrée en disque dans un anneau, pour un pion ou un avatar ; un mot inconnu est omis.
- Sur `Image` et `Picture` : `pixelated`, du pixel art agrandi sans flouter ses pixels (`hasPixelated`).
- Sur `Image` et `Picture` : `transition`, le nom de l'image dans une transition de vue, écrit dans `data-transition`
  avec la classe `hasTransition`, que phil-ux lit dans `view-transition-name` par un `attr()` typé, jamais un attribut
  `style` ; un nom qui n'est pas un identifiant CSS, ou un mot-clé de `view-transition-name`, est omis. Le README de
  l'image montre son usage avec Turbo 8 et avec les transitions de vue entre documents, et sa limite : un nom ne figure
  qu'une fois dans une page.
- Sur `Image` et `Picture` : `structured`, qui décrit l'image comme un `ImageObject` schema.org par `image_json_ld()` et
  `phil/structured-data`, suggéré : son adresse absolue, faite par l'`UrlHelper` de Symfony et lue par `phil/url`, sa
  largeur et sa hauteur, sa légende, son crédit comme `creditText`, l'adresse de sa licence et sa création comme
  `digitalSourceType` ; ajouté au graphe de la page quand un `NodeCollector` en rassemble un, écrit sinon dans un script
  JSON-LD à lui avant l'image, sans nonce.
- Sur `Gallery` : `layout="carousel"`, ses figures en une rangée qui défile et s'aimante sans script, la liste de classe
  `hasLayoutCarousel` atteinte au clavier par `tabindex="0"` ; là où le navigateur les dessine, un marqueur par figure
  par `::scroll-marker`, nommé par le `data-marker` de son `li`, le texte de remplacement de son image ou son rang, et
  un bouton de chaque côté par `::scroll-button()`, nommés par `previousLabel` et `nextLabel` par les `data-previous` et
  `data-next` de la liste ; `captionPosition`, transmis à chaque `Picture`.
- `Gallery` transmet `frame` et `pixelated` à chaque image, et chaque image sa propre `transition` ; `Lightbox`
  transmet `frame` et `transition` à sa vignette et `pixelated` à ses deux images ; `Hotspots` transmet `frame`, jamais
  un jeton, et `pixelated`.
- La recette `Hotspots` : une image de la recette `image` avec des points d'intérêt, une liste de liens nommés par
  `label` par-dessus, chaque point placé par les classes `hasHotspotX0` à `hasHotspotX100` et `hasHotspotY0` à
  `hasHotspotY100`, aux cinq pour cent près, et par ses `data-x` et `data-y`, lus exactement par un `attr()` typé là où
  le navigateur le fait, jamais par un style en ligne ; un point sans mots, sans adresse, avec une adresse refusée ou
  sans place omis ; la légende, le crédit et la licence dans une figure.
- La recette `Hero` : une image sur toute la boîte qui reste une vraie image, un `Picture` disposé `full-width` et
  couvrant, `priority` par défaut, donc chargé tout de suite, récupéré en premier et préchargé par WebLink ; `size`
  (`screen`, `large`, `auto`) et `align` (`start`, `center`, `end`) ; son contenu par-dessus l'image sur un voile.
- La recette `Video` : une `video` avec les contrôles du navigateur, `preload="none"` par défaut ou `metadata`, jamais
  de lecture automatique, son affiche vérifiée comme une image, ses sources et ses pistes WebVTT (`captions` par
  défaut, `subtitles`, `descriptions`, `chapters`) vérifiées par `image_origin()`, une source ou une piste `data:`
  refusée, un lien vers la première source pour un navigateur qui ne lit aucune vidéo ; `transcript` et
  `transcriptLabel`, un dévoilement par lequel la vidéo est décrite ; la légende, le crédit, la licence et la création
  dans une figure.
- La recette `Figure` : plusieurs images dans une grille de classe `isFigureGroup`, autant de colonnes que le conteneur
  le permet ou `columns` (`2`, `3`, `4`), sous une légende, un crédit, une licence et une création.
- `image_filters()`, quand LiipImagine est installé : les `src`, `srcset`, `sources`, `width` et `height` d'un
  `Picture` à partir des jeux de filtres appliqués à une image, chaque jeu un candidat de la largeur que donne son
  dernier filtre de redimensionnement, ou de celle que donne le gabarit ; les jeux AVIF et WebP font les sources, les
  autres le repli, dont le jeu le plus large donne `src`, et la taille de l'image quand il recadre exactement.
  `liip/imagine-bundle` est suggéré ; `ImageFiltersPass` omet le pont quand le bundle n'est pas enregistré.
- `picture_props()` et l'interface `Phil\UxKit\Application\Contract\PicturePropsProvider`, que l'autoconfiguration
  étiquette `phil_ux_kit.picture_props` : les props d'un `Picture` pour un objet de l'application, venant du premier
  fournisseur qui le prend en charge, limitées à celles qui décrivent l'image, une table d'options lui étant remise.
- La recette `Celebration` : un message dit dans une région annoncée polie, et des confettis ou des feux d'artifice
  (`effect`) dessinés sur la page sur un canevas par son nouveau contrôleur Stimulus `celebration`, sans bibliothèque,
  dans les couleurs des jetons de phil-ux résolues par le CSSOM, donc celles du thème ; elle joue dès que la page la
  montre avec `autoplay`, sur l'événement DOM `celebrate` levé n'importe où sur la page, son `detail` donnant le
  `message` et l'`effect` de cette fois-ci, et par l'action `celebration#play`, dont les paramètres font de même ; un
  bloc `content` contient ce qui la joue. Là où le mouvement est réduit, par le système ou par `data-motion="reduce"`,
  seul le message s'affiche. Aucun son ; le canevas, cloné d'un `template`, caché des lecteurs d'écran et posé sur la
  page par le CSSOM sans prendre de clic, sûr sous une politique de sécurité du contenu stricte ; `duration` gardée
  entre 600 et 4000 millisecondes, suspendue tant que l'onglet est caché ; une animation à la fois ; les feux
  d'artifice éclatent au plus deux fois par seconde ; le canevas et son bitmap retirés à la fin ou quand l'élément
  quitte la page ; les événements `celebration:start` et `celebration:end`.
- `phil:ux-kit:migrate-images`, avec le composant Console : les recettes `Image` et `Picture` proposées à la place des
  éléments `img` et `picture` des gabarits Twig d'un projet, ou ce qui fait obstacle à chacun ; `--write` ne réécrit
  que les propositions. `Phil\UxKit\Application\ImageMigration` et `ImageMigrationFinding`.
- `doc/images.md` : choisir `layout` et `sizes`, cas par cas, et la liste de vérification du plus grand rendu de
  contenu ; en français dans `doc/fr/images.md`. Le README de l'image dit comment l'image se comporte sous une
  politique stricte et sur papier ; le README de la célébration, sous une politique stricte.
- `RecipesPage` copie les fichiers du répertoire `media` des ressources sous `media/` de la racine web : la suite de
  navigateur joue un clip WebM de deux secondes avec ses sous-titres WebVTT.
- `RecipesPage` écrit aussi chaque mode sous une politique de sécurité du contenu stricte, `strict.html`,
  `strict-dark.html` et `strict-rtl.html` : `default-src 'self'`, pas de `'unsafe-inline'` pour les scripts ni les
  styles, les scripts en ligne qu'exécute la page permis par un nonce à elle, `img-src 'self' data:`, dans un élément
  `meta` en premier dans l'en-tête, avec un observateur, `strict.js`, qui liste dans `window.violations` ce que le
  navigateur refuse ; le gabarit lit `strict` ; le `page.css` des ressources, quand il y en a un, est copié à côté de la
  page. `RecipesPage::POLICY` est la politique.
- `BrowserTestCase::strictModes()`, les modes sous la politique stricte, sur lesquels `open()` et la fin d'un test
  échouent sur tout ce que le navigateur a refusé ; `isStrict()` ; `isRightToLeft()` connaît `strict-rtl.html`.
- La suite de navigateur audite avec axe-core, en clair, en sombre et de droite à gauche, la légende sur son image, la
  galerie disposée en carrousel, l'image à points, la bannière, la vidéo, la figure de plusieurs images, les cadres et
  la célébration ; elle vérifie la légende sur le pied de son image, la rangée du carrousel défilée aux flèches, chaque
  point à sa place et sous l'image sur un téléphone, la bannière couverte par son image, la vidéo ne récupérant rien
  avant d'être lue et lisant son fichier, la figure dans ses colonnes, les cadres, le jeton, le pixel art et une
  transition de vue déplaçant une image sous son nom, les images sur papier, le média émulé, et les images de droite à
  gauche : une légende, une galerie et un carrousel commençant à droite, le bouton au début d'un carrousel pointant vers
  la droite, le bouton de fermeture d'une visionneuse dans le coin supérieur gauche ; et la célébration : le message
  dit, le canevas montré puis retiré, rien de dessiné sous le mouvement réduit, l'événement `celebrate` et le bouton de
  la démonstration.
- La suite de navigateur exécute aussi chaque test des images et de la célébration sous la politique stricte, ne
  trouve rien de refusé sur aucune page stricte et voit refusé un attribut `style` écrit après coup.
- Les tests visuels : chaque disposition des images, une image `fixed`, `constrained`, `full-width` et recadrée à un
  rapport, une galerie en grille et une figure de trois colonnes, comparées dans la suite de navigateur avec une capture
  d'écran de référence gardée dans `tests/Browser/screenshots/`, de quelques centaines d'octets chacune.
  `Phil\UxKit\Test\Screenshots` compare, sur GD, une capture d'écran réduite à une échelle de sa largeur CSS avec sa
  référence, pixel par pixel dans un seuil, la part des pixels changés dans une tolérance ;
  `BrowserTestCase::assertLooksLike()` et `screenshots()`, le répertoire des références d'une suite, une référence
  manquante étant écrite et le test marqué incomplet, toutes écrites de nouveau avec `PHIL_UX_UPDATE_SCREENSHOTS=1`.
- `tests/Benchmark/GalleryBench.php` : le rendu d'une galerie de 100 images avec PHPBench, en grille, avec des
  visionneuses, différée et avec les sources de `Picture`.
- `ext-gd`, pour les captures d'écran, et `symfony/console`, pour la commande, comme dépendances de développement, et
  suggérés ; `symfony/yaml` comme dépendance de développement, pour les routes que chargent les tests fonctionnels de
  LiipImagine quand le paquet est installé seul.

### Modifié

- `AspectRatio` n'écrit aucun attribut `style` : un rapport courant est une classe, `hasRatio16x9` et les autres, tout
  autre sa largeur et sa hauteur dans `data-ratio-width` et `data-ratio-height`, que phil-ux lit par un `attr()` typé.
- `Badge` écrit sa `color` dans `data-color`, jamais dans un attribut `style`.
- Les deux tiennent sous une politique de sécurité du contenu stricte, et figurent sur les pages strictes de la suite
  de navigateur, qui mesure le rapport et lit la couleur.
- La page de la suite de navigateur n'a plus aucun attribut `style`, ses propres règles étant dans
  `tests/Browser/resources/page.css`.
- La recette d'image exige `phil/ux-kit:^0.5@dev` ; `manifest.json` exige `phil/ux-css:^0.5@dev` ; l'alias de branche
  de `dev-main` est `0.5.x-dev`.

### Corrigé

- Les dates de 0.3.0-alpha et de 0.4.0-alpha, toutes deux publiées le 2026-11-11.

## 0.4.0-alpha - 2026-11-11

### Ajouté

- Sur `Image` et `Picture` : `deferred`, `fetchpriority="low"` pour une image loin sous la ligne de flottaison,
  `priority` l'emportant sur lui ; `placeholder`, la couleur de la boîte pendant le chargement de l'image, un ton
  discret des jetons (`neutral`, `brand`, `red`, `green`, `amber`, `blue`, `violet`) ou `custom`, écrit comme les
  classes `hasPlaceholderBlue` et les autres, jamais comme un style ; `preview`, une minuscule image matricielle en
  ligne en base 64, remise avec la classe `hasPreview` au nouveau contrôleur Stimulus `image-preview` de la recette, qui
  la peint floue, dans un SVG en ligne au rapport de l'image, derrière l'image par le CSSOM jusqu'à ce qu'elle soit
  chargée ou ait échoué, sûr sous une politique de sécurité du contenu stricte ; `description` et `descriptionLabel`,
  une longue description dans un `details` de classe `isDescription` après l'image et avant sa légende, l'image décrite
  par son texte par `aria-describedby`, à côté d'une description de la page, sous l'identifiant de l'image suivi de
  `-description` ou un identifiant à elle.
- Sur `Picture` et `Logo` : `forced`, la variante dessinée pour les couleurs forcées, offerte en premier là où
  `forced-colors` est actif, comme URL, table de densités ou sources de leurs propres types sur `Picture` ; jamais
  préchargée.
- Sur `Gallery` : `deferred`, ses figures hors écran sautées avec `content-visibility: auto` par la classe
  `isDeferred`, chaque `li` portant les `data-width` et `data-height` de son recadrage ou de son image, et ses images
  récupérées en dernier ; `placeholder` pour chaque image ; `preview`, `description` et `id` par image ;
  `descriptionLabel`.
- Sur `Lightbox` : `deferred`, `placeholder` et `preview` pour la vignette ; `description` et `descriptionLabel`, la
  description après la vignette, hors de son bouton, qu'elle décrit.
- Sur `Logo` : `priority`, `layout`, `aspect`, `fit` et `position`, transmis à son `Picture`. Sur `ComingSoon` :
  `logoWidth`, `logoHeight`, `logoPriority`, `logoLayout`, `logoAspect`, `logoFit` et `logoPosition`, transmis à son
  `Logo`, et `illustrationLoading`, transmis à son `Illustration`, pour que la page puisse précharger son logo et
  charger son illustration tout de suite ; par défaut, la page est inchangée.
- `image_check()`, appelé par `Image` : tant que `phil_ux_kit.image.check` est actif, par défaut avec le débogage du
  noyau, `ImageTextCheck` trouve un texte de remplacement qui est le nom du fichier (lu par `phil/url`, `@2x`, `@480w`
  et l'empreinte d'AssetMapper mis de côté), un mot qui dit seulement que c'est une image ou un texte qui commence par
  le dire, en anglais et en français, et une largeur ou une hauteur manquante, et chacun est journalisé comme
  avertissement sur le canal `phil_ux_kit` ; la page est inchangée.
- La suite de navigateur audite avec axe-core l'image avec sa variante pour les couleurs forcées, son aperçu de
  remplissage et sa description, l'image avec son aperçu et la galerie différée avec une visionneuse ouverte ; elle
  vérifie le rapport des figures que saute une galerie différée et son anneau du focus, l'aperçu peint jusqu'à
  l'arrivée de son image, et la variante montrée là où les couleurs sont forcées.

### Modifié

- La recette d'image copie le contrôleur `image-preview` et exige `symfony/stimulus-bundle` et
  `phil/ux-kit:^0.4@dev` ; `Image:Figure` fait une figure pour une description seule, et n'écrit son `figcaption`
  qu'avec une légende, un crédit, une licence ou une création.
- `composer.json` exige `psr/log`, pour les avertissements d'`image_check()` ; `manifest.json` exige
  `phil/ux-css:^0.4@dev` ; l'alias de branche de `dev-main` est `0.4.x-dev`.

## 0.3.0-alpha - 2026-11-11

### Ajouté

- `PhilUxKitBundle`, le paquet étant un bundle Symfony : les fonctions Twig qu'appellent les recettes d'image,
  configurées sous `phil_ux_kit.image` (`hosts`, `allow_localhost`). `image_origin()` dit d'où vient l'image à une
  adresse, ou chaque candidat d'un `srcset` : `local` pour un chemin relatif, une adresse `data:image/` ou l'origine
  propre à la page, `external` pour un hôte de la liste ou sous l'un d'eux, lu par `phil/url`, `refused` pour tout autre
  hôte, des identifiants, une adresse IP, `localhost` à moins d'être permis, ou tout autre schéma. `image_sources()`
  donne les `src`, `srcset`, `sources`, `width` et `height` d'un `Picture` à partir des fichiers d'une image parmi les
  ressources d'AssetMapper (`logo.avif`, `logo@2x.avif`, `logo.webp`, `logo.png`…), avec les options `densities`,
  `widths`, `formats` et `fallbacks`.
- Sur `Image` et `Picture` : `preload`, l'image principale préchargée par `preload()` de Symfony WebLink avec ses
  `imagesrcset`, `imagesizes`, `fetchpriority`, `crossorigin` et `referrerpolicy`, par défaut avec `priority` ; un
  `Picture` précharge sa première source avec son `type`, et rien avec une requête média. `credit`, `license` avec
  `licenseHref` (`rel="license"`), `creation`, un code du vocabulaire IPTC Digital Source Type ou une énumération dont
  la valeur en est un, et `creationLabel`, écrits sous la légende dans des éléments `small` de classes `isCredit`,
  `isLicense` et `isCreation`, par le nouveau composant `Image:Figure`.
- Sur `Picture` et `Logo` : `dark`, offert là où `prefers-color-scheme` est sombre, et `still`, l'image fixe d'une
  image animée, offerte là où `prefers-reduced-motion` est à `reduce`, chacun une URL, une table de densités, ou des
  sources de leurs propres types sur `Picture`, écrits avant les autres sources.
- La recette `Gallery` : une liste nommée par `label` dans un `div` de classe `isGallery`, ses figures dans une grille
  qui suit son conteneur, `aspect`, `fit` et `sizes` pour chaque image, chacune ouverte dans une `Lightbox` avec
  `lightbox`.
- La recette `Lightbox` : une vignette dans un bouton qui ouvre un `dialog` modal natif par `command="show-modal"` et
  `commandfor`, fermé par Échap, son bouton et `closedby="any"`, son contrôleur Stimulus `lightbox` prenant le relais là
  où le navigateur n'exécute ni l'un ni l'autre ; l'image complète montrée entière, la légende sous les deux, les
  libellés comme props.
- La suite de navigateur audite les images avec axe-core 4.14.0, selon les règles de WCAG 2.2 A et AA, en clair, en
  sombre et de droite à gauche ; elle ouvre une visionneuse, dispose une galerie et suit le jeu de couleurs et le
  mouvement du système.

### Modifié

- La recette d'image refuse une image d'un autre hôte à moins que `phil_ux_kit.image.hosts` le liste, et récupère
  celle d'un hôte listé avec `referrerpolicy="no-referrer"` ; elle exige `phil/ux-kit` et `symfony/web-link`.
  `priority` précharge désormais aussi l'image.
- `manifest.json` exige `phil/ux-css:^0.3@dev` ; `composer.json` déclare le paquet comme `symfony-bundle`, exige
  `phil/url` et les composants Symfony du bundle, et charge automatiquement `Phil\UxKit\` à partir de `src/` ; l'alias
  de branche de `dev-main` est `0.3.x-dev`.

## 0.2.0-alpha - 2026-11-11

### Ajouté

- La recette `image`, sous les noms de props de Symfony UX Image, sans service, JavaScript ni style en ligne :
  `Image`, un `img` de classe `isImage`, et `Picture`, ses `sources` (`{type, srcset, sizes, media}`, AVIF d'abord)
  avant cet `img` ; `src`, `alt`, `width` et `height` exigés, un `alt` vide rendant l'image décorative, ses attributs
  `title` et `aria-*` étant alors omis ; `srcset` tel que HTML l'écrit ou une table de densités, ou de largeurs avec
  `sizes` ; `sizes` après `auto,` tant que l'image se charge en différé ; `loading="lazy"` et `decoding="async"` par
  défaut, `priority` donnant `loading="eager"` et `fetchpriority="high"` ; `caption`, une `figure` avec son
  `figcaption` échappé, montré aussi sous une image décorative ; des autres attributs, seulement `id`, `class`,
  `title`, `crossorigin`, `referrerpolicy`, `itemprop`, `draggable`, `data-*` et `aria-*`, écrits avec `html_attr()` de
  `twig/html-extra`, que la recette exige avec `twig/extra-bundle` ; une URL `javascript:`, `vbscript:` ou `data:`
  autre que `data:image/` refusée, un `src` refusé ne rendant rien, un `srcset` ou une source refusés omis en entier.
- Sur `Image` et `Picture` : `layout`, `fixed`, `constrained` ou `full-width`, qui calcule `sizes` à partir de `width`
  quand on n'en donne aucun (`(min-width: <width>px) <width>px, 100vw` en contraint, `100vw` en pleine largeur ; une
  disposition fixe lit ses tables comme des densités) et écrit `hasLayoutFixed` ou `hasLayoutFullWidth` ; `aspect`
  (`16/9`, `4/3`, `3/2`, `1/1`, `21/9`, `3/4`, `2/3`, `9/16`, ou `custom`, lu de `--phil-image-ratio`), `fit` (`cover`
  par défaut avec un rapport, ou `contain`) et `position` (`center`, `top`, `bottom`, `left`, `right`), écrits comme
  classes de phil-ux, jamais comme style en ligne.
- La direction artistique sur `Picture` : les sources avec une requête `media` viennent d'abord, dans l'ordre de leur
  première requête, chaque groupe AVIF, puis WebP, puis les autres types, puis les sources sans requête ; chaque source
  prend les `width` et `height` de son recadrage ; une requête contenant `<`, `>`, `{`, `}` ou `;` fait omettre sa
  source, une taille qui n'est pas un entier positif est omise.

### Modifié

- `Logo` est rendu par le `Picture` de la recette `image`, dont il dépend désormais : son `img` porte `isImage`, une
  URL refusée est omise comme dans `Picture` ; `webp` prend aussi une table de densités, et les nouvelles props `avif`
  et `srcset` ajoutent une source AVIF offerte en premier et les densités du repli, `{theme}` et `{locale}` étant
  remplacés dans chacune.
- `manifest.json` exige `phil/ux-css:^0.2@dev` ; l'alias de branche de `dev-main` est `0.2.x-dev`.

## 0.1.1-alpha - 2026-11-11

Publiée par erreur avec le contenu de 0.1.0-alpha ; utilisez 0.2.0-alpha.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `manifest.json` et `icon.svg` : le kit pour le Symfony UX Toolkit, qui dépend de `phil/ux-css` (Composer) et de
  `@phil/ux-css` (npm, importmap) et de Symfony UX Twig Component.
- La recette `Logo` : une image avec une source WebP facultative, `{theme}` et `{locale}` remplacés dans ses sources,
  avec un lien quand elle a un `href` ; `alt` exigé.
- La recette `AnimatedHeadline` et son contrôleur Stimulus `animated-headline` : les mots d'un titre dévoilés par une
  découpe qui se referme sur un curseur et s'ouvre sur le suivant ; un seul mot dévoilé une fois, puis immobile ;
  plusieurs joués une fois jusqu'au retour au premier, la durée tenue dans cinq secondes par `timing()` et `BUDGET`
  (WCAG 2.2.2) ; avec `loop`, en boucle, avec un `<button>` pause/lecture dont les libellés `pauseLabel` et `playLabel`
  sont des props, le titre nommé par sa copie cachée par `aria-labelledby` ; tenu grand ouvert pendant le survol, le
  focus, la pause ou dans un document caché ; chaque mouvement terminé sur `transitionend` ou après sa durée ; immobile
  sous `prefers-reduced-motion` et sans JavaScript ; lu en entier par les lecteurs d'écran à partir d'une copie cachée
  visuellement, les mots animés cachés et `aria-live="off"`.
- La recette `Illustration` : une figure avec une source WebP et son repli, une image choisie parmi des candidates sur
  le serveur, au hasard ou par une graine ; légende, tailles, chargement.
- La recette `AutosaveStatus` : la région annoncée et l'avis du brouillon d'un formulaire, pour le contrôleur
  d'enregistrement automatique de `phil/forms-autosave`, ses cibles et ses actions ; les libellés de ses boutons comme
  props.
- Les recettes `ReactionButton` et `ReactionPicker`, pour `phil/reactions-bundle` : une réaction pressée ou non, ou en
  texte simple, avec une cible tactile de 2.75rem ; les autres réactions dans un dévoilement de boutons simples, avec
  les cibles du contrôleur de sélecteur du bundle, les textes comme props, et des attributs d'un bouton seulement
  `name`, `value`, `title`, `data-*` et `aria-*`.
- Les recettes `Badge`, `Button`, `ButtonGroup`, `Card`, `Empty`, `Popover`, `Tabs`, `Accordion`, `Dialog`, `Sheet`,
  `Switch`, `Tooltip`, `Pagination`, `Carousel`, `Spinner`, `Skeleton`, `Alert`, `Avatar`, `Input`, `Label`, `Select`,
  `Separator`, `Textarea`, `Checkbox`, `Breadcrumb`, `DropdownMenu` et `Table`, sous les noms, props, blocs et
  contrôleurs Stimulus du kit Shadcn du Toolkit, sur des éléments sémantiques et les classes de phil-ux ; chaque texte
  une prop ou un bloc. `Dialog` et `Sheet` sur `dialog`, HTML d'abord : `closedby="any"` et les déclencheurs `command`
  et `commandfor`, que le contrôleur `dialog` laisse au navigateur là où il les exécute et remplace là où il ne le fait
  pas ; `Popover`, `Select` et `DropdownMenu` sur l'API popover,
  `Tooltip` sur un popover manuel, `Accordion` sur `details` et `summary`, `Switch` sur `input role="switch"`,
  `Carousel` sur l'aimantation de défilement native, le clavier de WAI-ARIA dans chacune ; chaque partie écrit sa
  classe de phil-ux, `data-slot` étant gardé à côté.
- La recette `QrCode`, autour du composant de `phil/qr-code-bundle`.
- Les recettes `AlertDialog`, `AspectRatio`, `Collapsible`, `Field`, `Item`, `Kbd`, `NativeSelect`, `Progress`,
  `RadioGroup`, `ScrollArea`, `Toggle` et `ToggleGroup`, sous les noms, props et blocs du kit Shadcn, HTML d'abord :
  `AlertDialog` sur `dialog` avec le rôle `alertdialog`, `closedby="closerequest"`, les déclencheurs et le contrôleur
  `dialog`, son bouton d'annulation recevant le focus ; `Collapsible` sur `details` ; `Kbd`, `NativeSelect` et
  `Progress` sur leurs éléments natifs ; `RadioGroup`, `Toggle` et `ToggleGroup` sur des boutons radio et des cases à
  cocher, sans contrôleur ; `ScrollArea` une région que le clavier atteint quand elle est nommée ; `AspectRatio`
  refusant tout rapport qui n'est pas un nombre ou un quotient.
- Le bloc `ComingSoon` : le logo, un surtitre et le titre animé dans un `hgroup`, des paragraphes et un bloc de contenu
  dans la colonne de gauche, comme repères `header` et `main` ou non ; une illustration qui remplit la colonne de droite
  avec une entrée en biais ; empilés sur les petits écrans.
- Les blocs `LoginForm` et `SignupForm`, faits d'éléments de formulaire simples dans une carte : les noms de champ de
  la connexion par formulaire de Symfony Security, le dernier nom d'utilisateur réécrit, l'erreur une alerte annoncée
  que nomment les champs, le jeton CSRF, les liens vers un mot de passe oublié et vers une inscription ; un nom
  facultatif, le courriel, le nouveau mot de passe avec sa règle et sa répétition, les erreurs de chaque champ liées à
  lui, un mot de passe jamais réécrit ; chaque mot une prop.
- `.gitattributes` : l'archive que télécharge `ux:install` contient les recettes et `src/`, les autres fichiers du
  paquet omis.
- Les recettes `ColorPicker`, `DatePicker`, `CopyButton`, `AnimatedButton`, `Stepper`, `ActivityCalendar`, `Tree`,
  `Rating`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `ProgressRing`, `Sparkline` et `BeforeAfter`, propres à
  ce kit, avec les contrôleurs dont elles ont besoin ; chaque partie avec sa classe de phil-ux, sous
  `prefers-reduced-motion`, de droite à gauche, à 375 pixels, et au clavier de WAI-ARIA ou du contrôle natif sur lequel
  elles reposent ; chacune fonctionne, ou montre ce qu'elle peut, sans script.
- Les recettes `Chart` et `ChartJs`, propres à ce kit. `Chart` dessine des barres ou des lignes en SVG sur le serveur,
  sur une échelle de quatre à six pas ronds quelles que soient les valeurs, une valeur manquante coupant la ligne, les
  366 derniers libellés et les six premières séries gardés, chaque série dans un ton de phil-ux, sa ligne à partir de la
  deuxième avec son propre tiret, et une légende ; `ChartJs` met le canevas de Symfony UX Chart.js dans la même figure.
  Le dessin caché, les deux écrivent le tableau de leurs valeurs, lu par les lecteurs d'écran ou montré dans un
  dévoilement.
- `Tooltip` : le contrôleur écrit sur la bulle le côté où elle est allée, `isTop`, `isBottom`, `isStart` ou `isEnd`,
  pour que phil-ux dessine la flèche, et garde la flèche sur le déclencheur quand la bulle est repoussée dans la zone
  d'affichage.
- La suite `tests/Browser`, sur le vrai `@hotwired/stimulus` épinglé dans son propre `package.json`.
- `Phil\UxKit\Test\BrowserTestCase` et `Phil\UxKit\Test\RecipesPage` dans `src/Test/`, chargés automatiquement : le
  Chrome sans interface et la page de chaque recette en clair, en sombre et de droite à gauche, pour les suites de
  navigateur des kits bâtis sur les mêmes contrôleurs ; la compilation de Stimulus est celle de la suite ;
  `clickBeside()`, un vrai clic sur l'arrière-plan à côté d'un élément.
