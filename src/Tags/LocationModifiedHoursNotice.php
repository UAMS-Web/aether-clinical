<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Clinical\Tags;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Statamic\Fields\Value;
use Statamic\Fields\Values;
use Statamic\Tags\Context;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Clinical\Locations\SystemLocationClosures;
use UAMSWeb\Aether\Clinical\Support\Locations\ResolvesSpecialHoursValues;

/**
 * Antlers tag: render a visitor-facing "Modified Hours" notice from a location's
 * `special_hours` replicator (UAMS-Web/uams-statamic-archive#1328).
 *
 * The JSON-LD counterpart ({@see SchemaLocationHours}) emits
 * `specialOpeningHoursSpecification` for search engines; this renders the same
 * holiday / temporary-change entries as human-readable copy on the location
 * profile (for example "Thanksgiving: Closed Nov 26, 2026"). It shares the
 * auto-expiry semantics: an entry whose date window is entirely in the past is
 * skipped, and an ongoing `temporary_change` (blank `valid_through`) never
 * expires. Output is empty when no active or upcoming entry resolves.
 *
 * Precedence: this notice covers *modified hours* only. Whole-location permanent
 * closures (the `Closing` tab) and system-wide banners (the `Alert` tab) are
 * rendered by their own regions and are intentionally NOT duplicated here. The
 * location's own `special_hours` is first merged with the org-wide holiday
 * closures broadcast from the Find-a-Doc Settings global (UAMS-Web/uams-statamic-archive#1327,
 * {@see SystemLocationClosures}), so a system-wide closure surfaces in this notice
 * for every in-scope location while the location's own rules still win per date.
 *
 * Example:
 *   {{ location_modified_hours_notice :special_hours="special_hours" }}
 *
 * @property Parameters $params
 */
class LocationModifiedHoursNotice extends Tags
{
    use ResolvesSpecialHoursValues;

    /**
     * Registered Antlers handle `{{ location_modified_hours_notice }}`.
     *
     * @var string
     */
    protected static $handle = 'location_modified_hours_notice';

    /**
     * Render the notice HTML, or an empty string when nothing is active.
     */
    public function index(): string
    {
        // Resolve the active / upcoming entries (own hours merged with org-wide closures)
        $notices = $this->activeNotices($this->effectiveSpecialHours());

        // Emit nothing when no entry is active or upcoming
        if ($notices === []) {
            // Return an empty string so the section is omitted
            return '';
        }

        // Build one list item per active entry
        $items = '';

        // Walk each resolved notice
        foreach ($notices as $notice) {
            // Label a remote-service exception, and only that one. An in-person
            // row stays exactly as it rendered before, because labeling the
            // ordinary case invents a distinction the stored data does not make
            // -- the same reading UAMS-Web/uams-statamic-archive#2405 applied to the hours section.
            $mode = $notice['mode'] === self::MODE_TELEMEDICINE
                ? ' <span class="location-hours-notice-mode">'.e($this->serviceModeLabel(self::MODE_TELEMEDICINE)).'</span>'
                : '';

            // Compose the label, dates, and status summary
            $items .= '<li class="location-hours-notice-item">'
                .'<strong class="location-hours-notice-title">'.e($notice['title']).'</strong>'
                .$mode
                .(isset($notice['status']) ? ' <span class="location-hours-notice-status">'.e($notice['status']).'</span>' : '')
                .' <span class="location-hours-notice-dates">'.e($notice['dates']).'</span>'
                .(isset($notice['description']) ? '<p class="location-hours-notice-description">'.e($notice['description']).'</p>' : '')
                .'</li>';
        }

        // Wrap the items in the notice section
        return '<section class="location-hours-notice" aria-label="Modified hours">'
            .'<h2>Modified Hours</h2>'
            .'<ul class="location-hours-notice-list">'.$items.'</ul>'
            .'</section>';
    }

    /**
     * The sentence a location card shows for the location's own temporary change of hours that
     * has started, or starts within 30 days, and has not ended; otherwise an empty string
     * (UAMS-Web/aether-clinical#457). Holidays are not temporary changes.
     *
     * ```
     * {{ location_modified_hours_notice:card :special_hours="special_hours" }}
     * ```
     */
    public function card(): string
    {
        $today = Carbon::now()->startOfDay();
        $starts = null;
        foreach ($this->rows($this->params->get('special_hours')) as $entry) {
            if ($this->setType($entry) !== 'temporary_change') {
                continue;
            }

            $from = $this->dateValue($this->rowField($entry, 'valid_from'));
            if ($from === null || $this->isEntirelyPast($this->dateValue($this->rowField($entry, 'valid_through')))) {
                continue;
            }

            $start = Carbon::parse($from)->startOfDay();
            if ($start->lte($today->copy()->addDays(30)) && ($starts === null || $start->lt($starts))) {
                $starts = $start;
            }
        }

        if ($starts === null) {
            return '';
        }

        return $starts->lte($today)
            ? "This location's hours have been temporarily modified."
            : "This location's hours will be temporarily modified beginning on ".$starts->format('F j, Y').'.';
    }

    /**
     * The location's `special_hours` merged with the in-scope org-wide holiday
     * closures (UAMS-Web/uams-statamic-archive#1327), so the notice surfaces both the location's own overrides
     * and the system-wide broadcast (local rules win per date).
     *
     * @return array<int, mixed> Combined special-hours rows
     */
    private function effectiveSpecialHours(): array
    {
        // Read the per-location opt-out from the render cascade
        /** @var Context $context */
        $context = $this->context;

        // Merge the location's own special hours with the broadcast closures
        return app(SystemLocationClosures::class)->effectiveSpecialHours(
            $this->params->get('special_hours'),
            $context->get('system_closures')
        );
    }

    /**
     * Resolve the active / upcoming special-hours entries as display rows.
     *
     * @return list<array{title: string, status?: string, dates: string, mode: string, description?: string}>
     */
    private function activeNotices(mixed $special): array
    {
        // Accumulate one display row per active entry
        $notices = [];

        // Walk each special-hours entry (holiday or temporary change)
        foreach ($this->rows($special) as $entry) {
            // Branch on the entry's set type
            $setType = $this->setType($entry);

            // Resolve the editor-supplied title (falls back to a generic label)
            $title = $this->scalarValue($this->rowField($entry, 'title')) ?? 'Modified hours';

            if ($setType === 'holiday') {
                // Holiday: one notice per active nested rule, mirroring the
                // per-rule JSON-LD. Disjoint dates (e.g. Jan 1 and Dec 25) stay
                // separate rather than folding into a single continuous window
                // that would over-claim months of modified hours.
                foreach ($this->rows($this->rowField($entry, 'rules')) as $rule) {
                    // Resolve the rule's single-date window (through defaults to date)
                    $from = $this->dateValue($this->rowField($rule, 'date'));
                    $through = $this->dateValue($this->rowField($rule, 'through')) ?? $from;
                    // Skip a rule with no date, or one whose window is entirely past
                    if ($from === null) {
                        // Move to the next rule
                        continue;
                    }

                    if ($this->isEntirelyPast($through)) {
                        // Move to the next rule
                        continue;
                    }

                    // Append this rule's notice row, carrying the mode it
                    // describes -- a telemedicine rule says nothing about
                    // whether the premises are open
                    $notices[] = [
                        'title' => $title,
                        'status' => $this->status($rule) === 'closed' ? 'Closed' : 'Modified hours',
                        'dates' => $this->formatWindow($from, $through),
                        'mode' => $this->ruleMode($rule),
                    ];
                }

                // Move to the next entry
                continue;
            }

            if ($setType === 'temporary_change') {
                // Temporary change: one window on the entry itself
                $from = $this->dateValue($this->rowField($entry, 'valid_from'));
                $through = $this->dateValue($this->rowField($entry, 'valid_through'));
                // A change needs a start date
                if ($from === null) {
                    // Move to the next entry
                    continue;
                }

                // A change whose last day has passed has no weekday left in its window
                $window = $this->windowWeekdays($from, $through);
                if ($window !== null && $window['remaining'] === []) {
                    continue;
                }

                $storedRules = $this->rows($this->rowField($entry, 'rules'));
                $rules = $this->enabledWeeklyRules($storedRules);
                if ($rules === [] && $this->scalarValue($this->rowField($entry, 'telemedicine_note_only')) === '1') {
                    $description = $this->noticeText(
                        $entry instanceof Values ? $entry->raw('description') : $this->rowField($entry, 'description')
                    );

                    if ($description !== '' && $window !== null) {
                        $notices[] = [
                            'title' => $title,
                            'dates' => $this->formatWindow($from, $through),
                            'mode' => self::MODE_TELEMEDICINE,
                            'description' => $description,
                        ];
                    }

                    continue;
                }

                if ($window !== null) {
                    // Equivalent: every reader of the filtered rules ignores their keys; the call keeps the list shape the typed methods declare.
                    // @pest-mutate-ignore: UnwrapArrayValues
                    $rules = array_values(array_filter(
                        $rules,
                        fn (mixed $rule): bool => array_intersect($this->ruleWeekdays($rule), $window['remaining']) !== []
                    ));
                }

                if ($storedRules !== [] && $rules === []) {
                    continue;
                }

                // An entry carrying only telemedicine rules describes the remote
                // service; anything with a premises rule describes the premises
                $mode = $this->entryMode($rules);
                $status = $this->temporaryStatus($rules, $mode, $window['all'] ?? null);

                // Append the temporary-change notice row
                $notices[] = [
                    'title' => $title,
                    'status' => $status,
                    'dates' => $this->formatWindow($from, $through),
                    'mode' => $mode,
                ];
            }
        }

        return $notices;
    }

    /**
     * Read the description as plain text from a raw or augmented Bard value.
     */
    private function noticeText(mixed $description): string
    {
        if ($description instanceof Value) {
            $description = $description->raw();
        }

        if (\is_string($description)) {
            $html = preg_replace('~<br\b[^>]*>|</(?:p|li|div|h[1-6])>~i', ' ', $description) ?? $description;

            return Str::squish(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if (! \is_array($description)) {
            return '';
        }

        return Str::squish($this->bardNoticeText(array_is_list($description) ? $description : [$description]));
    }

    /**
     * Extract text from Bard nodes while keeping adjacent blocks and hard breaks apart.
     *
     * @param  array<mixed>  $nodes  The saved Bard nodes
     */
    private function bardNoticeText(array $nodes): string
    {
        $text = '';

        foreach ($nodes as $node) {
            if (! \is_array($node)) {
                continue;
            }

            $type = $node['type'] ?? null;
            $children = $node['content'] ?? null;

            $text .= match ($type) {
                'text' => \is_string($node['text'] ?? null) ? $node['text'] : '',
                'hardBreak' => ' ',
                'set' => '',
                default => \is_array($children) ? $this->bardNoticeText($children) : '',
            };

            // Equivalent: a saved Bard node type is a string, so the strict flag changes no comparison.
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($type, ['paragraph', 'heading', 'listItem'], true)) {
                $text .= ' ';
            }
        }

        return $text;
    }

    /**
     * Summarize the closed weekdays within the notice's window and service mode.
     *
     * @param  list<mixed>  $rules  Enabled rules on this entry
     * @param  list<int>|null  $weekdays  Days in the displayed date range
     */
    private function temporaryStatus(
        array $rules,
        string $mode,
        ?array $weekdays
    ): string {
        $rows = array_filter($rules, fn (mixed $rule): bool => $this->ruleMode($rule) === $mode);

        if ($weekdays === null || $rows === [] || ! \array_all($rows, fn (mixed $rule): bool => $this->status($rule) === 'closed')) {
            return 'Modified hours';
        }

        $closed = [];
        foreach ($rows as $rule) {
            $closed = [...$closed, ...$this->ruleWeekdays($rule)];
        }

        $affected = array_intersect($weekdays, $closed);
        if (\count($affected) === \count($weekdays)) {
            return 'Closed';
        }

        $names = array_keys(array_intersect(self::WEEKDAY_NUMBERS, $affected));

        return 'Closed '.implode(', ', array_map(ucfirst(...), $names));
    }

    /** @return array{all: list<int>, remaining: list<int>}|null Weekdays in the authored window and from today onward */
    private function windowWeekdays(string $from, ?string $through): ?array
    {
        try {
            $timezone = $this->closureDisplayTimezone();
            $start = Carbon::parse($from, $timezone)->startOfDay();
            $end = $through === null ? null : Carbon::parse($through, $timezone)->startOfDay();
            $today = Carbon::today($timezone);
        } catch (\Exception) {
            return null;
        }

        if ($end === null) {
            // Equivalent: the weekday numbers are read as values only, so the call keeps the list shape the return type declares.
            // @pest-mutate-ignore: UnwrapArrayValues
            $week = array_values(self::WEEKDAY_NUMBERS);

            return ['all' => $week, 'remaining' => $week];
        }

        return [
            'all' => $this->weekdaysBetween($start, $end),
            'remaining' => $this->weekdaysBetween($start->max($today), $end),
        ];
    }

    /** @return list<int> Unique ISO weekdays from an inclusive, finite date range */
    private function weekdaysBetween(Carbon $start, Carbon $end): array
    {
        $days = [];
        $day = $start->copy();

        // Seven consecutive days list every weekday once, and a later day only repeats one, so a bound of eight, or a check that lets the seventh day through twice, lists the same weekdays.
        // @pest-mutate-ignore: SmallerToSmallerOrEqual, IncrementInteger
        while ($day->lte($end) && \count($days) < 7) {
            $days[] = $day->dayOfWeekIso;
            $day->addDay();
        }

        return $days;
    }

    /**
     * Which service mode an entry as a whole describes.
     *
     * An entry is remote only when EVERY rule it carries is a telemedicine rule.
     * One premises rule makes the entry a premises exception, because that is
     * the part a reader standing outside the building needs to know.
     *
     * An entry with no rules at all is a premises exception: that is what it has
     * always rendered as, and a mode label on a rule-less entry would assert
     * something nothing in the data says.
     *
     * @param  list<mixed>  $rules  The entry's enabled rules
     */
    private function entryMode(array $rules): string
    {
        // A rule-less entry stays a premises exception
        if ($rules === []) {
            // Report the premises mode
            return self::MODE_IN_PERSON;
        }

        // Remote only when nothing in the entry describes the premises
        return \array_all($rules, fn ($rule): bool => $this->ruleMode($rule) === self::MODE_TELEMEDICINE)
            ? self::MODE_TELEMEDICINE
            : self::MODE_IN_PERSON;
    }

    /**
     * Format a window as human copy: a single date ("Nov 26, 2026"), a range
     * ("Dec 24 – Dec 26, 2026"), or open-ended ("from Jul 1, 2026") when the
     * window has no end (an ongoing temporary change).
     */
    private function formatWindow(string $from, ?string $through): string
    {
        // Parse both ends, guarding an unparseable value
        try {
            // Resolve Carbon instances for formatting
            $start = Carbon::parse($from);
            $end = $through !== null ? Carbon::parse($through) : null;
        } catch (\Exception) {
            // Fall back to the raw dates when parsing fails
            if ($through === null || $from === $through) {
                // A single or open-ended date
                return $from;
            }

            // The raw range
            return sprintf('%s – %s', $from, $through);
        }

        // An ongoing window (no end) is open-ended from the start date
        if (! $end instanceof Carbon) {
            // Return the open-ended copy
            return sprintf('from %s', $start->format('M j, Y'));
        }

        // A single-day window renders one date
        if ($start->isSameDay($end)) {
            // Return the single formatted date
            return $start->format('M j, Y');
        }

        // A same-year range collapses the repeated year
        if ($start->year === $end->year) {
            // Return the abbreviated range
            return sprintf('%s – %s', $start->format('M j'), $end->format('M j, Y'));
        }

        // A cross-year range spells out both years
        return sprintf('%s – %s', $start->format('M j, Y'), $end->format('M j, Y'));
    }
}
