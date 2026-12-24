<!-- phil-dev source-sha256=6e3aafa70e1eb221695acef28f692b2a59f944415d2826ab30e109b668a0242f -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'un site fait quand il passe d'une version mineure de `phil/ux-css` à la suivante. Le [journal des
modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.8 à la 0.9

Les composants du kit PHIL UX et leurs parties ne sont plus habillés par une classe mais par leur `data-slot`, celui que
les recettes du kit écrivent déjà. Une page qui écrit encore l'une de ces classes montre l'élément nu.

1. Installez de nouveau les recettes copiées dans le site : leurs gabarits, leurs contrôleurs et leurs cœurs ensemble,
   avec `phil/ux-kit-bundle` 0.11. Une copie modifiée par le site reprend ses changements ; un gabarit ne garde aucune
   classe du tableau ci-dessous.
2. Cherchez les classes du tableau dans les gabarits, les thèmes de formulaire, les styles, les scripts et les tests du
   site. Dans un gabarit, `class="isAlert isDanger"` devient `data-slot="alert" class="isDanger"` ; dans un style, un
   script ou un test, `.isAlert` devient `[data-slot="alert"]`. Un élément porte un seul `data-slot`.
3. Gardez les classes que le tableau ne nomme pas : les tonalités, les tailles, les apparences, les côtés et les axes
   (`isDanger`, `isSmall`, `isOutline`, `isStart`, `isVertical`…), celles qui disent ce qu'un élément a (`hasRange`,
   `hasTooltip`, `hasHotspotX20`…) ou son état (`isCurrent`, `isDragging`…), et les composants sans `data-slot` dans le
   tableau.
4. Les règles sur un `data-slot` sont sous `:where()`, sans spécificité : une règle du site qui remplaçait une classe de
   la feuille l'emporte toujours, et une seule classe suffit. Les liens d'une pagination et les boutons d'un groupe
   vertical font exception, car ils l'emportent sur l'apparence d'un bouton.

Cette commande trouve les classes qui restent, dans les répertoires que le site lui donne :

```sh
grep -rnwE '(is(Accordion|ActivityLegend|ActivityCalendar|Alert|AspectRatio|Avatar|BeforeAfter|Breadcrumb|ButtonGroup|Carousel(Frame|Next|Previous|Slide|Toggle|Track|Viewport)|Chart|ColorPicker|DatePicker|Dropdown|Empty|Field|FileInput|Hotspot|Item|KbdGroup|NumberInput|Pagination|Podium|Popover|ProgressRing|Rating|ScratchCard|ScrollArea|Seasonal|Skeleton|Sparkline|Spinner|Stepper|Switch|Tab|Tabs|TabList|TabPanel|Tag|Timeline|Toggle|Tooltip|Tree)[A-Za-z]*|hasActivityCalendar)' templates assets tests
```

| Composant | Classe → `data-slot` |
|---|---|
| Accordion | `isAccordion` → `accordion` ; `isAccordionContent` → `accordion-content` ; `isAccordionItem` → `accordion-item` ; `isAccordionTrigger` → `accordion-trigger` |
| ActivityCalendar | `isActivityCalendar` → `activity-calendar-days` ; `isActivityCalendarBlank` → `activity-calendar-blank` ; `isActivityCalendarDay` → `activity-calendar-day` ; `isActivityLegend` → `activity-calendar-legend` ; `hasActivityCalendar` → `activity-calendar` |
| Alert | `isAlert` → `alert` ; `isAlertAction` → `alert-action` ; `isAlertDescription` → `alert-description` ; `isAlertTitle` → `alert-title` |
| AspectRatio | `isAspectRatio` → `aspect-ratio` |
| Avatar | `isAvatar` → `avatar` ; `isAvatarBadge` → `avatar-badge` ; `isAvatarFallback` → `avatar-fallback` ; `isAvatarGroup` → `avatar-group` ; `isAvatarGroupCount` → `avatar-group-count` ; `isAvatarImage` → `avatar-image` |
| BeforeAfter | `isBeforeAfter` → `before-after` ; `isBeforeAfterAfter` → `before-after-after` ; `isBeforeAfterBefore` → `before-after-before` ; `isBeforeAfterRange` → `before-after-range` |
| Breadcrumb | `isBreadcrumb` → `breadcrumb` ; `isBreadcrumbEllipsis` → `breadcrumb-ellipsis` ; `isBreadcrumbItem` → `breadcrumb-item` ; `isBreadcrumbLink` → `breadcrumb-link` ; `isBreadcrumbList` → `breadcrumb-list` ; `isBreadcrumbPage` → `breadcrumb-page` ; `isBreadcrumbSeparator` → `breadcrumb-separator` |
| ButtonGroup | `isButtonGroup` → `button-group` ; `isButtonGroupText` → `button-group-text` |
| Carousel | `isCarouselFrame` → `carousel` ; `isCarouselNext` → `carousel-next` ; `isCarouselPrevious` → `carousel-previous` ; `isCarouselSlide` → `carousel-item` ; `isCarouselToggle` → `carousel-toggle` ; `isCarouselTrack` → `carousel-track` ; `isCarouselViewport` → `carousel-content` |
| Chart | `isChart` → `chart` ; `isChartAxis` → `chart-axis` ; `isChartBar` → `chart-bar` ; `isChartCaption` → `chart-caption` ; `isChartData` → `chart-data` ; `isChartGrid` → `chart-grid` ; `isChartImage` → `chart-image` ; `isChartLegend` → `chart-legend` ; `isChartLine` → `chart-line` ; `isChartSeries` → `chart-series` ; `isChartSwatch` → `chart-swatch` ; `isChartTable` → `chart-table` ; `isChartTick` → `chart-tick` |
| ColorPicker | `isColorPicker` → `color-picker` ; `isColorPickerSwatch` → `color-picker-swatch` ; `isColorPickerSwatches` → `color-picker-swatches` ; `isColorPickerValue` → `color-picker-value` ; `isColorPickerWell` → `color-picker-well` |
| DatePicker | `isDatePicker` → `date-picker` ; `isDatePickerCalendar` → `date-picker-calendar` ; `isDatePickerDay` → `date-picker-day` ; `isDatePickerField` → `date-picker-field` ; `isDatePickerGrid` → `date-picker-grid` ; `isDatePickerHeader` → `date-picker-header` ; `isDatePickerHeading` → `date-picker-heading` ; `isDatePickerMonth` → `date-picker-month` ; `isDatePickerMonths` → `date-picker-months` ; `isDatePickerPanel` → `date-picker-panel` ; `isDatePickerPart` → `date-picker-part` ; `isDatePickerTrigger` → `date-picker-trigger` ; `isDatePickerWeekday` → `date-picker-weekday` |
| DropdownMenu | `isDropdown` → `dropdown-menu` ; `isDropdownGroup` → `dropdown-menu-group` ou `dropdown-menu-radio-group` ; `isDropdownIndicator` → `dropdown-menu-indicator` ; `isDropdownItem` → `dropdown-menu-item`, `dropdown-menu-checkbox-item`, `dropdown-menu-radio-item` ou `dropdown-menu-sub-trigger` ; `isDropdownLabel` → `dropdown-menu-label` ; `isDropdownMenu` → `dropdown-menu-content` ou `dropdown-menu-sub-content` ; `isDropdownSeparator` → `dropdown-menu-separator` ; `isDropdownShortcut` → `dropdown-menu-shortcut` ; `isDropdownSub` → `dropdown-menu-sub` ; `isDropdownSubIcon` → `dropdown-menu-sub-icon` |
| Empty | `isEmptyContent` → `empty-content` ; `isEmptyDescription` → `empty-description` ; `isEmptyHeader` → `empty-header` ; `isEmptyMedia` → `empty-icon` ; `isEmptyState` → `empty` ; `isEmptyTitle` → `empty-title` |
| Field | `isField` → `field` ; `isFieldContent` → `field-content` ; `isFieldDescription` → `field-description` ; `isFieldError` → `field-error` ; `isFieldGroup` → `field-group` ; `isFieldLabel` → `field-label` ; `isFieldLegend` → `field-legend` ; `isFieldSeparator` → `field-separator` ; `isFieldSet` → `field-set` ; `isFieldTitle` → `field-title` |
| FileInput | `isFileInput` → `file-input` ; `isFileInputClear` → `file-input-clear` ; `isFileInputError` → `file-input-error` ; `isFileInputField` → `file-input-field` ; `isFileInputHint` → `file-input-hint` ; `isFileInputItem` → `file-input-item` ; `isFileInputLabel` → `file-input-label` ; `isFileInputList` → `file-input-list` ; `isFileInputZone` → `file-input-zone` |
| Hotspots | `isHotspot` → `hotspot` ; `isHotspots` → `hotspots` ; `isHotspotsList` → `hotspots-list` |
| Item | `isItem` → `item` ; `isItemActions` → `item-actions` ; `isItemContent` → `item-content` ; `isItemDescription` → `item-description` ; `isItemFooter` → `item-footer` ; `isItemGroup` → `item-group` ; `isItemHeader` → `item-header` ; `isItemMedia` → `item-media` ; `isItemSeparator` → `item-separator` ; `isItemTitle` → `item-title` |
| Kbd | `isKbdGroup` → `kbd-group` |
| NumberInput | `isNumberInput` → `number-input` ; `isNumberInputField` → `number-input-field` ; `isNumberInputStep` → `number-input-step` |
| Pagination | `isPagination` → `pagination` ; `isPaginationEllipsis` → `pagination-ellipsis` ; `isPaginationItem` → `pagination-item` ; `isPaginationLink` → `pagination-link` ; `isPaginationList` → `pagination-content` |
| Podium | `isPodium` → `podium` ; `isPodiumMessage` → `podium-message` ; `isPodiumName` → `podium-name` ; `isPodiumPlace` → `podium-place` ; `isPodiumPlaces` → `podium-places` ; `isPodiumScore` → `podium-score` ; `isPodiumStep` → `podium-step` |
| Popover | `isPopover` → `popover-content` |
| ProgressRing | `isProgressRing` → `progress-ring` ; `isProgressRingImage` → `progress-ring-image` ; `isProgressRingText` → `progress-ring-text` ; `isProgressRingTrack` → `progress-ring-track` ; `isProgressRingValue` → `progress-ring-value` |
| Rating | `isRating` → `rating` ; `isRatingClear` → `rating-clear` ; `isRatingIcon` → `rating-icon` ; `isRatingLegend` → `rating-legend` ; `isRatingStar` → `rating-star` ; `isRatingStars` → `rating-stars` |
| ScratchCard | `isScratchCard` → `scratch-card` ; `isScratchCardButton` → `scratch-card-button` ; `isScratchCardCover` → `scratch-card-cover` ; `isScratchCardMessage` → `scratch-card-message` ; `isScratchCardPrize` → `scratch-card-prize` |
| ScrollArea | `isScrollArea` → `scroll-area` |
| SeasonalDecor | `isSeasonalDecor` → `seasonal-decor` ; `isSeasonalDecorCanvas` → `seasonal-decor-canvas` ; `isSeasonalDecorClose` → `seasonal-decor-close` ; `isSeasonalDecorCounter` → `seasonal-decor-counter` ; `isSeasonalDecorPoppy` → `seasonal-decor-poppy` ; `isSeasonalEgg` → `seasonal-decor-egg` |
| Skeleton | `isSkeleton` → `skeleton` |
| Sparkline | `isSparkline` → `sparkline` ; `isSparklineArea` → `sparkline-area` ; `isSparklineDot` → `sparkline-dot` ; `isSparklineLine` → `sparkline-line` |
| Spinner | `isSpinner` → `spinner` |
| Stepper | `isStepper` → `stepper` ; `isStepperItem` → `stepper-item` ; `isStepperLabel` → `stepper-label` |
| Switch | `isSwitch` → `role="switch"` |
| Tabs | `isTab` → `tabs-trigger` ; `isTabList` → `tabs-list` ; `isTabPanel` → `tabs-content` ; `isTabs` → `tabs` |
| Tag | `isTag` → `tag` ; `isTagLabel` → `tag-label` ; `isTagRemove` → `tag-remove` |
| Timeline | `isTimeline` → `timeline` ; `isTimelineContent` → `timeline-content` ; `isTimelineDate` → `timeline-date` ; `isTimelineItem` → `timeline-item` |
| Toggle, ToggleGroup | `isToggle` → `toggle` ou `toggle-group-item` ; `isToggleGroup` → `toggle-group` ; `isToggleInput` → `toggle-input` |
| Tooltip | `isTooltip` → `tooltip-content` ; `isTooltipArrow` → `tooltip-arrow` ; `isTooltipWrapper` → `tooltip-wrapper` |
| Tree | `isTree` → `tree` ; `isTreeGroup` → `tree-group` ; `isTreeItem` → `tree-item` ; `isTreeLabel` → `tree-label` ; `isTreeRow` → `tree-row` ; `isTreeToggle` → `tree-toggle` |

`isCarousel` reste, pour une rangée de diapositives écrite à la main. Les classes des tableaux, des dialogues, des
cartes et des images que la 0.9 retire aussi sont dans le [journal des modifications](CHANGELOG.fr.md), chacune avec ce
qui la remplace.
