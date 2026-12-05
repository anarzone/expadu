// Expadu · the cinematic page. Without this file (or with reduced motion) every section shows its
// finished composition; with it, the city's lights gather into Composer, the agent works through
// four real runs, and one evening plays out on scroll. Every phone shows a real screen from the app.
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
const fine = matchMedia('(hover: hover) and (pointer: fine)').matches;
const store = { get(k) { try { return localStorage.getItem(k); } catch { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch {} } };
// the motion the owner picked in review ("Glide"): smooth wheel, scrubbed scenes, a full-length opening
const M = { lerp: 0.085, scrub: 0.9, intro: 1 };
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
const root = document.documentElement;

// ---------- sizes that follow the window: the phones, the agent's constellation ----------
function fit() {
  const w = innerWidth, h = innerHeight;
  // on a phone the hero phone grows while you ask it something, so its answer can be read
  const asking = root.classList.contains('is-asking');
  const ps = w < 768 ? (asking ? Math.min((w - 28) / 390, (h - 170) / 848) : Math.min((w - 130) / 390, (h * 0.56) / 848)) : Math.min(0.9, (h - 210) / 848);
  root.style.setProperty('--ps', Math.max(0.4, ps).toFixed(3));
  root.style.setProperty('--cs', clamp(Math.min((w - 760) / 640, (h - 150) / 620), 0.6, 1).toFixed(3));
  // on a phone the agent's and the evening's phones take the room their words leave, whole, never cut off
  const room = (sel, used) => { const el = document.querySelector(sel); return el ? (h - used - el.offsetHeight) / 848 : ps; };
  if (w < 768) {
    root.style.setProperty('--psm', clamp(room('.agent__copy', 76 + 30), 0.2, ps).toFixed(3));
    root.style.setProperty('--psd', clamp(room('.day__copy', 76 + 64 + 18), 0.2, ps).toFixed(3));
  } else { root.style.removeProperty('--psm'); root.style.removeProperty('--psd'); }
}
fit();
addEventListener('resize', fit);
(document.fonts ? document.fonts.ready : Promise.resolve()).then(fit);

// ---------- every phone is lit by its own screen ----------
$$('.phoneBox').forEach((box) => {
  const glow = $('.phoneGlow', box);
  $$('.phone .frame, .phone > img', box).forEach((img, i) => {
    const g = document.createElement('img');
    g.src = img.getAttribute('src'); g.alt = ''; g.className = 'g'; g.decoding = 'async'; g.loading = 'lazy';
    if (img.classList.contains('is-on') || img.classList.contains('base') || (i === 0 && !img.classList.contains('shot'))) g.classList.add(img.classList.contains('base') ? 'is-base' : 'is-on');
    glow.append(g);
  });
});

// ---------- Composer: the real column, turning through today's posters ----------
const frames = $$('.frame');
const heroGlows = $$('#heroBox .phoneGlow .g');
const answer = $('#answer'), answerImg = $('#answerImg'), hint = $('#phoneHint');
const REAL = {
  paper: { src: '/marketing/composer/app/a1-paperwork-top.jpg', frame: 1, alt: 'Composer’s real answer to “What is my status in paperwork?”: the visa runs until 29 Oct 2026, so the Blue Card application is due by then; it asks before it changes the record', note: 'Composer’s real answer, from the demo account’s own record.' },
  walk: { src: '/marketing/composer/app/a2-walk.jpg', frame: 3, alt: 'Composer’s real answer to “A step-free park walk near me this afternoon”: step-free parks and viewpoints nearby, with what it looked at', note: 'A real answer: places it checked, and what it looked at.' },
  plans: { src: '/marketing/composer/app/n-plans-1.jpg', frame: null, alt: 'Composer’s plan cards: each says what changed, Added or Removed, with Undo on the ones it took off your day', note: 'A real run: each change on its own card, with Undo.' },
  events: { src: '/marketing/composer/app/n-today-top.jpg', frame: 2, alt: 'Today in the app: what needs you, and ideas for this evening', note: 'This is Today: ideas for this evening, picked for you.' },
};
let fi = 0, opened = false, auto = 0, hovering = false;
const show = (i) => {
  fi = (i + frames.length) % frames.length;
  frames.forEach((f, k) => f.classList.toggle('is-on', k === fi));
  heroGlows.forEach((g, k) => g.classList.toggle('is-on', k === fi));
};
const say = (t) => { hint.textContent = t; };
function startAuto() {
  if (reduce || auto) return;
  auto = setInterval(() => { if (!opened && !hovering && !document.hidden) show(fi + 1); }, 3400);
}
function open(key, at = '50% 45%') {
  const real = REAL[key];
  if (!real) { if (key === 'plan') ask('Plan my Saturday'); return; }
  closeLive(true);
  opened = true;
  if (real.frame != null && frames[real.frame]) show(real.frame);
  answerImg.src = real.src; answerImg.alt = real.alt;
  answer.hidden = false;
  if (window.gsap && !reduce) gsap.fromTo(answer, { clipPath: `circle(0% at ${at})` }, { clipPath: `circle(150% at ${at})`, duration: 0.8, ease: 'power3.inOut' });
  else answer.style.clipPath = 'none';
  say(real.note + ' Tap ✕ to go back.');
  setBar();
}
function close() {
  if (!opened) return;
  const done = () => { answer.hidden = true; opened = false; say(HINT); setBar(); };
  if (window.gsap && !reduce) gsap.to(answer, { clipPath: 'circle(0% at 92% 9%)', duration: 0.55, ease: 'power3.inOut', onComplete: done });
  else done();
}
$('#turnNext').addEventListener('click', () => { close(); show(fi + 1); });
$('#turnPrev').addEventListener('click', () => { close(); show(fi - 1); });
$('#answerClose').addEventListener('click', close);
addEventListener('keydown', (e) => { if (e.key === 'Escape') { close(); closeLive(); } });
const phone = $('#phone');
phone.addEventListener('pointerenter', () => { hovering = true; });
phone.addEventListener('pointerleave', () => { hovering = false; });
(() => {
  const hit = $('#posterHit'); let d = null;
  hit.addEventListener('pointerdown', (e) => { d = { x: e.clientX, y: e.clientY }; hit.setPointerCapture(e.pointerId); });
  hit.addEventListener('pointerup', (e) => {
    if (!d) return;
    const dx = e.clientX - d.x; d = null;
    if (Math.abs(dx) > 28) { show(fi + (dx < 0 ? 1 : -1)); return; }
    const r = phone.getBoundingClientRect();
    open(frames[fi].dataset.open, `${((e.clientX - r.left) / r.width * 100).toFixed(1)}% ${((e.clientY - r.top) / r.height * 100).toFixed(1)}%`);
  });
  hit.addEventListener('pointercancel', () => { d = null; });
  hit.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); show(fi + 1); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); show(fi - 1); }
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(frames[fi].dataset.open); }
  });
})();
$$('.ask').forEach((b) => b.addEventListener('click', () => {
  if (opened) { answer.hidden = true; opened = false; }
  open(b.dataset.open, '100% 40%');
}));
// back to the wall from anything open: a real screen or a played-back answer
function toWall() { if (opened) { answer.hidden = true; opened = false; } closeLive(true); }

// ---------- Composer, live in the phone. A static page can't reach Composer, so typing a question
// plays back a real recorded run for it: its real steps (the tools it called, with what), its real
// timing and its exact answer, stamped with who asked and when. Questions without a recording say so.
const RUNS = window.RUNS || [];
const HINT = fine ? 'Type a question in the phone, or tap the poster.' : 'Tap the bar in the phone to ask, or tap the poster.';
const live = $('#live'), scroller = $('#liveScroll'), bar = $('#bar'), barInput = $('#barInput');
const tidy = (s) => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ß/g, 'ss').replace(/[’'`´]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
const recorded = new Map(RUNS.map((r) => [tidy(r.q), r]));
const SUGGEST = RUNS.filter((r) => r.suggest);
// these questions have real app screens instead (the bubbles beside the phone)
const SCREENS = { [tidy('What is my status in paperwork?')]: 'paper', [tidy('A step-free park walk near me this afternoon')]: 'walk', [tidy('A step-free park walk near me')]: 'walk', [tidy('Show my plans please')]: 'plans', [tidy('Show my plans')]: 'plans' };
const STOP = new Set('the and for you your what whats where how can are near some something any this that with please there here want need get find show tell give about from have has into just like town city cologne koln today now place places good best nice time day open around'.split(' '));
const stem = (w) => w.replace(/(ing|es|s)$/, '');
const words = (s) => tidy(s).split(' ').filter((w) => w.length > 2 && !STOP.has(w)).map(stem);
function closest(q) {
  const mine = new Set(words(q)); if (!mine.size) return [];
  return RUNS.map((r) => ({ r, n: words(r.q).filter((w) => mine.has(w)).length }))
    .filter((x) => x.n > 0).sort((a, b) => b.n - a.n || b.r.suggest - a.r.suggest).slice(0, 4).map((x) => x.r);
}
// the app's own words while it works (Composer.swift ComposerProgress) and after (Ask::lookedAt)
const WORKING = { search_places: 'Looking at places…', find_place: 'Looking at places…', search_events: 'Looking at what’s on…', plan_trip: 'Looking at the trip planner…', plan_day: 'Looking at the trip planner…', my_day: 'Looking at your plans…', where_am_i: 'Looking at where you are…', paperwork: 'Looking at your Paperwork…', my_taste: 'Looking at what you like…' };
const LOOKED = (r) => {
  const evening = Number(r.now.slice(11, 13)) >= 17;
  const w = { listings: evening ? 'tonight’s listings' : 'today’s listings', places: 'places', weather: 'the weather', location: 'your nearest stop and Veedel', departures: 'departures', trip: 'the trip planner', planner: 'the day planner', notices: 'KVB notices', guidance: 'reviewed paperwork guides', my_places: 'your saved places’ names', my_saved: 'what you saved', taste: 'what you like', plans: 'your plans', paperwork_record: 'your Paperwork record' };
  const list = [...new Set(r.looked.map((k) => w[k]).filter(Boolean))];
  return list.length ? list.length === 1 ? list[0] : `${list.slice(0, -1).join(', ')} and ${list.at(-1)}` : '';
};
// each step of the run, in plain words; the tool's own name and arguments sit under it
const DID = { search_places: 'Searched places', find_place: 'Found the place', search_events: 'Searched the listings', weather: 'Checked the weather', plan_day: 'Planned the day', plan_trip: 'Planned the trip', where_am_i: 'Checked where you are', add_to_day: 'Added it to your day', change_paperwork_fact: 'Proposed a change to your Paperwork record', open_in_app: 'Showed where to do it in the app', add_my_place: 'Saved one of your places', my_day: 'Read your plans', paperwork: 'Read your Paperwork record', my_taste: 'Read what you like', my_places: 'Read your places', suggest_for_day: 'Found ideas for your day', swap_in_day: 'Swapped a stop in your day', place_feedback: 'Noted what you think of a place', set_travel_prefs: 'Changed how you travel', set_notifications: 'Changed your notifications', add_appointment: 'Added an appointment', mark_done: 'Ticked it off', remove_my_place: 'Removed one of your places', set_my_place: 'Changed one of your places', update_profile: 'Changed your profile', set_needs: 'Noted what you need', laptop_answer: 'Noted what the place is like for work', save_event: 'Saved the event', remind_me: 'Set a reminder', save_stop: 'Saved the stop', mute_alerts: 'Muted the alerts', dismiss_alert: 'Cleared the alert', way_reminder: 'Set a reminder to leave', remove_way: 'Took the planned way out', set_place_times: 'Set the place’s times', plan_trip_for_later: 'Planned the trip for later', remove_from_day: 'Took it off your day' };
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const dayOf = (iso) => { const [y, m, d] = iso.slice(0, 10).split('-').map(Number); return `${DAYS[new Date(Date.UTC(y, m - 1, d)).getUTCDay()]} ${d} ${MONTHS[m - 1]}`; };
const argWords = (a) => Object.entries(a || {}).map(([k, v]) => {
  const key = k.replace(/_/g, ' ');
  if (v === true) return key;
  if (v === false || v == null || v === '') return '';
  if (Array.isArray(v)) return v.join(', ').replace(/_/g, ' ');
  if (typeof v === 'number') return `${key} ${v}`;
  if (typeof v === 'string') return /^\d{4}-\d\d-\d\d$/.test(v) ? dayOf(v) : v.replace(/_/g, ' ');
  return '';
}).filter(Boolean).join(' · ');
const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
const secs = (ms) => `${(ms / 1000).toFixed(1)} s`;
const wait = (ms) => new Promise((res) => setTimeout(res, reduce ? 0 : ms));
let run = 0;

function setBar() {
  barInput.placeholder = (opened || !live.hidden) ? 'Ask or add a detail…' : 'Ask, discover, or plan…';
  bar.classList.toggle('has-text', !!barInput.value.trim());
}
function openLive() {
  if (opened) { answer.hidden = true; opened = false; }
  if (live.hidden) {
    live.hidden = false; opened = true;
    root.classList.add('is-asking'); fit();
    if (window.gsap && !reduce) gsap.fromTo(live, { clipPath: 'inset(100% 0 0 0 round 27px)' }, { clipPath: 'inset(0% 0 0 0 round 0px)', duration: 0.55, ease: 'power3.out' });
  }
  setBar();
}
function closeLive(now) {
  if (live.hidden) return;
  run++;
  const done = () => { live.hidden = true; opened = false; scroller.innerHTML = ''; setBar(); say(HINT); root.classList.remove('is-asking'); fit(); };
  if (now || !window.gsap || reduce) { window.gsap?.killTweensOf(live); done(); return; }
  gsap.to(live, { clipPath: 'inset(100% 0 0 0 round 27px)', duration: 0.42, ease: 'power3.in', onComplete: done });
}
$('#liveClose').addEventListener('click', () => closeLive());
const tryList = (title, list) => `<div class="live__try"><p class="live__tryTitle">${title}</p><div class="live__tryList">${list.map((r) => `<button type="button" data-q="${esc(r.q)}">${esc(r.q)}</button>`).join('')}</div></div>`;
scroller.addEventListener('click', (e) => { const b = e.target.closest('button[data-q]'); if (b) ask(b.dataset.q); });

function showTry() {
  openLive(); run++;
  scroller.innerHTML = `<h3 class="live__q">What’s on your mind?</h3><p class="live__intro">Pick a question or type your own. This page plays back answers Composer really gave in our tests, with the steps it took and the time each one took.</p>${tryList('Questions with a recorded answer', SUGGEST)}`;
  scroller.scrollTop = 0;
  say('Pick a question, or type one in the bar.');
}

function cards(r) {
  const out = [];
  if (r.slots.length) {
    r.slots.forEach((s, i) => {
      if (i && s.travel) out.push(`<p class="lcard__gap">${s.travel} min on the way</p>`);
      const kind = (s.category || '').replace(/_/g, ' ');
      out.push(`<div class="lcard"><p class="lcard__kind lcard__time">${esc(s.start)}–${esc(s.end)}</p><p class="lcard__name">${esc(s.name)}</p><p class="lcard__meta">${esc([kind && kind[0].toUpperCase() + kind.slice(1), s.veedel].filter(Boolean).join(' · '))}${s.outdoor ? ' · Outdoors' : ''}</p></div>`);
    });
    return { list: true, html: out.join('') };
  }
  if (r.trip) {
    const [route, line] = r.trip;
    return { list: true, html: `<div class="lcard"><p class="lcard__kind">Trip</p><p class="lcard__name">${line ? `<span class="lcard__line">${esc(line)}</span>` : ''}${esc(route)}</p></div>` };
  }
  r.places.forEach((n) => out.push(`<div class="lcard"><p class="lcard__kind">Place</p><p class="lcard__name">${esc(n)}</p></div>`));
  r.events.forEach((n) => out.push(`<div class="lcard"><p class="lcard__kind">Listing</p><p class="lcard__name">${esc(n)}</p></div>`));
  return { list: false, html: out.join('') };
}

async function ask(q) {
  q = String(q || '').trim(); if (!q) { showTry(); return; }
  const screen = SCREENS[tidy(q)];
  if (screen) { barInput.value = ''; closeLive(true); open(screen, '50% 92%'); return; }
  const me = ++run, r = recorded.get(tidy(q));
  openLive();
  barInput.value = ''; setBar();
  scroller.innerHTML = `<h3 class="live__q">${esc(r ? r.q : q)}</h3>`;
  scroller.scrollTop = 0;
  if (!r) {
    const near = closest(q);
    const more = [...near, ...SUGGEST.filter((x) => !near.includes(x))].slice(0, 5);
    scroller.insertAdjacentHTML('beforeend', `<p class="live__text">This page can only play back answers Composer gave in our tests, and there isn’t one for that question. In the app, Composer answers it live, from your own day.</p>${tryList(near.length ? 'Recorded questions close to yours' : 'Questions with a recorded answer', more)}`);
    say('No recorded answer for that one. Try a recorded question.');
    return;
  }
  say('Playing back a recorded run: the real steps and the real answer.');
  scroller.insertAdjacentHTML('beforeend', `<p class="live__now"><span class="orb" aria-hidden="true"></span><span class="nowText">Reading your request…</span></p><ol class="live__steps"></ol>`);
  const now = $('.nowText', scroller), list = $('.live__steps', scroller);
  const thinks = r.steps.filter((s) => s.k === 'think').length;
  let seenTool = false, nThink = 0, wrote = false;
  for (const s of r.steps) {
    if (s.k === 'rest') continue;
    let label = '', detail = '';
    if (s.k === 'tool') {
      seenTool = true;
      if (WORKING[s.tool]) now.textContent = WORKING[s.tool];
      label = DID[s.tool] || s.tool.replace(/_/g, ' ');
      detail = `${s.tool}${argWords(s.args) ? ' · ' + argWords(s.args) : ''}`;
    } else {
      nThink++;
      const last = nThink === thinks;
      if (nThink === 1 && !last) label = 'Read your request';
      else if (!wrote && (last || seenTool)) { label = nThink === 1 ? 'Read your request and answered' : 'Wrote the answer'; wrote = true; now.textContent = 'Putting it together…'; }
      else if (wrote) label = 'Checked the answer';
      else label = 'Chose the next step';
    }
    await wait(Math.min(1700, Math.max(240, s.ms)));
    if (me !== run) return;
    list.insertAdjacentHTML('beforeend', `<li class="${s.k === 'tool' ? 'is-tool' : ''}"><span><b>${esc(label)}</b>${detail ? `<span class="args">${esc(detail)}</span>` : ''}</span><span class="ms">${secs(s.ms)}</span></li>`);
  }
  $('.live__now', scroller).remove();
  const text = document.createElement('p'); text.className = 'live__text';
  text.innerHTML = r.text.split(/(\s+)/).map((w) => (/\s/.test(w) ? w : `<span class="w">${esc(w)}</span>`)).join('');
  scroller.append(text);
  for (const w of $$('.w', text)) { w.classList.add('is-in'); await wait(34); if (me !== run) return; }
  const c = cards(r);
  if (c.html) {
    const box = document.createElement('div'); box.className = 'live__cards' + (c.list ? ' is-list' : ''); box.setAttribute('data-lenis-prevent', ''); box.innerHTML = c.html;
    scroller.append(box);
    for (const el of $$('.lcard', box)) { await wait(90); if (me !== run) return; el.classList.add('is-in'); }
  }
  const looked = LOOKED(r);
  const veedel = r.veedel ? ` in ${r.veedel}` : '';
  scroller.insertAdjacentHTML('beforeend', `${looked ? `<p class="live__foot">Composer looked at ${esc(looked)}.</p>` : ''}<p class="live__stamp">Played back from a Composer test run, asked as ${esc(r.who)}${esc(veedel)} on ${dayOf(r.now)} at ${r.now.slice(11, 16)}${r.weather ? `, ${esc(r.weather)} weather` : ''}. The real answer took ${secs(r.ms)}; long steps play faster here.</p>${tryList('Ask another', [0, 1, 2, 3].map((i) => recorded.get(tidy(POOL[(poolAt + i) % POOL.length]))).filter((x) => x && x.q !== r.q).slice(0, 3))}`);
  say('A real recorded answer. Ask another, or tap ✕ to go back.');
}

// ---------- whatever you type, Composer types one of its recorded questions or commands for you:
// each key brings the next letters, a pause lets it finish the sentence, and each time it's a
// different one, so every question asked here has a real answer to play back ----------
const POOL = (() => {
  const runs = RUNS.filter((x) => x.steps.some((s) => s.k === 'tool'));
  for (let i = runs.length - 1; i > 0; i--) { const k = (Math.random() * (i + 1)) | 0; [runs[i], runs[k]] = [runs[k], runs[i]]; }
  return runs.map((x) => x.q);
})();
let poolAt = 0;
const nextQuestion = () => { const q = POOL[poolAt % POOL.length]; poolAt++; return q; };
function finishFor(input, changed) {
  let q = null, n = 0, idle = 0, auto = 0;
  const stop = () => { clearTimeout(idle); clearInterval(auto); };
  const set = (k) => {
    n = Math.max(0, Math.min(q.length, k));
    input.value = q.slice(0, n);
    try { input.setSelectionRange(n, n); } catch {}
    input.closest('form').classList.toggle('is-ready', n === q.length);
    changed();
  };
  const step = (by = 2) => { let k = n + Math.max(2, by); while (k < q.length && q[k - 1] === ' ') k++; set(k); };
  const later = () => {
    stop();
    if (n >= q.length) return;
    idle = setTimeout(() => {
      auto = setInterval(() => { if (n >= q.length) { stop(); return; } set(n + 1); }, reduce ? 0 : 28);
    }, 650);
  };
  const begin = () => {
    const all = input.value && input.selectionStart === 0 && input.selectionEnd === input.value.length;
    if (!q || !input.value || all) { q = nextQuestion(); n = 0; say('Composer is finishing the question for you. Press Return to see its recorded answer.'); }
  };
  input.addEventListener('beforeinput', (e) => {
    const t = e.inputType || '';
    if (!t.startsWith('insert') || t === 'insertLineBreak') return;
    e.preventDefault();
    begin();
    if (t === 'insertFromPaste' || t === 'insertFromDrop') set(q.length); else step((e.data || '').length);
    later();
  });
  // for keyboards whose typing can't be stopped first (some phone keyboards compose words)
  input.addEventListener('input', () => {
    const v = input.value;
    if (!v) { stop(); q = null; n = 0; input.closest('form').classList.remove('is-ready'); changed(); return; }
    if (q && v === q.slice(0, v.length)) { n = v.length; input.closest('form').classList.toggle('is-ready', n === q.length); later(); changed(); return; }
    begin(); step(); later();
  });
  input.addEventListener('blur', () => clearTimeout(idle));
  input.closest('form').addEventListener('submit', () => { stop(); q = null; n = 0; input.closest('form').classList.remove('is-ready'); });
}

// the bar in the phone is a real field
bar.addEventListener('submit', (e) => { e.preventDefault(); const q = barInput.value.trim(); if (q) { barInput.blur(); ask(q); } else showTry(); });
barInput.addEventListener('input', setBar);
finishFor(barInput, setBar);
barInput.addEventListener('focus', () => { if (live.hidden && !opened) showTry(); });
$('#barPlus').addEventListener('click', showTry);

// the hero's ask bar: it types recorded questions until you type your own
const heroAsks = ['Plan my Saturday', 'How do I get to Neumarkt?', 'I have permanent residency already', 'Was kann man heute Abend in Ehrenfeld machen?'];
let heroAsk = 0;
const heroForm = $('#heroAsk'), heroInput = $('#heroInput');
const heroChanged = () => heroForm.classList.toggle('has-text', !!heroInput.value);
heroInput.addEventListener('input', heroChanged);
finishFor(heroInput, heroChanged);
heroInput.addEventListener('focus', () => { heroInput.placeholder = heroAsks[heroAsk]; });
heroForm.addEventListener('submit', (e) => {
  e.preventDefault();
  const q = heroInput.value.trim() || heroAsks[heroAsk];
  heroInput.value = ''; heroForm.classList.remove('has-text'); heroInput.blur();
  jump('composer', () => ask(q));
});
(() => {
  const el = $('#heroType'); if (!el || reduce) return;
  let ci = heroAsks[0].length, dir = 0, pause = 70;
  setInterval(() => {
    if (document.hidden || document.activeElement === heroInput) return;
    if (pause > 0) { pause--; if (pause === 0 && dir === 0) dir = -1; return; }
    ci += dir === -1 ? -2 : 1;
    if (dir === -1 && ci <= 0) { ci = 0; heroAsk = (heroAsk + 1) % heroAsks.length; dir = 1; }
    else if (dir === 1 && ci >= heroAsks[heroAsk].length) { ci = heroAsks[heroAsk].length; dir = 0; pause = 70; }
    el.textContent = heroAsks[heroAsk].slice(0, Math.max(0, ci));
  }, 34);
})();

// ---------- the city's lights rise, then gather into Composer as you scroll ----------
(() => {
  const cv = $('#lights'), hero = $('.hero'); if (!cv || reduce) return;
  const ctx = cv.getContext('2d'); let W = 0, H = 0, on = false, raf = 0, last = 0;
  const colours = ['255,204,51', '255,160,70', '255,236,200', '5,186,221', '255,96,48'];
  const P = Array.from({ length: innerWidth < 768 ? 70 : 150 }, () => ({}));
  const spawn = (p, anywhere) => {
    p.x = Math.random() * W; p.y = H * (anywhere ? 0.2 + Math.random() * 0.62 : 0.56 + Math.random() * 0.26);
    p.vx = (Math.random() - 0.5) * 0.1; p.vy = -(0.06 + Math.random() * 0.22);
    p.r = 0.7 + Math.random() * 1.7; p.life = 0; p.max = 5 + Math.random() * 9; p.ph = Math.random() * 6.28; p.c = colours[(Math.random() * colours.length) | 0];
  };
  const size = () => { const d = Math.min(2, devicePixelRatio || 1); W = cv.clientWidth; H = cv.clientHeight; cv.width = W * d; cv.height = H * d; ctx.setTransform(d, 0, 0, d, 0, 0); };
  size(); P.forEach((p) => { spawn(p, true); p.life = Math.random() * p.max; });
  addEventListener('resize', size);
  const frame = (now) => {
    raf = requestAnimationFrame(frame);
    const dt = Math.min(0.05, (now - last) / 1000 || 0.016); last = now;
    const prog = parseFloat(hero.style.getPropertyValue('--p')) || 0;
    const pull = clamp((prog - 0.03) / 0.3, 0, 1), fade = 1 - clamp((prog - 0.5) / 0.25, 0, 1);
    const tx = W / 2, ty = H * 0.52;
    ctx.clearRect(0, 0, W, H);
    if (fade <= 0) return;
    ctx.globalCompositeOperation = 'lighter';
    for (const p of P) {
      p.life += dt;
      p.x += (p.vx + Math.sin(now / 1400 + p.ph) * 0.05) * dt * 60;
      p.y += p.vy * dt * 60;
      if (pull > 0) { const k = pull * pull * 0.06; p.x += (tx - p.x) * k; p.y += (ty - p.y) * k; }
      const near = Math.hypot(tx - p.x, ty - p.y) < 22;
      if (p.life > p.max || p.y < -10 || (pull > 0.15 && near)) { spawn(p, false); continue; }
      const a = Math.sin(Math.PI * clamp(p.life / p.max, 0, 1)) * (0.5 + 0.5 * Math.sin(now / 420 + p.ph)) * fade * (0.55 + 0.45 * pull);
      ctx.fillStyle = `rgba(${p.c},${(a * 0.16).toFixed(3)})`; ctx.beginPath(); ctx.arc(p.x, p.y, p.r * 4.2, 0, 6.283); ctx.fill();
      ctx.fillStyle = `rgba(${p.c},${(a * 0.95).toFixed(3)})`; ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill();
    }
  };
  new IntersectionObserver(([e]) => {
    if (e.isIntersecting && !on) { on = true; last = performance.now(); raf = requestAnimationFrame(frame); }
    else if (!e.isIntersecting && on) { on = false; cancelAnimationFrame(raf); }
  }).observe(hero);
})();

// ---------- the phone leans toward the pointer, and light crosses its glass ----------
(() => {
  const stage = $('.hero .scene-stage'), box = $('#heroBox'), sheen = $('.sheen');
  if (!window.gsap || reduce || !fine) return;
  const rx = gsap.quickTo(box, 'rotationX', { duration: 0.7, ease: 'power3.out' }), ry = gsap.quickTo(box, 'rotationY', { duration: 0.7, ease: 'power3.out' });
  stage.addEventListener('pointermove', (e) => {
    if (document.activeElement === barInput) return;
    const r = stage.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
    ry(x * 16); rx(-y * 10); sheen.style.setProperty('--sx', `${(x * 150).toFixed(1)}%`);
  });
  stage.addEventListener('pointerleave', () => { rx(0); ry(0); });
  barInput.addEventListener('focus', () => { rx(0); ry(0); });
})();

// ---------- the questions run past, faster while you scroll ----------
(() => {
  const track = $('#bandTrack'); if (!track || reduce) return;
  [...track.children].forEach((li) => { const c = li.cloneNode(true); c.setAttribute('aria-hidden', 'true'); track.append(c); });
  let half = 1, pos = 0, last = performance.now(), vel = 0, lastY = scrollY, on = false;
  const measure = () => { half = track.scrollWidth / 2 || 1; };
  measure(); addEventListener('resize', measure); document.fonts?.ready.then(measure);
  const tick = (now) => {
    if (!on) return;
    const dt = Math.min(64, now - last); last = now;
    const dy = scrollY - lastY; lastY = scrollY; vel += (dy - vel) * 0.14;
    pos = (((pos + dt * 0.06 + vel * 0.8) % half) + half) % half;
    track.style.transform = `translate3d(${-pos.toFixed(1)}px,0,0)`;
    requestAnimationFrame(tick);
  };
  new IntersectionObserver(([e]) => { const was = on; on = e.isIntersecting; if (on && !was) { last = performance.now(); lastY = scrollY; requestAnimationFrame(tick); } }, { rootMargin: '20% 0px' }).observe(track.parentElement);
})();

// ---------- in-page links: the viewer cannot follow #links, so the page moves itself ----------
const cut = document.createElement('div'); cut.className = 'cut'; cut.setAttribute('aria-hidden', 'true'); document.body.append(cut);
function yFor(id) {
  const el = document.getElementById(id); if (!el) return null;
  const top = (n) => n.getBoundingClientRect().top + scrollY;
  const scene = el.closest('.scene');
  if (!scene || !scene.classList.contains('is-live')) return Math.max(0, top(el) - (id === 'top' ? 0 : 84));
  const start = top(scene), range = scene.offsetHeight - innerHeight;
  if (id === 'composer') return start + range * 0.82;   // Composer is up, the questions beside it
  if (id === 'agent') return start + range * 0.03;      // the first question starts typing
  if (id === 'join') return start + range;              // the form is on screen
  return start;
}
function jump(id, then) {
  const y = yFor(id); if (y == null) return;
  const lenis = window.Stage && Stage.lenis;
  const land = () => { if (lenis) lenis.scrollTo(y, { immediate: true, force: true }); else scrollTo(0, y); };
  if (reduce || !window.gsap) { land(); if (then) then(); return; }
  if (Math.abs(y - scrollY) < innerHeight * 1.2) {
    if (lenis) lenis.scrollTo(y, { duration: 1.3, force: true }); else scrollTo({ top: y, behavior: 'smooth' });
    if (then) setTimeout(then, 1100);
    return;
  }
  // far away: a cut, as in film, so the scenes in between do not flash past
  gsap.timeline().to(cut, { autoAlpha: 1, duration: 0.24, ease: 'power2.in' }).add(land).to(cut, { autoAlpha: 0, duration: 0.6, ease: 'power2.out' }, '+=0.16').add(() => { if (then) then(); }, '-=0.25');
}
document.addEventListener('click', (e) => {
  const a = e.target.closest('a[href^="#"]'); if (!a) return;
  e.preventDefault();
  const id = a.getAttribute('href').slice(1); if (!id) return;
  jump(id, id === 'join' ? () => $('#joinEmail').focus({ preventScroll: true }) : null);
});

// ---------- Open the app: expadu://today opens Expadu on an iPhone that has it; anywhere else, or
// when nothing opens, a note says how to get it ----------
(() => {
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const toast = $('#toast'), text = $('#toastText'); let hide = 0;
  const tell = (t) => { text.textContent = t; toast.hidden = false; clearTimeout(hide); hide = setTimeout(() => { toast.hidden = true; }, 7000); };
  toast.querySelector('a').addEventListener('click', () => { toast.hidden = true; });
  $$('[data-open-app]').forEach((a) => a.addEventListener('click', (e) => {
    if (!ios) { e.preventDefault(); tell('Expadu is an iPhone app. Open this page on your iPhone, or join the beta to get your invite.'); return; }
    const t = setTimeout(() => { if (!document.hidden) tell('Expadu isn’t on this iPhone yet. Join the beta and we’ll send your invite.'); }, 1600);
    document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(t); }, { once: true });
  }));
})();

// ---------- questions: one open at a time ----------
const qs = $$('.q');
qs.forEach((q) => q.querySelector('button').addEventListener('click', () => {
  const isOpen = !q.classList.contains('is-open');
  qs.forEach((o) => { const on = o === q && isOpen; o.classList.toggle('is-open', on); o.querySelector('button').setAttribute('aria-expanded', String(on)); });
}));

// ---------- join: this page cannot send, so it says what would happen ----------
$('#joinForm').addEventListener('submit', (e) => {
  e.preventDefault();
  const form = e.currentTarget, button = form.querySelector('button[type="submit"]'), out = $('#joinSent');
  const meta = document.querySelector('meta[name="csrf-token"]');
  button.disabled = true;
  out.textContent = 'Sending…';
  fetch(form.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': meta ? meta.content : '', Accept: 'application/json' }, body: new FormData(form), credentials: 'same-origin' })
    .then(async (res) => {
      const reply = await res.json().catch(() => ({}));
      if (res.ok) { form.reset(); out.textContent = reply.message || 'Check your inbox to confirm, then you’re on the list.'; return; }
      out.textContent = Object.values(reply.errors || {})[0]?.[0] || reply.message || 'Something went wrong. Please try again.';
    })
    .catch(() => { out.textContent = 'Network hiccup. Please try again.'; })
    .finally(() => { button.disabled = false; });
});

// ---------- reveals for the parts outside the scenes ----------
(() => {
  if (!reduce) $$('[data-split]').forEach((h) => {
    const words = h.textContent.trim().split(/\s+/);
    h.setAttribute('aria-label', words.join(' '));
    h.replaceChildren(...words.flatMap((w, i) => { const s = document.createElement('span'); s.className = 'w'; s.setAttribute('aria-hidden', 'true'); s.style.setProperty('--wi', i); s.textContent = w; return i ? [' ', s] : [s]; }));
  });
  const els = $$('[data-reveal], [data-split]');
  $$('.promises [data-reveal]').forEach((el, i) => el.style.setProperty('--d', `${160 + i * 110}ms`));
  if (!('IntersectionObserver' in window)) { els.forEach((e) => e.classList.add('is-in')); return; }
  const io = new IntersectionObserver((list) => list.forEach((en) => { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } }), { rootMargin: '0px 0px -12% 0px' });
  els.forEach((e) => io.observe(e));
  setTimeout(() => els.forEach((e) => e.classList.add('is-in')), 5000);
})();
if (reduce) $$('video[autoplay]').forEach((v) => { v.removeAttribute('autoplay'); v.pause(); });

// ---------- the scroll's progress ----------
(() => {
  let tick = false;
  const set = () => { tick = false; root.style.setProperty('--sp', clamp(scrollY / Math.max(1, root.scrollHeight - innerHeight), 0, 1).toFixed(4)); };
  addEventListener('scroll', () => { if (!tick) { tick = true; requestAnimationFrame(set); } }, { passive: true });
  set();
})();

// ---------- the clock's reels ----------
const TIMES = ['18:19', '18:22', '18:26', '18:33'];
const reels = $$('.clock__d').map((d) => { const r = document.createElement('span'); r.className = 'clock__reel'; r.append(...d.children); d.append(r); return r; });
const reelTo = (i) => TIMES[i].replace(':', '').split('').map((ch, di) => -Number(ch) * 100 / reels[di].children.length);

// ---------- the agent's wiring: light travels from the question to the tools and into the phone ----------
const agent = $('.agent'), aStage = $('.agent .scene-stage'), svg = $('#beams'), orb = $('#agentOrb');
const NS = 'http://www.w3.org/2000/svg';
const mk = (cls) => { const p = document.createElementNS(NS, 'path'); p.setAttribute('class', cls); svg.append(p); return p; };
const wires = Object.fromEntries($$('.node').map((n) => [n.dataset.tool, { node: n, wire: mk('wire'), pulse: mk('pulse') }]));
const askBeam = { wire: mk('wire'), pulse: mk('pulse') }, outBeam = { wire: mk('wire'), pulse: mk('pulse') };
function layoutBeams() {
  if (!aStage || getComputedStyle(svg).display === 'none') return;
  const s = aStage.getBoundingClientRect();
  const c = (el, ax = 0.5, ay = 0.5) => { const r = el.getBoundingClientRect(); return [r.left - s.left + r.width * ax, r.top - s.top + r.height * ay]; };
  const put = (b, d) => {
    b.wire.setAttribute('d', d); b.pulse.setAttribute('d', d);
    const len = b.pulse.getTotalLength(), seg = Math.min(150, len * 0.55);
    b.len = len; b.seg = seg; b.pulse.style.strokeDasharray = `${seg} ${len + seg + 20}`;
    if (!b.pulse.style.strokeDashoffset) b.pulse.style.strokeDashoffset = seg;
  };
  const [ox, oy] = c(orb);
  $('#beamGrad').setAttribute('x2', s.width);
  Object.values(wires).forEach((w) => { const [x, y] = c(w.node); put(w, `M${ox} ${oy} L${x} ${y}`); });
  const [ax, ay] = c($('.run__ask'), 1, 0.5);
  put(askBeam, `M${ax} ${ay} C${ax + 90} ${ay} ${ox - 140} ${oy} ${ox} ${oy}`);
  const [px, py] = c($('#agentBox .phone'), 0, 0.5);
  put(outBeam, `M${ox} ${oy} C${ox + 120} ${oy} ${px - 120} ${py} ${px} ${py}`);
}

// ---------- the opening titles ----------
function intro() {
  if (!window.gsap || reduce) return null;
  const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });
  tl.fromTo('.hero__photo img', { scale: 1.24 }, { scale: 1, duration: 3.4 * M.intro, ease: 'power2.out' }, 0)
    .fromTo('.hero__shade', { opacity: 0.2 }, { opacity: 1, duration: 2.2 * M.intro }, 0)
    .fromTo('.hero__title .line > span', { yPercent: 115, rotate: 3 }, { yPercent: 0, rotate: 0, duration: 1.4 * M.intro, stagger: 0.13, ease: 'expo.out' }, 0.35 * M.intro)
    .fromTo(['.hero__what', '.hero__actions'], { y: 26, opacity: 0 }, { y: 0, opacity: 1, duration: 1.1 * M.intro, stagger: 0.12 }, 0.95 * M.intro)
    .fromTo('.nav', { y: -28, opacity: 0 }, { y: 0, opacity: 1, duration: 1 * M.intro }, 0.7 * M.intro);
  return tl;
}

// ---------- the scenes ----------
if (window.Stage && Stage.live) {
  Stage.smooth({ lerp: M.lerp });

  // 1 · the city, then its lights gather and Composer rises out of them
  Stage.scene($('.hero'), {
    hold: 1.8, scrub: M.scrub,
    build(tl) {
      tl.to('.hero__open', { yPercent: -16, scale: 1.14, autoAlpha: 0, duration: 0.2, ease: 'power2.in' }, 0)
        .to('.hero__photo', { scale: 1.3, opacity: 0.38, duration: 0.75 }, 0)
        .fromTo('.flare', { scale: 0.15, autoAlpha: 0 }, { scale: 0.9, autoAlpha: 0.85, duration: 0.14, ease: 'power2.out' }, 0.14)
        .to('.flare', { scale: 2.2, autoAlpha: 0, duration: 0.3, ease: 'power1.out' }, 0.28)
        .fromTo('.phoneWrap', { yPercent: 96, rotateX: 26, scale: 0.86, transformPerspective: 1400, transformOrigin: '50% 100%' }, { yPercent: 0, rotateX: 0, scale: 1, duration: 0.42, ease: 'power3.out' }, 0.2)
        .fromTo('#heroBox .phoneGlow', { opacity: 0 }, { opacity: 0.62, duration: 0.3 }, 0.4)
        .fromTo('.hero__meet', { x: -70, autoAlpha: 0 }, { x: 0, autoAlpha: 1, duration: 0.2, ease: 'power3.out' }, 0.46)
        .fromTo('.asks', { x: 70, autoAlpha: 0 }, { x: 0, autoAlpha: 1, duration: 0.2, ease: 'power3.out' }, 0.52)
        .call(startAuto, null, 0.5);
    },
  });

  // 3 · the agent at work: four real runs
  const texts = $$('.run__ask span');
  const buildAgent = (tl, { phone: small, q }) => {
    const runs = q('.run'), shots = q('.shot'), glows = q('.phoneGlow .g:not(.is-base)');
    const wired = !small && innerWidth > 1100;
    const N = runs.length, S = 1 / N;
    if (wired) layoutBeams();
    gsap.set(runs, { autoAlpha: 0 }); gsap.set(shots, { autoAlpha: 0 }); gsap.set(glows, { opacity: 0, transition: 'none' });
    const beam = (b, pos, dur, back) => tl.fromTo(b.pulse, { strokeDashoffset: () => (back ? -b.len : b.seg) }, { strokeDashoffset: () => (back ? b.seg : -b.len), duration: dur, ease: 'power1.inOut', immediateRender: false }, pos);
    runs.forEach((run, k) => {
      const at = (f) => (k + f) * S;
      const ask = texts[k], text = ask.dataset.text, typed = { n: 0 }, steps = [...run.querySelectorAll('.run__steps li')];
      const w = wires[run.dataset.tool];
      ask.textContent = '';
      if (k === 0) gsap.set(run, { autoAlpha: 1, y: 0 });
      else tl.fromTo(run, { autoAlpha: 0, y: 44 }, { autoAlpha: 1, y: 0, duration: S * 0.07, ease: 'power3.out', immediateRender: false }, at(0));
      tl.fromTo(typed, { n: 0 }, { n: text.length, duration: S * 0.13, ease: 'none', immediateRender: false, onUpdate: () => { ask.textContent = text.slice(0, Math.round(typed.n)); } }, at(0.03));
      steps.forEach((li, j) => tl.to(li, { '--on': 1, duration: S * 0.05, ease: 'power2.out' }, at(0.27 + j * 0.13)));
      if (wired) {
        beam(askBeam, at(0.14), S * 0.09);
        tl.fromTo(orb, { scale: 1 }, { scale: 1.16, duration: S * 0.035, yoyo: true, repeat: 1, ease: 'power2.out', immediateRender: false }, at(0.2));
        beam(w, at(0.24), S * 0.07);
        tl.fromTo(w.node, { '--on': 0 }, { '--on': 1, duration: S * 0.05, immediateRender: false }, at(0.29));
        beam(w, at(0.4), S * 0.07, true);
        beam(outBeam, at(0.5), S * 0.09);
      }
      tl.fromTo(shots[k], { autoAlpha: 0, clipPath: 'circle(0% at 0% 50%)' }, { autoAlpha: 1, clipPath: 'circle(160% at 0% 50%)', duration: S * 0.16, ease: 'power2.inOut', immediateRender: false }, at(0.53))
        .to(glows[k], { opacity: 1, duration: S * 0.16 }, at(0.53));
      if (k < N - 1) {
        tl.to(run, { autoAlpha: 0, y: -34, duration: S * 0.05, ease: 'power2.in' }, at(0.94))
          .to(shots[k], { autoAlpha: 0, duration: S * 0.05 }, at(0.95))
          .to(glows[k], { opacity: 0, duration: S * 0.05 }, at(0.95));
        if (wired) tl.to(w.node, { '--on': 0, duration: S * 0.05 }, at(0.94));
      }
    });
  };
  Stage.scene(agent, {
    hold: 4.2, scrub: M.scrub, build: buildAgent, phone: { hold: 4.2, build: buildAgent },
    rest() { texts.forEach((t) => { t.textContent = t.dataset.text; }); },
  });
  ScrollTrigger.addEventListener('refreshInit', layoutBeams);

  // 4 · one evening, minute by minute
  Stage.scene($('.day'), {
    hold: 3.2, scrub: M.scrub, beats: 4,
    build(tl, { q }) {
      const photos = q('.day__photo'), beats = q('.beat'), scrs = q('.scr'), glows = q('.phoneGlow .g');
      const N = beats.length, seg = 1 / N, d = 0.09;
      gsap.set(photos, { autoAlpha: 0 }); gsap.set(photos[0], { autoAlpha: 1 });
      gsap.set(beats, { autoAlpha: 0 }); gsap.set(beats[0], { autoAlpha: 1 });
      gsap.set(scrs, { autoAlpha: 0 }); gsap.set(scrs[0], { autoAlpha: 1 });
      gsap.set(glows, { opacity: 0, transition: 'none' }); gsap.set(glows[0], { opacity: 1 });
      reelTo(0).forEach((y, di) => gsap.set(reels[di], { yPercent: y }));
      photos.forEach((p, i) => tl.fromTo(p.firstElementChild, { scale: 1.16 }, { scale: 1, duration: seg * 1.35 }, Math.max(0, i * seg - seg * 0.2)));
      for (let i = 1; i < N; i++) {
        const at = i * seg - d / 2;
        tl.to(photos[i - 1], { autoAlpha: 0, duration: d }, at)
          .to(photos[i], { autoAlpha: 1, duration: d }, at)
          .to(beats[i - 1], { autoAlpha: 0, y: -36, duration: d * 0.6, ease: 'power2.in' }, at)
          .fromTo(beats[i], { autoAlpha: 0, y: 40 }, { autoAlpha: 1, y: 0, duration: d * 0.8, ease: 'power3.out' }, at + d * 0.45)
          .to(scrs[i - 1], { autoAlpha: 0, yPercent: -4, scale: 0.97, duration: d * 0.6, ease: 'power2.in' }, at)
          .fromTo(scrs[i], { autoAlpha: 0, yPercent: 6, scale: 1.02 }, { autoAlpha: 1, yPercent: 0, scale: 1, duration: d * 0.85, ease: 'power3.out' }, at + d * 0.35)
          .to(glows[i - 1], { opacity: 0, duration: d }, at)
          .to(glows[i], { opacity: 1, duration: d }, at);
        reelTo(i).forEach((y, di) => tl.to(reels[di], { yPercent: y, duration: d, ease: 'power3.inOut' }, at + di * 0.008));
      }
    },
  });

  // 5 · the city's own tools, a sideways dolly
  Stage.scene($('.tools'), {
    hold: 1.8, scrub: M.scrub, phone: 'rest',
    build(tl, { q }) {
      const track = $('.tools__track');
      tl.to(track, { x: () => -(track.scrollWidth - innerWidth), duration: 1, ease: 'none' }, 0);
      tl.to('.tools__intro', { autoAlpha: 0, x: -40, duration: 0.07, ease: 'power1.in' }, 0);
      q('.tool__shot').forEach((s, i) => tl.fromTo(s, { y: 90 }, { y: -10, duration: 0.45, ease: 'none' }, 0.06 + i * 0.2));
    },
  });

  // 8 · the closing shot pulls back
  Stage.scene($('.finale'), {
    hold: 0.7, scrub: M.scrub,
    build(tl) {
      tl.fromTo('.finale__photo', { scale: 1.32 }, { scale: 1, duration: 1 }, 0)
        .fromTo('.finale__copy', { y: 90, opacity: 0 }, { y: 0, opacity: 1, duration: 0.45, ease: 'power3.out' }, 0.12);
    },
  });

  // reduced motion: every scene shows its finished composition (the stage only marks it on phones)
  const rest = () => $$('.scene').forEach((s) => { if (matchMedia('(prefers-reduced-motion: reduce)').matches) { s.classList.remove('is-live'); s.classList.add('is-rest'); } });
  rest();
  matchMedia('(prefers-reduced-motion: reduce)').addEventListener?.('change', rest);

  // the titles start with the fonts, or after a short wait if the fonts are slow
  Promise.race([document.fonts ? document.fonts.ready : Promise.resolve(), new Promise((r) => setTimeout(r, 350))]).then(intro);
} else {
  startAuto();
}

// ---------- the evening's rail follows the beat ----------
(() => {
  const day = $('.day'), dots = $$('.rail li');
  const sync = () => { const b = Number(day.dataset.beat || 0); dots.forEach((d, i) => d.classList.toggle('is-on', i === b)); };
  new MutationObserver(sync).observe(day, { attributes: true, attributeFilter: ['data-beat'] });
})();


