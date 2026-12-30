# Screenshots

Takes the screenshots for WordPress.org (`.wordpress-org/screenshot-*.png`) and for the documentation (`docs/assets/screenshots`). Nothing in this folder is part of the release.

```bash
# Once: npm ci && npx playwright install chromium
npm run screenshots

# Only some of them
npm run screenshots -- liste kacheln
```

The script starts its own German test site (WordPress Playground, port 8882, other port: `ET_SHOTS_PORT`) and overwrites the pictures. It takes a few minutes.

| File | Content |
|------|---------|
| `run.js` | Takes the pictures; the order of `NAMES` is the number on WordPress.org |
| `demo-host.php` | Made-up events, answers instead of the calendar host |
| `images/` | Drawings for the events, made for this project |
| `blueprint.json` | Test site: language, themes, pages, widget |

## Rules

- **No real events.** Names, contact details and images of real events must not appear in the pictures.
- The number of pictures and the captions in `readme.txt` (`== Screenshots ==`) must match, also in the translations in `languages/readme-translations`.
- The dates follow the current day, so every run changes the pictures. Commit them only if the design has changed.
- In the picture of the settings page the script replaces the address of the test site with `https://www.example.org` and hides the notice of the first visit.
