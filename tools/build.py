#!/usr/bin/env python3
"""Builds the static Effiqx website into public/.

Every page shares one header and footer, defined here. Run:
    python3 tools/build.py
then commit the changed files in public/.

Graphics: none are applied yet. slot("...") draws a labelled placeholder for
each image or background that Effiqx will supply.
"""
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "public"
SITE = "Effiqx"
TAGLINE = "Efficiency · Intelligence · Expertise"

# Contact details shown in the footer and contact page (no physical address).
ABN = "[ABN]"
PHONE = "[Phone]"
EMAIL = "[Email]"

NAV = [
    ("/solutions/", "Solutions"),
    ("/products/", "Products"),
    ("/about/", "About"),
    ("/resources/", "Resources"),
]

SOLUTIONS = [
    ("process-automation", "Process automation",
     "Cut repetitive admin by automating the tasks your team does by hand every day."),
    ("microsoft-365", "Microsoft 365 and SharePoint",
     "Set up email, files, Teams and SharePoint so your business runs from one organised place."),
    ("ai-for-business", "AI tools for small business",
     "Put practical AI to work on writing, research and customer service, safely."),
    ("cyber-security-check", "IT and cyber security health check",
     "Find the gaps in your passwords, devices and backups before someone else does."),
    ("systems-advice", "Systems and software advice",
     "Choose the right software for your business and make your tools work together."),
]


def asset_v(path):
    """Short content hash so browsers fetch changed CSS/JS straight away."""
    import hashlib
    return hashlib.sha1((OUT / path.lstrip("/")).read_bytes()).hexdigest()[:8]


def slot(label, extra=""):
    return f'<div class="slot {extra}" role="img" aria-label="Placeholder: {label}">[{label} – supplied by Effiqx]</div>'


def bg_slot(label, image="bg1"):
    if image:
        return f'<div class="bg-image bg-image--{image}" aria-hidden="true"></div>'
    return f'<div class="slot slot--bg" aria-hidden="true">[{label} – supplied by Effiqx]</div>'


def header(current):
    links = "\n        ".join(
        f'<a href="{href}"{" aria-current=\"page\"" if href == current else ""}>{name}</a>'
        for href, name in NAV)
    return f'''<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
  <div class="wrap">
    <a class="brand" href="/" aria-label="{SITE} home">
      <img class="brand-emblem" src="/assets/img/logo/effiqx-emblem.png" alt="" width="58" height="38">
      <span>EFFIQX</span>
    </a>
    <button class="menu-btn" aria-expanded="false" aria-controls="site-nav">Menu</button>
    <nav id="site-nav" class="nav" aria-label="Main">
        {links}
        <a class="btn btn--primary" href="/contact/">Book a consultation</a>
    </nav>
  </div>
</header>'''


def footer():
    sol = "".join(f'<li><a href="/solutions/{s}/">{n}</a></li>' for s, n, _ in SOLUTIONS)
    return f'''<footer class="site-footer">
  <div class="wrap">
    <div class="cols">
      <div>
        <img class="footer-logo" src="/assets/img/logo/effiqx-wordmark-tagline-white.png" alt="Effiqx: Efficiency, Intelligence, Expertise" width="280">
        <p>Practical technology for small businesses in the Whitsundays, Queensland.</p>
      </div>
      <div><h3>Solutions</h3><ul>{sol}</ul></div>
      <div><h3>Company</h3><ul>
        <li><a href="/products/">Products</a></li>
        <li><a href="/about/">About</a></li>
        <li><a href="/resources/">Resources</a></li>
        <li><a href="/contact/">Contact</a></li>
      </ul></div>
      <div><h3>Contact</h3><ul>
        <li>Phone: {PHONE}</li>
        <li>Email: {EMAIL}</li>
        <li>ABN: {ABN}</li>
      </ul></div>
    </div>
    <p class="legal">© 2026 {SITE} · <a href="/privacy/">Privacy policy</a> · <a href="/terms/">Terms of use</a></p>
  </div>
</footer>'''


def page(path, title, description, body, current=""):
    html = f'''<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{description}">
<meta name="robots" content="noindex, nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Montserrat:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="preload" href="/assets/fonts/Effiqx-Medium.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/site.css?v={asset_v('/assets/css/site.css')}">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
</head>
<body>
{header(current)}
<main id="main">
{body}
</main>
{footer()}
<script src="/assets/js/site.js?v={asset_v('/assets/js/site.js')}"></script>
</body>
</html>
'''
    target = OUT / path.strip("/") / "index.html" if path != "/" else OUT / "index.html"
    if path.endswith(".html"):
        target = OUT / path.strip("/")
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(html, encoding="utf-8")
    return target


def cta(heading="Ready to work smarter?", text="Book a free 30-minute consultation and we'll show you where time is being lost."):
    return f'''<section class="section"><div class="wrap"><div class="cta">
  <div><h2>{heading}</h2><p class="muted" style="margin:8px 0 0">{text}</p></div>
  <a class="btn btn--primary" href="/contact/">Book a consultation</a>
</div></div></section>'''


def build():
    # ---------- Home ----------
    cards = "".join(f'''<div class="card"><div class="bar"></div><h3>{n}</h3><p>{d}</p>
      <a class="more" href="/solutions/{s}/">Learn more →</a></div>''' for s, n, d in SOLUTIONS)
    page("/", f"{SITE} | Efficiency, intelligence and expertise for small business",
         "Effiqx helps small businesses in the Whitsundays work more efficiently with practical technology.",
         f'''<section class="hero has-bg">{bg_slot("Home hero background", "bg1")}
  <div class="wrap grid">
    <div>
      <span class="eyebrow">{TAGLINE}</span>
      <h1>Work smarter with practical technology.</h1>
      <p class="lead">Effiqx helps small businesses in the Whitsundays cut admin, connect their tools and stay secure, so you can spend more time on the work that matters.</p>
      <div class="btn-row"><a class="btn btn--primary" href="/contact/">Book a consultation</a><a class="btn btn--ghost" href="/solutions/">See our solutions</a></div>
    </div>
    <picture class="hero-logo"><source srcset="/assets/img/logo/effiqx-logo-lockup-expertise.webp" type="image/webp"><img src="/assets/img/logo/effiqx-logo-lockup-expertise.png" alt="Effiqx logo: Efficiency, Intelligence, Expertise" width="960" height="699"></picture>
  </div>
</section>
<section class="section section--alt"><div class="wrap">
  <span class="eyebrow">Sound familiar?</span><h2>Problems we solve</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card"><h3>Too much admin</h3><p>Hours lost each week to data entry, copying between systems and chasing paperwork.</p></div>
    <div class="card"><h3>Tools that don't talk</h3><p>Email, files, accounts and spreadsheets scattered across apps that don't connect.</p></div>
    <div class="card"><h3>Security worries</h3><p>Not sure if your passwords, devices or data are as safe as they should be.</p></div>
  </div>
</div></section>
<section class="section"><div class="wrap">
  <span class="eyebrow">Solutions</span><h2>How we help</h2>
  <div class="grid-3" style="margin-top:32px">{cards}</div>
</div></section>
<section class="section section--alt"><div class="wrap grid-2">
  <div>
    <span class="eyebrow">Coming soon</span><h2>SwordEIX</h2>
    <p class="lead">Have you been hacked? SwordEIX will check whether your email, passwords or the websites you use have appeared in known data breaches, and tell you what to do next.</p>
    <div class="btn-row"><a class="btn btn--ghost" href="/products/swordeix/">Find out more</a></div>
  </div>
  {slot("SwordEIX product image")}
</div></section>
<section class="section"><div class="wrap">
  <span class="eyebrow">How it works</span><h2>Three simple steps</h2>
  <ol class="steps" style="margin-top:32px">
    <li><h3>Free consultation</h3><p>A 30-minute chat about how your business runs today and where time is being lost.</p></li>
    <li><h3>A tailored plan</h3><p>Clear recommendations with costs and timeframes, in plain English.</p></li>
    <li><h3>Set up and support</h3><p>We put the plan in place and stay on hand to help your team.</p></li>
  </ol>
</div></section>
<section class="section section--alt"><div class="wrap">
  <span class="eyebrow">Why Effiqx</span><h2>Efficiency, intelligence and expertise</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card"><div class="bar"></div><h3>Efficiency</h3><p>Fewer manual steps, faster processes and more hours back in your week.</p></div>
    <div class="card"><div class="bar"></div><h3>Intelligence</h3><p>Smart use of data and AI to help you make better decisions.</p></div>
    <div class="card"><div class="bar"></div><h3>Expertise</h3><p>Hands-on technology know-how from a local team that explains things clearly.</p></div>
  </div>
</div></section>
<section class="section"><div class="wrap">
  <span class="eyebrow">Resources</span><h2>Latest guides</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Short summary of the article.]</p></div>
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Short summary of the article.]</p></div>
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Short summary of the article.]</p></div>
  </div>
</div></section>
{cta()}''')

    # ---------- Solutions overview ----------
    page("/solutions/", f"Solutions | {SITE}",
         "Practical technology solutions that help small businesses work more efficiently.",
         f'''<section class="hero has-bg">{bg_slot("Solutions header background")}
  <div class="wrap"><span class="eyebrow">Solutions</span><h1>Technology that gives you time back</h1>
  <p class="lead">Every solution starts with how your business works today, and ends with less admin, connected tools and a safer setup.</p></div>
</section>
<section class="section"><div class="wrap"><div class="grid-3">{cards}</div></div></section>
<section class="section section--alt"><div class="wrap grid-2">
  <div><span class="eyebrow">Who we help</span><h2>Small businesses in the Whitsundays</h2>
  <p class="muted">We work with owner-operators and small teams across the Whitsundays region of Queensland.</p></div>
  <ul class="list-check"><li>[Industry or business type]</li><li>[Industry or business type]</li><li>[Industry or business type]</li><li>[Industry or business type]</li></ul>
</div></section>
<section class="section"><div class="wrap"><span class="eyebrow">Process</span><h2>How we work</h2>
  <ol class="steps" style="margin-top:32px">
    <li><h3>Free consultation</h3><p>We learn how your business runs and where the pain points are.</p></li>
    <li><h3>A tailored plan</h3><p>You get clear recommendations, costs and timeframes.</p></li>
    <li><h3>Set up and support</h3><p>We implement the plan and help your team get the most from it.</p></li>
  </ol></div></section>
{cta("Not sure where to start?", "Book a free efficiency review and we'll find the quickest wins for your business.")}''',
         "/solutions/")

    # ---------- Solution detail pages ----------
    for s, n, d in SOLUTIONS:
        page(f"/solutions/{s}/", f"{n} | {SITE}", d, f'''<section class="hero has-bg">{bg_slot(n + " header background")}
  <div class="wrap grid">
    <div><span class="eyebrow">Solutions</span><h1>{n}</h1><p class="lead">{d}</p>
    <div class="btn-row"><a class="btn btn--primary" href="/contact/">Book this solution</a></div></div>
    {slot(n + " image")}
  </div>
</section>
<section class="section"><div class="wrap grid-2">
  <div><h2>The problem</h2><p class="muted">[Describe the problem in the customer's own words.]</p></div>
  <div><h2>Our solution</h2><p class="muted">[What Effiqx does and which tools it uses.]</p></div>
</div></section>
<section class="section section--alt"><div class="wrap grid-2">
  <div><h2>What you get</h2><ul class="list-check"><li>[Deliverable]</li><li>[Deliverable]</li><li>[Deliverable]</li><li>[Typical timeframe]</li></ul></div>
  <div><h2>Pricing</h2><p class="muted">[Pricing guide or "Contact us for a quote".]</p></div>
</div></section>
<section class="section"><div class="wrap faq"><h2>Common questions</h2>
  <details><summary>[Question]</summary><p>[Answer]</p></details>
  <details><summary>[Question]</summary><p>[Answer]</p></details>
  <details><summary>[Question]</summary><p>[Answer]</p></details>
</div></section>
{cta(f"Talk to us about {n.lower()}")}''', "/solutions/")

    # ---------- Products overview ----------
    page("/products/", f"Products | {SITE}", "Effiqx products for small business. Coming soon.",
         f'''<section class="hero has-bg">{bg_slot("Products header background")}
  <div class="wrap"><span class="eyebrow">Products</span><h1>Effiqx products</h1>
  <p class="lead">Tools built by Effiqx to help businesses and individuals work smarter and stay safe. Our first products are in development.</p></div>
</section>
<section class="section"><div class="wrap"><div class="grid-2">
  <div class="card">{slot("SwordEIX logo")}<span class="badge">Coming soon</span><h3>SwordEIX</h3>
    <p>A "have I been hacked" checker for emails, passwords and websites, with plain-English next steps and security resources.</p>
    <a class="more" href="/products/swordeix/">Find out more →</a></div>
  <div class="card">{slot("Future product logo")}<span class="badge">In development</span><h3>More on the way</h3>
    <p>Further Effiqx apps are being developed, some for customers around the world.</p>
    <a class="more" href="/contact/">Register your interest →</a></div>
</div></div></section>
{cta("Want to hear when products launch?", "Get in touch and we'll let you know as soon as they're available.")}''', "/products/")

    # ---------- SwordEIX placeholder ----------
    page("/products/swordeix/", f"SwordEIX – coming soon | {SITE}",
         "SwordEIX: have you been hacked? A breach checker for emails, passwords and websites. Coming soon.",
         f'''<section class="hero has-bg">{bg_slot("SwordEIX hero background")}
  <div class="wrap grid">
    <div><span class="badge">Coming soon</span><h1 style="margin-top:16px">SwordEIX</h1>
    <p class="lead">Have you been hacked? SwordEIX will show whether your details have appeared in known data breaches, and what to do about it.</p>
    <div class="btn-row"><a class="btn btn--primary" href="/contact/">Register interest</a></div></div>
    {slot("SwordEIX hero image")}
  </div>
</section>
<section class="section"><div class="wrap"><h2>What it will do</h2>
  <ol class="steps" style="margin-top:32px">
    <li><h3>Check an email</h3><p>See which known data breaches your email address appears in.</p></li>
    <li><h3>Check a password</h3><p>Find out if a password has appeared in leaked password lists, without it ever leaving your device.</p></li>
    <li><h3>Check a website</h3><p>See a website's breach history and your overall risk, with clear next steps.</p></li>
  </ol></div></section>
<section class="section section--alt"><div class="wrap"><h2>Security resources</h2>
  <p class="muted">[Links to SwordEIX security and identity-theft resources.]</p></div></section>
{cta("Be first to try SwordEIX", "Register your interest and we'll let you know when it launches.")}''', "/products/")

    # ---------- About ----------
    page("/about/", f"About | {SITE}", "About Effiqx: practical technology for small businesses in the Whitsundays.",
         f'''<section class="hero has-bg">{bg_slot("About header background")}
  <div class="wrap"><span class="eyebrow">About</span><h1>About Effiqx</h1>
  <p class="lead">[Our story: why Effiqx exists and who it's for.]</p></div>
</section>
<section class="section"><div class="wrap"><h2>What we stand for</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card"><div class="bar"></div><h3>Efficiency</h3><p>[What efficiency means to Effiqx.]</p></div>
    <div class="card"><div class="bar"></div><h3>Intelligence</h3><p>[What intelligence means to Effiqx.]</p></div>
    <div class="card"><div class="bar"></div><h3>Expertise</h3><p>[What expertise means to Effiqx.]</p></div>
  </div></div></section>
<section class="section section--alt"><div class="wrap"><h2>Our team</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card">{slot("Team photo")}<h3>[Name]</h3><p>[Role]</p></div>
  </div></div></section>
<section class="section"><div class="wrap"><h2>Experience and credentials</h2>
  <ul class="list-check"><li>[Certification or partnership]</li><li>[Certification or partnership]</li><li>[Years of experience]</li></ul></div></section>
{cta("Let's work together")}''', "/about/")

    # ---------- Resources ----------
    page("/resources/", f"Resources | {SITE}", "Guides and tips to help small businesses work more efficiently and stay secure.",
         f'''<section class="hero has-bg">{bg_slot("Resources header background")}
  <div class="wrap"><span class="eyebrow">Resources</span><h1>Guides and tips</h1>
  <p class="lead">Practical advice on efficiency, AI, Microsoft 365 and security for small businesses.</p></div>
</section>
<section class="section"><div class="wrap grid-2">
  <div>{slot("Featured article image")}</div>
  <div><span class="eyebrow">Featured</span><h2>[Featured article title]</h2><p class="muted">[Summary of the featured article.]</p></div>
</div></section>
<section class="section section--alt"><div class="wrap"><h2>All articles</h2>
  <div class="grid-3" style="margin-top:32px">
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Topic · summary]</p></div>
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Topic · summary]</p></div>
    <div class="card">{slot("Article image")}<h3>[Article title]</h3><p>[Topic · summary]</p></div>
  </div></div></section>
<section class="section"><div class="wrap grid-2">
  <div><h2>Free downloads</h2><p class="muted">[Checklist or guide offered in exchange for an email address.]</p></div>
  <form data-not-connected aria-label="Newsletter sign-up">
    <div class="field"><label for="nl-email">Get new guides by email</label><input id="nl-email" type="email" autocomplete="email" required></div>
    <button class="btn btn--primary" type="submit">Subscribe</button><p class="form-status" role="status"></p>
  </form>
</div></section>''', "/resources/")

    # ---------- Contact ----------
    opts = "".join(f"<option>{n}</option>" for _, n, _ in SOLUTIONS)
    page("/contact/", f"Contact and bookings | {SITE}", "Book a free consultation or get in touch with Effiqx.",
         f'''<section class="hero has-bg">{bg_slot("Contact header background")}
  <div class="wrap"><span class="eyebrow">Contact</span><h1>Let's talk</h1>
  <p class="lead">Book a free 30-minute consultation, or send us a message and we'll get back to you.</p></div>
</section>
<section class="section"><div class="wrap grid-2">
  <div>
    <h2>Book a consultation</h2>
    <p class="note">[Online booking calendar goes here once the booking tool is chosen, for example Microsoft Bookings or Calendly.]</p>
    <h2 style="margin-top:40px">Contact details</h2>
    <ul class="list-check"><li>Phone: {PHONE}</li><li>Email: {EMAIL}</li><li>ABN: {ABN}</li><li>Service area: Whitsundays, Queensland</li><li>Hours: [Business hours]</li></ul>
  </div>
  <form data-not-connected aria-label="Enquiry form">
    <h2>Send a message</h2>
    <div class="field"><label for="c-name">Name</label><input id="c-name" autocomplete="name" required></div>
    <div class="field"><label for="c-biz">Business name</label><input id="c-biz" autocomplete="organization"></div>
    <div class="field"><label for="c-email">Email</label><input id="c-email" type="email" autocomplete="email" required></div>
    <div class="field"><label for="c-phone">Phone</label><input id="c-phone" type="tel" autocomplete="tel"></div>
    <div class="field"><label for="c-topic">What do you need help with?</label><select id="c-topic"><option>Not sure yet</option>{opts}<option>SwordEIX</option></select></div>
    <div class="field"><label for="c-msg">Message</label><textarea id="c-msg" rows="5"></textarea></div>
    <button class="btn btn--primary" type="submit">Send message</button>
    <p class="form-status" role="status"></p>
  </form>
</div></section>
<section class="section section--alt"><div class="wrap"><h2>What happens next</h2>
  <ol class="steps" style="margin-top:32px">
    <li><h3>We reply</h3><p>We'll get back to you within [timeframe].</p></li>
    <li><h3>We talk</h3><p>A free 30-minute chat about your business.</p></li>
    <li><h3>You get a plan</h3><p>Clear next steps, with no obligation.</p></li>
  </ol></div></section>''')

    # ---------- Legal and 404 ----------
    for p, t in (("/privacy/", "Privacy policy"), ("/terms/", "Terms of use")):
        page(p, f"{t} | {SITE}", f"{SITE} {t.lower()}.",
             f'<section class="section"><div class="wrap"><h1>{t}</h1><p class="note">[{t} to be written before the site goes live.]</p></div></section>')
    page("/404.html", f"Page not found | {SITE}", "Page not found.",
         '<section class="section"><div class="wrap"><h1>Page not found</h1><p class="lead">Sorry, that page doesn\'t exist.</p><a class="btn btn--primary" href="/">Go to the home page</a></div></section>')


def apply_editor_changes():
    """Put back text and pictures changed in the Effiqx Site Editor, so a rebuild never undoes them.
    The editor commits its log to content/editor-edits.json (see packages/site-editor)."""
    import subprocess
    import sys
    edits = ROOT / "content" / "editor-edits.json"
    if edits.is_file():
        subprocess.run([sys.executable, str(ROOT / "packages" / "site-editor" / "tools" / "apply_edits.py"),
                        "--site", str(OUT), "--edits", str(edits)], check=True)


if __name__ == "__main__":
    build()
    apply_editor_changes()
    print("Built", sum(1 for _ in OUT.rglob("*.html")), "pages into", OUT)
