<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\UxKitBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Twig\Error\RuntimeError;

#[CoversNothing]
final class OwnRecipesTest extends KitTestCase
{
    /**
     * What phil/ux-css dresses by the element or by the data-slot of a part.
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

    public function testNoRecipeWritesAClassForWhatItsDataSlotSays(): void
    {
        $templates = glob(TestKernel::KIT_DIR.'/*/{templates/components/{*,*/*}.html.twig,assets/controllers/*.js}', \GLOB_BRACE);
        self::assertIsArray($templates);
        self::assertNotSame([], $templates);

        foreach ($templates as $template) {
            self::assertDoesNotMatchRegularExpression('/\b(?:'.implode('|', self::CARRIED_BY_THE_BASE).')\b/', (string) file_get_contents($template), $template);
        }
    }

    public function testACopyButtonHidesUntilItsControllerRuns(): void
    {
        $html = $this->render('<twig:CopyButton text="<x>" copiedLabel="Fait" />');

        self::assertStringContainsString('data-copy-button-text-value="&lt;x&gt;"', $html);
        self::assertStringContainsString('data-copy-button-copied-label-value="Fait"', $html);
        self::assertStringContainsString('class="isCopyButton" data-controller="copy-button"', $html);
        self::assertStringContainsString('<button type="button" class="isCopyButtonTrigger" hidden data-copy-button-target="trigger" data-action="copy-button#copy">Copy</button>', $html);
        self::assertStringContainsString('<span class="isVisuallyHidden" role="status" aria-live="polite" data-copy-button-target="status">', $html);
    }

    public function testACopyButtonReadsAnotherElement(): void
    {
        self::assertStringContainsString('data-copy-button-source-value="#code"', $this->render('<twig:CopyButton source="#code" />'));
    }

    public function testAnAnimatedButton(): void
    {
        self::assertSame(
            '<button type="button" class="isAnimatedButton hasShine"><span class="isAnimatedButtonLabel">Go</span></button>',
            $this->render('<twig:AnimatedButton>Go</twig:AnimatedButton>'),
        );
    }

    public function testAnAnimatedLinkWithItsArrowAndAnEffectUnknown(): void
    {
        self::assertSame(
            '<a href="/x" class="isAnimatedButton hasArrow isButton"><span class="isAnimatedButtonLabel">Go</span><span class="isAnimatedButtonArrow" aria-hidden="true">&rarr;</span></a>',
            $this->render('<twig:AnimatedButton effect="arrow" href="/x">Go</twig:AnimatedButton>'),
        );
        self::assertStringContainsString('isAnimatedButton hasShine', $this->render('<twig:AnimatedButton effect="other">Go</twig:AnimatedButton>'));
    }

    public function testAnAnimatedButtonWaiting(): void
    {
        $html = $this->render('<twig:AnimatedButton effect="lift" type="submit" :loading="true">Go</twig:AnimatedButton>');

        self::assertStringContainsString('type="submit"', $html);
        self::assertStringContainsString('class="isAnimatedButton hasLift isLoading" aria-busy="true"', $html);
        self::assertStringContainsString('type="button"', $this->render('<twig:AnimatedButton type="other">Go</twig:AnimatedButton>'));
    }

    public function testAStepper(): void
    {
        self::assertSame(
            '<ol data-slot="stepper" aria-label="Order"><li data-slot="stepper-item" class="isDone"><span class="isVisuallyHidden">Done:</span><a data-slot="stepper-label" href="/a">A</a></li><li data-slot="stepper-item" aria-current="step"><span data-slot="stepper-label">B</span></li><li data-slot="stepper-item"><span data-slot="stepper-label">C</span></li></ol>',
            $this->render('<twig:Stepper label="Order"><twig:Stepper:Item state="done" href="/a" doneLabel="Done:">A</twig:Stepper:Item><twig:Stepper:Item state="current">B</twig:Stepper:Item><twig:Stepper:Item>C</twig:Stepper:Item></twig:Stepper>'),
        );
    }

    public function testAnActivityCalendar(): void
    {
        self::assertSame(
            '<div data-slot="activity-calendar"><ol data-slot="activity-calendar-days" aria-label="Year" tabindex="0"><li data-slot="activity-calendar-blank" aria-hidden="true"></li><li data-slot="activity-calendar-day" data-level="4"><span class="isVisuallyHidden">Many</span></li><li data-slot="activity-calendar-day" data-level="0"><span class="isVisuallyHidden">&lt;none&gt;</span></li></ol></div>',
            $this->render('<twig:ActivityCalendar label="Year" :offset="1" :days="[{level: 9, label: \'Many\'}, {level: -1, label: \'<none>\'}]" />'),
        );
    }

    public function testAnActivityCalendarKeepsItsOffsetToAWeekAndDrawsItsLegend(): void
    {
        $html = $this->render('<twig:ActivityCalendar label="Year" :offset="30" :days="[]" lessLabel="Less" moreLabel="More" />');

        self::assertSame(6, substr_count($html, 'activity-calendar-blank'));
        self::assertStringContainsString('<p data-slot="activity-calendar-legend"><span>Less</span><span data-slot="activity-calendar-day" data-level="0" aria-hidden="true"></span>', $html);
        self::assertStringContainsString('data-level="4" aria-hidden="true"></span><span>More</span></p>', $html);
        self::assertStringNotContainsString('activity-calendar-legend', $this->render('<twig:ActivityCalendar label="Year" :days="[]" lessLabel="Less" />'));
        self::assertStringNotContainsString('activity-calendar-blank', $this->render('<twig:ActivityCalendar label="Year" :days="[]" />'));
    }

    public function testATreeAndItsBranches(): void
    {
        $html = $this->render('<twig:Tree label="Files"><twig:Tree:Item label="A" :branch="true" :expanded="true" value="a1"><twig:Tree:Item label="B" href="/b" :selected="true" /></twig:Tree:Item></twig:Tree>');

        self::assertStringStartsWith('<ul role="tree" aria-label="Files" data-action="keydown->tree#navigate click->tree#activate" data-slot="tree" data-controller="tree">', $html);
        self::assertStringContainsString('<li role="treeitem" tabindex="-1" aria-selected="false" aria-expanded="true" data-value="a1" data-tree-target="item" data-slot="tree-item"><span data-slot="tree-row"><span data-slot="tree-toggle" aria-hidden="true" data-tree-target="toggle"></span><span data-slot="tree-label">A</span></span><ul data-slot="tree-group" role="group">', $html);
        self::assertStringContainsString('aria-selected="true" data-value="B" data-tree-target="item" data-slot="tree-item"><span data-slot="tree-row"><a data-slot="tree-label" href="/b" tabindex="-1" data-tree-target="link">B</a></span></li>', $html);
    }

    public function testARatingField(): void
    {
        $html = $this->render('<twig:Rating label="Note" name="note" :value="2" :max="3" :required="true" />');

        self::assertStringStartsWith('<fieldset data-slot="rating"><legend data-slot="rating-legend">Note</legend><div data-slot="rating-stars"><label data-slot="rating-star">', $html);
        self::assertStringContainsString('<input class="isVisuallyHidden" type="radio" name="note" value="2" checked required><span data-slot="rating-icon" aria-hidden="true">&#9733;</span><span class="isVisuallyHidden">2 of 3</span>', $html);
        self::assertSame(3, substr_count($html, 'data-slot="rating-star"'));
    }

    public function testARatingOffersNoStarUnlessANoteIsRequired(): void
    {
        self::assertStringContainsString(
            '<div data-slot="rating-stars"><label data-slot="rating-clear"><input class="isVisuallyHidden" type="radio" name="note" value="0"><span>None</span></label><label data-slot="rating-star">',
            $this->render('<twig:Rating label="Note" name="note" :value="2" clearLabel="None" />'),
        );
        self::assertStringNotContainsString('value="0"', $this->render('<twig:Rating label="Note" name="note" clearLabel="None" :required="true" />'));
    }

    public function testARatingFieldKeepsANoteBetweenTwoStars(): void
    {
        $html = $this->render('<twig:Rating label="Note" name="note" :value="2.5" :required="true" />');

        self::assertStringContainsString('<div data-slot="rating-stars"><label data-slot="rating-clear"><input class="isVisuallyHidden" type="radio" name="note" value="2.5" checked required><span>2.5 of 5</span></label><label data-slot="rating-star">', $html);
        self::assertSame(1, substr_count($html, ' checked'));
        self::assertStringContainsString('value="2.5" checked><span>2.5/5 &lt;b&gt;</span>', $this->render('<twig:Rating label="Note" name="note" :value="2.5" starLabel="{value}/{max} <b>" />'));
    }

    #[TestWith([':value="3"', 1])]
    #[TestWith([':value="3.0"', 1])]
    #[TestWith(['value="3"', 1])]
    #[TestWith([':value="0"', 0])]
    #[TestWith([':value="7"', 0])]
    #[TestWith([':value="7.5"', 0])]
    #[TestWith([':value="-0.5"', 0])]
    public function testARatingFieldAddsNoChoiceForAnyOtherNote(string $value, int $checked): void
    {
        $html = $this->render('<twig:Rating label="Note" name="note" '.$value.' />');

        self::assertStringNotContainsString('rating-clear', $html);
        self::assertSame($checked, substr_count($html, ' checked'));
        self::assertSame($checked, substr_count($html, 'value="3" checked'));
    }

    #[TestWith([2.99, 3, 0])]
    #[TestWith([2.74, 2, 1])]
    #[TestWith([2.25, 2, 1])]
    #[TestWith([2.24, 2, 0])]
    public function testARatingReadOnlyDrawsTheNearestHalf(float $value, int $filled, int $half): void
    {
        $html = $this->render('<twig:Rating label="Average" :value="value" />', ['value' => $value]);

        self::assertSame([$filled, $half], [substr_count($html, 'isFilled'), substr_count($html, 'isHalf')]);
        self::assertStringContainsString('aria-label="Average '.$value.' of 5"', $html);
    }

    public function testARatingKeepsItsNumberOfStarsAndCanBeDisabled(): void
    {
        $html = $this->render('<twig:Rating label="Note" name="n" :max="99" :disabled="true" />');

        self::assertSame(10, substr_count($html, 'data-slot="rating-star"'));
        self::assertStringStartsWith('<fieldset data-slot="rating" disabled="">', $html);
        self::assertStringNotContainsString('rating-clear', $html);
        self::assertSame(1, substr_count($this->render('<twig:Rating label="Note" name="n" :max="0" />'), 'data-slot="rating-star"'));
    }

    public function testARatingReadOnly(): void
    {
        self::assertSame(
            '<span role="img" aria-label="Average 2.5 of 3" data-slot="rating" class="isReadonly"><span data-slot="rating-star" class="isFilled" aria-hidden="true">&#9733;</span><span data-slot="rating-star" class="isFilled" aria-hidden="true">&#9733;</span><span data-slot="rating-star" class="isHalf" aria-hidden="true">&#9733;</span></span>',
            $this->render('<twig:Rating label="Average" :value="2.5" :max="3" />'),
        );
    }

    public function testANumberInput(): void
    {
        $html = $this->render('<twig:NumberInput id="n" name="count" :value="2" :min="1" :max="8" :step="2" label="Guests" :required="true" :disabled="true" />');

        self::assertStringContainsString('<input data-slot="number-input-field" type="number" inputmode="decimal" step="2" id="n" name="count" value="2" min="1" max="8" aria-label="Guests" required disabled data-number-input-target="input" data-action="input->number-input#refresh change->number-input#refresh">', $html);
        self::assertStringContainsString('hidden tabindex="-1" aria-label="Decrease" data-number-input-target="decrement"', $html);
        self::assertStringContainsString('hidden tabindex="-1" aria-label="Increase" data-number-input-target="increment"', $html);
        self::assertStringContainsString('<input data-slot="number-input-field" type="number" inputmode="decimal" step="1" data-number-input-target="input"', $this->render('<twig:NumberInput />'));
    }

    public function testAFileInput(): void
    {
        $html = $this->render('<twig:FileInput name="f" label="Add" hint="PNG" id="i" accept=".png" :multiple="true" :maxSize="10" :required="true" :disabled="true" />');

        self::assertStringContainsString('data-file-input-max-size-value="10"', $html);
        self::assertStringContainsString('data-file-input-dragging-class="isDragging"', $html);
        self::assertStringContainsString('<input data-slot="file-input-field" type="file" name="f" id="i" accept=".png" multiple required disabled data-file-input-target="input" data-action="change->file-input#list">', $html);
        self::assertStringContainsString('<span data-slot="file-input-label">Add</span><span data-slot="file-input-hint">PNG</span>', $html);
        self::assertStringContainsString('<button type="button" data-slot="file-input-clear" hidden data-file-input-target="clear" data-action="file-input#clear">Remove</button>', $html);
        self::assertStringNotContainsString('file-input-hint', $this->render('<twig:FileInput name="f" label="Add" />'));
    }

    public function testATag(): void
    {
        self::assertSame('<span data-slot="tag"><span data-slot="tag-label">A</span></span>', $this->render('<twig:Tag label="A" />'));
    }

    public function testARemovableTagWithItsField(): void
    {
        self::assertSame(
            '<span data-slot="tag" data-controller="tag" data-tag-name-value="7" class="isDanger"><span data-slot="tag-label">&lt;A&gt;</span><input type="hidden" name="tags[]" value="7"><button type="button" data-slot="tag-remove" hidden aria-label="Retirer &lt;A&gt;" data-tag-target="remove" data-action="tag#remove"><span aria-hidden="true">&times;</span></button></span>',
            $this->render('<twig:Tag label="<A>" value="7" name="tags[]" :removable="true" removeLabel="Retirer {label}" class="isDanger" />'),
        );
    }

    public function testAProgressRing(): void
    {
        $html = $this->render('<twig:ProgressRing label="Up" :value="150" :max="300" />');

        self::assertStringStartsWith('<div role="progressbar" aria-label="Up" aria-valuemin="0" aria-valuemax="300" aria-valuenow="150" data-slot="progress-ring">', $html);
        self::assertStringContainsString('stroke-dasharray="50 100"', $html);
        self::assertStringContainsString('<span data-slot="progress-ring-text" aria-hidden="true">50%</span>', $html);
    }

    public function testAProgressRingKeepsWithinItsEnds(): void
    {
        self::assertStringContainsString('aria-valuenow="100"', $this->render('<twig:ProgressRing label="Up" :value="150" />'));
        self::assertStringContainsString('stroke-dasharray="0 100"', $this->render('<twig:ProgressRing label="Up" :value="-5" />'));
        self::assertStringContainsString('>Two</span>', $this->render('<twig:ProgressRing label="Up" :value="2" text="Two" />'));
    }

    public function testAProgressRingNotKnowingHowFar(): void
    {
        $html = $this->render('<twig:ProgressRing label="Up" />');

        self::assertStringContainsString('data-slot="progress-ring" class="isIndeterminate"', $html);
        self::assertStringNotContainsString('aria-valuenow', $html);
        self::assertStringNotContainsString('progress-ring-text', $html);
    }

    public function testASparkline(): void
    {
        self::assertSame(
            '<svg role="img" aria-label="Up" viewBox="0 0 106 26" width="106" height="26" data-slot="sparkline"><polyline data-slot="sparkline-line" points="3,23 53,13 103,3"></polyline><circle data-slot="sparkline-dot" cx="103" cy="3" r="2"></circle></svg>',
            $this->render('<twig:Sparkline label="Up" :values="[1, 2, 3]" :width="106" :height="26" />'),
        );
    }

    public function testASparklineWithItsAreaFlatOrEmpty(): void
    {
        self::assertStringContainsString('<polygon data-slot="sparkline-area" points="3,24 3,21 93,3 93,24"></polygon>', $this->render('<twig:Sparkline label="Up" :values="[0, 1]" :area="true" />'));
        self::assertStringContainsString('points="3,12 93,12"', $this->render('<twig:Sparkline label="Flat" :values="[5, 5]" />'));
        self::assertStringContainsString('points="48,12"', $this->render('<twig:Sparkline label="One" :values="[5]" :area="true" />'));
        self::assertSame('', $this->render('<twig:Sparkline label="None" :values="[]" />'));
    }

    public function testASparklineKeepsTheLastValues(): void
    {
        self::assertSame(365, substr_count($this->render('<twig:Sparkline label="Year" :values="v" />', ['v' => range(1, 400)]), ','));
    }

    public function testABeforeAfter(): void
    {
        $html = $this->render('<twig:BeforeAfter label="Cut" :position="130"><twig:block name="before"><i>B</i></twig:block><twig:block name="after"><i>A</i></twig:block></twig:BeforeAfter>');

        self::assertSame(
            '<div data-slot="before-after" data-controller="before-after"><div data-slot="before-after-after"><i>A</i></div><div data-slot="before-after-before" data-before-after-target="before"><i>B</i></div><input data-slot="before-after-range" type="range" min="0" max="100" step="1" value="100" aria-label="Cut" data-before-after-target="range" data-action="input->before-after#move"></div>',
            $html,
        );
    }

    public function testAColourPicker(): void
    {
        $html = $this->render('<twig:ColorPicker label="Accent" id="c" name="col" value="#ABCDEF" :swatches="[\'#112233\', {value: \'#445566\', label: \'Slate\'}]" :disabled="true" />');

        self::assertStringContainsString('<input data-slot="color-picker-well" type="color" value="#abcdef" aria-label="Accent" id="c" name="col" disabled data-color-picker-target="well"', $html);
        self::assertStringContainsString('aria-label="#112233" title="#112233" aria-pressed="false" disabled data-color-picker-target="swatch" data-color-picker-color-param="#112233"', $html);
        self::assertStringContainsString('aria-label="Slate" title="Slate"', $html);
    }

    public function testAColourPickerRefusesWhatIsNotAColour(): void
    {
        $html = $this->render('<twig:ColorPicker label="Accent" value="red;x" />');

        self::assertStringContainsString('type="color" value="#000000"', $html);
        self::assertStringNotContainsString('color-picker-swatches', $html);
    }

    public function testADatePicker(): void
    {
        $html = $this->render('<twig:DatePicker id="d" name="at" value="2026-03-01" min="2026-01-01" max="2026-12-31" label="At" locale="fr" :firstDay="0" :required="true" :disabled="true" />');

        self::assertStringContainsString('data-date-picker-locale-value="fr" data-date-picker-first-day-value="0"', $html);
        self::assertStringContainsString('<input data-slot="date-picker-field" type="date" id="d" name="at" value="2026-03-01" min="2026-01-01" max="2026-12-31" aria-label="At" required disabled data-date-picker-target="input">', $html);
        self::assertStringContainsString('data-slot="date-picker-trigger" hidden popovertarget="d-panel" aria-label="Choose a date" aria-haspopup="dialog" aria-expanded="false" disabled', $html);
        self::assertStringContainsString('<div data-slot="date-picker-panel" id="d-panel" popover role="dialog" aria-labelledby="d-heading"', $html);
        self::assertStringContainsString('id="d-heading" aria-live="polite"', $html);
    }

    public function testADatePickerTakesTheFirstDayOfItsLanguage(): void
    {
        $html = $this->render('<twig:DatePicker id="d" />');

        self::assertStringContainsString('data-date-picker-locale-value="" data-date-picker-first-day-value="-1"', $html);
        self::assertStringContainsString('<input data-slot="date-picker-field" type="date" id="d" data-date-picker-target="input">', $html);
    }

    public function testADateRangeWorksAsTwoNativeFieldsWithoutAScript(): void
    {
        $html = $this->render('<twig:DatePicker id="stay" name="arrival" endName="departure" value="2026-07-01" endValue="2026-07-08" min="2026-06-01" max="2026-12-31" label="Stay" startLabel="Arrival" endLabel="Departure" openLabel="Choose dates" rangeStartLabel="arrival" rangeEndLabel="departure" :range="true" :required="true" />');

        self::assertStringContainsString('data-date-picker-range-start-label-value="arrival" data-date-picker-range-end-label-value="departure"', $html);
        self::assertStringContainsString('data-slot="date-picker" class="hasRange" data-controller="date-picker" role="group" aria-label="Stay"', $html);
        self::assertStringContainsString('<label data-slot="date-picker-part" for="stay"><span>Arrival</span><input data-slot="date-picker-field" type="date" id="stay" name="arrival" value="2026-07-01" min="2026-06-01" max="2026-12-31" required data-date-picker-target="input" data-action="date-picker#limit"></label>', $html);
        self::assertStringContainsString('<label data-slot="date-picker-part" for="stay-end"><span>Departure</span><input data-slot="date-picker-field" type="date" id="stay-end" name="departure" value="2026-07-08" min="2026-07-01" max="2026-12-31" required data-date-picker-target="end"></label>', $html);
        self::assertStringContainsString('data-slot="date-picker-trigger" hidden popovertarget="stay-panel" aria-label="Choose dates"', $html);
        self::assertStringContainsString('<div data-slot="date-picker-panel" id="stay-panel" popover role="dialog" aria-labelledby="stay-heading stay-heading-end"', $html);
        self::assertStringContainsString('mouseover->date-picker#hover', $html);
        self::assertStringContainsString('<span class="isVisuallyHidden" aria-live="polite" data-date-picker-target="status"></span>', $html);
        self::assertSame(2, substr_count($html, 'role="grid"'));
        self::assertSame(2, substr_count($html, 'aria-multiselectable="true"'));
        self::assertStringContainsString('id="stay-heading" aria-live="polite" data-date-picker-target="heading"', $html);
        self::assertStringContainsString('aria-labelledby="stay-heading-end" aria-multiselectable="true"', $html);
        self::assertStringNotContainsString('aria-label="Stay" required', $html);
    }

    public function testADateRangeEndsNoEarlierThanTheFirstDateAllowed(): void
    {
        $html = $this->render('<twig:DatePicker id="r" min="2026-06-01" :range="true" :disabled="true" />');

        self::assertStringContainsString('data-date-picker-range-start-label-value="start of the range" data-date-picker-range-end-label-value="end of the range"', $html);
        self::assertStringContainsString('data-slot="date-picker" class="hasRange" data-controller="date-picker" role="group">', $html);
        self::assertStringContainsString('<span>Start</span><input data-slot="date-picker-field" type="date" id="r" min="2026-06-01" disabled data-date-picker-target="input"', $html);
        self::assertStringContainsString('<span>End</span><input data-slot="date-picker-field" type="date" id="r-end" min="2026-06-01" disabled data-date-picker-target="end">', $html);
        self::assertStringContainsString('aria-expanded="false" disabled data-date-picker-target="trigger"', $html);
    }

    public function testADateRangeWithoutLimits(): void
    {
        $html = $this->render('<twig:DatePicker id="r" :range="true" />');

        self::assertStringContainsString('<input data-slot="date-picker-field" type="date" id="r-end" data-date-picker-target="end">', $html);
        self::assertStringContainsString('<input data-slot="date-picker-field" type="date" id="r" data-date-picker-target="input" data-action="date-picker#limit">', $html);
    }

    public function testAThemeSwitcherHidesUntilItsControllerRunsWithTheSystemChecked(): void
    {
        self::assertSame(
            '<fieldset hidden data-theme-switcher-key-value="theme" data-slot="toggle-group" class="isThemeSwitcher" data-controller="theme-switcher"><legend class="isVisuallyHidden">Theme</legend>'
            .'<label data-slot="toggle" class="isOutline"><input type="radio" data-slot="toggle-input" name="theme" value="light" data-theme-switcher-target="option" data-action="theme-switcher#choose">Light</label>'
            .'<label data-slot="toggle" class="isOutline"><input type="radio" data-slot="toggle-input" name="theme" value="dark" data-theme-switcher-target="option" data-action="theme-switcher#choose">Dark</label>'
            .'<label data-slot="toggle" class="isOutline"><input type="radio" data-slot="toggle-input" name="theme" value="system" checked data-theme-switcher-target="option" data-action="theme-switcher#choose">System</label></fieldset>',
            $this->render('<twig:ThemeSwitcher />'),
        );
    }

    public function testAThemeSwitcherInAnotherLanguage(): void
    {
        $html = $this->render('<twig:ThemeSwitcher label="Thème" lightLabel="Clair" darkLabel="Sombre" :systemLabel="system" name="scheme" storageKey="look" />', ['system' => '<Système>']);

        self::assertStringContainsString('data-theme-switcher-key-value="look"', $html);
        self::assertStringContainsString('<legend class="isVisuallyHidden">Thème</legend>', $html);
        self::assertStringContainsString('name="scheme" value="dark" data-theme-switcher-target="option" data-action="theme-switcher#choose">Sombre</label>', $html);
        self::assertStringContainsString('>&lt;Système&gt;</label>', $html);
        self::assertSame(3, substr_count($html, 'name="scheme"'));
    }

    public function testAScopedThemeSwitcherOffersLightAndDarkForOnePartOfThePage(): void
    {
        self::assertSame(
            '<fieldset hidden data-theme-switcher-scope-value="a&quot;b" data-slot="toggle-group" class="isThemeSwitcher" data-controller="theme-switcher"><legend class="isVisuallyHidden">Theme</legend>'
            .'<label data-slot="toggle" class="isOutline"><input type="radio" data-slot="toggle-input" name="scene" value="light" data-theme-switcher-target="option" data-action="theme-switcher#choose">Light</label>'
            .'<label data-slot="toggle" class="isOutline"><input type="radio" data-slot="toggle-input" name="scene" value="dark" checked data-theme-switcher-target="option" data-action="theme-switcher#choose">Dark</label></fieldset>',
            $this->render('<twig:ThemeSwitcher :isScoped="true" :scope="scope" name="scene" theme="dark" />', ['scope' => 'a"b']),
        );
        self::assertStringContainsString('value="light" checked', $this->render('<twig:ThemeSwitcher :isScoped="true" scope="scene" />'));
    }

    #[DataProvider('brokenScopes')]
    public function testAScopedThemeSwitcherFailsTheRendering(string $props, string $message): void
    {
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->render('<twig:ThemeSwitcher :isScoped="true" '.$props.' />');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenScopes(): iterable
    {
        yield 'without its part' => ['', 'needs the id of its part'];
        yield 'with an empty part' => ['scope=""', 'needs the id of its part'];
        yield 'with the scheme of the system' => ['scope="scene" theme="system"', 'system'];
    }

    public function testTheScriptOfTheThemeNeverChangesSoThatAPolicyAllowsItByItsHash(): void
    {
        $code = 'try{var t=localStorage.getItem(document.currentScript.dataset.themeKey);if(t==="light"||t==="dark")document.documentElement.dataset.theme=t}catch(e){}';

        self::assertSame('<script data-theme-key="theme">'.$code.'</script>', $this->render('<twig:ThemeSwitcher:Script />'));
        self::assertSame('<script data-theme-key="&quot;&gt;x" nonce="r4nd0m">'.$code.'</script>', $this->render('<twig:ThemeSwitcher:Script :storageKey="key" nonce="r4nd0m" />', ['key' => '">x']));
        self::assertSame('H4rtu+mjeozEL6qbMxmp6ImhtKrOXaaLCG7dH9fc88E=', base64_encode(hash('sha256', $code, true)));
        self::assertStringContainsString("'sha256-H4rtu+mjeozEL6qbMxmp6ImhtKrOXaaLCG7dH9fc88E='", (string) file_get_contents(__DIR__.'/../../doc/recipes.md'));
    }

    public function testAStickyHeaderStaysVisibleAndReachable(): void
    {
        self::assertSame(
            '<header data-sticky-header-hide-on-scroll-value="false" data-sticky-header-threshold-value="8" class="isStickyHeader" data-controller="sticky-header"><a href="/">Home</a></header>',
            $this->render('<twig:StickyHeader><a href="/">Home</a></twig:StickyHeader>'),
        );
    }

    public function testAStickyHeaderThatSlidesAwayIsNeverRenderedHidden(): void
    {
        $html = $this->render('<twig:StickyHeader :hideOnScroll="true" :threshold="24"><a href="/">Home</a></twig:StickyHeader>');

        self::assertStringContainsString('data-sticky-header-hide-on-scroll-value="true" data-sticky-header-threshold-value="24" class="isStickyHeader hasHideOnScroll"', $html);
        self::assertStringNotContainsString('inert', $html);
        self::assertStringNotContainsString('data-hidden', $html);
    }

    public function testATimeline(): void
    {
        self::assertSame(
            '<ol data-slot="timeline" aria-label="History"><li data-slot="timeline-item"><time data-slot="timeline-date" datetime="2026-03-01">2026-03-01</time><div data-slot="timeline-content">First</div></li>'
            .'<li data-slot="timeline-item"><time data-slot="timeline-date" datetime="2026-11-12">Autumn &lt;2026&gt;</time><div data-slot="timeline-content"><p>Second</p></div></li></ol>',
            $this->render('<twig:Timeline label="History"><twig:Timeline:Item datetime="2026-03-01">First</twig:Timeline:Item><twig:Timeline:Item datetime="2026-11-12" :dateLabel="season"><p>Second</p></twig:Timeline:Item></twig:Timeline>', ['season' => 'Autumn <2026>']),
        );
    }

    public function testATimelineEntryAtAMomentInItsOwnFormat(): void
    {
        $html = $this->render('<twig:Timeline><twig:Timeline:Item :datetime="moment" format="d/m/Y H:i" :allDay="false">Launch</twig:Timeline:Item></twig:Timeline>', ['moment' => new DateTimeImmutable('2026-11-12 21:30:00+00:00')]);

        self::assertSame('<ol data-slot="timeline"><li data-slot="timeline-item"><time data-slot="timeline-date" datetime="2026-11-12T21:30:00+00:00">12/11/2026 21:30</time><div data-slot="timeline-content">Launch</div></li></ol>', $html);
    }
}
