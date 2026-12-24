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
   server's address, to download the recitations people have chosen, and for
   GitHub when an administrator asks for a download, an update or the weekly
   check.
5. **Nothing is relayed.** A recitation is downloaded to the server whole
   (`Downloads`), and players are given only what is on its disk. No request
   from a player may ever lead to one to the recordings' source.
   And **it is only read**: what would change something is refused
   (`Subsonic::CHANGES`), what a player reports is not kept, and only what a
   person has chosen is there for them. A key is stored hashed and encrypted,
   and shown once.
6. **The recitations are mihrab-cli's catalogue**, which is the Mihrab app's
   list, all of it. What a player is told and the tag in the file are made
   from the same record, with the length and size of the file that is here. A
   new recitation is added there, then given its cover with
   `scripts/covers.py`.
7. **Wording**: "matches the published timetable", never "official", "the
   only" or "the first". Mihrab is independent of every authority.
   The app's name is *Mihrab*, in Arabic محراب, and nothing after it.

- Straight to `main`; commits are authored by the maintainer alone, with no
  `Co-Authored-By`, session links or "Generated with …" lines.
- No build step: plain PHP, CSS and JavaScript on Nextcloud's public API.
- A text is added to `l10n/*.json` and `l10n/*.js` in every language;
  `tests/unit/TranslationsTest.php` finds one that is missing.
- Before you are done: `composer lint && composer test`, and look at the page,
  the widget and the settings in the oldest and newest Nextcloud supported.
- **Updates** (`Updates`): the app replaces its own files only when an
  administrator presses the button or runs `occ mihrab:update`, never by itself,
  and never when it is from Nextcloud's app store, which does that. It asks
  GitHub for `mihrab.tar.gz` and `SHA256SUMS.txt` by those names: installed
  versions cannot be told of others.
- A release only when the maintainer asks: `node scripts/release.mjs <version>`,
  once CI is green on `main`. It puts the package on GitHub; the Nextcloud app
  store is a step of its own ([docs/store.md](docs/store.md)), and also only when asked.
