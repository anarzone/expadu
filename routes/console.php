<?php

use App\Personalisation\Routines;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// schedule:run starts due commands in the order they are defined here, and a
// foreground command blocks every command after it. So the time-critical alert
// checks come first and run in the foreground, and every batch job (scrapers,
// importers, enrichers, health sweeps) runs in the background so it can never
// hold an alert check behind it.
//
// Time-critical locks expire after one interval: if a check is killed mid-run
// (deploy, OOM), the next slot runs instead of being skipped for the default
// 24 hours. The entrypoint also clears stale schedule locks on every boot.

// Transit disruptions and delays (time-critical)
Schedule::command('transit:check-disruptions')->everyTenMinutes()->withoutOverlapping(10);
// Transit delay alerts — check every 15 min, only notify for >10 min delays
Schedule::command('transit:check-delays')->everyFifteenMinutes()->withoutOverlapping(15);

// Event reminders — occurrence reminders every 5 min, and 1 day before events
// the user is attending (time-critical)
Schedule::command('events:send-occurrence-reminders')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('events:send-reminders')->dailyAt('18:00')->withoutOverlapping(60);
// Plan a trip's "Remind me when to leave": five minutes before the planned way.
Schedule::command('travel:send-leave-reminders')->everyMinute()->withoutOverlapping(2);
// Its "We keep watching it": a Change of plan when the planned way changes.
Schedule::command('travel:watch-planned-trips')->everyTwoMinutes()->withoutOverlapping(5);
// How important each person's day is (DayImportance), fresh each morning; and the day's briefs,
// the morning one and the evening before an important day (DayBriefs).
Schedule::command('notifications:score-days')->timezone('Europe/Berlin')->dailyAt('05:30')->withoutOverlapping(30)->onOneServer();
Schedule::command('notifications:send-briefs')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
// Today's AI order for everyone with personalisation on, before the day's first look (RankToday).
Schedule::command('today:rank')->timezone('Europe/Berlin')->dailyAt('06:00')->withoutOverlapping(30)->onOneServer();
// What threatens a stop of today's plan starting within two hours (PlanRisks).
Schedule::command('notifications:watch-plans')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();

// Weather alerts — every 2 hours, only during commute windows (time-critical)
// People's laptop-work answers: kept 18 months at most (docs/places/design/laptop-answers.md).
Schedule::command('places:prune-work-answers')->dailyAt('04:10')->withoutOverlapping(30);
Schedule::command('weather:check-alerts')->cron('0 */2 * * *')->withoutOverlapping(30);

// Bureaucracy task deadline reminders — daily morning push for urgent/overdue tasks
Schedule::command('bureaucracy:remind')->timezone('Europe/Berlin')->dailyAt('09:00')->withoutOverlapping(60);

// Everything below runs in the background.

// Transit news feed (read by transit:check-disruptions on its next run)
Schedule::command('news:scrape')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
// English briefs for new or changed KVB notices (llm queue; cents a day)
Schedule::command('transit:brief-notices')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Paperwork v2 upkeep: expire processing permits and interaction state, run
// queued erasures and reassessments (reassessment reminders feed the bus).
Schedule::command('bureaucracy:process-erasures')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
Schedule::command('bureaucracy:process-reassessments')->everyMinute()->withoutOverlapping(5)->onOneServer()->runInBackground();
Schedule::command('bureaucracy:prune-processing')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('bureaucracy:prune-interactions')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('bureaucracy:erase-unguarded-dependents')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();
// Re-check every card's source quotes against the official pages. A pass keeps a checked card
// published, a failure withdraws and escalates it; changes ship as a new catalogue release.
Schedule::command('bureaucracy:verify-sources --deploy')->timezone('Europe/Berlin')->dailyAt('05:15')->withoutOverlapping()->onOneServer()->runInBackground();
// The marketing pages' hand-written links and phone numbers, checked against the live web;
// a broken or moved link, or a number its sources no longer show, opens an escalation.
Schedule::command('marketing:check-links')->timezone('Europe/Berlin')->dailyAt('05:40')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => ! config('app.marketing_offline'));

// Events
Schedule::command('events:scrape')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('events:import-official --days=40')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('events:import-datenhub --days=60')->everySixHours()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('events:enrich')->everyFifteenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('events:curate')->hourly()->withoutOverlapping()->runInBackground();
Schedule::command('events:expire')->dailyAt('03:30')->withoutOverlapping()->runInBackground();
Schedule::command('events:backfill-translations --limit=200 --per-minute=30')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();
// Venue links are made inside ProcessEventJob, but a classification failure
// there must never leave events venue-less (and photo-less) forever — this
// sweep catches any orphans the job missed.
Schedule::command('events:link-venues')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::command('events:source-health --json --max-age=36')->everySixHours()->withoutOverlapping()->onOneServer()->runInBackground();

// Places: official boundaries are authoritative; refresh them before the OSM
// catalogue so outside-city rows can never be assigned to a nearby Veedel.
Schedule::command('veedels:import')->monthlyOn(1, '02:00')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));
Schedule::command('spots:assign-veedel --force')->monthlyOn(1, '02:30')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));
// Keep source import, geometry containment, and readable facility names in
// one ordered run. Separate schedules can overlap and leak micro-facilities
// back into Places before their parent destination is assigned.
Schedule::command('app:refresh-places-catalogue')->weeklyOn(1, '03:30')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));

// Rhine flood level — hourly, in-app only (no push)
Schedule::command('rhine:check')->hourly()->withoutOverlapping()->runInBackground();

// Notification health check — hourly automated monitoring
Schedule::command('notification:health-check')->hourly()->withoutOverlapping()->runInBackground();
Schedule::command('location:prune-history')->hourly()->withoutOverlapping()->onOneServer()->runInBackground();

// Restaurant/café scraping is DISABLED for now. v2 de-emphasises the
// restaurant/café layer, and the scraper stores raw OSM opening_hours strings
// (the composer had to be hardened against them). The command still exists for
// manual runs; re-enable here (weekly, not daily) only if that layer comes back
// into scope.
// Schedule::command('restaurants:scrape')->dailyAt('04:00')->withoutOverlapping();

// Resolve and license-check media after Monday's authoritative OSM refresh so
// new and updated place references are enriched in the same ingestion cycle.
Schedule::command('spots:fetch-photos')->weeklyOn(1, '05:30')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));

// Venue photos ride the same weekly cycle, after the events scrapers have
// created any new venues — events inherit these via the media cascade.
Schedule::command('venues:fetch-photos')->weeklyOn(1, '06:00')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));

// Street-level fallback runs LAST, so Commons always gets first refusal and
// Mapillary only fills places no deliberate photograph exists for.
Schedule::command('photos:fetch-mapillary --limit=400')->weeklyOn(1, '06:30')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));
Schedule::command('photos:fetch-mapillary --venues --limit=100')->weeklyOn(1, '07:00')->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));

// Independently re-check attached media so expiring URLs and removed files are
// withdrawn even when their acquisition source is not rediscovered that week.
Schedule::command('media:revalidate --limit=200')->hourly()->withoutOverlapping()->onOneServer()->runInBackground()->when(fn (): bool => (bool) config('places.automation_enabled'));

// External API health monitoring — every 5 minutes
Schedule::command('api:health')->everyFiveMinutes()->withoutOverlapping()->onOneServer()->runInBackground();

// GTFS static timetable refresh — VRS updates weekly
// VRS republishes several times a week, and realtime names only the newest
// trips: check daily, import only when a new feed is out. A run a deploy kills
// blocks the next for at most 2 hours, and leaves the live tables untouched.
Schedule::command('gtfs:refresh')->dailyAt('03:30')->withoutOverlapping(120)->onOneServer()->runInBackground();
// gtfs.de's DELFI feed, for the cancellations VRS leaves out: its timetable
// slice hourly when a new one is out (gtfs.de publishes at any hour and the
// realtime feed numbers its trips by the newest; an unchanged one costs one
// HEAD), and its realtime (30 MB a read) every two minutes, only while
// someone has looked at Travel in the last ten.
Schedule::command('transit:import-delfi')->hourlyAt(15)->withoutOverlapping(60)->onOneServer()->runInBackground();
Schedule::command('transit:fetch-delfi')->everyTwoMinutes()->withoutOverlapping(5)->onOneServer()->runInBackground();
// VRS's live delays, kept fresh so no request waits 3 s to fetch them (only
// while someone reads them).
Schedule::command('transit:fetch-gtfsrt')->everyTwentySeconds()->withoutOverlapping(1)->onOneServer()->runInBackground();
// Realtime trips that the timetable doesn't know, or a published feed left unimported → Sentry.
Schedule::command('gtfs:health')->dailyAt('09:00')->withoutOverlapping(30)->onOneServer();

Schedule::command('model:prune')->dailyAt('03:45')->withoutOverlapping()->runInBackground();
// Failed jobs are kept a week for debugging, then dropped.
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:50')->withoutOverlapping()->runInBackground();

Schedule::command('controls:synthetic-disruption')->everyThirtyMinutes()->withoutOverlapping();

// The accuracy audit's numbers, every morning; a bad one reaches Sentry.
Schedule::command('accuracy:daily')->dailyAt('07:00')->withoutOverlapping()->onOneServer()->runInBackground();

// Personalisation: decayed affinities and place negatives from the signal ledger.
Schedule::command('signals:aggregate')->dailyAt('04:30')->withoutOverlapping()->onOneServer()->runInBackground();
// Last week of Today's ideas in totals (WeeklyMeasure), each Monday after the night's aggregate.
Schedule::command('personalisation:week')->weeklyOn(1, '05:15')->timezone('Europe/Berlin')->withoutOverlapping()->onOneServer()->runInBackground();
// The taste profile (Haiku), only for people whose facts changed; off unless TASTE_PROFILE_ENABLED.
Schedule::command('taste:profiles')->dailyAt('04:45')->withoutOverlapping()->onOneServer()->runInBackground();

// Place enrichment batches (places:enrich submits them): apply finished results.
Schedule::command('places:enrich-collect')->everyTenMinutes()->withoutOverlapping()->onOneServer()->runInBackground();

// Model-ready place features, rebuilt from the effective facts each night.
Schedule::command('places:build-features')->dailyAt('04:15')->withoutOverlapping()->onOneServer();

// "Download your data" files are kept 24 hours, then deleted with their rows.
Schedule::command('account-exports:prune')->hourly()->withoutOverlapping()->onOneServer();

// Expired app tokens already fail; this removes the rows a day later.
Schedule::command('sanctum:prune-expired --hours=24')->daily();
// The list of throwaway email domains the sign-up forms turn away.
Schedule::command('security:refresh-disposable-domains')->monthlyOn(1, '04:40')->withoutOverlapping()->onOneServer();

// Security watch: alert the admins on a flood (every ten minutes, once per rule a day),
// and a morning summary of the last 24 hours (App\Security\SecurityWatch).
Schedule::command('security:watch')->everyTenMinutes()->withoutOverlapping(5)->onOneServer();
Schedule::command('security:daily-summary')->timezone('Europe/Berlin')->dailyAt('08:00')->withoutOverlapping()->onOneServer();

// Accounts never verified: a reminder a week before 30 days, then deleted (config/cleanup.php).
// Unconfirmed waitlist entries go through model:prune (WaitlistSignup::prunable).
Schedule::command('accounts:prune-unverified')->timezone('Europe/Berlin')->dailyAt('10:00')->withoutOverlapping()->onOneServer();

// Trips kept for routines go after 90 days (Routines::KEEP_DAYS).
Schedule::call(fn () => Routines::prune(CarbonImmutable::now()))->name('routines:prune-trips')->dailyAt('03:40');
