<?php
declare(strict_types=1);

// Guides for search traffic and for customers. Each entry: title, one-line summary
// (also the meta description), date, and the body as trusted HTML written here.

function guides(): array
{
    return [
        'run-multiple-accounts-safely' => [
            'title' => 'How to run multiple accounts without getting them linked',
            'summary' => 'Why platforms link accounts, the signals they use, and a simple setup that keeps each account separate.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>Agencies, sellers and marketers often need more than one account on the same platform: one per client, one per store, one per region. Platforms allow this in many cases, but they also try to spot accounts run by the same person, mostly to stop spam and ban evasion. When they decide two accounts belong together, a problem on one can spread to all of them.</p>
<h2>What links accounts together</h2>
<ul>
<li><b>Cookies and storage.</b> Logging in to two accounts in the same browser leaves both sets of cookies side by side. This is the easiest link to find.</li>
<li><b>IP address.</b> Many accounts from one IP, or accounts that switch between the same few IPs, stand out.</li>
<li><b>Browser fingerprint.</b> Your screen size, graphics card, fonts, time zone, language and dozens of small details form a pattern that is often unique to your computer, even with cookies cleared.</li>
<li><b>Behaviour.</b> Same payment card, same recovery phone, same writing style, logging in to all accounts one after the other.</li>
</ul>
<h2>A setup that keeps accounts apart</h2>
<ol>
<li><b>One browser profile per account.</b> Each profile needs its own cookies, local storage and cache, so nothing is shared. An antidetect browser such as <a href="/browser.php">Veilo Browser</a> does this, and also gives each profile its own fingerprint.</li>
<li><b>One IP per account, ideally in the account's country.</b> Bind a proxy to each profile. For accounts that log in often, a <a href="/guides/rotating-vs-sticky-vs-mobile-proxies">sticky or mobile IP</a> looks more natural than one that changes on every page.</li>
<li><b>Make the details agree.</b> The time zone and language of the profile should fit the IP's country. A New York IP with a Moscow time zone is a red flag. Veilo Browser matches them for you.</li>
<li><b>Keep each profile stable.</b> Use the same profile, fingerprint and location for an account every time. Sudden changes look like an account takeover.</li>
<li><b>Separate the rest too.</b> Different email addresses, recovery phones and payment methods. No tool can hide a shared credit card.</li>
</ol>
<h2>Check your setup</h2>
<p>Open our free <a href="/fingerprint-test.php">fingerprint test</a> and <a href="/my-ip.php">IP and leak check</a> inside each profile. Every profile should show a different fingerprint ID, its own IP, and no WebRTC or time zone warnings.</p>
<h2>Stay within the rules</h2>
<p>Separate profiles are for running legitimate accounts cleanly, not for getting around a ban or a platform's limits. Read each platform's terms: many allow several accounts for business use as long as each follows the rules.</p>
HTML,
        ],
        'vless-reality-vs-socks5-vs-wireguard' => [
            'title' => 'VLESS Reality vs SOCKS5 vs WireGuard: which should you use?',
            'summary' => 'How the three connection types differ in privacy, blocking resistance and app support, and when to pick each one.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>Veilo Proxies can be used three ways from the same account and the same data balance. They reach the same exit locations, but they behave very differently on the way there.</p>
<h2>VLESS Reality</h2>
<p>VLESS is a lightweight proxy protocol from the Xray project. With <b>Reality</b>, the connection is wrapped in real TLS 1.3 and presents itself as an ordinary visit to a large, popular HTTPS website. Only clients with your personal key get through; anyone probing the server sees the real website.</p>
<ul><li><b>Privacy:</b> everything is encrypted.</li><li><b>Blocking:</b> very hard to tell apart from normal web traffic, so it works on hotel, office and school Wi-Fi and in many restricted countries.</li><li><b>Apps:</b> Hiddify, v2rayN, v2rayNG, Streisand and others, plus one click in Veilo Browser.</li></ul>
<p><b>Use it</b> whenever your app supports it. It is our recommended option.</p>
<h2>WireGuard</h2>
<p>WireGuard is a modern, fast VPN protocol built into many systems, with official apps for every platform. You import a small configuration file or scan a QR code.</p>
<ul><li><b>Privacy:</b> encrypted.</li><li><b>Blocking:</b> easy to recognise on the network, so some hotels, offices and countries block it.</li><li><b>Apps:</b> the official WireGuard app, routers and many firewalls.</li></ul>
<p><b>Use it</b> when you want the official app or a router setup, on networks that don't block it.</p>
<h2>SOCKS5</h2>
<p>SOCKS5 is the oldest and most widely supported proxy format: a host, a port, a username and a password. Almost every tool that "takes a proxy" accepts it.</p>
<ul><li><b>Privacy:</b> none of its own. The traffic and the password travel unencrypted between you and the proxy (websites using HTTPS stay encrypted inside it).</li><li><b>Blocking:</b> easy to spot and block.</li><li><b>Apps:</b> other antidetect browsers (GoLogin, AdsPower, Multilogin), scrapers, bots, scripts.</li></ul>
<p><b>Use it</b> for tools that only understand host:port:user:pass, not for private browsing on public Wi-Fi.</p>
<h2>At a glance</h2>
<table class="guide-table"><tr><th></th><th>VLESS Reality</th><th>WireGuard</th><th>SOCKS5</th></tr>
<tr><td>Encrypted</td><td>Yes</td><td>Yes</td><td>No</td></tr>
<tr><td>Hard to block</td><td>Yes</td><td>No</td><td>No</td></tr>
<tr><td>Works in other tools</td><td>Some</td><td>Some</td><td>Almost all</td></tr></table>
<p>In your Veilo account, the Veilo link is always on. Turn on WireGuard or SOCKS5 from <a href="/account.php#connect">your account page</a> when you need them.</p>
HTML,
        ],
        'what-is-a-browser-fingerprint' => [
            'title' => 'What is a browser fingerprint, and how do websites use it?',
            'summary' => 'The signals that make your browser recognisable without cookies, and what actually helps against fingerprinting.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>A browser fingerprint is the combination of many small facts your browser reveals to every website: enough, taken together, to recognise the same computer again without any cookie. Clearing cookies or opening a private window does not change it.</p>
<h2>What goes into a fingerprint</h2>
<ul>
<li><b>System:</b> operating system and version, browser and version, CPU threads, memory, screen size and scaling.</li>
<li><b>Locale:</b> time zone, languages, date and number formats.</li>
<li><b>Graphics:</b> the graphics card name reported by WebGL, and tiny differences in how your device draws an image (the <i>canvas</i> fingerprint).</li>
<li><b>Audio:</b> small differences in how your device processes sound.</li>
<li><b>Fonts:</b> which fonts are installed.</li>
<li><b>Flags:</b> automation markers such as <code>navigator.webdriver</code>.</li>
</ul>
<p>See all of yours with our free <a href="/fingerprint-test.php">fingerprint test</a>.</p>
<h2>How sites use it</h2>
<p>Banks and shops use fingerprints to spot account takeovers and payment fraud. Social networks and marketplaces use them to link accounts run by the same person. Ad networks use them to track visitors across sites.</p>
<h2>What helps, and what doesn't</h2>
<ul>
<li><b>Blocking things</b> (turning off WebGL or canvas) makes you <i>more</i> unusual, because almost nobody does it.</li>
<li><b>Randomising on every visit</b> makes you look like a new device each time, which is itself suspicious for an account you log in to often.</li>
<li><b>A consistent, believable fingerprint per identity</b> is what works: each profile looks like one real, ordinary computer, and stays the same. The details must also agree with each other and with the IP: a Windows browser reporting an Apple graphics chip, or a US IP with a Russian time zone, gets flagged.</li>
</ul>
<p>That is how <a href="/browser.php">Veilo Browser</a> works: every profile gets its own stable fingerprint from real device data. For profiles that need to match a specific real computer exactly, there are <a href="/fingerprints.php">premium fingerprints</a>.</p>
HTML,
        ],
        'rotating-vs-sticky-vs-mobile-proxies' => [
            'title' => 'Rotating vs sticky vs mobile proxies: which do you need?',
            'summary' => 'What each IP type does, which jobs it suits, and the mistakes that get proxies blocked.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>"Proxy" covers very different products. Picking the wrong type is the most common reason a proxy "doesn't work" on a site.</p>
<h2>Rotating IPs</h2>
<p>A new IP for every request or connection. Sites see many different visitors instead of one busy one.</p>
<p><b>Good for:</b> collecting public data, price checks, search results, anything with many short requests. <b>Bad for:</b> logging in. An account whose IP changes on every click looks hijacked.</p>
<h2>Sticky IPs</h2>
<p>The same IP for a session, typically 10 to 30 minutes, then a new one.</p>
<p><b>Good for:</b> logging in, filling forms, checkouts, short account sessions. <b>Tip:</b> finish a task within one session, and keep each account on the same location.</p>
<h2>Mobile IPs</h2>
<p>IPs from phone networks. Because thousands of real phones share each mobile IP, sites are very reluctant to block them, and treat them as ordinary users.</p>
<p><b>Good for:</b> social media, apps and sites that are strict with other IP types. <b>Note:</b> mobile IPs change every few minutes as the network reassigns them, and are slower than server IPs.</p>
<h2>Where IPs come from</h2>
<ul><li><b>Mobile carrier:</b> most trusted, slower, more expensive.</li><li><b>Residential:</b> home internet connections; trusted, good coverage.</li><li><b>ISP:</b> static IPs registered to an internet provider; fast and fairly trusted.</li><li><b>Data centre:</b> fastest and cheapest, but many sites recognise them as servers.</li></ul>
<p>Every location on our <a href="/proxies.php#locations">Proxies page</a> shows both its IP source and whether it rotates or sticks.</p>
<h2>Mistakes that get proxies blocked</h2>
<ul>
<li>Logging in to an account on a rotating IP.</li>
<li>A browser whose time zone and language don't match the IP's country. Check with our <a href="/my-ip.php">IP and leak check</a>.</li>
<li>WebRTC leaking your real IP next to the proxy IP.</li>
<li>Too many requests per minute from one sticky IP.</li>
</ul>
HTML,
        ],
        'veilo-proxies-with-gologin-adspower-multilogin' => [
            'title' => 'How to use Veilo Proxies in GoLogin, AdsPower or Multilogin',
            'summary' => 'Step by step: turn on your SOCKS5 login and add it to a profile in another antidetect browser.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>Already using another antidetect browser? Veilo Proxies work in any tool that accepts a SOCKS5 proxy. (In <a href="/browser.php">Veilo Browser</a> you don't need any of this: click <b>Veilo proxies</b> in the app and your locations appear.)</p>
<h2>1. Turn on SOCKS5</h2>
<p>Log in to <a href="/account.php#connect">your account</a>. In <b>How to connect</b>, click <b>Turn on SOCKS5</b>. Within a minute you get a login in the form <code>host:port:username:password</code>, with a Copy button.</p>
<h2>2. Choose the exit location</h2>
<p>Your SOCKS5 login exits through the location selected in <b>Exit location</b> on the same page. Switch it there; no change is needed in your tool.</p>
<h2>3. Add it to a profile</h2>
<ul>
<li><b>GoLogin:</b> open the profile → <i>Proxy</i> → choose <i>SOCKS5</i> → paste host, port, username and password (or paste the whole line if your version supports it) → <i>Check proxy</i>.</li>
<li><b>AdsPower:</b> edit the profile → <i>Proxy</i> → <i>Custom</i> → type <i>Socks5</i> → fill in host, port, account and password → <i>Check the network</i>.</li>
<li><b>Multilogin:</b> profile settings → <i>Proxy</i> → <i>SOCKS5</i> → enter the details → <i>Check proxy</i>.</li>
</ul>
<p>Menu names change between versions; look for the profile's proxy settings and the SOCKS5 type.</p>
<h2>4. Check it</h2>
<p>Start the profile and open our <a href="/my-ip.php">IP check</a>. You should see the location's country, with the time zone matching. If the tool says the proxy failed, check that your plan is active and has data left.</p>
<h2>Good to know</h2>
<ul>
<li>SOCKS5 isn't encrypted on the way to our server. HTTPS websites stay encrypted, but don't use it for private browsing on public Wi-Fi.</li>
<li>All your SOCKS5 traffic counts against the same data balance as your Veilo link.</li>
<li>Your login is personal. Anyone who has it can use your data, so turn SOCKS5 off and on again in your account if you think it leaked.</li>
</ul>
HTML,
        ],
        'automate-veilo-browser-playwright-puppeteer' => [
            'title' => 'Automate Veilo Browser profiles with Playwright or Puppeteer',
            'summary' => 'Start any profile from code through the local API and control it with Playwright, Puppeteer or Selenium.',
            'date' => '2026-12-10',
            'body' => <<<'HTML'
<p>Every Veilo Browser profile can be started from your own scripts. The app runs a small API on your computer; you ask it to start a profile and it returns a Chrome DevTools address that Playwright, Puppeteer and Selenium can connect to. The profile keeps its own fingerprint, proxy and cookies, exactly as when you open it by hand.</p>
<h2>1. Get your API token</h2>
<p>In the app, open <b>Settings → Automation API</b>, switch on <b>Enable API server</b> and copy your token. The API listens only on your own computer, at <code>http://127.0.0.1:40325</code>.</p>
<h2>2. Start a profile</h2>
<pre class="code">curl -X POST http://127.0.0.1:40325/profiles/PROFILE_ID/start \
  -H "Authorization: Bearer YOUR_TOKEN" -d '{"headless": false}'</pre>
<p>The reply contains <code>cdp.web_socket_debugger_url</code>. Find a profile's ID in the app or with <code>GET /profiles</code>.</p>
<h2>3. Connect with Playwright (Python)</h2>
<pre class="code">import requests
from playwright.sync_api import sync_playwright

API, TOKEN = "http://127.0.0.1:40325", "YOUR_TOKEN"
cdp = requests.post(f"{API}/profiles/PROFILE_ID/start",
    headers={"Authorization": f"Bearer {TOKEN}"}).json()["cdp"]

with sync_playwright() as p:
    browser = p.chromium.connect_over_cdp(cdp["web_socket_debugger_url"])
    page = browser.contexts[0].new_page()
    page.goto("https://veilonow.io/my-ip.php")</pre>
<h2>4. Or Puppeteer (Node.js)</h2>
<pre class="code">import puppeteer from 'puppeteer-core';

const res = await fetch('http://127.0.0.1:40325/profiles/PROFILE_ID/start', {
  method: 'POST', headers: { Authorization: 'Bearer YOUR_TOKEN' },
});
const { cdp } = await res.json();
const browser = await puppeteer.connect({ browserWSEndpoint: cdp.web_socket_debugger_url });</pre>
<h2>Tips</h2>
<ul>
<li>Use <code>browser.contexts[0]</code> (Playwright) or the existing context, not a new one, so the profile's cookies and storage are used.</li>
<li>Connecting over DevTools doesn't set the <code>navigator.webdriver</code> flag the way a browser launched by Playwright does. Check with our <a href="/fingerprint-test.php">fingerprint test</a>.</li>
<li>Stop the profile from the app or the API when you're done, so the next run starts clean.</li>
<li>AI agents can drive profiles too, through the Veilo MCP server, which wraps this same API.</li>
</ul>
HTML,
        ],
    ];
}
