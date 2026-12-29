# Changelog

## Unreleased

## 0.2.1 (2026-12-29)

### Added
- Mihrab is in Nextcloud's app store: it is found under **Apps**, and Nextcloud tells of new versions and installs them. Whoever installed it from GitHub is offered the store's next version there too.

## 0.2.0 (2026-12-24)

### Added
- **Update**, in the settings: one press updates the app and the program it keeps. A new version is held to its checksum, and if Nextcloud does not take it, the one before is put back. `occ mihrab:update` does the same.
- The settings show which versions there are, and what is newer, also of a server. An administrator is told on the Mihrab page.
- **Look on GitHub once a week** now also updates the program, and is there for those who use a server.

### Changed
- Nextcloud asks for the password before the app or the program is downloaded, as it does for its own apps.
- The Quran page says that a recitation is kept once for everyone, and shows which are already on the server for whoever has not chosen them yet.
- Music players get each recitation as a playlist under its reciter's name, and one artist, Quran, instead of every reciter among the artists. **Show reciters as playlists** on the Quran page turns it off, for each person, and reciters are artists with albums as in 0.1.0. After updating, sync or refresh the library in the player.

### Fixed
- A recitation chosen in the moment unused ones are being deleted is not deleted with them.

## 0.1.0 (2026-12-23)

### Added
- Today's prayer times on the dashboard and on a page with the month, for the city each person chooses.
- The page opens on a countdown to the next prayer, and to sunrise, Islamic midnight or the last third of the night when one of them comes first.
- The times come from mihrab-cli, as a server (`mihrab serve`) or as a program on the same machine, which the app can download itself.
- The Quran in music players: a server that speaks Subsonic, with the recitations each person chooses of the 59 in the Mihrab app, a key for each player, covers and tags. They are downloaded to the server first and played from there. It is only read.
- `occ mihrab:download`.
- **Look for it** finds a server on the machine Nextcloud's container runs on, as on HexOS and TrueNAS.
- `occ mihrab:status`, `mihrab:connect` and `mihrab:install`.
- English, Swedish and Arabic.
