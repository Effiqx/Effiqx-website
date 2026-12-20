# Changelog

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
