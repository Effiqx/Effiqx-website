# Effiqx website

The Effiqx business website (live domain: effiqx.com; test address: site.effiqx.com).

Status: **in preparation**. Not launched or promoted. All graphics and backgrounds
are labelled placeholders (dashed boxes) until Effiqx supplies the artwork, and
text in [square brackets] is content still to be written. The site plan is in
SharePoint: Effiqx Website > Project Management > Planning and Requirements.

## What's here

- `public/` – the finished website (plain HTML, CSS and a little JavaScript). This is what gets uploaded.
- `tools/build.py` – generates every page in `public/` from one shared header, footer and page list.
- `.cpanel.yml` – tells cPanel where to copy the site when you deploy.
- `packages/site-editor/` – the Effiqx Site Editor, a standalone package that lets you edit the site in the browser at `/editor/`. It can be reused on other sites (see its README).
- `content/editor-edits.json` – created by the Effiqx Site Editor's GitHub sync: a log of changes made in the editor, re-applied by `tools/build.py` so a rebuild keeps them.

## Pages

Home, Solutions (+ 5 solution pages), Products, SwordEIX (coming-soon placeholder),
About, Resources, Contact, Privacy policy, Terms of use, 404.

## Making changes

**Words, links and pictures:** sign in at `https://site.effiqx.com/editor/`, click what you want to change, and press Save.
Changes go live straight away (and are copied to GitHub once GitHub sync is set up in the editor's Settings).

**Layout, styling and new pages:**

1. Edit `tools/build.py` (or `public/assets/css/site.css` for styling).
2. Run `python3 tools/build.py`. It re-applies changes made in the Effiqx Site Editor.
3. Commit and push to `main`.

## Deploying with cPanel (VentraIP)

One-time setup:
1. cPanel > Domains > Create a new domain: `site.effiqx.com` (untick "share document root").
   Note its document root and make sure `.cpanel.yml` uses the same path.
2. Because this repository is private, give cPanel read access:
   cPanel > SSH Access > Manage SSH Keys > Generate a new key, then add the **public** key
   in GitHub > this repo > Settings > Deploy keys (read-only).
3. cPanel > Git Version Control > Create > Clone `git@github.com:Effiqx/effiqx-website.git`.

Each update: cPanel > Git Version Control > Manage > Pull or Deploy >
**Update from Remote**, then **Deploy HEAD Commit**.

## Before going live

- Replace placeholders with supplied graphics and final text.
- Add ABN, phone and email in `tools/build.py` (no physical address).
- Connect the contact and newsletter forms (they currently show a "not connected yet" message).
- Remove the `noindex` meta tag, `X-Robots-Tag` header and the `robots.txt` block.
- Point `.cpanel.yml` and the domain at effiqx.com.
- Add `Disallow: /editor/` to `robots.txt` when the `Disallow: /` block is removed.
