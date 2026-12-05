<?php

namespace App\Services;

use App\Composer\TasteSignals;
use App\Models\Event;
use App\Models\EventBookmark;
use App\Models\User;
use App\Personalisation\SignalAction;
use App\Personalisation\SignalItemType;
use App\Personalisation\SignalRecorder;
use App\Personalisation\SignalSurface;
use App\Support\EventOccurrencePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class SavedEvents
{
    public function __construct(
        private readonly RecurrenceExpander $expander,
        private readonly EventOccurrencePresenter $presenter,
    ) {}

    public function forUser(User $user): array
    {
        return EventBookmark::query()->where('user_id', $user->id)
            ->with(['event' => fn ($query) => $query->visible()->with([
                'mediaAttachments.mediaAsset', 'venue.mediaAttachments.mediaAsset',
                'venue.place.mediaAttachments.mediaAsset',
            ])])->orderBy('occurrence_start')->get()
            ->map(function (EventBookmark $bookmark): array {
                $start = $bookmark->occurrence_start->setTimezone('Europe/Berlin');
                $event = $bookmark->event;
                $exists = $event !== null && collect($this->expander->expand($event, $start->startOfDay(), $start->endOfDay()))
                    ->contains(fn (CarbonImmutable $occurrence) => $occurrence->equalTo($start));
                $end = $exists && $event->ends_at
                    ? $start->addSeconds(CarbonImmutable::parse($event->starts_at)->diffInSeconds($event->ends_at)) : null;

                return [
                    'event_id' => $bookmark->event_id,
                    'occurrence_start' => $start->toIso8601String(),
                    'title' => $bookmark->title,
                    'available' => $exists && ! self::over($start, $end),
                    'event' => $exists ? $this->presenter->present($event, $start, $end) + ['distance_km' => null, 'travel_min' => null] : null,
                ];
            })->all();
    }

    /**
     * Saved (or not) as the person chose, with the taste signals a save gives: the event sheet's
     * Save and Composer's save_event both save through here.
     */
    public function remember(User $user, int $eventId, CarbonImmutable $start, bool $saved): void
    {
        $this->set($user, $eventId, $start, $saved);
        if ($saved && ($event = Event::query()->with('venue')->find($eventId)) !== null) {
            app(TasteSignals::class)->eventSaved($user, $event);
            app(SignalRecorder::class)->record($user, SignalAction::Saved, SignalSurface::EventSheet, SignalItemType::Event, $event->id, $start);
        }
    }

    /**
     * Over the way What's on counts it: once its end has passed; with no end given, once its day
     * is. Something on now (a tour until 21:00, a fair running all week) can still be saved.
     */
    public static function over(CarbonImmutable $start, ?CarbonImmutable $end): bool
    {
        $now = CarbonImmutable::now('Europe/Berlin');

        return $end !== null ? $end->lessThanOrEqualTo($now) : $start->setTimezone('Europe/Berlin')->endOfDay()->lessThan($now);
    }

    /** Whether the person saved this occurrence. */
    public function isSaved(User $user, int $eventId, CarbonImmutable $start): bool
    {
        return EventBookmark::query()->where(['user_id' => $user->id, 'event_id' => $eventId, 'occurrence_start' => $start->toIso8601String()])->exists();
    }

    public function set(User $user, int $eventId, CarbonImmutable $start, bool $saved): void
    {
        $identity = ['user_id' => $user->id, 'event_id' => $eventId, 'occurrence_start' => $start->toIso8601String()];
        if (! $saved) {
            EventBookmark::query()->where($identity)->delete();

            return;
        }

        $occurrence = Event::occurringBetween($start->startOfDay(), $start->endOfDay(), [$eventId])
            ->first(fn ($item) => $item['starts_at']->equalTo($start));
        // Moved or taken off the listings is said as such, not as over (review, 5 Dec 2026).
        if (! $occurrence) {
            throw ValidationException::withMessages(['occurrence_start' => 'This time isn’t listed any more, so it can’t be saved.']);
        }
        if (self::over($start, $occurrence['ends_at'] ?? null)) {
            throw ValidationException::withMessages(['occurrence_start' => 'This event is over, so it can’t be saved.']);
        }

        EventBookmark::query()->updateOrCreate($identity, ['title' => $occurrence['event']->title_en ?: $occurrence['event']->title]);
    }
}
