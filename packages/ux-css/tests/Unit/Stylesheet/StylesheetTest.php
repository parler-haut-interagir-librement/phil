<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit\Stylesheet;

use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The stylesheets as files: the entry imports each one into its layer, every variable read is declared or has a
 * fallback, and every class follows the isX/hasX naming.
 */
#[CoversNothing]
final class StylesheetTest extends TestCase
{
    private const string CSS = __DIR__.'/../../../css/';

    private const string PACKAGE = __DIR__.'/../../../';

    /**
     * What Symfony's form theme writes, which the base dresses as it comes.
     */
    private const array FOREIGN_CLASSES = ['required', 'help-text'];

    /**
     * The names the recipes of the kit rely on.
     */
    private const array COMPONENTS = [
        'isPrimary', 'isSecondary', 'isGhost', 'isDanger', 'isOutline', 'isSmall', 'isLarge', 'isLoading',
        'hasIcon', 'isBadge', 'isCard', 'isSheet', 'isCarousel', 'isSeparator', 'isLink', 'isDialogClose',
        'isSheetClose', 'isCopyButton', 'isAnimatedButton', 'hasShine', 'hasLift', 'hasArrow', 'isStandalone',
        'isWanted', 'hasRange', 'isThemeSwitcher', 'isStickyHeader', 'hasHideOnScroll', 'isErrorSummary',
        'isErrorSummaryTitle',
    ];

    /**
     * The components and the parts of the kit the sheet dresses by their data-slot.
     */
    private const array SLOTS = [
        'accordion', 'activity-calendar', 'activity-calendar-blank', 'activity-calendar-day',
        'activity-calendar-days', 'activity-calendar-legend', 'alert', 'alert-action', 'alert-description',
        'alert-title', 'aspect-ratio', 'avatar', 'avatar-badge', 'avatar-fallback', 'avatar-group',
        'avatar-group-count', 'avatar-image', 'before-after', 'before-after-after', 'before-after-before',
        'before-after-range', 'breadcrumb', 'breadcrumb-ellipsis', 'breadcrumb-item', 'breadcrumb-link',
        'breadcrumb-list', 'breadcrumb-page', 'breadcrumb-separator', 'button-group', 'button-group-text',
        'carousel', 'carousel-content', 'carousel-item', 'carousel-next', 'carousel-previous',
        'carousel-toggle', 'carousel-track', 'chart', 'chart-axis', 'chart-bar', 'chart-caption', 'chart-data',
        'chart-grid', 'chart-image', 'chart-legend', 'chart-line', 'chart-series', 'chart-swatch',
        'chart-table', 'chart-tick', 'color-picker', 'color-picker-swatch', 'color-picker-swatches',
        'color-picker-value', 'color-picker-well', 'date-picker', 'date-picker-calendar', 'date-picker-day',
        'date-picker-field', 'date-picker-grid', 'date-picker-header', 'date-picker-heading',
        'date-picker-month', 'date-picker-months', 'date-picker-panel', 'date-picker-part',
        'date-picker-trigger', 'date-picker-weekday', 'dropdown-menu', 'dropdown-menu-content',
        'dropdown-menu-group', 'dropdown-menu-indicator', 'dropdown-menu-label', 'dropdown-menu-radio-group',
        'dropdown-menu-separator', 'dropdown-menu-shortcut', 'dropdown-menu-sub', 'dropdown-menu-sub-content',
        'dropdown-menu-sub-icon', 'empty', 'empty-content', 'empty-description', 'empty-header', 'empty-icon',
        'empty-title', 'field', 'field-content', 'field-description', 'field-error', 'field-group',
        'field-label', 'field-legend', 'field-separator', 'field-set', 'field-title', 'file-input',
        'file-input-clear', 'file-input-error', 'file-input-field', 'file-input-hint', 'file-input-item',
        'file-input-label', 'file-input-list', 'file-input-zone', 'hotspot', 'hotspots', 'hotspots-list',
        'item', 'item-actions', 'item-content', 'item-description', 'item-footer', 'item-group', 'item-header',
        'item-media', 'item-separator', 'item-title', 'kbd-group', 'number-input', 'number-input-field',
        'number-input-step', 'pagination', 'pagination-content', 'pagination-ellipsis', 'pagination-item',
        'pagination-link', 'podium', 'podium-message', 'podium-name', 'podium-place', 'podium-places',
        'podium-score', 'podium-step', 'popover-content', 'progress-ring', 'progress-ring-image',
        'progress-ring-text', 'progress-ring-track', 'progress-ring-value', 'rating', 'rating-clear',
        'rating-icon', 'rating-legend', 'rating-star', 'rating-stars', 'scratch-card', 'scratch-card-button',
        'scratch-card-cover', 'scratch-card-message', 'scratch-card-prize', 'scroll-area', 'seasonal-decor',
        'seasonal-decor-canvas', 'seasonal-decor-close', 'seasonal-decor-counter', 'seasonal-decor-egg',
        'seasonal-decor-poppy', 'skeleton', 'sparkline', 'sparkline-area', 'sparkline-dot', 'sparkline-line',
        'spinner', 'stepper', 'stepper-item', 'stepper-label', 'tabs', 'tag', 'tag-label', 'tag-remove',
        'timeline', 'timeline-content', 'timeline-date', 'timeline-item', 'toggle', 'toggle-group',
        'toggle-group-item', 'toggle-input', 'tooltip-arrow', 'tooltip-content', 'tooltip-wrapper', 'tree',
        'tree-group', 'tree-item', 'tree-label', 'tree-row', 'tree-toggle',
    ];

    /**
     * The names of an element or of a part its element or its data-slot already tells.
     */
    private const array CARRIED_BY_THE_BASE = [
        'isTable', 'isTableHead', 'isTableRow', 'isTableHeader', 'isTableCaption', 'isTableFooter', 'isTableBody', 'isTableCell',
        'isDialog', 'isDialogHeader', 'isDialogTitle', 'isDialogDescription', 'isDialogFooter', 'isSheetHeader',
        'isSheetTitle', 'isSheetDescription', 'isSheetFooter', 'isCollapsible', 'isCollapsibleTrigger', 'isCollapsibleContent',
        'isCredit', 'isLicense', 'isCreation', 'isDescription', 'isImage',
        'isCardHeader', 'isCardBody', 'isCardTitle', 'isCardDescription', 'isCardFooter', 'isCardAction',
        'hasActivityCalendar', 'isAccordion', 'isAccordionContent', 'isAccordionItem', 'isAccordionTrigger',
        'isActivityCalendar', 'isActivityCalendarBlank', 'isActivityCalendarDay', 'isActivityLegend', 'isAlert',
        'isAlertAction', 'isAlertDescription', 'isAlertTitle', 'isAspectRatio', 'isAvatar', 'isAvatarBadge',
        'isAvatarFallback', 'isAvatarGroup', 'isAvatarGroupCount', 'isAvatarImage', 'isBeforeAfter',
        'isBeforeAfterAfter', 'isBeforeAfterBefore', 'isBeforeAfterRange', 'isBreadcrumb',
        'isBreadcrumbEllipsis', 'isBreadcrumbItem', 'isBreadcrumbLink', 'isBreadcrumbList', 'isBreadcrumbPage',
        'isBreadcrumbSeparator', 'isButtonGroup', 'isButtonGroupText', 'isCarouselFrame', 'isCarouselNext',
        'isCarouselPrevious', 'isCarouselSlide', 'isCarouselToggle', 'isCarouselTrack', 'isCarouselViewport',
        'isChart', 'isChartAxis', 'isChartBar', 'isChartCaption', 'isChartData', 'isChartGrid', 'isChartImage',
        'isChartLegend', 'isChartLine', 'isChartSeries', 'isChartSwatch', 'isChartTable', 'isChartTick',
        'isColorPicker', 'isColorPickerSwatch', 'isColorPickerSwatches', 'isColorPickerValue',
        'isColorPickerWell', 'isDatePicker', 'isDatePickerCalendar', 'isDatePickerDay', 'isDatePickerField',
        'isDatePickerGrid', 'isDatePickerHeader', 'isDatePickerHeading', 'isDatePickerMonth',
        'isDatePickerMonths', 'isDatePickerPanel', 'isDatePickerPart', 'isDatePickerTrigger',
        'isDatePickerWeekday', 'isDropdown', 'isDropdownGroup', 'isDropdownIndicator', 'isDropdownItem',
        'isDropdownLabel', 'isDropdownMenu', 'isDropdownSeparator', 'isDropdownShortcut', 'isDropdownSub',
        'isDropdownSubIcon', 'isEmptyContent', 'isEmptyDescription', 'isEmptyHeader', 'isEmptyMedia',
        'isEmptyState', 'isEmptyTitle', 'isField', 'isFieldContent', 'isFieldDescription', 'isFieldError',
        'isFieldGroup', 'isFieldLabel', 'isFieldLegend', 'isFieldSeparator', 'isFieldSet', 'isFieldTitle',
        'isFileInput', 'isFileInputClear', 'isFileInputError', 'isFileInputField', 'isFileInputHint',
        'isFileInputItem', 'isFileInputLabel', 'isFileInputList', 'isFileInputZone', 'isHotspot', 'isHotspots',
        'isHotspotsList', 'isItem', 'isItemActions', 'isItemContent', 'isItemDescription', 'isItemFooter',
        'isItemGroup', 'isItemHeader', 'isItemMedia', 'isItemSeparator', 'isItemTitle', 'isKbdGroup',
        'isNumberInput', 'isNumberInputField', 'isNumberInputStep', 'isPagination', 'isPaginationEllipsis',
        'isPaginationItem', 'isPaginationLink', 'isPaginationList', 'isPodium', 'isPodiumMessage',
        'isPodiumName', 'isPodiumPlace', 'isPodiumPlaces', 'isPodiumScore', 'isPodiumStep', 'isPopover',
        'isProgressRing', 'isProgressRingImage', 'isProgressRingText', 'isProgressRingTrack',
        'isProgressRingValue', 'isRating', 'isRatingClear', 'isRatingIcon', 'isRatingLegend', 'isRatingStar',
        'isRatingStars', 'isScratchCard', 'isScratchCardButton', 'isScratchCardCover', 'isScratchCardMessage',
        'isScratchCardPrize', 'isScrollArea', 'isSeasonalDecor', 'isSeasonalDecorCanvas',
        'isSeasonalDecorClose', 'isSeasonalDecorCounter', 'isSeasonalDecorPoppy', 'isSeasonalEgg', 'isSkeleton',
        'isSparkline', 'isSparklineArea', 'isSparklineDot', 'isSparklineLine', 'isSpinner', 'isStepper',
        'isStepperItem', 'isStepperLabel', 'isSwitch', 'isTab', 'isTabList', 'isTabPanel', 'isTabs', 'isTag',
        'isTagLabel', 'isTagRemove', 'isTimeline', 'isTimelineContent', 'isTimelineDate', 'isTimelineItem',
        'isToggle', 'isToggleGroup', 'isToggleInput', 'isTooltip', 'isTooltipArrow', 'isTooltipWrapper',
        'isTree', 'isTreeGroup', 'isTreeItem', 'isTreeLabel', 'isTreeRow', 'isTreeToggle',
    ];

    public function testTheEntryImportsEachFileIntoItsLayerInOrder(): void
    {
        $entry = $this->read('phil-ux.css');

        self::assertStringContainsString('@layer phil.palette, phil.colors, phil.dimensions, phil.base, phil.layout, phil.components, phil.utilities;', $entry);
        preg_match_all('/@import url\("\.\/([^"]+)"\) layer\(([a-z.]+)\);/', $entry, $imports, \PREG_SET_ORDER);

        self::assertSame(
            ['phil.palette', 'phil.colors', 'phil.dimensions', 'phil.base', 'phil.layout', 'phil.components', 'phil.utilities'],
            array_column($imports, 2),
        );

        foreach ($imports as $import) {
            self::assertFileExists(self::CSS.$import[1]);
        }

        self::assertCount(\count($this->files()) - 1, $imports, 'every file is imported');
    }

    public function testEveryVariableReadIsDeclaredOrHasAFallback(): void
    {
        $sheet = TokenSheet::fromCss(...array_map($this->read(...), $this->files()));

        foreach ($this->files() as $file) {
            preg_match_all('/var\((--[a-z0-9-]+)\s*(,)?/', $this->read($file), $reads, \PREG_SET_ORDER);

            foreach ($reads as $read) {
                self::assertTrue($sheet->has($read[1]) || '' !== ($read[2] ?? ''), \sprintf('%s reads %s, declared nowhere and without a fallback', $file, $read[1]));
            }
        }
    }

    public function testEveryClassSaysWhatTheElementIsOrHas(): void
    {
        $classes = [];

        foreach ($this->files() as $file) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read($file));
            // The class selectors only: a dot after a digit is a number, inside a declaration it is a value.
            preg_match_all('/(?<![\w.-])\.([A-Za-z_][\w-]*)(?=[^{};]*\{)/', $css, $matches);
            array_push($classes, ...$matches[1]);
        }

        self::assertNotSame([], $classes);

        foreach (array_unique($classes) as $class) {
            if (!\in_array($class, self::FOREIGN_CLASSES, true) && !str_starts_with($class, 'hl-') && !str_starts_with($class, 'ujo-')) {
                self::assertMatchesRegularExpression('/^(is|has)[A-Z][A-Za-z0-9]*$/', $class);
            }
        }

        foreach (['isStack', 'isCluster', 'isCenter', 'isSplit', 'isCover', 'isBleed', 'isEyebrow', 'isHeadline', 'isReveal', 'isProse', 'isVisuallyHidden'] as $class) {
            self::assertContains($class, $classes);
        }
    }

    public function testEachAnimationStopsUnderReducedMotion(): void
    {
        foreach ($this->files() as $file) {
            $css = $this->read($file);

            if (str_contains($css, 'animation:') || str_contains($css, 'transition:')) {
                self::assertStringContainsString('prefers-reduced-motion', $css, $file);
            }
        }
    }

    public function testTheReducedMotionRulesReachViewTransitionsAndScrollDrivenAnimations(): void
    {
        $css = $this->read('layers/base.css');
        preg_match('/@media \(prefers-reduced-motion: reduce\) \{\s*([^{]+)\{([^}]+)\}/', $css, $media);
        preg_match('/\n(\[data-motion="reduce"\],[^{]+)\{([^}]+)\}/', $css, $root);

        self::assertCount(3, $media);
        self::assertCount(3, $root);

        foreach (['group', 'old', 'new'] as $part) {
            self::assertStringContainsString(\sprintf('::view-transition-%s(*)', $part), $media[1]);
            self::assertStringContainsString(\sprintf('[data-motion="reduce"]::view-transition-%s(*)', $part), $root[1]);
            self::assertStringContainsString(\sprintf('[data-motion="reduce"] *::view-transition-%s(*)', $part), $root[1]);
        }

        foreach ([$media[2], $root[2]] as $declarations) {
            self::assertStringContainsString('animation-duration: 0.01ms !important;', $declarations);
            self::assertStringContainsString('animation-timeline: auto !important;', $declarations);
        }
    }

    public function testTheBaseDressesTheElementsWithoutAClass(): void
    {
        $css = $this->read('layers/base.css');
        $selectors = (string) preg_replace('/\{[^{}]*\}/', '{}', (string) preg_replace('#/\*.*?\*/#s', '', $css));

        foreach (['fieldset', 'legend', 'label', 'select', 'textarea', 'button', 'table', 'caption', 'dialog', '::backdrop', 'details', 'summary', 'nav', 'progress', 'meter', '[popover]', 'kbd', 'abbr', 'time', '[type="checkbox"]', '[type="radio"]', '[type="range"]', '[type="file"]', '[type="color"]', ':disabled', ':user-valid', ':user-invalid', '[aria-invalid="true"]', '[aria-current]', 'article', 'output', '[aria-busy="true"]', '[role="group"]', 'figcaption > small', 'figure > details'] as $selector) {
            self::assertStringContainsString($selector, $selectors, $selector);
        }
    }

    /**
     * Inherited, the colours would be those computed in the scheme of the page. A class of the site still wins.
     */
    public function testAPartWithItsOwnSchemeReadsItsColoursAgain(): void
    {
        self::assertSame(1, preg_match('/^:where\(\[data-theme\]:not\(:root\)\) \{([^}]*)\}/m', $this->read('layers/base.css'), $rule));

        foreach (['color: var(--phil-color-text);', 'background-color: var(--phil-color-surface);', 'accent-color: var(--phil-color-brand-fill-loud);'] as $declaration) {
            self::assertStringContainsString("\n    ".$declaration, $rule[1]);
        }
    }

    /**
     * In dvh, a height follows the bars of a phone's browser and jumps while the page scrolls: only the sheet of a side,
     * which fills the screen, asks for it.
     */
    public function testOnlyASheetAsHighAsTheScreenFollowsTheBarsOfThePhone(): void
    {
        $following = [];

        foreach ($this->files() as $file) {
            preg_match_all('/^\s*(\S[^\n{}]*) \{[^{}]*\ddvh/m', $this->read($file), $rules);
            $following = [...$following, ...$rules[1]];
        }

        self::assertSame(['dialog.isSheet'], $following);
    }

    public function testThePageAndItsPartsAreLightOnPaper(): void
    {
        self::assertMatchesRegularExpression('/@media print \{\s+:where\(:root, \[data-theme\]\) \{\s+color-scheme: light;/', $this->read('layers/base.css'));
    }

    /**
     * An icon in a sentence keeps the line; a drawing in a figure or a division stays a block.
     */
    public function testAnSvgStaysInTheLineOnlyInTextALinkAHeadingOrACell(): void
    {
        self::assertSame(1, preg_match('/^:where\(([^)]*)\) > svg \{\s+display: inline-block;/m', $this->read('layers/base.css'), $rule));
        $parents = explode(', ', $rule[1]);

        self::assertSame([], array_diff(['p', 'li', 'a', 'h1', 'h6', 'td', 'th'], $parents));
        self::assertSame([], array_intersect(['figure', 'div', 'section', 'button'], $parents));
    }

    /**
     * What the element, the role or the data-slot of a part already says: a class for it would only be one more to write.
     */
    public function testNoRuleReadsAClassTheBaseCarries(): void
    {
        foreach ($this->files() as $file) {
            foreach (self::CARRIED_BY_THE_BASE as $class) {
                self::assertDoesNotMatchRegularExpression('/\.'.$class.'\b/', $this->read($file), $file);
            }
        }
    }

    /**
     * Turbo marks the page at each visit, and a button turns a ring of its own.
     */
    public function testTheRingOfABusyRegionLeavesThePageAndTheButtonsOut(): void
    {
        foreach (['layers/base.css', 'layers/components.css'] as $file) {
            self::assertStringContainsString("\n".('layers/base.css' === $file ? '' : '    ').':where([aria-busy="true"]:not(html, body, button, [role="button"]))::after {', $this->read($file), $file);
        }
    }

    public function testTheBaseDressesTheCustomizableSelectButLeavesAListBoxNative(): void
    {
        $css = $this->read('layers/base.css');
        self::assertSame(1, preg_match('/@supports \(appearance: base-select\) \{(.*?)\n\}/s', $css, $block));

        self::assertStringContainsString("select:not([multiple], [size]),\n    select:not([multiple], [size])::picker(select) {\n        appearance: base-select;", $block[1]);

        foreach (['::picker-icon', ':open::picker-icon', 'option::checkmark', 'option:checked', 'option:disabled'] as $part) {
            self::assertStringContainsString('select:not([multiple], [size])'.(str_starts_with($part, 'option') ? ' ' : '').$part, $block[1], $part);
        }

        self::assertStringNotContainsString('.isSelect', $this->read('layers/components.css'));
        self::assertStringContainsString(':where([data-slot="select"][data-size="sm"])', $this->read('layers/components.css'));
    }

    public function testTheBaseDressesTheMarkupOfSymfonyForms(): void
    {
        $css = $this->read('layers/base.css');

        foreach (['label.required::after', '.help-text', 'form div > label + ul', 'form div:has(> input:is([type="checkbox"], [type="radio"]))'] as $selector) {
            self::assertStringContainsString($selector, $css, $selector);
        }
    }

    public function testEveryComponentTheKitReliesOnExists(): void
    {
        $css = $this->read('layers/components.css');

        foreach (self::COMPONENTS as $class) {
            self::assertStringContainsString('.'.$class, $css, $class);
        }

        foreach (self::SLOTS as $slot) {
            self::assertStringContainsString('[data-slot="'.$slot.'"]', $css, $slot);
        }
    }

    /**
     * The sheet reads a part by its `data-slot` only under `:where()`, at no specificity, so that a site overrides it
     * without a fight; never another marker of the recipes. The pages and a column of joined buttons are the exception:
     * their links and their `hr` carry a class of their own, a look or `isVertical`, which they must win over.
     */
    public function testTheSheetReadsTheSlotsOfTheRecipesOnlyUnderWhere(): void
    {
        foreach ($this->files() as $file) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read($file));
            preg_match_all('/[^{};]*data-slot[^{};]*(?=\{)/', $css, $rules);

            foreach ($rules[0] as $rule) {
                $bare = (string) preg_replace('/:where(\((?:[^()]++|(?1))*\))/', '', $rule);
                $bare = str_replace(['[data-slot="pagination"] ', '[data-slot="button-group"].isVertical >'], '', $bare);

                self::assertStringNotContainsString('data-slot', $bare, $file.': '.trim($rule));
            }

            self::assertStringNotContainsString('data-side', $css, $file);
        }
    }

    public function testEverySlotOfTheComponentsIsDocumented(): void
    {
        $pages = [
            'en' => file_get_contents(self::PACKAGE.'doc/components.md'),
            'fr' => file_get_contents(self::PACKAGE.'doc/fr/components.md'),
        ];

        foreach (self::SLOTS as $slot) {
            foreach ($pages as $locale => $page) {
                self::assertStringContainsString('`'.$slot.'`', (string) $page, $locale.': '.$slot);
            }
        }
    }

    public function testEveryClassOfTheComponentsIsDocumented(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read('layers/components.css').$this->read('layers/layout.css').$this->read('layers/utilities.css'));
        $doc = file_get_contents(self::PACKAGE.'doc/components.md').file_get_contents(self::PACKAGE.'doc/layout.md');
        preg_match_all('/\.((?:is|has)[A-Z][A-Za-z]*)(?=[^{};]*\{)/', $css, $matches);

        foreach (array_unique($matches[1]) as $class) {
            self::assertStringContainsString('`'.$class.'`', $doc, $class);
        }
    }

    public function testATextIsCutAfterTwoToFiveLinesButNeverUnderTheFocusNorOnPaper(): void
    {
        $css = $this->read('layers/utilities.css');

        self::assertStringContainsString('line-clamp: var(--phil-truncate-lines, 2);', $css);

        foreach (['hasThreeLines' => 3, 'hasFourLines' => 4, 'hasFiveLines' => 5] as $class => $lines) {
            self::assertMatchesRegularExpression(\sprintf('/\.isTruncate\.%s \{\s*--phil-truncate-lines: %d;/', $class, $lines), $css);
        }

        self::assertMatchesRegularExpression('/\.isTruncate:has\(:focus-visible\) \{\s*display: block;\s*overflow: visible;/', $css);
        self::assertMatchesRegularExpression('/@media print \{\s*\.isTruncate \{\s*display: block;\s*overflow: visible;/', $css);
    }

    public function testTheUtilitiesMoveOnceAndHideNothingWhereNoAnimationPlays(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read('layers/utilities.css'));
        $motion = strpos($css, '@media (prefers-reduced-motion: no-preference)');

        self::assertIsInt($motion);
        self::assertDoesNotMatchRegularExpression('/animation|transition|translate|scale/', substr($css, 0, $motion));
        self::assertStringContainsString('.isLift:is(:hover, :focus-visible, :has(:focus-visible))', substr($css, 0, $motion));

        foreach (['.isAttention {', '.isAttention.hasShake {', '.isEnter {'] as $rule) {
            self::assertStringContainsString($rule, substr($css, $motion));
        }

        self::assertDoesNotMatchRegularExpression('/infinite|iteration-count|forwards|backwards|both|fill-mode/', $css);
        self::assertMatchesRegularExpression('/@keyframes phil-enter \{\s*from \{\s*opacity: 0;[^}]*\}\s*\}/', $css);
        self::assertSame(1, substr_count($css, 'opacity: 0'));
    }

    public function testABillboardStillGrowsWithTheZoom(): void
    {
        $css = $this->read('layers/utilities.css');

        self::assertMatchesRegularExpression('/\.isBillboard \{\s*container-type: inline-size;\s*inline-size: 100%;/', $css);
        self::assertMatchesRegularExpression('/\.isBillboard > \* \{\s*font-size: clamp\(var\(--phil-text-xl\), 1rem \+ \d+cqi, /', $css);
    }

    public function testASectionHasThreeDepthsAndAMasonryKeepsTheOrderOfTheSource(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read('layers/layout.css'));

        foreach (['.isSection' => '3xl', '.isSection.isShallow' => 'lg', '.isSection.isDeep' => '4xl'] as $selector => $space) {
            self::assertStringContainsString(\sprintf("\n%s {\n    padding-block: var(--phil-section-space, var(--phil-space-%s));", $selector, $space), $css);
        }

        self::assertMatchesRegularExpression('/@supports \(display: grid-lanes\) \{\s*\.isMasonry \{\s*display: grid-lanes;/', $css);
        self::assertDoesNotMatchRegularExpression('/(?<![-\w])(?:columns|column-count|column-width|order)\s*:/', $css);
    }

    public function testEveryCustomPropertyIsDocumented(): void
    {
        $layers = (string) preg_replace('#/\*.*?\*/#s', '', implode("\n", array_map($this->read(...), $this->layers())));
        // The names of a `@position-try` rule and of an anchor look like properties and are none.
        preg_match_all('/(?:@position-try|anchor-name:) (--phil-[a-z0-9-]+)/', $layers, $places);
        preg_match_all('/--phil-[a-z0-9-]+/', $layers, $names);
        $tokens = TokenSheet::fromCss(...array_map($this->read(...), array_values(array_filter($this->files(), static fn (string $file): bool => str_starts_with($file, 'tokens/')))));
        $own = array_values(array_unique(array_filter($names[0], static fn (string $name): bool => !$tokens->has($name) && !\in_array($name, $places[1], true))));
        sort($own);

        foreach (['doc/custom-properties.md', 'doc/fr/custom-properties.md'] as $page) {
            preg_match_all('/^\| `(--phil-[a-z0-9-]+)` \|/m', (string) file_get_contents(self::PACKAGE.$page), $documented);
            $listed = $documented[1];
            sort($listed);

            self::assertSame($own, $listed, $page);
        }
    }

    public function testTheLayersHoldNoColourOfTheirOwnAndNeverReadThePalette(): void
    {
        foreach ($this->layers() as $path) {
            $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read($path));

            self::assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b|\b(?:rgba?|hsla?|oklch|oklab|lab|lch)\((?!from var\()/', $css, $path);
            self::assertDoesNotMatchRegularExpression('/var\(--phil-(?:[a-z]+-\d{2}\b|social-)/', $css, $path);
            self::assertDoesNotMatchRegularExpression('/font-size:\s*[\d.]+px/', $css, $path);
        }
    }

    public function testDirectionsAreLogical(): void
    {
        foreach ($this->layers() as $path) {
            $css = $this->read($path);

            self::assertDoesNotMatchRegularExpression('/^\s*(?:(?:margin|padding|border)-(?:left|right|top|bottom)|left|right|top|bottom|width|height|(?:min|max)-(?:width|height))\s*:/m', $css, $path);
            self::assertDoesNotMatchRegularExpression('/text-align:\s*(?:left|right)/', $css, $path);
        }
    }

    /**
     * The quiet fill of a selected row stands at 1.1:1 on the surface: its edge is what reaches 3:1 (WCAG 1.4.11).
     */
    public function testASelectedRowHasTheLoudEdgeOfTheBrand(): void
    {
        $css = $this->read('layers/components.css');

        self::assertMatchesRegularExpression('/^tr\[aria-selected="true"\][^{}]*\{[^}]*outline: [^;]*var\(--phil-color-brand-border-loud\);/m', $css);
        self::assertMatchesRegularExpression('/^:where\(\[data-slot="tree-item"\]\)\[aria-selected="true"\] > :where\(\[data-slot="tree-row"\]\) \{[^}]*border-color: var\(--phil-color-brand-border-loud\);/m', $css);
    }

    public function testStripesAndHoverLeaveASelectedRowAlone(): void
    {
        $css = $this->read('layers/components.css');
        $exclusion = ':where(:not(tr[aria-selected="true"]))';

        foreach (['.isStriped tbody tr:nth-child(even)%s {', '.hasHover tbody tr:hover%s {', '.hasHover tbody tr:hover%s :is(td, th) {'] as $selector) {
            self::assertStringContainsString("\n".\sprintf($selector, $exclusion), $css, $selector);
        }
    }

    public function testThePrintFallbackOfUjoShowsOnlyOnPaper(): void
    {
        $css = $this->read('layers/components.css');

        self::assertMatchesRegularExpression('/@media not print \{\s*\.ujo-print-fallback \{\s*display: none;/', $css);
        self::assertMatchesRegularExpression('/@media print \{\s*:is\(iframe, video, audio\):has\(\+ \.ujo-print-fallback\) \{\s*display: none;/', $css);
    }

    public function testTheTonesAndTheSizesComeLastAmongTheComponents(): void
    {
        $css = $this->read('layers/components.css');
        $default = strpos($css, '.isBadge,');

        self::assertNotFalse($default);
        self::assertGreaterThan($default, strpos($css, "\n.isPrimary {"));
        self::assertGreaterThan(strrpos($css, '[data-slot="alert"]'), strpos($css, "\n.isDanger {"));
        self::assertGreaterThan(strrpos($css, '[data-slot="avatar"]'), strpos($css, "\n.isSmall {"));
    }

    /**
     * The sheets of phil-ux.css, without those a site imports on demand: the families and the colours of the brands.
     *
     * @return list<string>
     */
    private function files(): array
    {
        $files = glob(self::CSS.'{*.css,*/*.css}', \GLOB_BRACE);
        self::assertIsArray($files);
        sort($files);

        return array_values(array_filter(
            array_map(static fn (string $path): string => substr($path, \strlen(self::CSS)), $files),
            static fn (string $file): bool => !str_starts_with($file, 'families/') && 'social.css' !== $file,
        ));
    }

    /**
     * @return list<string>
     */
    private function layers(): array
    {
        return array_values(array_filter($this->files(), static fn (string $file): bool => str_starts_with($file, 'layers/')));
    }

    private function read(string $file): string
    {
        $contents = file_get_contents(self::CSS.$file);
        self::assertIsString($contents);

        return $contents;
    }
}
