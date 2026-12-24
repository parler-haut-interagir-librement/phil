<?php

declare(strict_types=1);

/*
 * The words of the recipes, in the phil_ux_kit domain: the application overrides any of them in its own catalog.
 */
return [
    // Time: a moment and the zone it is written in.
    'time.zone' => '{time} ({zone})',
    // Time with isLocal: the moment written again in the zone of the browser.
    'time.local' => '{time} (your time, {zone})',
    // Pagination: the name of the navigation, then what is read instead of its ellipsis.
    'pagination.label' => 'Pagination',
    'pagination.more' => 'More pages',
    // Pagination: the links to the pages beside; each _label, read by screen readers, holds the words shown.
    'pagination.previous' => 'Previous',
    'pagination.previous_label' => 'Previous page',
    'pagination.next' => 'Next',
    'pagination.next_label' => 'Next page',
    // Breadcrumb: the name of the navigation, then what is read instead of its ellipsis.
    'breadcrumb.label' => 'Breadcrumb',
    'breadcrumb.more' => 'More',
    // SkipLink: the link to the content, first in the page.
    'skip_link.text' => 'Skip to main content',
    // ThemeSwitcher: the name of the group, then its three schemes.
    'theme_switcher.label' => 'Theme',
    'theme_switcher.light' => 'Light',
    'theme_switcher.dark' => 'Dark',
    'theme_switcher.system' => 'System',
    // Dialog and Sheet: what is read for the cross that closes them.
    'dialog.close' => 'Close',
    'sheet.close' => 'Close',
    // CopyButton: its name, then what it says of the copy.
    'copy_button.label' => 'Copy',
    'copy_button.copied' => 'Copied',
    'copy_button.failed' => 'Copy failed',
    // Spinner: what is read while something loads.
    'spinner.label' => 'Loading',
    // AutosaveStatus: the buttons of the notice, worded as those of phil/forms-autosave-bundle.
    'autosave_status.discard' => 'Discard the draft',
    'autosave_status.dismiss' => 'Keep it',
    'autosave_status.use_server' => 'Use the newer draft',
    // Tag: the name of the button that takes the tag away.
    'tag.remove' => 'Remove {label}',
    // NumberInput: the buttons on each side of the field.
    'number_input.decrement' => 'Decrease',
    'number_input.increment' => 'Increase',
    // FileInput: what is said of the files refused, counted by the controller, then the button that empties the field.
    'file_input.rejected' => 'Files left out: {count}',
    'file_input.clear' => 'Remove',
    // ColorPicker: the text field beside the well, then the group of swatches.
    'color_picker.value' => 'Hexadecimal value',
    'color_picker.swatches' => 'Suggested colours',
    // DatePicker: the buttons of the month, then the fields of a range.
    'date_picker.open' => 'Choose a date',
    'date_picker.previous' => 'Previous month',
    'date_picker.next' => 'Next month',
    'date_picker.start' => 'Start',
    'date_picker.end' => 'End',
    // DatePicker: read after a date, separated by a comma.
    'date_picker.range_start' => 'start of the range',
    'date_picker.range_end' => 'end of the range',
    // Rating: what is read for a note, a number that may have a half.
    'rating.star' => '{value, number} of {max}',
    // Image, Picture and what draws them: the disclosure of a description.
    'image.description' => 'Description',
    // Image: how it was made, by code of the IPTC Digital Source Type vocabulary, in the names the vocabulary gives them.
    'image.creation.digitalCapture' => 'Digital capture sampled from real life',
    'image.creation.computationalCapture' => 'Multi-frame computational capture sampled from real life',
    'image.creation.negativeFilm' => 'Digitised from a transparent negative',
    'image.creation.positiveFilm' => 'Digitised from a transparent positive',
    'image.creation.print' => 'Digitised from a non-transparent medium',
    'image.creation.humanEdits' => 'Human-edited media',
    'image.creation.compositeWithTrainedAlgorithmicMedia' => 'Edited using Generative AI',
    'image.creation.algorithmicallyEnhanced' => 'Algorithmically-altered media',
    'image.creation.digitalCreation' => 'Digital creation',
    'image.creation.dataDrivenMedia' => 'Data-driven media',
    'image.creation.trainedAlgorithmicMedia' => 'Created using Generative AI',
    'image.creation.algorithmicMedia' => 'Pure algorithmic media',
    'image.creation.screenCapture' => 'Screen capture',
    'image.creation.virtualRecording' => 'Virtual event recording',
    'image.creation.composite' => 'Composite of elements',
    'image.creation.compositeCapture' => 'Composite of captured elements',
    'image.creation.compositeSynthetic' => 'Composite including generative AI elements',
    'image.creation.minorHumanEdits' => 'Original media with minor human edits',
    'image.creation.softwareImage' => 'Created by software',
    'image.creation.digitalArt' => 'Digital art',
    // Lightbox: what is read for the cross that closes it.
    'lightbox.close' => 'Close',
    // Gallery: what is read for the buttons the browser draws beside a carousel.
    'gallery.previous' => 'Previous',
    'gallery.next' => 'Next',
    // Video: the link of a browser that plays no video, then the disclosure of the transcript.
    'video.download' => 'Download the video',
    'video.transcript' => 'Transcript',
    // Carousel: its name and what it is announced as, then the button of its autoplay and those that move it.
    'carousel.label' => 'Carousel',
    'carousel.role' => 'carousel',
    'carousel.pause' => 'Pause',
    'carousel.play' => 'Play',
    'carousel.previous' => 'Previous slide',
    'carousel.next' => 'Next slide',
    // Carousel: what a slide is announced as, then its name, numbered by the template or the controller.
    'carousel.slide_role' => 'slide',
    'carousel.slide' => '{index} of {count}',
    // ReactionPicker: its search and what it finds, worded as in phil/reactions-bundle.
    'reaction_picker.search' => 'Search reactions by name',
    'reaction_picker.empty' => 'No reaction has this name.',
    'reaction_picker.results' => 'Reactions shown: {count}',
    // Podium: the name of the list.
    'podium.label' => 'Podium',
    // ScratchCard: the button that reveals the prize at once.
    'scratch_card.reveal' => 'Reveal',
    // AnimatedHeadline: the button of a headline that keeps cycling.
    'animated_headline.pause' => 'Pause animation',
    'animated_headline.play' => 'Play animation',
    // Celebration: the button that turns its sounds on and off.
    'celebration.sounds' => 'Sounds',
    // SeasonalDecor: the button that closes it, then the hunt for eggs and the secret code.
    'seasonal_decor.close' => 'Hide the decorations',
    'seasonal_decor.egg' => 'A hidden egg',
    'seasonal_decor.counter' => 'Eggs found: {found} of {total}',
    'seasonal_decor.hunted' => 'Every egg found!',
    'seasonal_decor.code' => 'You found the secret code!',
    // Preview: the summary of the code, the choices of the scheme and of the width of the scene, then its handle.
    'preview.code' => 'Code',
    'preview.theme' => 'Theme of the example',
    'preview.width' => '{width} pixels',
    'preview.widths' => 'Width of the example',
    'preview.full' => 'Full width',
    'preview.resize' => 'Resize the example',
    // Playground: its controls, the button without a script, then what its status says.
    'playground.controls' => 'Settings of the example',
    'playground.apply' => 'Apply',
    'playground.unset' => 'Not set',
    'playground.updated' => 'Example updated',
    'playground.failed' => 'The example could not be updated.',
    // Link: what screen readers read after its text, for a page that does not exist yet and for another window.
    'link.wanted' => '(page to be written)',
    'link.external' => '(opens in a new window)',
    // value_change: read in place of the arrow between two values.
    'value_change.becomes' => 'becomes',
    // The showcase: its list, then the page of a recipe, from top to bottom.
    'showcase.title' => 'The components of {kit}',
    'showcase.count' => '{count, plural, one {# component} other {# components}}',
    'showcase.component' => 'Component',
    'showcase.block' => 'Block',
    'showcase.example' => 'Example',
    'showcase.not_rendered' => 'This example needs something this site does not have: only its code is shown.',
    'showcase.resizable' => 'At another width',
    'showcase.playground' => 'Try it',
    'showcase.variants' => 'Variants',
    'showcase.usage' => 'Usage',
    'showcase.installation' => 'Installation',
    'showcase.requires' => 'Installed with it:',
    'showcase.props' => 'Properties',
    'showcase.prop' => 'Name',
    'showcase.type' => 'Type',
    'showcase.default' => 'Default',
    'showcase.required' => 'Required',
    'showcase.description' => 'Description',
    'showcase.files' => 'Files copied',
    'showcase.pager' => 'Other components',
    'showcase.previous' => 'Previous: {name}',
    'showcase.next' => 'Next: {name}',
];
