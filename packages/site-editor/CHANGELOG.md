# Changelog

## 0.3.1 (2026-12-20)

- Section background colours: click an empty part of a section (or a section's text, then Section background)
  and pick a website colour or any colour, or go back to the design's colour. The footer works the same way
  and changes on every page. Kept through rebuilds by apply_edits.py, and works with Undo.
- Undo and Redo buttons (also Ctrl+Z and Ctrl+Y) that step back and forward through every change since the last
  save: typing (grouped like Word), formatting, tables, sections, pictures, links and page settings.
- Licence keys are now checked on hosts without the PHP sodium extension (built-in checker), so no more
  "sodium is missing" warning. sodium is still used when the host has it.
- INSTALL: how to turn on sodium in cPanel (Select PHP Version > Extensions).

## 0.3.0 (2026-12-20)

Word-style editing, and the editor becomes a paid add-on.

- Licence key per website (signed by Effiqx, tied to the domain, optional end date). Without a valid key saving is
  turned off; reminder from 30 days before the end, then 14 days' grace. Settings > Licence shows the status.
- `tools/make_licence.php` (Effiqx only) makes keys and keeps a register. `build_release.py` builds the customer zip.
- `INSTALL.md`: installing on a customer's website.
- The editor checks the PHP extensions it needs and says which are missing.

- Toolbar across the top: paragraph style, font, size, bold, italic, underline, strikethrough, superscript, subscript,
  text colour, alignment, bullets, numbering, link, insert, remove section and clear formatting.
- Styles come from the website's design (`/* site-editor-styles: Label=tag.class; ... */`), fonts from `:root`
  font variables (`/* site-editor-fonts: ... */`). Sizes are relative (em), so text still scales on phones.
- Links: add, change or remove links in text, with an "Open in a new window" option. Buttons and links have the same option.
- Insert paragraphs, headings, bulleted and numbered lists and tables below any section; remove sections.
- Tables: rows and columns above, below, left and right, delete row or column, header row on or off,
  borders (hidden, thin, medium, thick, dashed, dotted, double) in any colour, cell and row colours.
- Pictures: resize as a share of the available width, so they still shrink on phones; "Automatic size" resets.
- Simple lists and tables in the main area are now edited as a whole (their keys change from `main/li:n` to `main/ul:n`).
- Structure changes are logged by their exact HTML, and `apply_edits.py` re-applies them after a rebuild.

## 0.2.0 (2026-12-20)

- **Colours page** (admins): change the website's colours with colour pickers and a live preview, then save once.
  Works with any site that declares colours as CSS variables in `:root`. Friendly names come from a
  `/* site-editor-colors: --bg=Page background; ... */` comment. Pages' `?v=` style links are updated so browsers load the new colours.
- **Text colour** while editing: colour selected words (or a whole item) with the website's own colours, or any other colour.
  Theme colours are saved as `var(--name)`, so they follow later colour changes.
- The save result pops up beside the Save button.

## 0.1.0 (2026-12-19)

First version.

- Click-to-edit text, links, buttons and pictures on any static HTML page, plus page titles and descriptions.
- Header and footer changes apply to every page with the same content.
- First-run setup protected by a one-time code; admin and editor roles; password change.
- Backup before every save, history and one-click restore.
- Image uploads (JPG, PNG, GIF, WebP).
- Optional GitHub sync (one commit per save) and `tools/apply_edits.py` for generated sites.
- White-label editor name.
