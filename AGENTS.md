# AGENTS.md

Short guide for anyone working in `MihrabHQ/mihrab-nextcloud`.

1. **Not one minute is worked out here.** Every time, date, status and Hijri
   date is what [mihrab-cli](https://github.com/MihrabHQ/mihrab-cli) prints.
   Something missing is added there first.
2. **Both ways of reaching it give the same.** `ServerSource` and
   `ProgramSource` answer the same questions; a change to one is made to both,
   and `scripts/integration.sh` holds them together.
3. **Which program is run is never set from a web page**, only from
   config.php. It is started without a shell and without Nextcloud's own
   environment.
4. **No analytics, no location lookup.** The network is used only for the
   server's address, and for GitHub when an administrator asks for a download
   or the weekly check.
5. **Wording**: "matches the published timetable", never "official", "the
   only" or "the first". Mihrab is independent of every authority.

- Straight to `main`; commits are authored by the maintainer alone, with no
  `Co-Authored-By`, session links or "Generated with …" lines.
- No build step: plain PHP, CSS and JavaScript on Nextcloud's public API.
- A text is added to `l10n/*.json` and `l10n/*.js` in every language;
  `tests/unit/TranslationsTest.php` finds one that is missing.
- Before you are done: `composer lint && composer test`, and look at the page,
  the widget and the settings in the oldest and newest Nextcloud supported.
- A release to the Nextcloud app store only when the maintainer asks.
