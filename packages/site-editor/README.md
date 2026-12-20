# Effiqx Site Editor

A small, self-contained editor for static websites. Owners sign in at `yoursite.com/editor/`,
click any heading, paragraph, button, link or picture on a page, change it, and press **Save**.

- **Works on any static HTML site.** No database and no changes to the site's pages are needed: it finds the editable parts by itself.
- **Runs on ordinary cPanel hosting.** PHP 7.4 or newer, with the standard `curl`, `dom`, `fileinfo` and `mbstring` extensions.
- **Safe to hand to customers.** Sign-in with throttling, a one-time setup code, CSRF protection, cleaned input (no scripts can be added), image-only uploads, and a backup of every page before every save with one-click restore.
- **White-label.** The editor's name and the website name are settings, so it can be branded per customer.
- **Plays well with Git deploys.** Optional GitHub sync commits every save to the site's repository, and `tools/apply_edits.py` re-applies edits after a site generator rebuilds the pages.

**Paid add-on:** each website needs a licence key from Effiqx (see `INSTALL.md`). Without a valid key for the
website's domain, the editor opens but saving is turned off; the website itself is never affected. Test copies on
`localhost` need no key. Keys are made with `tools/make_licence.php` and Effiqx's private signing key, which is
never stored in this repository. `python3 build_release.py` builds the customer download zip.

Version: see `editor/lib/App.php` (`App::VERSION`). Changes are listed in `CHANGELOG.md`.

## What's in the package

| Path | What it is |
| --- | --- |
| `editor/` | The editor. Copy this folder into the website's root as `/editor/`. |
| `tools/apply_edits.py` | For sites built by a generator: re-applies saved edits after a rebuild. |

## Installing on a site

1. Copy `editor/` into the site's web root, so `index.php` is at `/editor/index.php`.
   (With cPanel Git deploys, add a copy step to `.cpanel.yml`; see the Effiqx website's file for an example.)
2. Open `https://yoursite.com/editor/`. It shows the path of its **data folder** and asks for a setup code.
3. In cPanel > File Manager, open `SETUP-CODE.txt` in that data folder, and type the code on the setup page.
   Choose the website name, a user name and a password. The code file is deleted once setup is done.
4. Optional but recommended for sites deployed from GitHub: **Settings > GitHub sync** (see below).

### Where private data lives

Accounts, settings, the GitHub token, backups, the activity log and the edits log are kept in a data folder
**next to** the website folder, never inside it. For a site in `/home/acct/site.example.com/`, that is
`/home/acct/site.example.com-editor-data/`. So it is never served to visitors and never overwritten by a deploy.

To use a different folder, create `editor/data-path.php` containing `<?php return '/home/acct/my-editor-data';`.
If the editor cannot create a folder outside the web root, it falls back to `editor/data/`, locked with `.htaccess`.

## What can be edited

Inside `<main>`, `<header>` and `<footer>`:

- Text in headings, paragraphs, list items, buttons, links, labels, table cells, FAQ summaries and similar,
  wherever the element holds only text and simple formatting (bold, italic, links).
- Link and button destinations.
- Pictures (`<img>`): replace by uploading or by address, and edit the description (alt text).
- Each page's title and search description.
- Word-style formatting of selected words: font, size, colour, bold, italic, underline, strikethrough, superscript and subscript.
- Paragraph styles from the site's design, alignment, bullets and numbering, links (with "open in a new window").
- New paragraphs, headings, lists and tables below any section in the main area; removing sections.
- Tables: rows, columns, header row, borders (including hidden), border colour and style, cell and row colours.
- Picture size, as a share of the available width so pictures still shrink on phones.
- **Colours page** (admins): the website's colours, with a live preview. The editor lists the CSS variables in `:root { ... }`
  that hold colours (hex, `rgb()`, `rgba()`, including colours inside gradients). Give them friendly names, and choose which
  appear, with a comment in the CSS file:

  ```css
  /* site-editor-colors: --bg=Page background; --text=Main text; --accent=Buttons and links */
  /* site-editor-fonts: --display=Headings font; --body=Main font */
  /* site-editor-styles: Lead paragraph=p.lead; Tick list=ul.list-check */
  ```

  Paragraph, Heading (h2), Subheading (h3), Small heading (h4), Quote, Bulleted list and Numbered list are always offered.
  Give `main table`, `main th`, `main td` and `main blockquote` some styling in the site's CSS so inserted tables and quotes match the design.

Header and footer parts are shown with an orange outline: changing them changes every page that has the same content there.

Site builders can fine-tune this with two optional attributes:

- `data-edit="name"` makes any element editable as one block of text, with a stable name.
- `data-noedit` turns editing off for an element and everything inside it.

Edits are spliced into the page's HTML exactly where they belong. The rest of the file is left byte-for-byte as it was.

## GitHub sync

If the site is deployed from a GitHub repository (for example with cPanel Git Version Control), a deploy copies
the repository's files over the live site and would undo edits made in the editor. GitHub sync prevents that: every
save is also committed to the repository, along with an edits log.

1. On GitHub: Settings > Developer settings > Personal access tokens > **Fine-grained tokens** > Generate new token.
   Choose **Only select repositories** and pick the site's repository. Under Repository permissions set
   **Contents: Read and write**. Choose an expiry and copy the token.
2. In the editor: **Settings > GitHub sync**. Tick the box, fill in the owner, repository, branch, the folder in the
   repository that holds the website (eg. `public`, or blank if the site is at the top level), and paste the token.
3. Save. The editor checks the connection straight away.

If GitHub can't be reached, the save still goes live, the files are queued, and a banner offers **Retry**.

## Sites built by a generator

If the pages are produced by a build script, run the script, then:

```
python3 tools/apply_edits.py --site public --edits content/editor-edits.json
```

It finds each edited part by the editor's key (eg. `main/h2:3`). If the generator has moved things, it looks for the
part whose text still matches what it was before the edit. Anything it can't place is reported and left as built.

## Security notes

- Passwords are stored with PHP's `password_hash`. Five failed sign-ins from one address lock it out for 15 minutes.
- Sessions expire after 2 hours idle; cookies are `HttpOnly`, `SameSite=Strict`, and `Secure` on HTTPS.
- Every change is cleaned on the server: only text and `strong`, `em`, `b`, `i`, `u`, `br`, `small`, `sup`, `sub`, `mark`, `s`
  and `a` (http, https, mailto, tel or site links) are kept.
- Uploads must be real JPG, PNG, GIF or WebP images under 8 MB, get a random file name, and the uploads folder
  refuses to run scripts.
- The editor's pages send `noindex`, a strict Content Security Policy and `X-Frame-Options: SAMEORIGIN`.
- Two people saving the same page at once can't overwrite each other: the second is asked to reload.

## Roadmap ideas

- Add, remove and reorder repeating items (cards, list items, FAQ entries).
- Edit the site's own form settings (where enquiries are sent).
- A central dashboard for managing many customer sites.
