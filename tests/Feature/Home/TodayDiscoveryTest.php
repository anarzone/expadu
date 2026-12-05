<?php

use App\Home\TodayDiscovery;
use App\Models\Event;
use App\Models\Spot;
use App\Models\User;
use App\Models\UserPlace;
use App\Models\Venue;
use App\Personalisation\AffinityAggregator;
use App\Personalisation\EventPicks;
use App\Personalisation\SignalAction;
use App\Personalisation\SignalItemType;
use App\Personalisation\SignalRecorder;
use App\Personalisation\SignalSurface;
use App\Personalisation\TodayTaste;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Monday 26 October 2026 at noon in Cologne, nothing planned.
function discoveryNoon(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-10-26 12:00', 'Europe/Berlin');
}

function discoveryEvent(string $title, string $start, ?Venue $venue = null, ?string $end = null): Event
{
    return Event::factory()->create([
        'title' => $title,
        'starts_at' => CarbonImmutable::parse($start, 'Europe/Berlin')->utc(),
        'ends_at' => $end === null ? null : CarbonImmutable::parse($end, 'Europe/Berlin')->utc(),
        'venue_id' => $venue?->id,
    ]);
}

beforeEach(function () {
    DB::table('veedels')->insert([
        ['name' => 'Ehrenfeld', 'bezirk' => 'Ehrenfeld', 'centroid_lat' => 50.9503304, 'centroid_lng' => 6.9112611],
    ]);
});

test('today\'s events come first, near the person\'s Veedel before the rest', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $near = Venue::create(['name' => 'Club Bahnhof Ehrenfeld', 'lat' => 50.9510, 'lng' => 6.9170, 'veedel' => 'Ehrenfeld']);
    $far = Venue::create(['name' => 'Porz hall', 'lat' => 50.8800, 'lng' => 7.0600, 'veedel' => 'Porz']);
    discoveryEvent('Far and early', '2026-10-26 18:00', $far);
    discoveryEvent('Near and later', '2026-10-26 20:00', $near);
    discoveryEvent('Tomorrow near', '2026-10-27 19:00', $near);

    $result = app(TodayDiscovery::class)->for($user, discoveryNoon());

    // With few left to start, tomorrow's come after today's.
    expect(collect($result['events'])->pluck('title')->all())->toBe(['Near and later', 'Far and early', 'Tomorrow near'])
        ->and($result['events'][2]['day'])->toBe('tomorrow')
        ->and($result['part'])->toBe('afternoon');
});

test('what starts still ahead comes first, what\'s on for hours yet before tomorrow\'s, which join when few are left', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    discoveryEvent('Tomorrow', '2026-10-27 19:00');
    discoveryEvent('Exhibition on until six', '2026-10-26 10:00', end: '2026-10-26 18:00');
    discoveryEvent('Tonight', '2026-10-26 20:00');

    expect(collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events'])->pluck('title')->all())
        ->toBe(['Tonight', 'Exhibition on until six', 'Tomorrow']);
    Event::query()->where('title', 'Tonight')->delete();
    Cache::flush();

    $evening = CarbonImmutable::parse('2026-10-26 19:00', 'Europe/Berlin');
    $result = app(TodayDiscovery::class)->for($user, $evening);

    expect(collect($result['events'])->pluck('title')->all())->toBe(['Tomorrow'])
        ->and($result['events'][0]['day'])->toBe('tomorrow')
        ->and($result['part'])->toBe('tomorrow');
});

test('with nothing left to start today, what is still on tonight comes before tomorrow\'s', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    discoveryEvent('Tomorrow', '2026-10-27 10:00');
    discoveryEvent('Market on until eleven', '2026-10-26 11:00', end: '2026-10-26 23:00');

    $result = app(TodayDiscovery::class)->for($user, CarbonImmutable::parse('2026-10-26 20:10', 'Europe/Berlin'));

    expect(collect($result['events'])->pluck('title')->all())->toBe(['Market on until eleven', 'Tomorrow'])
        ->and($result['part'])->toBe('evening');
});

test('with one listing still to start, what is still on tonight still comes before tomorrow\'s', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    discoveryEvent('Tomorrow', '2026-10-27 10:00');
    discoveryEvent('Late show', '2026-10-26 22:00');
    discoveryEvent('Market on until eleven', '2026-10-26 11:00', end: '2026-10-26 23:00');

    $result = app(TodayDiscovery::class)->for($user, CarbonImmutable::parse('2026-10-26 20:10', 'Europe/Berlin'));

    expect(collect($result['events'])->pluck('title')->all())->toBe(['Late show', 'Market on until eleven', 'Tomorrow']);
});

test('with no plan to go by, places open now near the Veedel, named for it', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    Spot::factory()->create([
        'name' => 'Bäckerei an der Venloer', 'category' => 'bakery',
        'lat' => 50.9506, 'lng' => 6.9118, 'source' => 'osm', 'source_id' => 'node/1',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-18:30'], 'public_access_allowed' => true,
    ]);
    Spot::factory()->create([
        'name' => 'Closed café', 'category' => 'cafe',
        'lat' => 50.9504, 'lng' => 6.9114, 'source' => 'osm', 'source_id' => 'node/2',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-09:00'], 'public_access_allowed' => true,
    ]);

    $around = app(TodayDiscovery::class)->for($user, discoveryNoon())['around'];

    expect($around['anchor'])->toBeNull()
        ->and($around['near'])->toBe(['name' => 'Ehrenfeld', 'key' => 'Ehrenfeld'])
        ->and($around['at'])->toBe('12:00')
        ->and(collect($around['places'])->pluck('name')->all())->toBe(['Bäckerei an der Venloer'])
        ->and($around['places'][0])->toMatchArray(['icon' => 'bakery', 'saved' => false, 'hours' => ['state' => 'open', 'until' => '18:30']]);
});

test('without a Veedel it falls back to Home, and without either it shows nothing', function () {
    $home = User::factory()->create(['veedel' => null]);
    UserPlace::factory()->create(['user_id' => $home->id, 'category' => 'home', 'lat' => 50.9506, 'lng' => 6.9118]);
    Spot::factory()->create([
        'name' => 'Corner pharmacy', 'category' => 'pharmacy',
        'lat' => 50.9508, 'lng' => 6.9120, 'source' => 'osm', 'source_id' => 'node/3',
        'tags' => ['opening_hours' => 'Mo-Fr 08:00-18:00'], 'public_access_allowed' => true,
    ]);

    $around = app(TodayDiscovery::class)->for($home, discoveryNoon())['around'];

    expect($around['near'])->toBe(['name' => 'Home', 'key' => 'home'])
        ->and(collect($around['places'])->pluck('name')->all())->toBe(['Corner pharmacy'])
        // Home's position stays on the server.
        ->and($around)->not->toHaveKey('lat');

    $nobody = User::factory()->create(['veedel' => null]);

    expect(app(TodayDiscovery::class)->for($nobody, discoveryNoon())['around'])->toBeNull();
});

test('with nothing open within 1 km of the Veedel, it looks at 2 km before giving up', function () {
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    Spot::factory()->create([
        'name' => 'Closed at noon', 'category' => 'bakery',
        'lat' => 50.9506, 'lng' => 6.9118, 'source' => 'osm', 'source_id' => 'node/4',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-10:00'], 'public_access_allowed' => true,
    ]);
    // About 1.5 km north of Ehrenfeld's centre.
    Spot::factory()->create([
        'name' => 'Open a bit further', 'category' => 'bakery',
        'lat' => 50.9638, 'lng' => 6.9113, 'source' => 'osm', 'source_id' => 'node/5',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-18:00'], 'public_access_allowed' => true,
    ]);

    $around = app(TodayDiscovery::class)->for($user, discoveryNoon())['around'];

    expect($around['near']['name'])->toBe('Ehrenfeld')
        ->and(collect($around['places'])->pluck('name')->all())->toBe(['Open a bit further'])
        ->and($around['places'][0]['km'])->toBeGreaterThan(1.0)->toBeLessThan(2.0);
});

/** Personalisation on under its current wording with the AI's ordering agreed to, and its order for today as TodayRank keeps it. */
function todayOrder(User $user, array $order): void
{
    config()->set('services.llm', [
        'driver' => 'anthropic', 'base_url' => 'https://processor.example.test', 'model' => 'claude-haiku-5-5', 'key' => 'synthetic',
        'processor_name' => 'Anthropic PBC', 'processor_privacy_url' => 'https://processor.example.test/privacy', 'prompt_version' => 'test.1',
    ]);
    test()->actingAs($user)->putJson('/user-settings', ['settings' => ['personalisation' => true], 'sixteen_or_older' => true])->assertOk();
    $user->load('userSetting');
    Cache::put(TodayTaste::orderKey($user->id), [...$order, 'at' => discoveryNoon()->toIso8601String()], 3600);
}

/** TodayRanker's id for an event's occurrence. */
function eventKey(Event $event): string
{
    return 'e'.$event->id.'@'.CarbonImmutable::parse($event->starts_at)->getTimestamp();
}

test('the AI\'s order puts its picks first, each why on its own pick only, the rest after as they were', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $a = discoveryEvent('A at six', '2026-10-26 18:00');
    $b = discoveryEvent('B at seven', '2026-10-26 19:00');
    $c = discoveryEvent('C at eight', '2026-10-26 20:00');
    todayOrder($user, ['events' => [eventKey($c), 'e999@1', eventKey($a)], 'places' => [], 'why' => [eventKey($c) => 'You\'ve been looking at concerts in Ehrenfeld']]);

    $events = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events']);

    expect($events->pluck('title')->all())->toBe(['C at eight', 'A at six', 'B at seven'])
        ->and($events->pluck('layout')->all())->toBe(['poster', 'poster', 'compact'])
        ->and($events[0]['why'])->toBe('You\'ve been looking at concerts in Ehrenfeld')
        ->and($events[1])->not->toHaveKey('why')
        ->and($events[2])->not->toHaveKey('why');
});

test('🔒 an event they said isn’t for them leaves Today, and Less like this is for events only', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $a = discoveryEvent('A at six', '2026-10-26 18:00');
    discoveryEvent('B at seven', '2026-10-26 19:00');
    todayOrder($user, ['events' => [], 'places' => [], 'why' => []]);

    $this->actingAs($user->fresh())->postJson('/api/signals', ['signals' => [
        ['action' => 'not_for_me', 'surface' => 'today', 'item_type' => 'event', 'item_id' => $a->id],
        ['action' => 'less_like_this', 'surface' => 'today', 'item_type' => 'event', 'item_id' => $a->id],
    ]])->assertAccepted();
    $spot = Spot::factory()->create();
    $this->postJson('/api/signals', ['signals' => [['action' => 'less_like_this', 'surface' => 'today', 'item_type' => 'spot', 'item_id' => $spot->id]]])
        ->assertUnprocessable();

    expect(collect(app(TodayDiscovery::class)->for($user->fresh(), discoveryNoon())['events'])->pluck('title')->all())->toBe(['B at seven']);
});

test('an AI pick says which of their leanings it matches, as code reads them', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $venue = Venue::create(['name' => 'Club Bahnhof Ehrenfeld', 'lat' => 50.9510, 'lng' => 6.9170, 'veedel' => 'Ehrenfeld']);
    $gig = discoveryEvent('Gig', '2026-10-26 20:00', $venue);
    $gig->update(['category' => 'music']);
    todayOrder($user, ['events' => [eventKey($gig)], 'places' => [], 'why' => [eventKey($gig) => 'You lean to music']]);
    // What they did before: five saved concerts in Ehrenfeld, learned overnight.
    foreach (range(1, 5) as $day) {
        $past = discoveryEvent("Concert {$day}", "2026-10-1{$day} 20:00", $venue);
        $past->update(['category' => 'music']);
        app(SignalRecorder::class)->record($user->fresh(), SignalAction::Saved, SignalSurface::Events, SignalItemType::Event, $past->id);
    }
    app(AffinityAggregator::class)->rebuild();

    $event = app(TodayDiscovery::class)->for($user->fresh(), discoveryNoon())['events'][0];

    expect($event['why'])->toBe('You lean to music')
        ->and($event['reasons'])->toBe(['You often go for music, judging by what you open, save and go to.', 'You often go for what’s on in Ehrenfeld.']);
});

test('with no order (personalisation off, or not ranked yet), Today keeps its own order', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    discoveryEvent('A at six', '2026-10-26 18:00');
    $b = discoveryEvent('B at seven', '2026-10-26 19:00');
    // Ranked, but personalisation is off: no order.
    Cache::put(TodayTaste::orderKey($user->id), ['events' => [eventKey($b)], 'places' => [], 'why' => [eventKey($b) => 'You\'ve been looking at films'], 'at' => 'now'], 3600);

    $events = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events']);

    expect($events->pluck('title')->all())->toBe(['A at six', 'B at seven'])
        ->and($events->every(fn (array $event) => ! isset($event['why'])))->toBeTrue();
});

test('the open places follow the AI\'s order too, and none is dropped', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $bakery = Spot::factory()->create([
        'name' => 'Nearest bakery', 'category' => 'bakery',
        'lat' => 50.9504, 'lng' => 6.9113, 'source' => 'osm', 'source_id' => 'node/6',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-18:30'], 'public_access_allowed' => true,
    ]);
    $cafe = Spot::factory()->create([
        'name' => 'Café a little further', 'category' => 'cafe',
        'lat' => 50.9520, 'lng' => 6.9113, 'source' => 'osm', 'source_id' => 'node/7',
        'tags' => ['opening_hours' => 'Mo-Sa 08:00-18:00'], 'public_access_allowed' => true,
    ]);
    todayOrder($user, ['events' => [], 'places' => ['p'.$cafe->id], 'why' => ['p'.$cafe->id => 'You\'ve been looking at cafés in Ehrenfeld']]);

    $places = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['around']['places']);

    expect($places->pluck('name')->all())->toBe(['Café a little further', 'Nearest bakery'])
        ->and($places[0]['why'])->toBe('You\'ve been looking at cafés in Ehrenfeld')
        ->and($places[1])->not->toHaveKey('why')
        ->and($bakery->id)->toBe($places[1]['id']);
});

test('a place\'s row is shared for its slot, with each person\'s own distance and saved mark on top', function () {
    $this->travelTo(discoveryNoon());
    $bakery = Spot::factory()->create([
        'name' => 'Shared bakery', 'category' => 'bakery',
        'lat' => 50.9506, 'lng' => 6.9118, 'source' => 'osm', 'source_id' => 'node/8',
        'tags' => ['opening_hours' => 'Mo-Sa 06:00-18:30'], 'public_access_allowed' => true,
    ]);
    $veedel = User::factory()->create(['veedel' => 'Ehrenfeld']);
    $home = User::factory()->create(['veedel' => null]);
    UserPlace::factory()->create(['user_id' => $home->id, 'category' => 'home', 'lat' => 50.9560, 'lng' => 6.9118]);
    $home->spotFeedback()->create(['spot_id' => $bakery->id, 'state' => 'saved']);

    $first = app(TodayDiscovery::class)->for($veedel, discoveryNoon())['around']['places'][0];
    $second = app(TodayDiscovery::class)->for($home, discoveryNoon())['around']['places'][0];
    $slot = discoveryNoon()->getTimestamp();
    $shared = Cache::get("today-discovery:place-row:{$slot}:{$bakery->id}");

    expect($shared)->toBeArray()
        ->and($shared)->not->toHaveKeys(['km', 'saved'])
        ->and($first['km'])->toBeLessThan(0.1)
        ->and($second['km'])->toBeGreaterThan(0.5)
        ->and($first['saved'])->toBeFalse()
        ->and($second['saved'])->toBeTrue();
});

/** Personalisation on (current wording) with no AI order, and what they did before, learned overnight. */
function learnedFrom(User $user, array $saved, array $notForMe = []): User
{
    test()->actingAs($user)->putJson('/user-settings', ['settings' => ['personalisation' => true], 'sixteen_or_older' => true])->assertOk();
    $user = $user->fresh();
    foreach ([...array_map(fn ($c) => [$c, SignalAction::Saved], $saved), ...array_map(fn ($c) => [$c, SignalAction::NotForMe], $notForMe)] as $i => [$category, $action]) {
        $past = discoveryEvent("Past {$i}", '2026-10-1'.($i % 9 + 1).' 20:00');
        $past->update(['category' => $category]);
        app(SignalRecorder::class)->record($user, $action, SignalSurface::Events, SignalItemType::Event, $past->id);
    }
    app(AffinityAggregator::class)->rebuild();
    TodayTaste::forget($user->id);

    return $user->fresh();
}

function tonight(string $title, string $time, string $category): Event
{
    $event = discoveryEvent($title, "2026-10-26 {$time}");
    $event->update(['category' => $category]);

    return $event;
}

test('with no AI order, what they lean to comes first, two of a kind at most among six, and one New for you third', function () {
    $this->travelTo(discoveryNoon());
    $user = learnedFrom(User::factory()->create(['veedel' => 'Ehrenfeld']), saved: ['music', 'music', 'music', 'music', 'music']);
    tonight('Tour', '13:00', 'tours');
    tonight('Play', '14:00', 'stage');
    tonight('Gig 1', '18:00', 'music');
    tonight('Gig 2', '19:00', 'music');
    tonight('Gig 3', '20:00', 'music');
    tonight('Kids', '15:00', 'kids');

    $events = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events']);

    // Music first, but only two of it among the six; the third gig waits after them.
    expect($events->pluck('title')->take(2)->all())->toBe(['Gig 1', 'Gig 2'])
        ->and($events[0]['why'])->toBe('You often go for music.')
        // Third: a kind they've shown nothing for.
        ->and($events[2]['title'])->toBe('Tour')->and($events[2]['why'])->toBe(TodayDiscovery::NEW_WHY)
        ->and($events->pluck('title')->last())->toBe('Gig 3')
        ->and($events->pluck('title')->sort()->values()->all())->toBe(['Gig 1', 'Gig 2', 'Gig 3', 'Kids', 'Play', 'Tour']);
});

test('a kind they picked is found even when two dozen listings start before it', function () {
    // The owner's test, 19 Nov 2026: Today read only the day's first listings, so a pick of sports
    // never met the match that started later.
    $this->travelTo(discoveryNoon());
    $user = learnedFrom(User::factory()->create(['veedel' => 'Ehrenfeld']), saved: []);
    expect(app(EventPicks::class)->save($user, ['sports'], true))->not->toBeNull();
    foreach (range(0, 24) as $i) {
        tonight("Tour {$i}", sprintf('13:%02d', $i), 'tours');
    }
    tonight('Match', '21:00', 'sports');
    // Already running, and tomorrow's: neither is brought forward.
    discoveryEvent('Morning run', '2026-10-26 09:00', null, '2026-10-26 23:00')->update(['category' => 'sports']);
    discoveryEvent('Tomorrow match', '2026-10-27 19:00')->update(['category' => 'sports']);

    $titles = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events'])->pluck('title');

    expect($titles->first())->toBe('Match')->and($titles)->not->toContain('Morning run')->not->toContain('Tomorrow match');
});

test('a kind they turned down goes last, and nothing is dropped', function () {
    $this->travelTo(discoveryNoon());
    $user = learnedFrom(User::factory()->create(['veedel' => 'Ehrenfeld']), saved: ['music', 'music'], notForMe: ['party', 'party', 'party']);
    tonight('Rave', '13:00', 'party');
    tonight('Gig', '18:00', 'music');
    tonight('Play', '19:00', 'stage');

    $titles = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events'])->pluck('title')->all();

    expect($titles[0])->toBe('Gig')->and(end($titles))->toBe('Rave')->and($titles)->toHaveCount(3);
});

test('🔒 with personalisation off, Today keeps its own order, with no whys and no New for you', function () {
    $this->travelTo(discoveryNoon());
    $user = User::factory()->create(['veedel' => 'Ehrenfeld']);
    tonight('Tour', '13:00', 'tours');
    tonight('Gig 1', '18:00', 'music');
    tonight('Gig 2', '19:00', 'music');
    tonight('Gig 3', '20:00', 'music');

    $events = collect(app(TodayDiscovery::class)->for($user, discoveryNoon())['events']);

    expect($events->pluck('title')->all())->toBe(['Tour', 'Gig 1', 'Gig 2', 'Gig 3'])
        ->and($events->every(fn (array $event) => ! isset($event['why'])))->toBeTrue();
});

test('day one: the kinds they picked come first, each saying so, with one New for you third', function () {
    $this->travelTo(discoveryNoon());
    $user = learnedFrom(User::factory()->create(['veedel' => 'Ehrenfeld']), saved: []);
    app(EventPicks::class)->save($user, ['music', 'tours'], done: false);
    tonight('Play', '13:00', 'stage');
    tonight('Kids', '14:00', 'kids');
    tonight('Gig 1', '18:00', 'music');
    tonight('Walk', '19:00', 'tours');
    tonight('Gig 2', '20:00', 'music');

    $found = app(TodayDiscovery::class)->for($user->fresh(), discoveryNoon());
    $events = collect($found['events']);

    expect($events->pluck('title')->take(2)->all())->toBe(['Gig 1', 'Walk'])
        ->and($events[0]['why'])->toBe('You said you like music.')
        ->and($events[2]['title'])->toBe('Play')->and($events[2]['why'])->toBe(TodayDiscovery::NEW_WHY)
        ->and($found['today'])->toMatchArray(['music' => 2, 'tours' => 1, 'stage' => 1, 'kids' => 1])
        ->and($found['learned'])->toBeFalse();
});

test('what they open says more than a pick: a kind they lean to strongly passes the kinds they picked', function () {
    $this->travelTo(discoveryNoon());
    $user = learnedFrom(User::factory()->create(['veedel' => 'Ehrenfeld']), saved: ['stage', 'stage', 'stage', 'stage', 'stage', 'stage']);
    app(EventPicks::class)->save($user, ['music'], done: true);
    tonight('Gig', '13:00', 'music');
    tonight('Play', '18:00', 'stage');

    $found = app(TodayDiscovery::class)->for($user->fresh(), discoveryNoon());

    expect(collect($found['events'])->pluck('title')->all())->toBe(['Play', 'Gig'])
        ->and($found['learned'])->toBeTrue();
});
