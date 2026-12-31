<!-- phil-dev source-sha256=5b919bdbca4e6edee020685d62236fe1c346a824e1020d01c2fa8e7a3238b253 -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| Le kit | Le manifeste et l'icône du kit, chaque dossier une recette ou laissé hors de l'archive sauf `src/` et `tests/`, le manifeste, le type, le nom, le README et les fichiers copiés de chaque recette, les recettes dont elle dépend, les contrôleurs que ses gabarits nomment, chaque prop documentée comme le demande le Toolkit |
| `Logo` | Par `Picture` : une image seule, une source WebP avec son repli et un lien vers l'accueil, l'AVIF puis le WebP par densité, la taille et le chargement, le thème et la locale remplacés dans chaque URL, l'échappement, une URL refusée laissée de côté, `alt` requis |
| `AnimatedHeadline` | Un mot, un mot avec `loop` et sans bouton, plusieurs avec du texte autour, le bouton de pause et ses libellés, le libellé et le séparateur, le niveau gardé un titre, l'échappement |
| `Illustration` | Le germe qui choisit, les germes négatifs, chaque candidate tirée sans germe, une URL, les tailles, une légende, aucune candidate |
| `Image` et `Picture` | En différé et en asynchrone par défaut, `priority` et les choix qui l'emportent sur elle, les valeurs inconnues ramenées au défaut, les tableaux de densités et de largeurs, `sizes` après `auto,` en différé, une image décorative qui laisse de côté `title` et `aria-*`, la légende et sa `figure`, aucune pour une légende vide, gardée sous une image décorative, les attributs permis seuls, l'échappement, les URL `javascript:`, `vbscript:` et `data:` autres qu'images refusées sous tous leurs déguisements, `data:image/` permise, `src`, `alt`, `width` et `height` requis ; les sources dans leur ordre, par densité, par largeur avec direction artistique, dimensionnées automatiquement en différé, une source d'un type inconnu ou sans candidate laissée de côté, l'`Image` seule sans source ; les dispositions et le `sizes` qu'elles calculent, chaque rapport, l'ajustement et le recadrage, les valeurs inconnues laissées de côté ; la direction artistique, les sources à requête d'abord dans l'ordre de leurs types, une requête ou une taille de mauvaise forme |
| `Image` et `Picture` en 0.3 | Le préchargement de l'image principale par WebLink, ses attributs et son absence sans `priority`, avec `preload: false` ou avec une requête media ; les variantes sombre et fixe d'abord, en URL, en tableaux ou en sources de leurs propres types ; le crédit, la licence et son lien, la création dans les mots du vocabulaire ou du site, d'après un code ou une énumération ; une image d'un hôte listé demandée sans référent, une d'un autre hôte refusée, l'origine même de la page ; `image_sources()` sur les ressources d'AssetMapper |
| `Image` et `Picture` en 0.4 | `deferred` et `fetchpriority="low"`, `priority` l'emportant ; la classe de chaque couleur d'attente, une inconnue ne peignant rien ; un aperçu remis à son contrôleur à côté de celui de la page, seule une toute petite image matricielle en ligne en base 64 gardée ; la variante des couleurs forcées d'abord et jamais préchargée ; la description dans son dévoilement avant la légende, échappée, décrivant l'image à côté d'une description de la page, son identifiant tiré de celui de l'image ou propre, une image décorative la montrant sans être décrite ; `Gallery`, `Lightbox` et `Logo` qui les portent ; les avertissements d'`image_check()` en débogage, aucun quand il est coupé ou sans débogage ; la priorité, la disposition, le rapport, l'ajustement et le recadrage de `Logo`, portés par `ComingSoon` avec la taille de son logo et le chargement de son illustration |
| Les images en 0.5 | Une légende posée sur son image, la classe de sa figure, dessous par défaut et rien de posé sans légende ; `Gallery` en carrousel, sa liste atteinte au clavier, les noms de ses marqueurs et de ses boutons, la place de ses légendes ; `Hotspots`, chaque point un lien placé par ses classes aux cinq pour cent près et par ses attributs de données, gardé sur le bord, un point sans mots, sans adresse ou sans place ou avec une adresse refusée écarté, les sources et le préchargement de l'image, une image refusée ; `Hero`, son image principale de la page, préchargée, couvrante, ses tailles et ses sources, ses hauteurs et ses alignements, paresseuse sous la ligne de flottaison, une image refusée qui laisse le contenu ; `Video`, son affiche, ses sources et ses pistes, rien de demandé et aucune lecture automatique, une source, une piste ou une affiche refusée écartée, sa transcription qui la décrit, rien sans source ; `Figure`, ses images sous une légende, un crédit, une licence et une création, ses colonnes, la grille seule sans eux |
| `image_filters()`, `ux_image_props()`, `picture_props()` et `structured` | `ux_image_props()` : les sources de chaque type, un type imposé, un préréglage, l'image principale, l'ajustement gardé ou laissé, le fournisseur nul, une largeur ou une hauteur manquante, une option inconnue, la fonction sans Symfony UX Image, et une `Picture`, une `Image` et un `Hero` rendus par Symfony UX Image lui-même sans attribut `style` ; `image_filters()` : les jeux d'une image triés par largeur, AVIF puis WebP en sources, le choix du repli, la largeur lue dans le dernier filtre qui redimensionne ou donnée, la taille seulement quand le recadrage est exact, un jeu inconnu ou une largeur illisible, la fonction sans LiipImagine, et une `Picture` rendue par LiipImagine lui-même ; `picture_props()` : le premier fournisseur qui prend l'objet en charge, ses options, les props gardées, un objet qu'aucun fournisseur ne prend ; `structured` : l'`ImageObject` avant la figure ou l'image, sans nonce, son adresse rendue absolue et lue par `phil/url`, ses tailles, sa licence et sa création, le graphe de la page, rien pour une image refusée ou en ligne ou sans le demander, une légende incapable de fermer le script |
| Cadres, pixel art, transitions de vue et pages strictes | `frame`, chaque mot une classe, un mot inconnu laissé de côté, `token` ; `pixelated` ; `transition`, une classe et `data-transition`, un nom qui n'est pas un identifiant CSS ou un mot-clé de `view-transition-name` laissé de côté ; portés par `Picture`, `Gallery`, chaque image son propre nom, `Lightbox`, le cadre et le nom sur la vignette, le pixel art sur les deux, et `Hotspots`, jamais un jeton ; jamais un style. `RecipesPage` : chaque mode sous la politique stricte, ses scripts en ligne qui s'exécutent munis de son nonce, les blocs de données et les scripts à source laissés de côté, un nonce par page, le guetteur, la feuille de la page |
| `Gallery` et `Lightbox` | La liste nommée par son libellé, ses figures, la visionneuse de chaque image et leurs identifiants, les tailles de la grille, une image refusée qui ne prend aucune place ; la vignette dans son bouton avec les invocateurs, le dialogue et son bouton de fermeture, l'image entière montrée en entier, la légende sous les deux, les libellés en props, une image décorative nommée par sa légende, une image refusée, `id` requis |
| `image_origin()` et `image_sources()` | `ImageOrigin` : les chemins relatifs, les images en ligne et l'origine de la page locaux, les hôtes de la liste et ceux qui sont sous eux externes, tout autre hôte, des identifiants, une adresse IP, `localhost` sauf permission et tout autre schéma refusés, un `srcset` coupé à chaque espace et à chaque virgule, aucun hôte caché derrière une virgule, et jugé sur son pire morceau ; `ImageSources` : les formats et les densités d'une image, un fichier seul sans descripteur, les largeurs, les formats et les replis choisis, la taille du repli, un chemin refusé, aucun repli |
| `AutosaveStatus` | La région active, l'avis caché, ses boutons avec leurs cibles, leurs actions et leurs libellés par défaut ; les libellés en props, échappés ; une `class` ajoutée |
| `ReactionButton` | Enfoncé ou non, avec un émoji ou une image et son texte de remplacement, le compteur et son libellé, aucun à zéro, du texte simple quand il ne peut pas être enfoncé, d'autres attributs sur la racine |
| `ReactionPicker` | Le dévoilement, la recherche cachée, les groupes, chaque bouton avec ses attributs et le texte cherché, les attributs hors de ceux permis laissés de côté, l'échappement, les libellés en props |
| `ComingSoon` | La page entière, ses repères, le bloc de contenu ; sans repères ni illustration |
| `ThemeSwitcher`, `StickyHeader` et `Timeline` | Le sélecteur caché avec le système coché, ses étiquettes, son nom et sa clé en props, échappés ; le script du `head`, son texte immuable et l'empreinte que donne la documentation, sa clé échappée, son nonce ; l'en-tête jamais rendu caché ni inerte, ses valeurs ; la frise, ses dates par jour ou par moment dans leur format, une étiquette à la place, échappée |
| `Preview` | Le titre, son niveau et son échappement, le schéma de la scène, le code comme du texte, replié ou non, coloré là où le filtre existe, le cadre avec sa poignée et ses boutons cachés, deux exemples sans identifiant commun, ce qui fait échouer le rendu |
| `Playground` | Un contrôle par propriété avec sa valeur courante, une case décochée qui envoie quand même la sienne, le bouton sans script, la scène et le code dans un `Preview`, aucun formulaire sans contrôle |
| Le contrôleur `animated-headline` | Le mot suivant, les durées tenues dans le budget, un mot dévoilé une fois puis immobile, le déroulé par défaut joué une fois jusqu'au premier mot dans le budget, le mot courant du serveur, la boucle et son bouton de pause et de lecture, le survol et le focus qui retiennent le mot, `transitionend` et son repli après la durée, le document caché puis montré ou caché dès le début, le mouvement réduit activé et désactivé, le redimensionnement, la déconnexion, rien à piloter ; sous le lanceur de tests de Node |
| Les recettes nommées d'après le kit Shadcn | Chacune produite en entier : ses éléments, ses classes, ses rôles et ses attributs `aria`, ses attributs Stimulus, ses variantes et ses tailles, ses parties, une balise ou une couleur refusée, les textes en props |
| Les manifestes | Les props et les blocs de chaque gabarit documentés, aucun mot écrit dans un gabarit, les noms des composants et des contrôleurs littéraux, comme le Toolkit les réécrit pour un sous-dossier ; un contrôleur nommé par un gabarit fourni par sa recette ou par une recette dont elle dépend |
| Les recettes propres au kit | `CopyButton`, `AnimatedButton`, `Stepper`, `ActivityCalendar`, `Tree`, `Rating`, `NumberInput`, `FileInput`, `Tag`, `ProgressRing`, `Sparkline`, `BeforeAfter`, `ColorPicker`, `DatePicker` et sa plage de deux champs natifs : produites en entier, leurs props, leurs limites et l'échappement |
| `Time` | Chaque style de la date et de l'heure, le fuseau du serveur qui déplace les deux, le fuseau nommé ou non, une date seule qui n'en nomme aucun, les valeurs d'`isLocal` et son libellé traduit, `lang`, un moment nul, vide, une chaîne, un horodatage, illisible, un fuseau inconnu, l'échappement |
| `RelativeTime`, `Link`, `Highlight` et les filtres | Le moment écrit par ICU dans ses styles et son fuseau, rien pour un moment absent ; chaque variante du lien et ses mots cachés dans la langue de la page ; les mots marqués quels que soient la casse, les accents et les ligatures, entiers ou non, les expressions, les termes qui se lisent comme un motif, l'échappement, les octets invalides ; le signe, les nombres abrégés, les tailles au bord de chaque unité, les durées |
| `Button` | Chaque couleur du vocabulaire partagé et chaque apparence et taille une classe de la feuille, aucune pour primary, ni `data-variant` ni `data-size`, une variante inconnue, `destructive` et `default` compris, qui fait échouer le rendu, un lien et son `isButton`, un bouton occupé par `aria-busy` sans classe, les classes et le `data-slot` de la page, l'échappement |
| `Alert` | L'alerte et ses parties par leur `data-slot` sans classe, chaque couleur une tonalité, aucune pour neutral et secondary, une variante inconnue qui fait échouer le rendu, aucun rôle d'elle-même, le rôle que donne la page, les attributs, l'échappement |
| `Pagination` | La navigation, sa liste, ses liens et la page courante, les mots du catalogue en anglais et en français, ceux de la page, un bout sans adresse, l'échappement |
| Les mots des catalogues | Chaque recette qui prend ses mots dans `phil_ux_kit`, en anglais et en français, puis avec les mots de la page à leur place, échappés ; les bouts d'une plage de `DatePicker` dans la langue de ses dates ; chaque code des façons de faire une image ; chaque message employé par un gabarit, et chaque gabarit qui en emploie un exigeant le traducteur |
| Les manifestes des composants | Chaque recette a son `component.json`, qui a toutes ses sections, ses props celles du gabarit dans leur ordre, ses variantes parmi elles, son contrôleur et son noyau copiés, ses classes dans phil-ux, ses messages employés par la recette et dans les deux catalogues, qui tiennent les mêmes messages |
| La vitrine | Éteinte par défaut, sans service ; la page de chaque recette rendue, rien d'ouvert ni en lecture, aucun identifiant deux fois ; le bac à sable sans script, ses props et ses valeurs inconnues ignorées, aucun gabarit compilé pour un choix ; le cadre ; les langues ; les README, les manifestes et les traductions lus, une langue ou une recette qui est un chemin refusée |
| Les recettes nommées d'après le kit Shadcn, sur des éléments natifs | `AlertDialog` sans fermeture par l'arrière-plan, `AspectRatio` qui refuse tout sauf un nombre ou un quotient, `Collapsible`, `Field` et ses erreurs, ses parties reliées à son contrôle, à chaque contrôle natif et aux champs de `NumberInput`, `ColorPicker`, `FileInput`, `DatePicker` et sa plage, à `Select` et aux boutons radio de `RadioGroup`, `ErrorSummary` et ses liens, `Item`, `Kbd`, `Select` et ses groupes sans classe ni contrôleur, `Progress` tenu dans ses bornes, `RadioGroup`, `ScrollArea` une région seulement quand elle est nommée, `Toggle` et `ToggleGroup` sur des cases à cocher et des boutons radio : produites en entier |
| Les graphiques | `Chart` : l'échelle en pas simples des plus petites valeurs aux plus grandes, ses décimales, un graphique plat, des barres qui partagent leur bande, une ligne coupée à une valeur absente, un point seul, la légende, le tableau affiché ou lu par les lecteurs d'écran seulement, les étiquettes et les séries bornées |
| Les blocs `LoginForm` et `SignupForm` | Produits en entier, seuls et après une soumission refusée : les noms des champs, l'autocomplétion, l'erreur liée aux champs, le champ CSRF, les liens écrits seulement avec leur adresse et leur texte, un mot de passe jamais réécrit |
| Le contrôleur `image-preview` | Seule une toute petite image matricielle en ligne gardée, son flou dessiné dans un SVG en ligne au rapport de l'image, peint par le CSSOM et retiré au chargement, à l'erreur ou à la déconnexion, une image déjà chargée ou en échec laissée tranquille ; sous l'exécuteur de tests de Node |
| `AspectRatio`, `Badge`, `Screenshots` et `ImageMigration` | `AspectRatio` et un `Badge` coloré sans attribut `style` : un rapport courant en classe, tout autre dans `data-ratio-width` et `data-ratio-height`, la couleur dans `data-color` ; `Screenshots`, la réduction à une échelle de la largeur CSS, le seuil sur chaque canal, une taille décalée de plus d'un pixel, une rangée ou une colonne de trop ou de moins, la tolérance ; `ImageMigration`, des gabarits réels rendus neutres, une image proposée ou laissée avec ce qui s'y oppose, un `picture` et ses sources en expressions Twig, les commentaires sautés, les propositions rendues par les recettes ; `phil:ux-kit:migrate-images`, son rapport et `--write` |
| `ImageTextCheck` | Le nom du fichier sous toutes ses formes, par `phil/url`, les mots génériques et les débuts redondants en anglais et en français, une largeur ou une hauteur absente ou de mauvaise forme, chaque message |
| Le contrôleur `lightbox` | Laissé au navigateur là où il exécute les invocateurs et `closedby`, qui ouvre et ferme le dialogue une fois là où il ne le fait pas, un clic sur l'arrière-plan qui le ferme et un sur l'image qui ne le ferme pas ; sous l'exécuteur de tests de Node |
| `Celebration` | Produite en entier : ses valeurs, sa région active vide jusqu'à ce qu'elle joue ou qui tient le message, ou le premier de ses messages, dès le départ avec `autoplay`, le canvas dans un `template`, chaque effet gardé et un effet inconnu dessiné en confettis, ses messages une liste de textes, son focus, sa réaction, ses formes huit au plus, sa mascotte et sa vibration, le bouton des sons seulement quand on le demande, ce qui la joue avant le message, ses attributs gardés, aucun style écrit ; `celebrate()` et `celebration_messages()` |
| `CelebrationStream`, `CelebrationMessages` | Le flux échappé, son message, son focus et sa réaction omis quand ils sont vides, un effet inconnu écrit en confettis, les effets ceux du contrôleur ; les mots de la langue d'une locale, l'anglais pour toute autre |
| Le contrôleur `celebration` | La durée gardée dans ses bornes, les effets, les jetons, le message et l'effet d'une action ou d'un événement, les confettis et les gerbes de feux d'artifice espacées, leur mouvement, leur opacité et leur dessin ; le message redit, le canvas sur la page par le CSSOM aux couleurs des jetons, à la densité de l'écran, puis retiré avec son image ; la lecture d'emblée, le mouvement réduit par le système, par un ancêtre ou activé pendant qu'elle joue, une seule animation à la fois, l'onglet caché puis montré, la déconnexion, sans gabarit ou sans contexte ; le choix de la personne, la lassitude de la session comptée dans son stockage ou par la page, le budget de l'appareil, les messages à tour de rôle, le focus, les Turbo Streams avec et sans Turbo, les couleurs relues avec le thème, un clic qui crève un ballon, le worker et son repli, chaque effet disant les mêmes mots et ne dessinant rien en mouvement réduit ; la vague soulevant les enfants de son focus ou de `main` à des moments décalés, retenue puis reposée, rien à soulever ; le roulement de tambour disant ses mots quand son roulement finit ; les réactions d'une valeur, d'un paramètre ou d'un événement ; la fusée, l'arc-en-ciel, les applaudissements, les formes et la mascotte dessinés ; les images du site décodées en images matricielles, la lecture d'emblée qui les attend ; la vibration seulement avec `vibrate` ; les sons muets jusqu'à ce que le bouton les active, gardés dans le stockage local, jamais avant un geste, et chaque son fait de ses notes ou de son bruit ; sous l'exécuteur de tests de Node |
| `SeasonalDecor`, `Podium`, `ScratchCard` | Produits en entier : leurs valeurs, leurs gabarits, leurs régions actives vides, leurs boutons cachés jusqu'à ce qu'un contrôleur les montre, chaque décor gardé et rien pour un décor inconnu, le coquelicot fixe et sobre sans chasse ni code, les noms échappés, les trois premiers seuls sur le podium, les exemples de leurs README, aucun style écrit ; `seasonal_decor()` à partir de la configuration et de la disposition du README |
| `Festivities`, `SeasonalDecorExtension` | Les fêtes par défaut à leur premier et leur dernier jour et aux jours autour, le fuseau horaire de la configuration, une fête sobre d'abord puis l'ordre de la liste, une fête jusqu'à une autre règle, le moment de l'horloge donnée ou de l'horloge globale sans elle, un décor inconnu et une règle illisible refusés ; aucune tant que le décor de saison est éteint, un texte lu dans le fuseau horaire de la configuration |
| Les contrôleurs `seasonal-decor`, `podium` et `scratch-card` | Les pièces de chaque décor, leur mouvement, leur dessin et leur fondu, le canvas sur la page par le CSSOM, l'image fixe là où le mouvement est réduit ou un jour sobre, le choix de la personne, la fermeture retenue pour la fête, les œufs cachés, trouvés et retenus, le code secret et ce qui peut encore le commencer, jamais depuis un champ ; la montée échelonnée, ses états, la vue, le mouvement réduit ; la couverture, les cellules grattées, le seuil, le fondu, le focus et le message de la révélation ; sous le lanceur de tests de Node |
| Les effets et le peintre | Les pièces de chaque effet et leur échelle ; les lasers qui montent du bas en lignes fines, jamais remplies, par vagues à une demi-seconde d'intervalle qui apparaissent en fondu et oscillent d'un demi-tour par seconde au plus ; les ballons et les bulles qui crèvent sous un point, les pièces qui rebondissent, le trophée amené en douceur à sa place, le projecteur qui assombrit sans noircir ; le peintre image par image, suspendu, repris, recoloré, terminé avec son image libérée, et le worker qui écoute la page ; sous l'exécuteur de tests de Node |
| Le contrôleur `time` et son noyau | La date et l'heure dans un fuseau, une date seule déplacée de l'autre côté de la ligne de changement de date, le nom long du fuseau, une langue écrite avec un trait bas ou inconnue, le libellé pris comme du texte, rien d'écrit pour un instant, un fuseau ou une langue illisibles ; le contrôleur dans la langue de la page ou la sienne, les mots du serveur gardés ; sous le lanceur de tests de Node |
| Les contrôleurs `tree`, `date-picker`, `color-picker`, `copy-button`, `error-summary`, `number-input`, `file-input`, `tag`, `relative-time`, `before-after` | Le clavier et son miroir de droite à gauche, une plage de deux mois, son début, sa fin échangée, son aperçu et la fin gardée après le début, ce qu'ils écrivent, les limites, le tri des fichiers, le focus gardé tout près, les minuteries, sous le lanceur de tests de Node |
| Les noyaux | Chaque contrôleur du kit importe le noyau à côté de lui, sauf les minuteries de `dropdown-menu-sub` ; aucun noyau ne nomme Stimulus, le document, la fenêtre ni un stockage, ni n'importe autre chose que ses voisins, et deux n'ont jamais le même nom ; les décisions qui étaient dans le corps d'un contrôleur, à leurs limites : un menu vide, aucun élément courant, de droite à gauche, une lettre tenue avec un modificateur, le stockage qu'un navigateur refuse dès qu'on le nomme, un fichier gardé parmi plusieurs, les bouts d'une semaine et d'un mois court, une borne absente ; les fonctions de `dialog` et de `lightbox` identiques ; celles d'une liste et d'une barre d'outils |
| Les contrôleurs `theme-switcher` et `sticky-header` | Le schéma gardé, un stockage refusé, le choix écrit sur la racine et annoncé, celui du système qui le retire, un choix d'un autre onglet suivi pour sa propre clé ; la hauteur de l'en-tête sur la racine, suivie pendant qu'elle change, l'en-tête caché au-delà d'elle en défilant vers le bas et montré en remontant ou près du haut, `inert` et `data-hidden` tant qu'il est caché, jamais caché pendant qu'il a le focus ni là où le mouvement est réduit, par le système ou par un ancêtre, le tout défait à la déconnexion ; sous le lanceur de tests de Node |
| Le contrôleur `preview` | Les bornes, les flèches par un pas ou quatre, inversées de droite à gauche, le glissement qui retient le pointeur, la largeur qui revient quand la page s'élargit, le schéma écrit dans le cadre, une page d'un autre site laissée telle quelle |
| Le contrôleur `playground` | L'adresse avec les choix, les réponses refusées, la scène et le code mis en place, un second choix qui abandonne le premier, chaque échec dit avec la scène d'avant |
| Les contrôleurs `popover`, `tabs`, `dialog`, `tooltip`, `carousel`, `dropdown-menu`, `dropdown-menu-sub` | Aucune place calculée ni écrite par ceux que la feuille de style place, les touches et leur miroir de droite à gauche, ce qui est laissé au navigateur, l'état sur le déclencheur et le panneau, le focus, les délais, la lecture automatique retenue et en pause, le mouvement réduit, les noms des diapositives, la déconnexion ; pour `dialog`, les invocateurs et `closedby` détectés, laissés au navigateur là où il les exécute et exécutés par le contrôleur là où il ne le fait pas ; sous le lanceur de tests de Node, sur le petit DOM de `tests/js/fake.mjs` |

Les composants sont produits par TwigComponent dans un noyau où le `templates/` de chaque recette est un chemin de Twig,
comme `ux:install` les copierait. Installé seul, là où FrameworkBundle est une dépendance de développement, la suite
fonctionnelle est sautée.

## Dans un navigateur

`tests/Browser` pilote chaque recette interactive dans un vrai Chrome avec `symfony/panther`, contre la feuille de
style, en clair, en sombre et de droite à gauche : `Accordion`, `AnimatedHeadline`, `Carousel` et les noms de ses
diapositives, `SkipLink` premier au clavier, affiché avec le focus, `Dialog`, `Sheet`,
`DropdownMenu` et son sous-menu, `Popover`, `Select` personnalisable et choisi par sa première lettre, `Tabs`, `Tooltip` et sa flèche, `Switch`, `Tree`, `DatePicker` et sa
plage choisie au clavier sur deux mois, `ColorPicker`, `NumberInput`, `FileInput`, `Tag`, `RelativeTime`, `BeforeAfter`,
`CopyButton`, `AlertDialog`, `Toggle`, `ToggleGroup`, `RadioGroup`, `ScrollArea`, les couleurs et les tirets des séries d'un `Chart`, une `Picture` réduite à
un téléphone à son rapport et une autre qui choisit son recadrage selon la largeur de l'écran, une `Image` gardée
carrée, couverte et rognée, une `Gallery` dont les colonnes suivent son conteneur, une `Lightbox` ouverte depuis sa
vignette et fermée par Échap et par son bouton, une `Picture` qui suit le schéma de couleurs et le mouvement du système,
émulés par le protocole DevTools, une animation liée au défilement et une transition de vue arrêtées sous le mouvement
réduit, et les recettes et les blocs du kit à la largeur d'un téléphone. Elle vérifie ce que
seul un navigateur fait : la couche supérieure de l'API popover et de `dialog`, la place à l'écran, le focus, Échap et
les flèches, un clic sur l'arrière-plan d'un dialogue et d'un dialogue d'alerte. axe-core audite les images de la page,
la galerie, une visionneuse ouverte et l'image avec ses variantes, selon les règles WCAG 2.2 A et AA, dans chaque mode, la
plage de `DatePicker` fermée, ouverte et à mi-chemin d'un choix, et l'image avec sa variante des couleurs forcées, sa couleur d'attente et sa description, l'image avec son aperçu et la
galerie différée, une de ses visionneuses ouverte, et un `ErrorSummary` au-dessus d'un champ de chaque contrôle que
`for` relie, dont les liens mettent le focus sur le premier bouton radio d'un groupe et sur un select.
La suite vérifie qu'une galerie différée garde ses figures hors de
l'écran à leur rapport et son anneau de focus entier, qu'un aperçu est peint jusqu'à l'arrivée de son image, et qu'une
image montre sa variante là où les couleurs sont forcées. axe-core audite aussi ce qu'ajoute la 0.5, dans chaque mode :
une légende sur son image, une galerie en carrousel, une image avec ses points, un héros, une vidéo avec ses sous-titres
et sa transcription, et une figure de plusieurs images. La suite vérifie que la légende repose sur le pied de son image,
que le carrousel est une seule rangée qui s'aimante et défile aux flèches, ses boutons nommés, que chaque point se tient
à sa place, la même de droite à gauche, et sous l'image sur un téléphone, que l'image d'un héros le couvre, qu'une vidéo
ne demande rien avant sa lecture, garde son rapport sur un téléphone et lit son fichier, et qu'une figure dispose ses
images en colonnes au-dessus de sa légende. Le bouton de la démonstration joue une `Celebration` : son message est dit,
son canvas vient sur toute la page, caché aux lecteurs d'écran et laissant passer le pointeur, on y dessine, lu à
travers une copie quand un worker le peint, puis il s'en va ; l'événement DOM `celebrate` la joue avec son propre
message, `autoplay` la joue d'emblée et son retrait libère la page pour la suivante, et rien n'est dessiné en mouvement
réduit, émulé par le protocole DevTools ou demandé par `data-motion="reduce"`, quel que soit l'effet ; axe-core
l'audite, en attente et en cours, dans chaque mode. axe-core audite
chaque couleur et chaque apparence de `Button`, un lien, un bouton occupé, enfoncé et à icône, chaque `Alert` avec et
sans rôle, `Time` réécrit dans le fuseau du lecteur, et une `Pagination` à sa première page, dont le bout sans adresse
refuse le focus, dans chaque mode ; la suite vérifie qu'une alerte prend le rôle
que lui donne la page et aucun d'elle-même, que l'alerte et le bouton principal sont habillés sans classe à eux, chaque
couleur son remplissage, et qu'un bouton occupé garde son focus et son nom sous son indicateur. Un dernier test vérifie
que chaque partie d'une page qui contient toutes les recettes est habillée par la feuille : une classe, son élément, un
bouton, ou son `data-slot`.

Chaque recette a sa place dans la page, ce qu'un test unitaire vérifie, et axe-core en audite chaque section dans chaque
mode, telle qu'elle se montre d'abord ; ce qui s'ouvre est audité ouvert par le test de sa recette. Le contraste de
chaque texte est audité de nouveau avec chaque contrôle sous le pointeur, enfoncé, puis au focus, les états forcés par le
protocole DevTools. En couleurs forcées, sombre sur clair et clair sur sombre, la suite vérifie que ce qui est enfoncé,
courant, coché, choisi ou sélectionné prend les couleurs d'une sélection, qu'une jauge garde un bord, qu'un échantillon,
une légende et un calendrier gardent leurs couleurs, et que le libellé d'un bouton occupé reste sous son anneau.

Chaque mode est aussi écrit sous une politique de sécurité du contenu stricte, la politique par défaut d'un site qui
n'envoie rien en ligne : `default-src 'self'`, aucun `'unsafe-inline'` pour les scripts ni pour les styles, les
scripts en ligne de la page elle-même, sa carte d'importation, permis par un nonce de la page, `img-src 'self' data:`,
`object-src 'none'`. La politique est le premier élément de l'en-tête, dans un élément `meta`, puisque la page est servie
en fichiers statiques ; un guetteur, `strict.js`, relève tout ce que le navigateur refuse. Chaque test des images et de
la célébration y tourne aussi, et échoue au premier refus : les aperçus peints par le CSSOM, les visionneuses, le
carrousel, les points, le héros, la vidéo et ses sous-titres, le canvas de la célébration. Un test ouvre chaque page
stricte, n'y trouve rien de refusé pendant que chaque recette s'affiche, puis écrit un attribut `style` et le voit
refusé. Un badge d'une couleur à lui et un rapport d'aspect quelconque y tiennent aussi,
sans attribut `style` : la suite mesure la boîte et lit la couleur. La suite vérifie aussi que les cadres, le jeton, le pixel art et le nom
d'une transition de vue viennent de la feuille, une transition de vue déplaçant l'image sous son nom ; que les images
s'impriment lisiblement, le support émulé par le protocole DevTools : le carrousel une grille imprimée en entier, une
figure jamais coupée et sa légende gardée avec son voile, une image dans la page, une galerie différée rendue, le bouton
de fermeture d'une visionneuse et le canvas d'une célébration laissés de côté ; et que de droite à gauche, une légende
se lit depuis la droite, une galerie et un carrousel y commencent, le bouton du début d'un carrousel pointe vers la
droite et le bouton de fermeture d'une visionneuse se tient dans le coin en haut à gauche. axe-core audite les cadres,
le jeton et le pixel art.

La suite est à part de `composer test`, dans `phpunit.browser.dist.xml`, et tourne à la fin d'un lot :

```sh
composer test:browser
```

Elle a besoin de Chrome et du `chromedriver` du système dans le `PATH`, de la même version majeure que Chrome :
`brew install --cask chromedriver` sur macOS, `apt install chromium-driver` sur Debian. `PANTHER_NO_HEADLESS=1` montre
la fenêtre. `BrowserTestCase::open()` montre une page qui bouge, quoi que la machine ou Panther dise de
`prefers-reduced-motion` ; un test demande le contraire par `emulate()`. Sans session
de Chrome, les essais sont sautés avec la raison, et `composer test:browser`, qui refuse un essai sauté, échoue. La page
est écrite sous le dossier temporaire par `RecipesPage`,
avec les fichiers de `tests/Browser/resources/media`, un extrait WebM de deux secondes et ses sous-titres WebVTT, le
vrai `@hotwired/stimulus`, épinglé avec `axe-core` dans `tests/Browser/package.json` et son fichier de
verrouillage et installé par le script : des dépendances de développement de ces tests, que le kit ne publie pas.

## Tests visuels

Chaque disposition des images est comparée à une capture de référence, gardée dans `tests/Browser/screenshots/` : une
image `fixed`, `constrained`, `full-width` et recadrée à un rapport, une galerie en grille, une figure de trois
colonnes, en aplats de couleur sans texte, dans une boîte d'une largeur fixée. `assertLooksLike()` prend la capture de
l'élément, la réduit à la moitié de sa largeur en pixels CSS, quelle que soit la densité de l'écran, et compte les
pixels dont le rouge, le vert ou le bleu a bougé de plus de 48 : le test échoue au-delà de 2 % d'entre eux, ou quand la
taille a changé de plus d'un pixel. Une rangée ou une colonne de plus que la référence est acceptée. Les références
pèsent quelques centaines d'octets chacune. La comparaison est `Screenshots`, dans `src/Test/`, sur GD : aucun autre
outil.

Une référence absente est écrite à partir de l'exécution et le test marqué incomplet, pour qu'on le voie ; après un
changement voulu de disposition, les écrire de nouveau et relire les images dans le diff :

```sh
PHIL_UX_UPDATE_SCREENSHOTS=1 composer test:browser
```

En cas d'écart, la capture vue est écrite sous le dossier temporaire, dans `phil-ux-screenshots/`, à côté du message.
Les références sont prises sur le Chrome de la suite ; un autre moteur, ou Chrome sur un autre système, peut lisser les
bords autrement, ce qu'absorbe la tolérance, mais pas un changement de polices : les dispositions comparées ne portent
aucun texte.

## Banc

`tests/Benchmark/GalleryBench.php` mesure, avec phil/bench, le rendu par TwigComponent d'une galerie de 100 images, chacune
avec un `srcset` de trois largeurs : en grille, chacune ouvrant une visionneuse, différée, et avec les sources AVIF et
WebP de `Picture`. Le gabarit est compilé avant les mesures.

```sh
composer bench -- packages/ux-kit-bundle/tests/Benchmark
```

## Pour un autre kit

`BrowserTestCase` et `RecipesPage` sont publiés dans `src/Test/`, sous `Phil\UxKitBundle\Test`, pour les kits dont les
recettes font tourner les contrôleurs de celui-ci. Une suite étend le cas et dit d'où vient sa page :

```php
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;

final class InteractiveRecipesTest extends BrowserTestCase
{
    protected static function recipesPage(): RecipesPage
    {
        return new RecipesPage(
            new TestKernel('test', true),             // an application where the kit's recipes are installed
            TestKernel::KIT_DIR,                      // the kit, whose */assets/controllers are copied
            __DIR__.'/resources',                     // its app.js, page.html.twig, page.css and media/
            __DIR__.'/var/app.css',                   // its stylesheet
            sys_get_temp_dir().'/my-kit-browser',     // the web root written
            __DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js',
        );
    }
}
```

La suite épingle son propre `@hotwired/stimulus` et exige, pour le développement, ce qu'emploient les classes :
`phpunit/phpunit`, `symfony/panther`, `php-webdriver/webdriver`, `symfony/http-kernel` et `twig/twig`, que
`phil/ux-kit-bundle` suggère. Chaque test ouvre alors l'un des `modes()`, ou des `strictModes()`, les mêmes pages sous
la politique stricte, où `open()` et la fin du test échouent sur tout ce que le navigateur a refusé, et pilote la page
avec `open()`, `focus()`, `press()`, `click()`, `clickBeside()`, un vrai clic sur l'arrière-plan à côté d'un élément,
`read()`, `perform()`, `waitUntil()` et `waitForFocus()`. `emulate()` fixe les caractéristiques de média de ses pages
suivantes, comme `forced-colors` ou `prefers-reduced-motion`, qui vaut sinon `no-preference`, et `command()` envoie
toute commande du protocole DevTools. Sans session de Chrome, les essais sont sautés avec la raison : mettez
`failOnSkipped="true"` dans la configuration de la suite, pour qu'une exécution qui n'a rien vérifié ne soit pas un
succès. Une suite qui renvoie le dossier de ses références par
`screenshots()` compare des parties de sa page avec `assertLooksLike()` ; elle exige alors `ext-gd` pour le
développement.

## Sans navigateur

```sh
vendor/bin/phpunit packages/ux-kit-bundle/tests/Unit packages/ux-kit-bundle/tests/Functional
node --import ./tests/js/register.mjs --test tests/js     # from packages/ux-kit-bundle
```

Le kit passe aussi le linter du Toolkit, `ux:toolkit:lint-kit`, lancé sur une copie des recettes seules, comme l'archive
les contient.
