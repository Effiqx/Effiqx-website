# Installing the Effiqx Site Editor on a customer's website

The Effiqx Site Editor is a paid add-on. Each website needs its own licence key from Effiqx.

## What the website needs

- A plain HTML website (pages ending in `.html`), on hosting with **PHP 7.4 or newer** (cPanel hosting is ideal).
- PHP extensions `dom`, `mbstring`, `fileinfo` and `curl`. These are on by default on most hosts.
- `sodium` is recommended (faster licence checks). If it is off, the editor checks keys itself. To turn it on in cPanel: Select PHP Version, then Extensions, tick `sodium`.
- The site's pages should have `<main>`, `<header>` and `<footer>` sections. Text outside them isn't offered for editing.

## 1. Make the licence key (Effiqx)

Make a key for the customer's domain (see `tools/make_licence.php`, or ask Claude in the Effiqx Website project).
A key covers the domain with and without `www.`. Add test addresses as extra domains if the customer needs them.

## 2. Upload the editor

1. In the customer's cPanel, open **File Manager** and go to the website's folder (often `public_html`).
2. Click **Upload** and upload `effiqx-site-editor-<version>.zip`.
3. Right-click the zip, choose **Extract**, then delete the zip.
4. Open the extracted `effiqx-site-editor-<version>` folder. Move its **`editor`** folder into the website's folder,
   so the editor ends up at `public_html/editor/`. You can delete the rest of the extracted folder.

## 3. Set it up

1. Open `https://customer-site.com/editor/`. The page shows where the editor keeps its private data, usually a folder
   next to the website's folder, for example `/home/account/public_html-editor-data/`.
2. In File Manager, open `SETUP-CODE.txt` in that folder and copy the code.
3. Back on the setup page, enter the code, the website's name, and a user name and password for the first admin.
4. Go to **Settings**, paste the licence key into **Licence**, and save. The Licence section should say "Licensed to …".
5. Optional: change **Name of this editor** to show the customer's own branding.
6. Add the customer's staff under **Users** (Editors can edit pages, Admins can also change colours, users and settings).

## 4. If the website is deployed from GitHub

A deploy copies the repository over the live site and would undo the customer's edits. Turn on
**Settings > GitHub sync** with a fine-grained token for that one repository (Contents: Read and write).
Every save is then committed to the repository. If the pages are made by a build script, run
`tools/apply_edits.py` after the build (see README.md).

You can also ship the key with the deploy instead of typing it in Settings: copy it into a file named
`licence.key` inside the `editor` folder.

## Updating to a new version

Replace the `editor` folder's files with the new version's (keep `licence.key` if you used one).
Accounts, settings and backups are in the data folder, so they are not affected.

## When the licence ends

The editor shows a reminder from 30 days before the end date. After the end date there are 14 days' grace,
then saving is turned off until a new key is entered. The website itself keeps working normally.

## Moving or removing

- To move the licence to a new domain, make a new key for that domain.
- To remove the editor, delete the `editor` folder and the editor data folder. The website is unaffected.
