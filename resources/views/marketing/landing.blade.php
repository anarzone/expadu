<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
@php
    $title = 'Expadu: Cologne, figured out';
    $description = 'Expadu is the iPhone assistant for your life in Cologne. It knows your day, remembers what matters to you and gets things done, from trams to German paperwork. Join the beta.';
    // Not url()->current(): in production that follows the forced app root.
    $canonical = rtrim(config('app.marketing_domain') ? 'https://'.config('app.marketing_domain') : url('/'), '/').'/';
@endphp
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:site_name" content="Expadu">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ asset('marketing/og-landing.png') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0a1029">
<meta name="color-scheme" content="dark">
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preload" href="/fonts/bricolage-grotesque-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/fonts/geist-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/fonts/geist-600.woff2" as="font" type="font/woff2" crossorigin>
<script type="application/ld+json">{!! json_encode([
    '@@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Organization', 'name' => 'Expadu', 'url' => $canonical, 'logo' => asset('icon-512.png')],
        ['@type' => 'WebSite', 'name' => 'Expadu', 'url' => $canonical],
        [
            '@type' => 'MobileApplication',
            'name' => 'Expadu',
            'applicationCategory' => 'TravelApplication',
            'operatingSystem' => 'iOS',
            'description' => $description,
            'url' => $canonical,
        ],
        [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq): array => ['@type' => 'Question', 'name' => $faq['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']]], $faqs),
        ],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
<script nonce="{{ $cspNonce ?? '' }}">document.documentElement.classList.add('js')</script>
@vite(['resources/css/marketing-composer.css', 'resources/js/marketing-composer.ts'])
</head>
<body>
{{-- The landing: Composer, the assistant, told as one scroll through Cologne at night. Every phone
     shows a real screen from the app. Scenes, the live Composer in the hero phone and the typing
     come from the page's own scripts; without them every section shows its finished composition. --}}

<div class="progress" aria-hidden="true"></div>

<nav class="nav" aria-label="Main">
  <a class="nav__mark" href="#top" aria-label="Expadu, back to the top">
    <svg viewBox="13 22 74 60" aria-hidden="true"><circle cx="22.95" cy="52.05" r="6" fill="#05badd"/><rect x="32.45" y="26.05" width="13" height="52" rx="6" fill="#f6f1e7"/><rect x="48.45" y="26.05" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-7 48 32)"/><rect x="48.45" y="45.55" width="25" height="13" rx="6" fill="#ff3902" transform="rotate(-4 48 52)"/><rect x="48.45" y="65.05" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-2 48 71)"/></svg>
    Expadu
  </a>
  <ul class="nav__links">
    <li><a href="#composer">Composer</a></li>
    <li><a href="#agent">How it works</a></li>
    <li><a href="#day">One evening</a></li>
    <li><a href="#trust">Trust</a></li>
    <li><a href="#faq">Questions</a></li>
  </ul>
  <a class="nav__open" href="expadu://today" data-open-app>Open the app</a>
  <a class="cta cta--small" href="#join">Join the beta</a>
</nav>

<main>

<!-- ============ 1 · opening shot: the city at night, then Composer rises out of its lights ============ -->
<section class="scene hero" id="top" aria-labelledby="heroTitle">
  <div class="scene-stage">
    <div class="hero__photo" data-move>
      <img src="/marketing/composer/cologneskylineatnight.jpg" alt="Cologne at night from across the Rhine: Groß St. Martin, the television tower and the cathedral, lit and reflected in the water" width="1920" height="1280" fetchpriority="high">
    </div>
    <div class="hero__shade" data-move></div>
    <canvas class="lights" id="lights" aria-hidden="true"></canvas>

    <div class="hero__open" data-move>
      <h1 class="hero__title" id="heroTitle">
        <span class="line"><span>Cologne,</span></span>
        <span class="line"><span>figured out.</span></span>
      </h1>
      <p class="hero__what">Expadu is the iPhone assistant for your life in Cologne. It knows your day, remembers what matters to you and gets things done, from trams to German paperwork.</p>
      <div class="hero__actions">
        <form class="askbar ring" id="heroAsk" autocomplete="off">
          <span class="orb orb--s" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 1.5c.6 5.6 4.9 9.9 10.5 10.5-5.6.6-9.9 4.9-10.5 10.5C11.4 16.9 7.1 12.6 1.5 12 7.1 11.4 11.4 7.1 12 1.5z"/></svg></span>
          <label class="sr-only" for="heroInput">Ask Composer a question</label>
          <input class="askbar__input" id="heroInput" type="text" maxlength="160" enterkeyhint="send" spellcheck="false" autocorrect="off" autocapitalize="off" placeholder="Plan my Saturday">
          <span class="askbar__text" aria-hidden="true"><span id="heroType">Plan my Saturday</span><i class="caret"></i></span>
          <button class="askbar__go" type="submit" aria-label="Ask Composer"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg></button>
        </form>
        <div class="hero__go">
          <a class="cta" href="#join">Join the beta</a>
          <a class="cta cta--ghost" href="expadu://today" data-open-app>Open the app</a>
        </div>
      </div>
    </div>

    <div class="flare" aria-hidden="true" data-move></div>

    <div class="hero__meet" id="composer" data-move>
      <h2 class="hero__meetTitle">Meet Composer.</h2>
      <p>Ask it anything about your life here. It starts from your own day: your paperwork, what’s on, the places you like.</p>
      <p class="hero__try">Type in the phone to try it. It plays back real answers Composer gave in our tests, with the steps it took and the time each one took.</p>
    </div>

    <ul class="asks" aria-label="Try it: real questions and screens from the app" data-move>
      <li><button type="button" class="ask" data-open="paper" style="--x:0%;--y:12%;--d:0s">What is my status in paperwork?</button></li>
      <li><button type="button" class="ask" data-open="walk" style="--x:8%;--y:40%;--d:-2.5s">A step-free park walk near me this afternoon</button></li>
      <li><button type="button" class="ask ask--open" data-open="events" style="--x:2%;--y:68%;--d:-4.5s">See tonight’s ideas</button></li>
    </ul>

    <!-- the phone: the real Composer screen, the column turning through today's posters -->
    <div class="phoneWrap" data-move>
      <div class="phoneStage">
        <button type="button" class="turn" id="turnPrev" aria-label="Turn the column back">‹</button>
        <div class="phoneBox" id="heroBox">
          <div class="phoneGlow" aria-hidden="true"></div>
          <div class="phone" id="phone" data-ui>
            <div class="frames" id="frames">
              <img class="frame is-on" src="/marketing/composer/app/h3-composer-plan.jpg" data-open="plan" width="860" height="1870" alt="Composer in the app: “What’s on your mind?” over the street wall, the advertising column turned to the Plan my Saturday poster">
              <img class="frame" src="/marketing/composer/app/h1-composer-paper.jpg" data-open="paper" width="860" height="1870" alt="The column turned to the Paperwork poster: EU Blue Card, next: prepare the evidence for your first Blue Card application">
              <img class="frame" src="/marketing/composer/app/h2-composer-events.jpg" data-open="events" width="860" height="1870" alt="The column turned to the Events poster: tomorrow, six events">
              <img class="frame" src="/marketing/composer/app/h5-composer-outdoors.jpg" data-open="walk" width="860" height="1870" alt="The column turned to the Outdoors poster: a little time outdoors, parks and walks near you">
            </div>
            <button type="button" class="phone__poster" id="posterHit" aria-label="Ask the poster in front"></button>
            <div class="answer" id="answer" hidden>
              <img id="answerImg" src="/marketing/composer/app/a1-paperwork-top.jpg" width="860" height="1870" alt="">
              <button type="button" class="answer__close" id="answerClose" aria-label="Back to the wall"></button>
            </div>
            <!-- Composer, live: a real field over the app's own bar, and recorded answers played back in the app's paper -->
            <div class="app" id="app">
              <div class="live" id="live" hidden>
                <img class="live__top" src="/marketing/composer/app/a2-walk.jpg" width="860" height="1870" alt="" aria-hidden="true">
                <div class="live__sheet"><div class="live__scroll" id="liveScroll" data-lenis-prevent aria-live="polite"></div></div>
                <button type="button" class="live__close" id="liveClose" aria-label="Back to the wall"></button>
              </div>
              <form class="bar" id="bar" autocomplete="off">
                <button type="button" class="bar__plus" id="barPlus" aria-label="Show questions to try"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>
                <label class="sr-only" for="barInput">Ask Composer</label>
                <input class="bar__input" id="barInput" type="text" maxlength="160" enterkeyhint="send" spellcheck="false" autocorrect="off" autocapitalize="off" placeholder="Ask, discover, or plan…">
                <button type="submit" class="bar__send" id="barSend" aria-label="Ask Composer"><svg class="bar__mic" viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/></svg><svg class="bar__arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V6M6 12l6-6 6 6"/></svg></button>
              </form>
            </div>
            <i class="sheen" aria-hidden="true"></i>
          </div>
        </div>
        <button type="button" class="turn" id="turnNext" aria-label="Turn the column on">›</button>
      </div>
      <p class="phone__hint" id="phoneHint" role="status">Type a question in the phone, or tap the poster.</p>
    </div>
  </div>
</section>

<!-- ============ 2 · the questions, running past ============ -->
<section class="band" aria-labelledby="bandTitle">
  <h2 class="sr-only" id="bandTitle">Things people ask Composer</h2>
  <div class="band__row">
    <ul class="band__track" id="bandTrack">
      <li>Plan my Saturday</li>
      <li>What does my Paperwork need?</li>
      <li>Somewhere quiet to work</li>
      <li>Is the cinema step-free?</li>
      <li>What’s on this weekend</li>
      <li>Show my plans please</li>
      <li>A little time outdoors</li>
      <li>Where am I right now?</li>
    </ul>
  </div>
</section>

<!-- ============ 3 · the agent at work: four real runs ============ -->
<section class="scene agent" id="agent" aria-labelledby="agentTitle">
  <div class="scene-stage">
    <div class="agent__aurora" aria-hidden="true"></div>
    <svg class="beams" id="beams" aria-hidden="true"><defs><linearGradient id="beamGrad" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="1440" y2="0"><stop offset="0" stop-color="#05badd"/><stop offset="0.5" stop-color="#ffe38a"/><stop offset="1" stop-color="#ff5a2a"/></linearGradient></defs></svg>

    <div class="agent__copy">
      <h2 class="agent__title" id="agentTitle">Watch it work</h2>
      <ol class="runs">
        <li class="run is-on" data-tool="paper">
          <h3 class="run__verb">It reads.</h3>
          <p class="run__ask"><span data-text="What is my status in paperwork?">What is my status in paperwork?</span></p>
          <ul class="run__steps">
            <li><i></i><span>Asks before it opens your record</span></li>
            <li><i></i><span>Looks at your Paperwork record</span></li>
            <li><i></i><span>Answers from your record: what’s due, and what isn’t done yet</span></li>
          </ul>
        </li>
        <li class="run" data-tool="places">
          <h3 class="run__verb">It finds.</h3>
          <p class="run__ask"><span data-text="A step-free park walk near me this afternoon">A step-free park walk near me this afternoon</span></p>
          <ul class="run__steps">
            <li><i></i><span>Looks at places near you</span></li>
            <li><i></i><span>Checks step-free access and opening hours</span></li>
            <li><i></i><span>Answers with real places, each on its own card</span></li>
          </ul>
        </li>
        <li class="run" data-tool="paper">
          <h3 class="run__verb">It asks.</h3>
          <p class="run__ask"><span data-text="I have permanent residency already">I have permanent residency already</span></p>
          <ul class="run__steps">
            <li><i></i><span>Proposes the change on a card: National D visa to Settlement permit</span></li>
            <li><i></i><span>Sends nothing to an authority</span></li>
            <li><i></i><span>Waits for your Apply</span></li>
          </ul>
        </li>
        <li class="run" data-tool="plans">
          <h3 class="run__verb">It acts.</h3>
          <p class="run__ask"><span data-text="Show my plans please">Show my plans please</span></p>
          <ul class="run__steps">
            <li><i></i><span>Looks at your plans</span></li>
            <li><i></i><span>Asks before it removes one</span></li>
            <li><i></i><span>Takes it off your day, with Undo on the card</span></li>
          </ul>
        </li>
      </ol>
    </div>

    <div class="agent__core" aria-hidden="true">
      <span class="orb" id="agentOrb"><svg viewBox="0 0 24 24"><path d="M12 1.5c.6 5.6 4.9 9.9 10.5 10.5-5.6.6-9.9 4.9-10.5 10.5C11.4 16.9 7.1 12.6 1.5 12 7.1 11.4 11.4 7.1 12 1.5z"/></svg></span>
      <span class="node" data-tool="paper" style="--nx:-185px;--ny:-90px;--c:#ff7a3d">Paperwork record</span>
      <span class="node" data-tool="places" style="--nx:-77px;--ny:-217px;--c:#19c2d8">Places</span>
      <span class="node" data-tool="events" style="--nx:77px;--ny:-217px;--c:#8f7bff">What’s on</span>
      <span class="node" data-tool="departures" style="--nx:185px;--ny:-90px;--c:#4aa8ff">Departures</span>
      <span class="node" data-tool="routes" style="--nx:185px;--ny:90px;--c:#37d39a">Routes</span>
      <span class="node" data-tool="notices" style="--nx:77px;--ny:217px;--c:#ff5a7a">KVB notices</span>
      <span class="node" data-tool="weather" style="--nx:-77px;--ny:217px;--c:#ffd24a">Weather</span>
      <span class="node" data-tool="plans" style="--nx:-185px;--ny:90px;--c:#ffb347">Your plans</span>
    </div>

    <div class="agent__phoneWrap">
      <div class="phoneBox" id="agentBox">
        <div class="phoneGlow" aria-hidden="true"></div>
        <div class="phone" data-ui>
          <img class="base" src="/marketing/composer/app/h1-composer-paper.jpg" width="860" height="1870" loading="lazy" alt="Composer in the app, waiting for a question">
          <img class="shot" src="/marketing/composer/app/a1-paperwork-top.jpg" width="860" height="1870" loading="lazy" alt="Composer’s answer from the Paperwork record: the visa runs until 29 Oct 2026, so the Blue Card application is due by then">
          <img class="shot" src="/marketing/composer/app/a2-walk.jpg" width="860" height="1870" loading="lazy" alt="Composer’s answer with step-free parks and viewpoints nearby, each on a card">
          <img class="shot" src="/marketing/composer/app/a6-apply.jpg" width="860" height="1870" loading="lazy" alt="Composer proposes a change on a card: National D visa to Settlement permit, with an Apply button">
          <img class="shot" src="/marketing/composer/app/n-plans-1.jpg" width="860" height="1870" loading="lazy" alt="Composer’s plan cards: each says what changed, Added or Removed, with Undo on the ones it took off your day">
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============ 4 · one evening in Cologne, minute by minute ============ -->
<section class="scene day" id="day" aria-labelledby="dayTitle">
  <div class="scene-stage">
    <div class="day__photos" aria-hidden="true">
      <div class="day__photo is-on" data-move><img src="/marketing/composer/koln-rheinauhafen-mit-kolner-dom-blick-bei.jpg" alt="" width="1920" height="1281" loading="lazy" style="object-position: 50% 30%"></div>
      <div class="day__photo" data-move><img src="/marketing/composer/kolner-dom-blaue-stunde.jpg" alt="" width="1920" height="1281" loading="lazy"></div>
      <div class="day__photo" data-move><img src="/marketing/composer/raddampfer-goethe-bei-nacht001.jpg" alt="" width="1920" height="1277" loading="lazy"></div>
      <div class="day__photo" data-move><img src="/marketing/composer/cologne-at-night.jpg" alt="" width="1920" height="1281" loading="lazy" style="object-position: 40% 100%"></div>
    </div>
    <div class="day__shade" aria-hidden="true"></div>

    <div class="day__copy">
      <h2 class="day__title" id="dayTitle">One evening in Cologne</h2>
      <div class="clock" aria-hidden="true"><span class="clock__d" data-d="0"><i data-n="0"></i><i data-n="1"></i><i data-n="2"></i></span><span class="clock__d" data-d="1"><i data-n="0"></i><i data-n="1"></i><i data-n="2"></i><i data-n="3"></i><i data-n="4"></i><i data-n="5"></i><i data-n="6"></i><i data-n="7"></i><i data-n="8"></i><i data-n="9"></i></span><span class="clock__c" data-n=":"></span><span class="clock__d" data-d="2"><i data-n="0"></i><i data-n="1"></i><i data-n="2"></i><i data-n="3"></i><i data-n="4"></i><i data-n="5"></i></span><span class="clock__d" data-d="3"><i data-n="0"></i><i data-n="1"></i><i data-n="2"></i><i data-n="3"></i><i data-n="4"></i><i data-n="5"></i><i data-n="6"></i><i data-n="7"></i><i data-n="8"></i><i data-n="9"></i></span></div>
      <ol class="beats">
        <li class="beat is-on"><time>18:19</time><h3>It already knows tomorrow.</h3><p>Today says what needs you first, and what’s coming: most shops are closed tomorrow. Then ideas for the evening, picked for you.</p></li>
        <li class="beat"><time>18:22</time><h3>It knows the city right now.</h3><p>Every line at your stop in its own KVB colour, with live times: tonight, line 1 to Bensberg runs 8 minutes late.</p></li>
        <li class="beat"><time>18:26</time><h3>Your paperwork, in order.</h3><p>Your answers decide your steps and documents: the visa you hold, the Blue Card you want next, and what isn’t done yet.</p></li>
        <li class="beat"><time>18:33</time><h3>It learns what you like, in the open.</h3><p>It shows what it keeps and what it never uses, and asks again when that changes. Turning it off erases it.</p></li>
      </ol>
    </div>

    <div class="day__phoneWrap">
      <div class="phoneBox" id="dayBox">
        <div class="phoneGlow" aria-hidden="true"></div>
        <div class="phone phone--day" data-ui>
          <img class="scr is-on" src="/marketing/composer/app/n-today-top.jpg" width="860" height="1870" loading="lazy" alt="Today at 18:19: Guten Abend, your Paperwork needs attention, most shops are closed tomorrow, and ideas for this evening">
          <img class="scr" src="/marketing/composer/app/n-travel.jpg" width="860" height="1870" loading="lazy" alt="Travel at Neumarkt with live times: every line in its colour, line 1 to Bensberg 8 minutes late">
          <img class="scr" src="/marketing/composer/app/n-record.jpg" width="860" height="1870" loading="lazy" alt="Your situation in Paperwork: a National D visa, next an EU Blue Card, address registration and health insurance not done yet">
          <img class="scr" src="/marketing/composer/app/n-knows.jpg" width="860" height="1870" loading="lazy" alt="What Expadu knows: what it keeps, what it never uses, kept for 90 days, and the switch to turn it on again">
        </div>
      </div>
    </div>

    <ol class="rail" aria-hidden="true"><li class="is-on">18:19</li><li>18:22</li><li>18:26</li><li>18:33</li></ol>
  </div>
</section>

<!-- ============ 5 · the city's own tools, as a dolly shot ============ -->
<section class="scene tools" id="tools" aria-labelledby="toolsTitle">
  <div class="scene-stage">
    <div class="tools__track" data-move>
      <div class="tools__intro">
        <h2 id="toolsTitle">The city’s own tools.</h2>
        <p>One assistant does the asking. Underneath, Composer works with Cologne’s transport data, what’s on in the city and the official pages.</p>
      </div>
      <article class="tool" data-tone="blue">
        <video class="tool__film" src="/marketing/composer/kvb-testfahrt-mit-90-meter-langen-stadtbahnen.webm" poster="/marketing/composer/kvb-testfahrt-mit-90-meter-langen-stadtbahnen-poster.jpg" muted loop playsinline autoplay preload="metadata" aria-hidden="true"></video>
        <div class="tool__copy"><h3>Every line at your stop.</h3><p>The stop closest to you, each line in its KVB colour, and the stops of any line one tap away.</p></div>
        <div class="tool__shot" data-ui><img src="/marketing/composer/app/n-line-sheet.jpg" width="860" height="1870" loading="lazy" alt="Line 16 to Bad Godesberg in the app: now and in 10 minutes, and its stops"></div>
      </article>
      <article class="tool" data-tone="rust">
        <div class="tool__copy"><h3>German paperwork, in the right order.</h3><p>Your own record: the visa you hold, the Blue Card you want next, registering your address and health insurance. Change an answer and your steps follow. Nothing is sent to any office.</p></div>
        <div class="tool__shot" data-ui><img src="/marketing/composer/app/n-record-end.jpg" width="860" height="1870" loading="lazy" alt="Your situation in Paperwork: your visa, the EU Blue Card you want next, address registration and health insurance not yet, and your record: stop processing, download or delete"></div>
      </article>
      <article class="tool" data-tone="violet">
        <div class="tool__copy"><h3>Your day, with room for more.</h3><p>Ideas ranked by what you open, save and skip, what’s open near you right now, and one tap to plan the rest.</p></div>
        <div class="tool__shot" data-ui><img src="/marketing/composer/app/n-today-ideas.jpg" width="860" height="1870" loading="lazy" alt="Your day in Today: now 18:35, a drugstore and a café open nearby, and Plan the rest"></div>
      </article>
      <article class="tool" data-tone="yellow">
        <div class="tool__copy"><h3>Everything you asked, kept.</h3><p>Your plans, what you saved and every conversation, one swipe from Composer.</p></div>
        <div class="tool__shot" data-ui><img src="/marketing/composer/app/n-drawer.jpg" width="860" height="1870" loading="lazy" alt="Composer’s drawer in the app: My Plans, Saved and recent conversations"></div>
      </article>
    </div>
  </div>
</section>

<!-- ============ 6 · trust ============ -->
<section class="trust" id="trust" aria-labelledby="trustTitle">
  <div class="trust__inner">
    <div class="trust__copy">
      <h2 id="trustTitle" data-split>Your assistant. Your rules.</h2>
      <ul class="promises">
        <li data-reveal><b>Personalisation is one switch.</b> It learns from what you open, save and skip, and from what you tell Composer. Turn it off and what it learned is erased.</li>
        <li data-reveal><b>Only you see it.</b> “What Expadu knows” shows all of it, and you can change any of it.</li>
        <li data-reveal><b>It asks before it changes anything.</b> Changes to your record always wait for your yes, and nothing is sent to an authority.</li>
        <li data-reveal><b>Some things it never learns.</b> Your health, religion or beliefs, sexuality, politics or a union, or exactly where you are.</li>
      </ul>
    </div>
    <div class="trust__shot" data-reveal>
      <div class="phoneBox">
        <div class="phoneGlow" aria-hidden="true"></div>
        <div class="phone phone--still" data-ui><img src="/marketing/composer/app/a9-asks.jpg" width="860" height="1870" loading="lazy" alt="Composer in the app asking: let Composer read and change your Paperwork record for this message? Allow, or Not now"></div>
      </div>
    </div>
  </div>
</section>

<!-- ============ 7 · questions ============ -->
<section class="faq" id="faq" aria-labelledby="faqTitle">
  <div class="faq__inner">
    <h2 id="faqTitle" data-split>Questions</h2>
    <div class="qs">
      @foreach ($faqs as $i => $faq)
        <div class="q{{ $loop->first ? ' is-open' : '' }}"><h3><button type="button" aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="qa{{ $i }}">{{ $faq['q'] }}</button></h3><div class="q__a" id="qa{{ $i }}"><div><p>{{ $faq['a'] }}</p></div></div></div>
      @endforeach
    </div>
  </div>
</section>

<!-- ============ 8 · closing shot ============ -->
<section class="scene finale" id="join" aria-labelledby="joinTitle">
  <div class="scene-stage">
    <div class="finale__photo" data-move><img src="/marketing/composer/cologneskylineatnight.jpg" alt="Cologne at night across the Rhine, the cathedral and Groß St. Martin lit" width="1920" height="1280" loading="lazy"></div>
    <div class="finale__shade" aria-hidden="true"></div>
    <div class="finale__copy" data-move>
      <h2 class="finale__title" id="joinTitle">Tomorrow, figured out.</h2>
      <p>Join the beta. One email to confirm, then your TestFlight invite when it opens. No newsletter.</p>
      <form class="join ring" id="joinForm" method="POST" action="{{ route('waitlist.store') }}">
        @csrf
        <input type="hidden" name="source" value="composer">
        <input type="hidden" name="city" value="Cologne">
        @include('marketing.partials.waitlist-guard')
        <span class="orb orb--s" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 1.5c.6 5.6 4.9 9.9 10.5 10.5-5.6.6-9.9 4.9-10.5 10.5C11.4 16.9 7.1 12.6 1.5 12 7.1 11.4 11.4 7.1 12 1.5z"/></svg></span>
        <label class="sr-only" for="joinEmail">Your email</label>
        <input id="joinEmail" type="email" name="email" required maxlength="255" placeholder="you@mail.com" autocomplete="email">
        <button class="cta" type="submit">Join the beta</button>
      </form>
      <p class="join__sent" id="joinSent" role="status" aria-live="polite"></p>
      <div class="join__note">@include('marketing.partials.waitlist-note')</div>
    </div>
  </div>
</section>

</main>

<footer class="foot">
  <div class="foot__row">
    <a class="nav__mark" href="#top">
      <svg viewBox="13 22 74 60" aria-hidden="true"><circle cx="22.95" cy="52.05" r="6" fill="#05badd"/><rect x="32.45" y="26.05" width="13" height="52" rx="6" fill="#f6f1e7"/><rect x="48.45" y="26.05" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-7 48 32)"/><rect x="48.45" y="45.55" width="25" height="13" rx="6" fill="#ff3902" transform="rotate(-4 48 52)"/><rect x="48.45" y="65.05" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-2 48 71)"/></svg>
      Expadu
    </a>
    <p>Your assistant for life in Cologne · <a href="mailto:hello@expadu.com">hello@expadu.com</a></p>
    <p class="foot__links"><a href="{{ route('tools.index') }}">Free tools</a> · <a href="{{ route('blog.index') }}">Guides</a> · <a href="{{ route('impressum') }}">Impressum</a> · <a href="{{ route('datenschutz') }}">Datenschutz</a></p>
  </div>
  <p class="foot__credits">The phone screens are the Expadu app, captured from the current build with a demo account. Composer is an AI assistant. Photographs and film via Wikimedia Commons and Openverse: Cologne at night by Andreas Tille; the cathedral at blue hour by Leon Wilhelm Photography; the east–west line film by Raimond Spekking (all CC BY-SA 4.0); the old town at night by Rolf Heinrich (CC BY 3.0); the Rheinauhafen by Klaus Mokosch (CC BY 2.0); Cologne at night by binnyva (CC BY-SA 2.0).</p>
</footer>

<div class="toast" id="toast" role="status" hidden><span id="toastText"></span><a href="#join">Join the beta</a></div>

{{-- After the module above has put gsap, ScrollTrigger and Lenis on the page: module and defer
     scripts run in the order they appear, once the page has been read. --}}
@foreach (['runs', 'stage', 'main'] as $script)
<script defer src="{{ asset('marketing/composer/js/'.$script.'.js') }}?v={{ @filemtime(public_path('marketing/composer/js/'.$script.'.js')) }}"></script>
@endforeach
</body>
</html>
