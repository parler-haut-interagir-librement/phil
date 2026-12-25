<?php

declare(strict_types=1);

/*
 * Les mots des recettes, dans le domaine phil_ux_kit : l'application en remplace n'importe lequel dans son catalogue.
 */
return [
    // Time : un moment et le fuseau dans lequel il est écrit.
    'time.zone' => '{time} ({zone})',
    // Time avec isLocal : le moment réécrit dans le fuseau du navigateur.
    'time.local' => '{time} (votre heure, {zone})',
    // Pagination : le nom de la navigation, puis ce qui est lu à la place de ses points de suspension.
    'pagination.label' => 'Pagination',
    'pagination.more' => 'Autres pages',
    // Pagination : les liens vers les pages voisines ; chaque _label, lu par les lecteurs d'écran, contient les mots affichés.
    'pagination.previous' => 'Précédente',
    'pagination.previous_label' => 'Page précédente',
    'pagination.next' => 'Suivante',
    'pagination.next_label' => 'Page suivante',
    // Breadcrumb : le nom de la navigation, puis ce qui est lu à la place de ses points de suspension.
    'breadcrumb.label' => 'Fil d’Ariane',
    'breadcrumb.more' => 'Autres pages',
    // SkipLink : le lien vers le contenu, premier de la page.
    'skip_link.text' => 'Aller au contenu principal',
    // ThemeSwitcher : le nom du groupe, puis ses trois schémas.
    'theme_switcher.label' => 'Thème',
    'theme_switcher.light' => 'Clair',
    'theme_switcher.dark' => 'Sombre',
    'theme_switcher.system' => 'Système',
    // Dialog et Sheet : ce qui est lu pour la croix qui les ferme.
    'dialog.close' => 'Fermer',
    'sheet.close' => 'Fermer',
    // CopyButton : son nom, puis ce qu'il dit de la copie.
    'copy_button.label' => 'Copier',
    'copy_button.copied' => 'Copié',
    'copy_button.failed' => 'Échec de la copie',
    // Spinner : ce qui est lu pendant un chargement.
    'spinner.label' => 'Chargement',
    // AutosaveStatus : les boutons de l'avis, dans les mots de phil/forms-autosave-bundle.
    'autosave_status.discard' => 'Abandonner le brouillon',
    'autosave_status.dismiss' => 'Le garder',
    'autosave_status.use_server' => 'Prendre le plus récent',
    // Tag : le nom du bouton qui retire l'étiquette.
    'tag.remove' => 'Retirer {label}',
    // NumberInput : les boutons de chaque côté du champ.
    'number_input.decrement' => 'Diminuer',
    'number_input.increment' => 'Augmenter',
    // FileInput : ce qui est dit des fichiers refusés, que le contrôleur compte, puis le bouton qui vide le champ.
    'file_input.rejected' => "Fichiers écartés\u{a0}: {count}",
    'file_input.clear' => 'Retirer',
    // ColorPicker : le champ de texte à côté du sélecteur, puis le groupe de pastilles.
    'color_picker.value' => 'Valeur hexadécimale',
    'color_picker.swatches' => 'Couleurs suggérées',
    // DatePicker : les boutons du mois, puis les champs d'une plage.
    'date_picker.open' => 'Choisir une date',
    'date_picker.previous' => 'Mois précédent',
    'date_picker.next' => 'Mois suivant',
    'date_picker.start' => 'Début',
    'date_picker.end' => 'Fin',
    // DatePicker : lus après une date, séparés d'elle par une virgule.
    'date_picker.range_start' => 'début de la période',
    'date_picker.range_end' => 'fin de la période',
    // Rating : ce qui est lu pour une note, un nombre qui peut avoir une demie.
    'rating.star' => '{value, number} sur {max}',
    // Image, Picture et ce qui les dessine : le volet d'une description.
    'image.description' => 'Description',
    // Image : comment elle a été faite, par code du vocabulaire Digital Source Type de l'IPTC ; notre traduction de ses noms anglais.
    'image.creation.digitalCapture' => 'Capture numérique de la réalité',
    'image.creation.computationalCapture' => 'Capture informatique de la réalité, en plusieurs images',
    'image.creation.negativeFilm' => 'Numérisé à partir d’un négatif transparent',
    'image.creation.positiveFilm' => 'Numérisé à partir d’un positif transparent',
    'image.creation.print' => 'Numérisé à partir d’un support non transparent',
    'image.creation.humanEdits' => 'Média modifié par une personne',
    'image.creation.compositeWithTrainedAlgorithmicMedia' => 'Modifié à l’aide de l’IA générative',
    'image.creation.algorithmicallyEnhanced' => 'Média modifié par un algorithme',
    'image.creation.digitalCreation' => 'Création numérique',
    'image.creation.dataDrivenMedia' => 'Média produit à partir de données',
    'image.creation.trainedAlgorithmicMedia' => 'Créé à l’aide de l’IA générative',
    'image.creation.algorithmicMedia' => 'Média purement algorithmique',
    'image.creation.screenCapture' => 'Capture d’écran',
    'image.creation.virtualRecording' => 'Enregistrement d’un événement virtuel',
    'image.creation.composite' => 'Composition d’éléments',
    'image.creation.compositeCapture' => 'Composition d’éléments captés',
    'image.creation.compositeSynthetic' => 'Composition comprenant des éléments d’IA générative',
    'image.creation.minorHumanEdits' => 'Média original légèrement modifié par une personne',
    'image.creation.softwareImage' => 'Créé par un logiciel',
    'image.creation.digitalArt' => 'Art numérique',
    // Lightbox : ce qui est lu pour la croix qui la ferme.
    'lightbox.close' => 'Fermer',
    // Gallery : ce qui est lu pour les boutons que le navigateur dessine à côté d'un carrousel, « image » sous-entendu.
    'gallery.previous' => 'Précédente',
    'gallery.next' => 'Suivante',
    // Video : le lien d'un navigateur qui ne lit pas de vidéo, puis le volet de la transcription.
    'video.download' => 'Télécharger la vidéo',
    'video.transcript' => 'Transcription',
    // Carousel : son nom et ce qu'il est annoncé être, puis le bouton de sa lecture automatique et ceux qui le déplacent.
    'carousel.label' => 'Carrousel',
    'carousel.role' => 'carrousel',
    'carousel.pause' => 'Pause',
    'carousel.play' => 'Lecture',
    'carousel.previous' => 'Diapositive précédente',
    'carousel.next' => 'Diapositive suivante',
    // Carousel : ce qu'une diapositive est annoncée être, puis son nom, numéroté par le gabarit ou le contrôleur.
    'carousel.slide_role' => 'diapositive',
    'carousel.slide' => '{index} sur {count}',
    // ReactionPicker : sa recherche et ce qu'elle trouve, dans les mots de phil/reactions-bundle.
    'reaction_picker.search' => 'Chercher une réaction par son nom',
    'reaction_picker.empty' => 'Aucune réaction ne porte ce nom.',
    'reaction_picker.results' => "Réactions affichées\u{a0}: {count}",
    // Podium : le nom de la liste.
    'podium.label' => 'Podium',
    // ScratchCard : le bouton qui dévoile le prix tout de suite.
    'scratch_card.reveal' => 'Dévoiler',
    // AnimatedHeadline : le bouton d'un titre qui défile sans fin.
    'animated_headline.pause' => 'Mettre l’animation en pause',
    'animated_headline.play' => 'Reprendre l’animation',
    // Celebration : le bouton qui allume et éteint ses sons.
    'celebration.sounds' => 'Sons',
    // SeasonalDecor : le bouton qui le ferme, puis la chasse aux œufs et le code secret.
    'seasonal_decor.close' => 'Masquer les décorations',
    'seasonal_decor.egg' => 'Un œuf caché',
    'seasonal_decor.counter' => "Œufs trouvés\u{a0}: {found} sur {total}",
    'seasonal_decor.hunted' => 'Tous les œufs sont trouvés!',
    'seasonal_decor.code' => 'Vous avez trouvé le code secret!',
    // Preview : le résumé du code, les choix du schéma et de la largeur de la scène, puis sa poignée.
    'preview.code' => 'Code',
    'preview.theme' => 'Thème de l’exemple',
    'preview.width' => '{width} pixels',
    'preview.widths' => 'Largeur de l’exemple',
    'preview.full' => 'Toute la largeur',
    'preview.resize' => 'Redimensionner l’exemple',
    // Playground : ses contrôles, le bouton sans script, puis ce que dit son état.
    'playground.controls' => 'Réglages de l’exemple',
    'playground.apply' => 'Appliquer',
    'playground.unset' => 'Non définie',
    'playground.updated' => 'Exemple mis à jour',
    'playground.failed' => 'L’exemple n’a pas pu être mis à jour.',
    // Link : ce qui est lu après son texte, pour une page qui n'existe pas encore et pour une autre fenêtre.
    'link.wanted' => '(page à créer)',
    'link.external' => '(nouvelle fenêtre)',
    // value_change : lu à la place de la flèche entre deux valeurs.
    'value_change.becomes' => 'devient',
    // La vitrine : sa liste, puis la page d'une recette, de haut en bas.
    'showcase.title' => 'Les composants de {kit}',
    'showcase.count' => '{count, plural, one {# composant} other {# composants}}',
    'showcase.component' => 'Composant',
    'showcase.block' => 'Bloc',
    'showcase.example' => 'Exemple',
    'showcase.not_rendered' => "Cet exemple demande quelque chose que ce site n’a pas\u{a0}: seul son code est montré.",
    'showcase.resizable' => 'À une autre largeur',
    'showcase.playground' => 'Essayer',
    'showcase.variants' => 'Variantes',
    'showcase.usage' => 'Utilisation',
    'showcase.installation' => 'Installation',
    'showcase.requires' => "S’installe avec\u{a0}:",
    'showcase.props' => 'Propriétés',
    'showcase.prop' => 'Nom',
    'showcase.type' => 'Type',
    'showcase.default' => 'Par défaut',
    'showcase.required' => 'Obligatoire',
    'showcase.description' => 'Description',
    'showcase.files' => 'Fichiers copiés',
    'showcase.pager' => 'Autres composants',
    'showcase.previous' => "Précédent\u{a0}: {name}",
    'showcase.next' => "Suivant\u{a0}: {name}",
];
