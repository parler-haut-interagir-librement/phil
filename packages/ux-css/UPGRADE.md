# Upgrade

[Français](UPGRADE.fr.md)

What a site does when it moves from one minor version of `phil/ux-css` to the next. The [changelog](CHANGELOG.md) lists
every change.

## From 0.8 to 0.9

The components of the PHIL UX kit and their parts are no longer dressed by a class but by their `data-slot`, the one the
recipes of the kit already write. A page that still writes one of these classes shows the bare element.

1. Install again the recipes copied into the site: their templates, their controllers and their cores together, with
   `phil/ux-kit-bundle` 0.11. A copy changed by the site takes its changes again; a template never keeps a class of the
   table below.
2. Look for the classes of the table in the templates, the form themes, the styles, the scripts and the tests of the
   site. In a template, `class="isAlert isDanger"` becomes `data-slot="alert" class="isDanger"`; in a style, a script or
   a test, `.isAlert` becomes `[data-slot="alert"]`. An element carries one `data-slot`.
3. Keep the classes the table does not name: the tones, the sizes, the looks, the sides and the axes (`isDanger`,
   `isSmall`, `isOutline`, `isStart`, `isVertical`…), those that say what an element has (`hasRange`, `hasTooltip`,
   `hasHotspotX20`…) or its state (`isCurrent`, `isDragging`…), and the components without a `data-slot` in the table.
4. The rules on a `data-slot` are under `:where()`, without specificity: a rule of the site that overrode a class of the
   sheet still wins, and one class is enough. The links of a pagination and the buttons of a vertical group are the
   exception, as they win over the look of a button.

This command finds the classes left, in the directories the site gives it:

```sh
grep -rnwE '(is(Accordion|ActivityLegend|ActivityCalendar|Alert|AspectRatio|Avatar|BeforeAfter|Breadcrumb|ButtonGroup|Carousel(Frame|Next|Previous|Slide|Toggle|Track|Viewport)|Chart|ColorPicker|DatePicker|Dropdown|Empty|Field|FileInput|Hotspot|Item|KbdGroup|NumberInput|Pagination|Podium|Popover|ProgressRing|Rating|ScratchCard|ScrollArea|Seasonal|Skeleton|Sparkline|Spinner|Stepper|Switch|Tab|Tabs|TabList|TabPanel|Tag|Timeline|Toggle|Tooltip|Tree)[A-Za-z]*|hasActivityCalendar)' templates assets tests
```

| Component | Class → `data-slot` |
|---|---|
| Accordion | `isAccordion` → `accordion`; `isAccordionContent` → `accordion-content`; `isAccordionItem` → `accordion-item`; `isAccordionTrigger` → `accordion-trigger` |
| ActivityCalendar | `isActivityCalendar` → `activity-calendar-days`; `isActivityCalendarBlank` → `activity-calendar-blank`; `isActivityCalendarDay` → `activity-calendar-day`; `isActivityLegend` → `activity-calendar-legend`; `hasActivityCalendar` → `activity-calendar` |
| Alert | `isAlert` → `alert`; `isAlertAction` → `alert-action`; `isAlertDescription` → `alert-description`; `isAlertTitle` → `alert-title` |
| AspectRatio | `isAspectRatio` → `aspect-ratio` |
| Avatar | `isAvatar` → `avatar`; `isAvatarBadge` → `avatar-badge`; `isAvatarFallback` → `avatar-fallback`; `isAvatarGroup` → `avatar-group`; `isAvatarGroupCount` → `avatar-group-count`; `isAvatarImage` → `avatar-image` |
| BeforeAfter | `isBeforeAfter` → `before-after`; `isBeforeAfterAfter` → `before-after-after`; `isBeforeAfterBefore` → `before-after-before`; `isBeforeAfterRange` → `before-after-range` |
| Breadcrumb | `isBreadcrumb` → `breadcrumb`; `isBreadcrumbEllipsis` → `breadcrumb-ellipsis`; `isBreadcrumbItem` → `breadcrumb-item`; `isBreadcrumbLink` → `breadcrumb-link`; `isBreadcrumbList` → `breadcrumb-list`; `isBreadcrumbPage` → `breadcrumb-page`; `isBreadcrumbSeparator` → `breadcrumb-separator` |
| ButtonGroup | `isButtonGroup` → `button-group`; `isButtonGroupText` → `button-group-text` |
| Carousel | `isCarouselFrame` → `carousel`; `isCarouselNext` → `carousel-next`; `isCarouselPrevious` → `carousel-previous`; `isCarouselSlide` → `carousel-item`; `isCarouselToggle` → `carousel-toggle`; `isCarouselTrack` → `carousel-track`; `isCarouselViewport` → `carousel-content` |
| Chart | `isChart` → `chart`; `isChartAxis` → `chart-axis`; `isChartBar` → `chart-bar`; `isChartCaption` → `chart-caption`; `isChartData` → `chart-data`; `isChartGrid` → `chart-grid`; `isChartImage` → `chart-image`; `isChartLegend` → `chart-legend`; `isChartLine` → `chart-line`; `isChartSeries` → `chart-series`; `isChartSwatch` → `chart-swatch`; `isChartTable` → `chart-table`; `isChartTick` → `chart-tick` |
| ColorPicker | `isColorPicker` → `color-picker`; `isColorPickerSwatch` → `color-picker-swatch`; `isColorPickerSwatches` → `color-picker-swatches`; `isColorPickerValue` → `color-picker-value`; `isColorPickerWell` → `color-picker-well` |
| DatePicker | `isDatePicker` → `date-picker`; `isDatePickerCalendar` → `date-picker-calendar`; `isDatePickerDay` → `date-picker-day`; `isDatePickerField` → `date-picker-field`; `isDatePickerGrid` → `date-picker-grid`; `isDatePickerHeader` → `date-picker-header`; `isDatePickerHeading` → `date-picker-heading`; `isDatePickerMonth` → `date-picker-month`; `isDatePickerMonths` → `date-picker-months`; `isDatePickerPanel` → `date-picker-panel`; `isDatePickerPart` → `date-picker-part`; `isDatePickerTrigger` → `date-picker-trigger`; `isDatePickerWeekday` → `date-picker-weekday` |
| DropdownMenu | `isDropdown` → `dropdown-menu`; `isDropdownGroup` → `dropdown-menu-group` or `dropdown-menu-radio-group`; `isDropdownIndicator` → `dropdown-menu-indicator`; `isDropdownItem` → `dropdown-menu-item`, `dropdown-menu-checkbox-item`, `dropdown-menu-radio-item` or `dropdown-menu-sub-trigger`; `isDropdownLabel` → `dropdown-menu-label`; `isDropdownMenu` → `dropdown-menu-content` or `dropdown-menu-sub-content`; `isDropdownSeparator` → `dropdown-menu-separator`; `isDropdownShortcut` → `dropdown-menu-shortcut`; `isDropdownSub` → `dropdown-menu-sub`; `isDropdownSubIcon` → `dropdown-menu-sub-icon` |
| Empty | `isEmptyContent` → `empty-content`; `isEmptyDescription` → `empty-description`; `isEmptyHeader` → `empty-header`; `isEmptyMedia` → `empty-icon`; `isEmptyState` → `empty`; `isEmptyTitle` → `empty-title` |
| Field | `isField` → `field`; `isFieldContent` → `field-content`; `isFieldDescription` → `field-description`; `isFieldError` → `field-error`; `isFieldGroup` → `field-group`; `isFieldLabel` → `field-label`; `isFieldLegend` → `field-legend`; `isFieldSeparator` → `field-separator`; `isFieldSet` → `field-set`; `isFieldTitle` → `field-title` |
| FileInput | `isFileInput` → `file-input`; `isFileInputClear` → `file-input-clear`; `isFileInputError` → `file-input-error`; `isFileInputField` → `file-input-field`; `isFileInputHint` → `file-input-hint`; `isFileInputItem` → `file-input-item`; `isFileInputLabel` → `file-input-label`; `isFileInputList` → `file-input-list`; `isFileInputZone` → `file-input-zone` |
| Hotspots | `isHotspot` → `hotspot`; `isHotspots` → `hotspots`; `isHotspotsList` → `hotspots-list` |
| Item | `isItem` → `item`; `isItemActions` → `item-actions`; `isItemContent` → `item-content`; `isItemDescription` → `item-description`; `isItemFooter` → `item-footer`; `isItemGroup` → `item-group`; `isItemHeader` → `item-header`; `isItemMedia` → `item-media`; `isItemSeparator` → `item-separator`; `isItemTitle` → `item-title` |
| Kbd | `isKbdGroup` → `kbd-group` |
| NumberInput | `isNumberInput` → `number-input`; `isNumberInputField` → `number-input-field`; `isNumberInputStep` → `number-input-step` |
| Pagination | `isPagination` → `pagination`; `isPaginationEllipsis` → `pagination-ellipsis`; `isPaginationItem` → `pagination-item`; `isPaginationLink` → `pagination-link`; `isPaginationList` → `pagination-content` |
| Podium | `isPodium` → `podium`; `isPodiumMessage` → `podium-message`; `isPodiumName` → `podium-name`; `isPodiumPlace` → `podium-place`; `isPodiumPlaces` → `podium-places`; `isPodiumScore` → `podium-score`; `isPodiumStep` → `podium-step` |
| Popover | `isPopover` → `popover-content` |
| ProgressRing | `isProgressRing` → `progress-ring`; `isProgressRingImage` → `progress-ring-image`; `isProgressRingText` → `progress-ring-text`; `isProgressRingTrack` → `progress-ring-track`; `isProgressRingValue` → `progress-ring-value` |
| Rating | `isRating` → `rating`; `isRatingClear` → `rating-clear`; `isRatingIcon` → `rating-icon`; `isRatingLegend` → `rating-legend`; `isRatingStar` → `rating-star`; `isRatingStars` → `rating-stars` |
| ScratchCard | `isScratchCard` → `scratch-card`; `isScratchCardButton` → `scratch-card-button`; `isScratchCardCover` → `scratch-card-cover`; `isScratchCardMessage` → `scratch-card-message`; `isScratchCardPrize` → `scratch-card-prize` |
| ScrollArea | `isScrollArea` → `scroll-area` |
| SeasonalDecor | `isSeasonalDecor` → `seasonal-decor`; `isSeasonalDecorCanvas` → `seasonal-decor-canvas`; `isSeasonalDecorClose` → `seasonal-decor-close`; `isSeasonalDecorCounter` → `seasonal-decor-counter`; `isSeasonalDecorPoppy` → `seasonal-decor-poppy`; `isSeasonalEgg` → `seasonal-decor-egg` |
| Skeleton | `isSkeleton` → `skeleton` |
| Sparkline | `isSparkline` → `sparkline`; `isSparklineArea` → `sparkline-area`; `isSparklineDot` → `sparkline-dot`; `isSparklineLine` → `sparkline-line` |
| Spinner | `isSpinner` → `spinner` |
| Stepper | `isStepper` → `stepper`; `isStepperItem` → `stepper-item`; `isStepperLabel` → `stepper-label` |
| Switch | `isSwitch` → `role="switch"` |
| Tabs | `isTab` → `tabs-trigger`; `isTabList` → `tabs-list`; `isTabPanel` → `tabs-content`; `isTabs` → `tabs` |
| Tag | `isTag` → `tag`; `isTagLabel` → `tag-label`; `isTagRemove` → `tag-remove` |
| Timeline | `isTimeline` → `timeline`; `isTimelineContent` → `timeline-content`; `isTimelineDate` → `timeline-date`; `isTimelineItem` → `timeline-item` |
| Toggle, ToggleGroup | `isToggle` → `toggle` or `toggle-group-item`; `isToggleGroup` → `toggle-group`; `isToggleInput` → `toggle-input` |
| Tooltip | `isTooltip` → `tooltip-content`; `isTooltipArrow` → `tooltip-arrow`; `isTooltipWrapper` → `tooltip-wrapper` |
| Tree | `isTree` → `tree`; `isTreeGroup` → `tree-group`; `isTreeItem` → `tree-item`; `isTreeLabel` → `tree-label`; `isTreeRow` → `tree-row`; `isTreeToggle` → `tree-toggle` |

`isCarousel` stays, for a row of slides written by hand. The classes of the tables, the dialogs, the cards and the
images that 0.9 also removes are in the [changelog](CHANGELOG.md), each with what replaces it.
