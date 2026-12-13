{{-- The whole public site while Expadu is paused (MarketingOffline). Stands alone: no bundle, no header, no waitlist. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Expadu’s website is offline for now</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        @font-face { font-family: 'Bricolage'; src: url('/fonts/bricolage-grotesque-latin.woff2') format('woff2'); font-weight: 200 800; font-display: swap; }
        @font-face { font-family: 'Geist'; src: url('/fonts/geist-400.woff2') format('woff2'); font-weight: 400; font-display: swap; }
        * { box-sizing: border-box; margin: 0; }
        body { min-height: 100svh; display: flex; flex-direction: column; justify-content: space-between; gap: 48px; padding: clamp(24px, 6vw, 64px); background: #faf6ee; color: #211d15; font: 400 18px/1.55 'Geist', system-ui, sans-serif; }
        svg { display: block; width: 56px; height: auto; }
        main { max-width: 34rem; }
        h1 { margin-bottom: 18px; font: 700 clamp(38px, 7vw, 64px)/1.04 'Bricolage', system-ui, sans-serif; letter-spacing: -.02em; text-wrap: balance; }
        a { color: inherit; text-underline-offset: 3px; }
        a:focus-visible { outline: 3px solid #05badd; outline-offset: 3px; border-radius: 3px; }
        footer { display: flex; gap: 24px; font-size: 16px; }
    </style>
</head>
<body>
    <svg viewBox="13 22 74 60" role="img" aria-label="Expadu"><g transform="translate(2.45 2.05)"><circle cx="20.5" cy="50" r="6" fill="#05badd"/><rect x="30" y="24" width="13" height="52" rx="6" fill="#211d15"/><rect x="46" y="24" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-7 46 30)"/><rect x="46" y="43.5" width="25" height="13" rx="6" fill="#ff3902" transform="rotate(-4 46 50)"/><rect x="46" y="63" width="34" height="13" rx="6" fill="#ff3902" transform="rotate(-2 46 69)"/></g></svg>
    <main>
        <h1>Expadu’s website is offline for now.</h1>
        <p>Questions about Expadu or your data? Write to <a href="mailto:hello@expadu.com">hello@expadu.com</a>.</p>
    </main>
    <footer>
        <a href="/impressum">Impressum</a>
        <a href="/datenschutz">Datenschutz</a>
    </footer>
</body>
</html>
