<?php

namespace App\Home;

use App\Day\Busy;
use App\Day\DayItem;
use App\Day\DayProjection;
use App\Enums\EventCategory;
use App\Enums\SpotCategory;
use App\Enums\SpotFeedbackState;
use App\Models\Event;
use App\Models\SpotFeedback;
use App\Models\User;
use App\Personalisation\Affinities;
use App\Personalisation\EventPicks;
use App\Personalisation\Interleaving;
use App\Personalisation\ListImpressions;
use App\Personalisation\SignalItemType;
use App\Personalisation\TasteFacts;
use App\Personalisation\TodayRanker;
use App\Personalisation\TodayTaste;
use App\Places\OpenNearby;
use App\Saved\SavedCollection;
use App\Services\NearbyPlaces;
use App\Support\EventOccurrencePresenter;
use App\Support\EventStartingPoint;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Today's discovery (the mock's "A little Cologne" and "Also in ‹area›"),
 * from listings and the person's own saved ideas: today's events still to
 * come or still on that fit around the person's plans, those near their
 * Veedel (or Home) first, then tomorrow's only once nothing is left today;
 * and the everyday places whose listed hours say they're open near the next
 * plan when it ends, or, with no plan to go by, open now near their Veedel
 * or Home (owner, 24 Oct 2026). Nothing is sample or guessed; with nothing
 * listed a block is simply absent.
 */
final class TodayDiscovery
{
    /**
     * A listing with no end (#257) stays as long as Events keeps it
     * (ExpireEvents: four hours after its start). It shows by its start and
     * "end not listed", never as on now.
     */
    private const NO_END_HOURS = 4;

    /** Within this of the person's Veedel (or Home), an event is near and comes first. */
    private const NEAR_KM = 3.0;

    /** How long a place's row is kept for its 5-minute slot (rowsAt()). */
    private const PLACE_ROW_SECONDS = 360;

    /** How long a Veedel's centre is kept (home()): public, and it doesn't move. */
    private const VEEDEL_SECONDS = 86400;

    /** Today's listings at most: two posters, three compact, six for the room under the departures. */
    private const LISTED = 11;

    /** The rule order's version, logged with each list shown (ListImpressions): change it when events() or the places' order changes. */
    public const RULES = 'rules-2';

    /** The rules over either order, from what they lean to (arranged()); logged with each list. */
    public const ARRANGED = 'arranged-2';

    /** How many ideas the iPhone shows (TodayResource takes the first six). */
    private const SHOWN = 6;

    /** At most this many of one kind among those shown. */
    private const PER_KIND = 2;

    /** Listings of the kinds they lean to brought in from later in the day, beyond the first LISTED. */
    private const LEANED_LATER = 6;

    /** Where the one "New for you" goes: third, the first after the two posters. */
    private const NEW_AT = 2;

    /** Code's whys at most, as the AI's: the first picks' that hold. */
    private const WHYS = 3;

    public const NEW_WHY = 'New for you: something a bit different from your usual.';

    /** From this hour, tomorrow's listings join today's. */
    private const TOMORROW_FROM_HOUR = 21;

    /** With fewer than this still to start today, tomorrow's join them at any hour. */
    private const FEW_AHEAD = 5;

    /** With nothing left to start today, what's on for at least this much longer still counts as tonight's. */
    private const STILL_ON_SECONDS = 3600;

    /** Past the listed ones, for those the person turned down and the one "Also in ‹area›" suggests. */
    private const SPARE_FOR_HIDDEN = 10;

    /** How long a day's listings are kept (listings()). */
    private const LISTINGS_SECONDS = 300;

    /** The kinds the mock looks for near a plan, one place each, in this order. */
    private const KINDS = [
        'bakery' => [SpotCategory::Bakery],
        'cafe' => [SpotCategory::Cafe],
        'pharmacy' => [SpotCategory::Pharmacy],
        // Obst & Gemüse counts as groceries, as on Around here.
        'grocery' => [SpotCategory::Supermarket, SpotCategory::Convenience, SpotCategory::Drugstore, SpotCategory::Greengrocer],
    ];

    public function __construct(
        private DayProjection $days,
        private EventOccurrencePresenter $presenter,
        private OpenNearby $open,
        private SavedCollection $saved,
        private EventStartingPoint $points,
        private TodayTaste $taste,
        private ListImpressions $impressions,
        private Affinities $affinities,
        private TasteFacts $facts,
        private EventPicks $picks,
    ) {}

    /**
     * @param  bool  $shown  the person is about to see it (Today's own render, not the ranker's read): its lists are logged
     * @param  list<array{0: int, 1: int}>  $busy  when their own calendar says they're busy (Busy): no idea is offered then
     * @return array{part: string, events: list<array<string, mixed>>, around: array<string, mixed>|null, today: array<string, int>, learned: bool}
     */
    public function for(User $user, ?CarbonImmutable $now = null, bool $shown = false, array $busy = []): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(DayProjection::TIMEZONE);
        $active = collect($this->days->itemsOn($user, $now->format('Y-m-d')))
            ->filter(fn (DayItem $item) => ! $item->completed() && ($item->endAt ?? $item->startAt)?->greaterThanOrEqualTo($now))
            ->sortBy(fn (DayItem $item) => $item->startAt?->getTimestamp() ?? PHP_INT_MAX)
            ->values();

        $home = $this->home($user);
        // What they turned down ("Not for me") stays off Today while it's hidden.
        $hidden = $user->personalises() ? $this->affinities->for($user) : null;
        // The whole day's, so the kinds they lean to can come from later in it (leanedLater); the rest
        // of the page reads the first ones, and the ones past those for those turned down.
        $day = $this->events($now, $active, $home, $busy)
            ->reject(fn (array $event) => $hidden?->isHidden(SignalItemType::Event->value, (int) $event['id']) ?? false)
            ->values();
        $events = $day->take(self::LISTED + self::SPARE_FOR_HIDDEN)->values();
        // "Also in ‹area›" is for after today's plan: tomorrow's listings stay out of it.
        $around = $this->around($user, $now, $active, $events->reject(fn (array $event) => isset($event['day'])))
            // No plan stop with a place to go by: open now near their Veedel or Home.
            ?? ($home !== null && ! $active->contains(fn (DayItem $item) => $item->routable() && $item->locationLabel !== null)
                ? $this->openNear($user, $now, $home)
                : null);
        $idea = $around['idea']['id'] ?? null;
        $ideaStart = $around['idea']['occurrence_start'] ?? null;

        // Today's order as the AI put it for them (TodayTaste, ranked in the
        // background), or null for this order. It only reorders what's shown.
        $order = $this->taste->order($user);

        // Posters for the first two eligible events, compact listings for
        // the next three (coordinator, 20 Oct), and up to six more for the
        // room under the departures (`more`, owner 28 Oct 2026: the page
        // fills around the board, which never moves). Posters fill first,
        // and the event "Also in ‹area›" suggests is in none.
        $eventKey = fn (array $event) => 'e'.$event['id'].'@'.CarbonImmutable::parse($event['occurrence_start'])->getTimestamp();
        $placeKey = fn (array $place) => 'p'.$place['id'];
        // What they lean to, as code reads it: the rules over either order, and code's own whys.
        $leanings = $user->personalises() ? $this->leanings($user) : null;
        $pool = $events->reject(fn (array $event) => $event['id'] === $idea && $event['occurrence_start'] === $ideaStart)->values();
        // The soonest and nearest, and with their leanings, the kinds they picked or lean to from
        // later in the day too: a few hundred listings a day, and only the first eleven were ever
        // ordered, so a pick of "sports" rarely met a match (owner's test, 19 Nov 2026).
        // Only what is still to start today: tomorrow's and what's already running never lead (the audit, 3 Nov 2026).
        $later = $day->reject(fn (array $event) => $event['id'] === $idea && $event['occurrence_start'] === $ideaStart)->slice(self::LISTED)
            ->filter(fn (array $event): bool => ! isset($event['day']) && CarbonImmutable::parse($event['occurrence_start'])->greaterThanOrEqualTo($now));
        $candidates = $pool->take(self::LISTED)->concat(self::leanedLater($later, $leanings))->values();
        // Each AI pick with a why also says which of their leanings it matches, as code reads
        // them (reasons()): "Why am I seeing this?" shows those, the why only words one.
        $reasons = $order === null && $leanings === null ? null : $this->reasons($user);
        $whys = 0;
        $listed = self::arranged(self::ranked($candidates, $order['events'] ?? null, $order['why'] ?? [], $eventKey), $leanings, $order !== null)
            ->map(function (array $event) use ($reasons, &$whys): array {
                if (isset($event['new_for_you'])) {
                    return [...$event, 'why' => self::NEW_WHY, 'reasons' => ['It’s a bit different from what you usually pick and open, so Today doesn’t only show more of the same.']];
                }
                // No why from the AI (or no AI order): the first leaning it matches, in code's words.
                if (! isset($event['why']) && $reasons !== null && $whys < self::WHYS && ($first = $reasons($event)[0] ?? null) !== null) {
                    $event['why'] = str_replace(', judging by what you open, save and go to.', '.', $first);
                }
                $whys += isset($event['why']) ? 1 : 0;

                return $event;
            });
        // Does the order help? Theirs and the usual one drafted into one list (Interleaving),
        // each idea with the order that put it there; the same for them all day.
        $draft = Interleaving::on($user)
            ? Interleaving::draft($candidates->map($eventKey)->all(), $listed->map($eventKey)->all(), Interleaving::seed($user, $now->toDateString()))
            : null;
        if ($draft !== null) {
            $byKey = $listed->keyBy($eventKey);
            $listed = collect($draft)->map(fn (array $pick) => [...$byKey[$pick['key']], 'team' => $pick['team']]);
        }
        $listed = $listed
            ->map(fn (array $event, int $index) => [...$event, 'layout' => match (true) {
                $index < 2 => 'poster',
                $index < 5 => 'compact',
                default => 'more',
            }, ...(isset($event['why']) && $reasons !== null && ! isset($event['reasons']) ? ['reasons' => $reasons($event)] : [])]);
        $places = collect($around['places'] ?? []);
        if ($around !== null) {
            $around['places'] = self::ranked($places, $order['places'] ?? null, $order['why'] ?? [], $placeKey)->all();
        }

        if ($shown) {
            [$policy, $version] = $order === null ? ['rule', self::RULES] : ['haiku', (string) ($order['version'] ?? TodayRanker::VERSION)];
            $version .= $leanings === null ? '' : '+'.self::ARRANGED;
            // Drafted from two: the usual order (always RULES) against theirs, each idea with its
            // order; the version says theirs, "r " for the rules', "h " for the AI's.
            [$eventsPolicy, $eventsVersion] = $draft === null ? [$policy, $version] : ['interleave', ($policy === 'haiku' ? 'h ' : 'r ').$version];
            $this->impressions->record($user, 'today_events', $now, $eventsPolicy, $eventsVersion, $candidates->map($eventKey)->all(),
                $listed->map(fn (array $event) => ['key' => $eventKey($event), 'layout' => $event['layout'], ...(isset($event['new_for_you']) ? ['pick' => 'new'] : []), ...(isset($event['team']) ? ['team' => $event['team']] : [])])->all());
            $this->impressions->record($user, 'today_places', $now, $policy, $version, $places->map($placeKey)->all(),
                collect($around['places'] ?? [])->map(fn (array $place) => ['key' => $placeKey($place)])->all());
        }

        $onlyTomorrow = $listed->isNotEmpty() && $listed->every(fn (array $event) => isset($event['day']));

        return [
            // A free day's heading (Today decides it's free): "Ideas for
            // this afternoon", or "for tomorrow" when that's all there is.
            'part' => $onlyTomorrow ? 'tomorrow' : ($now->hour < 12 ? 'morning' : ($now->hour < 17 ? 'afternoon' : 'evening')),
            // Which order put an idea there is never shown.
            'events' => $listed->map(fn (array $event) => array_diff_key($event, ['team' => true]))->all(),
            'around' => $around,
            // How many of each kind are still on today, for the kinds they can pick (EventPicks).
            'today' => $events->reject(fn (array $event) => isset($event['day']))
                ->countBy(fn (array $event) => EventCategory::fromLegacy($event['category'] ?? null)->value)->all(),
            // What they open, save and go to already says what they lean to (TasteFacts).
            'learned' => ($leanings['strong'] ?? []) !== [] || ($leanings['some'] ?? []) !== [],
        ];
    }

    /**
     * Items in the order the AI gave (its ids, TodayRanker::candidates'
     * keys): those it names first, in its order, then the rest as they
     * were. It ranks, never hides: an item it doesn't name keeps its place
     * after, and an id it names that isn't here is ignored. A pick with a
     * why carries it (`why`); no other does.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  list<string>|null  $ids  null: keep this order
     * @param  array<string, string>  $why
     * @param  Closure(array<string, mixed>): string  $key
     * @return Collection<int, array<string, mixed>>
     */
    private static function ranked(Collection $items, ?array $ids, array $why, Closure $key): Collection
    {
        if ($ids === null) {
            return $items->values();
        }

        $rank = array_flip(array_values(array_filter($ids, 'is_string')));
        $count = count($rank);

        return $items
            ->map(fn (array $item, int $index) => [$item, $rank[$key($item)] ?? $count + $index])
            ->sortBy(fn (array $pair) => $pair[1])
            ->map(fn (array $pair) => isset($why[$key($pair[0])]) ? [...$pair[0], 'why' => $why[$key($pair[0])]] : $pair[0])
            ->values();
    }

    /**
     * Today's ideas by what they lean to (owner, 17 Nov 2026: "make Today's ideas smarter"):
     * - with no AI order, those of a kind they lean to (or looked at lately) or in a Veedel they
     *   lean to come first, and a kind they avoid goes last; the AI's order, when there is one,
     *   is kept;
     * - at most two of one kind among the six the iPhone shows; the rest of it waits after them
     *   (moved, never dropped);
     * - third, one "New for you": the first of a kind they've shown nothing for either way, so
     *   Today doesn't only repeat what they like.
     * A kind they picked themselves (EventPicks) counts as one they lean to some; over the AI's
     * order too, until what they open, save and go to says more (no strong or some yet).
     * No leanings (personalisation off, or nothing learned yet): the order as it was.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @param  array{strong: list<string>, some: list<string>, avoid: list<string>, lately: list<string>, areas: list<string>, picked?: list<string>}|null  $leanings
     * @return Collection<int, array<string, mixed>>
     */
    public static function arranged(Collection $events, ?array $leanings, bool $ordered): Collection
    {
        if ($leanings === null) {
            return $events->values();
        }
        $kind = fn (array $event): ?string => TasteFacts::categoryLabel((string) ($event['category'] ?? ''));
        $picked = $leanings['picked'] ?? [];
        $liked = [...$leanings['strong'], ...$leanings['some'], ...$leanings['lately'], ...$picked];

        if ($ordered && $picked !== [] && $leanings['strong'] === [] && $leanings['some'] === []) {
            // Day one: the AI's order, with the kinds they picked first.
            $events = $events->values()->map(fn (array $event, int $index): array => [$event, in_array($kind($event), $picked, true) ? 1 : 0, $index])
                ->sort(fn (array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]])
                ->map(fn (array $pair): array => $pair[0])->values();
        }

        if (! $ordered) {
            $score = function (array $event) use ($leanings, $kind, $picked): int {
                $k = $kind($event);
                $area = $event['venue']['veedel'] ?? null;

                return match (true) {
                    $k !== null && in_array($k, $leanings['strong'], true) => 3,
                    $k !== null && (in_array($k, $leanings['some'], true) || in_array($k, $leanings['lately'], true) || in_array($k, $picked, true)) => 2,
                    default => 0,
                } + (is_string($area) && in_array($area, $leanings['areas'], true) ? 1 : 0)
                  - ($k !== null && in_array($k, $leanings['avoid'], true) ? 4 : 0)
                  // Children's listings only for those who picked them or open them: after their picks,
                  // someone who chose others without kids gets none first (owner's test, 19 Nov 2026).
                  - ($k !== null && $k === TasteFacts::categoryLabel('kids') && $picked !== [] && ! in_array($k, [...$picked, ...$leanings['strong'], ...$leanings['some'], ...$leanings['lately']], true) ? 3 : 0);
            };
            $events = $events->values()->map(fn (array $event, int $index): array => [$event, $score($event), $index])
                ->sort(fn (array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]])
                ->map(fn (array $pair): array => $pair[0])->values();
        }

        [$shown, $later, $count] = [[], [], []];
        foreach ($events as $event) {
            $k = $kind($event);
            if (count($shown) < self::SHOWN && ($k === null || ($count[$k] ?? 0) < self::PER_KIND)) {
                $shown[] = $event;
                $count[$k ?? ''] = ($count[$k ?? ''] ?? 0) + 1;
            } else {
                $later[] = $event;
            }
        }
        $events = collect([...$shown, ...$later]);

        if ($liked !== [] && $events->count() > self::NEW_AT) {
            $known = [...$liked, ...$leanings['avoid']];
            $at = $events->search(fn (array $event, int $index): bool => $index >= self::NEW_AT && ! isset($event['why'])
                && ($k = $kind($event)) !== null && ! in_array($k, $known, true));
            if ($at !== false) {
                $pick = [...$events[$at], 'new_for_you' => true];
                $events = $events->forget($at)->values();
                $events->splice(self::NEW_AT, 0, [$pick]);
            }
        }

        return $events->values();
    }

    /**
     * From later in the day, the listings of kinds they picked or lean to (strong or some), never
     * an avoided kind: up to LEANED_LATER, each kind at most PER_KIND, soonest first as they came.
     *
     * @param  Collection<int, array<string, mixed>>  $later
     * @param  array{strong: list<string>, some: list<string>, avoid: list<string>, picked?: list<string>}|null  $leanings
     * @return Collection<int, array<string, mixed>>
     */
    /** A kind of listing as a sentence says it: "You said you like meeting people", not "like meet people". */
    private static function inWords(string $kind): string
    {
        return match ($kind) {
            'meet people' => 'meeting people',
            'kids & family' => 'things for kids and families',
            'stage & comedy' => 'stage and comedy',
            'festivals & markets' => 'festivals and markets',
            'party' => 'parties',
            default => $kind,
        };
    }

    public static function leanedLater(Collection $later, ?array $leanings): Collection
    {
        $wanted = array_values(array_diff([...($leanings['picked'] ?? []), ...($leanings['strong'] ?? []), ...($leanings['some'] ?? [])], $leanings['avoid'] ?? []));
        if ($wanted === []) {
            return collect();
        }
        $count = [];

        return $later->filter(function (array $event) use ($wanted, &$count): bool {
            $kind = TasteFacts::categoryLabel((string) ($event['category'] ?? ''));
            if ($kind === null || ! in_array($kind, $wanted, true) || ($count[$kind] ?? 0) >= self::PER_KIND) {
                return false;
            }
            $count[$kind] = ($count[$kind] ?? 0) + 1;

            return true;
        })->take(self::LEANED_LATER)->values();
    }

    /**
     * What they lean to, as code reads it: kinds strong, some and avoided (TasteFacts, learned
     * overnight), kinds looked at lately (TodayTaste, live), the kinds they picked (EventPicks), and
     * Veedels. Null when there's nothing.
     *
     * @return array{strong: list<string>, some: list<string>, avoid: list<string>, lately: list<string>, areas: list<string>, picked: list<string>}|null
     */
    private function leanings(User $user): ?array
    {
        $facts = $this->facts->for($user) ?? [];
        $recent = $this->taste->for($user);
        $level = fn (string $dimension, array $levels): array => collect($facts[$dimension] ?? [])->whereIn('level', $levels)->pluck('name')->values()->all();
        $leanings = [
            'strong' => $level('categories', ['strong']),
            'some' => $level('categories', ['some']),
            'avoid' => $level('categories', ['avoid']),
            'lately' => array_values(array_filter(array_map(fn (string $kind): ?string => TasteFacts::categoryLabel($kind), $recent['categories']))),
            'areas' => array_values(array_unique([...$level('veedels', ['strong', 'some']), ...$recent['areas']])),
            'picked' => $this->picks->labels($user),
        ];

        return array_filter($leanings) === [] ? null : $leanings;
    }

    /**
     * Which of the person's leanings an event matches, in words, from what personalisation learned
     * (TasteFacts), what they picked (EventPicks) and what they looked at lately (TodayTaste): its
     * kind, then its neighbourhood.
     *
     * @return Closure(array<string, mixed>): list<string>
     */
    private function reasons(User $user): Closure
    {
        $facts = $this->facts->for($user) ?? [];
        $recent = $this->taste->for($user);
        $leaning = fn (string $key): array => collect($facts[$key] ?? [])->whereIn('level', ['strong', 'some'])->pluck('name')->all();
        $kinds = $leaning('categories');
        $areas = $leaning('veedels');
        $lately = array_values(array_filter(array_map(fn (string $kind): ?string => TasteFacts::categoryLabel($kind), $recent['categories'])));
        $picked = $this->picks->labels($user);

        return function (array $event) use ($kinds, $areas, $lately, $recent, $picked): array {
            $kind = TasteFacts::categoryLabel((string) ($event['category'] ?? ''));
            $area = $event['venue']['veedel'] ?? null;

            return array_values(array_filter([
                match (true) {
                    $kind !== null && in_array($kind, $kinds, true) => 'You often go for '.self::inWords($kind).', judging by what you open, save and go to.',
                    $kind !== null && in_array($kind, $picked, true) => 'You said you like '.self::inWords($kind).'.',
                    $kind !== null && in_array($kind, $lately, true) => 'You looked at '.self::inWords($kind).' recently.',
                    default => null,
                },
                match (true) {
                    is_string($area) && in_array($area, $areas, true) => "You often go for what’s on in {$area}.",
                    is_string($area) && in_array($area, $recent['areas'], true) => "You looked at {$area} recently.",
                    default => null,
                },
            ]));
        };
    }

    /**
     * Today's events still to come or still on, not clashing with a plan
     * that's still ahead: those near the person's Veedel (or Home) first,
     * each group soonest first. Nothing is hidden for being far. A started
     * event is on while its listed end is ahead; with no end listed, while
     * Events keeps it (NO_END_HOURS). Only once nothing is left today do
     * tomorrow's events follow, each marked `day: tomorrow` (owner, 21 and
     * 24 Oct 2026).
     *
     * @param  Collection<int, DayItem>  $active
     * @param  array{name: string, key: string, lat: float, lng: float}|null  $home
     * @return Collection<int, array<string, mixed>>
     */
    private function events(CarbonImmutable $now, Collection $active, ?array $home, array $busy = []): Collection
    {
        $today = $this->listings($now, $now)
            ->filter(function (array $listing) use ($now, $active, $busy): bool {
                ['start' => $start, 'end' => $end] = $listing;
                if ($start < $now->getTimestamp()) {
                    $until = $end ?? ($listing['time_listed'] ? $start + self::NO_END_HOURS * 3600 : null);
                    if ($until === null || $until <= $now->getTimestamp()) {
                        return false;
                    }
                }

                return ! Busy::clashes($busy, max($start, $now->getTimestamp()), $end)
                    && ! $active->contains(fn (DayItem $plan) => $end !== null && $plan->startAt !== null && $plan->endAt !== null
                    && $start < $plan->endAt->getTimestamp() && $end > $plan->startAt->getTimestamp());
            })
            ->values();

        // Starts still ahead lead; what's already running, the longest last, comes after them (the audit,
        // 3 Nov 2026: 77% of the phone's five at 14:30 had started, and a day-long festival led all day).
        [$ahead, $running] = $today->partition(fn (array $listing): bool => $listing['start'] >= $now->getTimestamp());
        $running = $running->sortBy(fn (array $listing): int => ($listing['end'] ?? $listing['start']) - $listing['start']);
        $ahead = $this->nearFirst($ahead->pluck('event')->values(), $home);

        // Late, or with few left to start: tomorrow's too, said to be tomorrow's. One long-running listing
        // used to keep them out all evening.
        $tomorrow = $now->setTimezone('Europe/Berlin')->hour >= self::TOMORROW_FROM_HOUR || $ahead->count() < self::FEW_AHEAD
            ? $this->nearFirst($this->listings($now, $now->addDay())->reject(fn (array $listing) => Busy::clashes($busy, $listing['start'], $listing['end']))->map(fn (array $listing) => [...$listing['event'], 'day' => 'tomorrow'])->values(), $home)
            : collect();

        // With tomorrow's in the list, what's on for another hour or more comes before them, however many
        // are still to start (QA, 1 Dec 2026: at 20:11 Today said "Ideas for tomorrow" while six Christmas
        // markets were on until 21:00-23:00; review, 5 Dec: one listing still to start brought it back).
        [$tonight, $running] = $tomorrow->isNotEmpty()
            ? $running->partition(fn (array $listing): bool => ($listing['end'] ?? 0) >= $now->getTimestamp() + self::STILL_ON_SECONDS)
            : [collect(), $running];
        $tonight = $tonight->pluck('event')->values();
        $running = $running->pluck('event');

        // One listing imported from two sources is one idea: the same title at the same start shows once.
        // All of them, in this order: Today takes its first ones, and the kinds someone leans to from the rest.
        return $ahead->concat($tonight)->concat($tomorrow)->concat($running)
            ->unique(fn (array $event): string => mb_strtolower(trim((string) $event['title'])).'|'.$event['occurrence_start'])
            ->values();
    }

    /**
     * Events near the person's point first, keeping each group's order. A
     * venue without a position counts as not near; nothing is dropped.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @param  array{lat: float, lng: float}|null  $home
     * @return Collection<int, array<string, mixed>>
     */
    private function nearFirst(Collection $events, ?array $home): Collection
    {
        if ($home === null) {
            return $events;
        }

        [$near, $rest] = $events->partition(fn (array $event) => is_numeric($event['venue']['lat'] ?? null) && is_numeric($event['venue']['lng'] ?? null)
            && NearbyPlaces::km($home['lat'], $home['lng'], (float) $event['venue']['lat'], (float) $event['venue']['lng']) <= self::NEAR_KM);

        return $near->concat($rest)->values();
    }

    /**
     * The person's own point for ideas without a plan: their Veedel's
     * centre, else their Home. Null when they have neither.
     *
     * @return array{name: string, key: string, lat: float, lng: float}|null
     */
    private function home(User $user): ?array
    {
        $veedel = trim((string) $user->veedel);
        // A Veedel's centre is public and the same for everyone in it.
        $centre = $veedel !== '' ? Cache::remember('today-discovery:veedel:'.md5(mb_strtolower($veedel)), self::VEEDEL_SECONDS, fn () => $this->points->public($veedel)) : null;

        return $centre ?? $this->points->resolve('home', $user);
    }

    /**
     * With no plan to go by: everyday places open now near the person's
     * Veedel (or Home), one of each kind, as Around here lists them. Named
     * for that place ("Open now near Ehrenfeld"), never "around your plan".
     *
     * @param  array{name: string, key: string, lat: float, lng: float}  $home
     * @return array<string, mixed>|null
     */
    private function openNear(User $user, CarbonImmutable $now, array $home): ?array
    {
        // A thin area looks a little further: 2 km, then 3 km, stopping at the
        // first that finds any (the rows say how far).
        $places = $this->places($user, $home['lat'], $home['lng'], $now, [1.0, 2.0, 3.0]);

        return $places === [] ? null : [
            'anchor' => null,
            'near' => ['name' => $home['name'], 'key' => $home['key']],
            'at' => $now->format('H:i'),
            'idea' => null,
            'place' => null,
            'saved' => false,
            'places' => $places,
        ];
    }

    /**
     * One place of each everyday kind whose listed hours say it's open at
     * `$at`, nearest first, three at most: Around here's own rows. Each
     * radius in turn (km) until one finds any.
     *
     * Fast for Today's first response (owner, 26 Oct 2026: pages load whole):
     * the point picks the nearest places by id in one query and stays in
     * it; each place's row is shared by everyone for its 5-minute slot,
     * cached by the place alone (rowsAt()). The distance from the point, the
     * saved flag and what the person set aside are worked out here, never
     * stored.
     *
     * @param  list<float>  $radii
     * @return list<array<string, mixed>>
     */
    private function places(User $user, float $lat, float $lng, CarbonImmutable $at, array $radii = [1.0]): array
    {
        $saved = SpotFeedback::effectiveForUser($user->id)
            ->filter(fn (SpotFeedback $row): bool => $row->state === SpotFeedbackState::Saved)
            ->keys()->map(fn (mixed $id): int => (int) $id)->all();
        $families = collect(self::KINDS)->map(fn (array $kinds) => array_map(fn (SpotCategory $kind) => $kind->value, $kinds));
        $open = collect();

        foreach ($radii as $km) {
            // Further out, more of the nearest may be closed.
            $ids = $this->open->nearestIds($lat, $lng, $families->flatten()->all(), $km, (int) round(32 * $km * $km), $user);
            $rows = $this->rowsAt($ids, $at);
            $open = $families
                ->map(fn (array $kinds) => $rows->first(fn (array $row) => in_array($row['kind'], $kinds, true) && $row['hours']['state'] === 'open'))
                ->filter();

            if ($open->isNotEmpty()) {
                break;
            }
        }

        return $open
            ->map(fn (array $row) => [...$row, 'km' => round(NearbyPlaces::km($lat, $lng, (float) $row['lat'], (float) $row['lng']), 3)])
            ->sortBy('km')
            ->take(3)
            ->map(fn (array $row) => [
                ...$row,
                'saved' => in_array($row['id'], $saved, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Places' Around here rows as their listed hours read at `$at`'s
     * 5-minute slot, in the order given. Public listings only, the same for
     * everyone: kept by the place and the slot, with no distance (no point)
     * and nothing of the person.
     *
     * @param  list<int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    private function rowsAt(array $ids, CarbonImmutable $at): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $local = $at->setTimezone(DayProjection::TIMEZONE);
        $slot = $local->setTime($local->hour, intdiv($local->minute, 5) * 5);
        $key = fn (int $id) => sprintf('today-discovery:place-row:%d:%d', $slot->getTimestamp(), $id);
        $cached = collect(Cache::many(array_map($key, $ids)));
        $missing = array_values(array_filter($ids, fn (int $id) => ! is_array($cached->get($key($id)))));

        if ($missing !== []) {
            $fresh = $this->open->rows($missing, null, null, $slot)
                ->map(fn (array $row) => collect($row)->except(['saved', 'km'])->all())
                ->keyBy('id');
            Cache::putMany($fresh->mapWithKeys(fn (array $row, int $id) => [$key($id) => $row])->all(), self::PLACE_ROW_SECONDS);
            $cached = $cached->merge($fresh->mapWithKeys(fn (array $row, int $id) => [$key($id) => $row]));
        }

        return collect($ids)->map(fn (int $id) => $cached->get($key($id)))->filter(fn (mixed $row) => is_array($row))->values();
    }

    /**
     * A day's listings as Events presents them on `$now`'s day, soonest
     * first, each with its start, end (both as listed, unix seconds) and
     * whether a time is listed. Public listings only, nothing of the person:
     * a read is kept for everyone for five minutes.
     *
     * @return Collection<int, array{start: int, end: int|null, time_listed: bool, event: array<string, mixed>}>
     */
    private function listings(CarbonImmutable $now, CarbonImmutable $day, ?int $take = null): Collection
    {
        $key = sprintf('today-discovery:listings:%s:%s:%s', $now->format('Y-m-d'), $day->format('Y-m-d'), $take ?? 'all');

        return collect(Cache::remember($key, self::LISTINGS_SECONDS, fn () => Event::occurringBetween($day->startOfDay(), $day->endOfDay())
            ->sortBy(fn (array $occurrence) => $occurrence['starts_at']->getTimestamp())
            ->when($take !== null, fn (Collection $occurrences) => $occurrences->take($take))
            ->map(fn (array $occurrence) => [
                'start' => $occurrence['starts_at']->getTimestamp(),
                'end' => $occurrence['ends_at']?->getTimestamp(),
                'time_listed' => $this->presenter->timeListed($occurrence['starts_at'], null),
                'event' => $this->presenter->present($occurrence['event'], $occurrence['starts_at'], $occurrence['ends_at']),
            ])
            ->values()
            ->all()));
    }

    /**
     * Around the next plan with a place: one idea in the same area, and the
     * everyday places open there when the plan ends (or now, once it has).
     * The idea is the person's own saved idea first, as the mock's around()
     * has it: a saved place there, or a saved event there after the plan.
     * Then tonight's listings. The point and time stay in this request
     * (OpenNearby).
     *
     * @param  Collection<int, DayItem>  $active
     * @param  Collection<int, array<string, mixed>>  $events
     * @return array<string, mixed>|null
     */
    private function around(User $user, CarbonImmutable $now, Collection $active, Collection $events): ?array
    {
        $anchor = $active->first(fn (DayItem $item) => $item->routable() && $item->locationLabel !== null);
        if (! $anchor instanceof DayItem) {
            return null;
        }

        $at = $anchor->endAt !== null && $anchor->endAt->greaterThan($now) ? $anchor->endAt : $now;
        $area = mb_strtolower(trim((string) $anchor->locationLabel));
        $inArea = fn (?string $value) => mb_strtolower(trim((string) $value)) === $area;
        $fits = fn (array $event) => $inArea($event['venue']['veedel'] ?? null)
            && ($anchor->endAt === null || CarbonImmutable::parse($event['occurrence_start'])->greaterThanOrEqualTo($anchor->endAt));

        // A saved event counts only as one of tonight's eligible listings.
        $listed = $events->keyBy(fn (array $event) => "event:{$event['id']}:".CarbonImmutable::parse($event['occurrence_start'])->getTimestamp());
        $kept = $this->saved->for($user)
            ->filter(fn (array $item) => $item['available'])
            ->map(fn (array $item) => match ($item['type']) {
                'place' => $inArea($item['area']) ? ['place' => $item] : null,
                default => ($event = $listed->get($item['key'])) !== null && $fits($event) ? ['event' => $event] : null,
            })
            ->filter()
            ->first();

        $place = isset($kept['place']) ? [
            'id' => $kept['place']['id'],
            'title' => $kept['place']['title'],
            'area' => $kept['place']['area'],
        ] : null;
        $idea = $kept['event'] ?? ($place === null ? $events->first($fits) : null);

        $places = $this->places($user, (float) $anchor->lat, (float) $anchor->lng, $at);

        if ($idea === null && $place === null && $places === []) {
            return null;
        }

        return [
            'anchor' => [
                'id' => $anchor->id,
                'title' => $anchor->title,
                'area' => $anchor->locationLabel,
                'start' => $anchor->startAt?->format('H:i'),
                'end' => $anchor->endAt?->format('H:i'),
            ],
            'at' => $at->format('H:i'),
            'idea' => $idea,
            'place' => $place,
            'near' => null,
            'saved' => $kept !== null,
            'places' => $places,
        ];
    }
}
