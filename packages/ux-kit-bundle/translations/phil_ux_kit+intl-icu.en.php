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
];
