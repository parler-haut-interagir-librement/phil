import { Application } from '@hotwired/stimulus';
import animatedHeadline from './controllers/animated_headline_controller.js';
import beforeAfter from './controllers/before_after_controller.js';
import carousel from './controllers/carousel_controller.js';
import celebration from './controllers/celebration_controller.js';
import colorPicker from './controllers/color_picker_controller.js';
import copyButton from './controllers/copy_button_controller.js';
import datePicker from './controllers/date_picker_controller.js';
import dialog from './controllers/dialog_controller.js';
import dropdownMenu from './controllers/dropdown_menu_controller.js';
import dropdownMenuSub from './controllers/dropdown_menu_sub_controller.js';
import errorSummary from './controllers/error_summary_controller.js';
import fileInput from './controllers/file_input_controller.js';
import imagePreview from './controllers/image_preview_controller.js';
import lightbox from './controllers/lightbox_controller.js';
import numberInput from './controllers/number_input_controller.js';
import playground from './controllers/playground_controller.js';
import podium from './controllers/podium_controller.js';
import popover from './controllers/popover_controller.js';
import preview from './controllers/preview_controller.js';
import relativeTime from './controllers/relative_time_controller.js';
import scratchCard from './controllers/scratch_card_controller.js';
import seasonalDecor from './controllers/seasonal_decor_controller.js';
import stickyHeader from './controllers/sticky_header_controller.js';
import tabs from './controllers/tabs_controller.js';
import tag from './controllers/tag_controller.js';
import themeSwitcher from './controllers/theme_switcher_controller.js';
import time from './controllers/time_controller.js';
import tooltip from './controllers/tooltip_controller.js';
import tree from './controllers/tree_controller.js';

const application = new Application();

await application.start();

for (const [identifier, controller] of Object.entries({
    'animated-headline': animatedHeadline,
    'before-after': beforeAfter,
    carousel,
    celebration,
    'color-picker': colorPicker,
    'copy-button': copyButton,
    'date-picker': datePicker,
    dialog,
    'dropdown-menu': dropdownMenu,
    'dropdown-menu-sub': dropdownMenuSub,
    'error-summary': errorSummary,
    'file-input': fileInput,
    'image-preview': imagePreview,
    lightbox,
    'number-input': numberInput,
    playground,
    podium,
    popover,
    preview,
    'relative-time': relativeTime,
    'scratch-card': scratchCard,
    'seasonal-decor': seasonalDecor,
    'sticky-header': stickyHeader,
    tabs,
    tag,
    'theme-switcher': themeSwitcher,
    time,
    tooltip,
    tree,
})) {
    application.register(identifier, controller);
}

document.documentElement.dataset.started = 'true';
