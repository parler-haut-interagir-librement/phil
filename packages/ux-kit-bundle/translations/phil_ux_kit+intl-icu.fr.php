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
];
