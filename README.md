# Mihrab for Nextcloud

[![Nextcloud App Store](https://img.shields.io/badge/Nextcloud_App_Store-Mihrab-0082C9?style=flat&logo=nextcloud&logoColor=white)](https://apps.nextcloud.com/apps/mihrab)
[![Latest release](https://img.shields.io/github/v/release/MihrabHQ/mihrab-nextcloud?label=release&color=0E4D41&style=flat)](https://github.com/MihrabHQ/mihrab-nextcloud/releases/latest)
[![License: AGPL-3.0-or-later](https://img.shields.io/badge/license-AGPL--3.0--or--later-0E4D41?style=flat)](LICENSE)
[![Nextcloud 32–35](https://img.shields.io/badge/Nextcloud-32%E2%80%9335-0082C9?style=flat)](appinfo/info.xml)
[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat)](composer.json)
[![CI](https://img.shields.io/github/actions/workflow/status/MihrabHQ/mihrab-nextcloud/ci.yml?branch=main&label=tests&style=flat)](https://github.com/MihrabHQ/mihrab-nextcloud/actions/workflows/ci.yml)

**Open-source, offline-first Islamic prayer times (`Salah` / `Salat` / `Namaz`), Hijri calendar & monthly timetable app, Nextcloud Dashboard widget, and self-hosted Quran OpenSubsonic / Subsonic music server for Nextcloud.**

Prayer times for the city each person chooses, on the Nextcloud dashboard and on a page of their own, and the Quran in any Subsonic music player — served directly from your own Nextcloud (Nextcloud 32 to 35).

**[Get it in the Nextcloud App Store](https://apps.nextcloud.com/apps/mihrab)**

![The page with today's times](docs/img/page.png)

The times come from [`mihrab-cli`](https://github.com/MihrabHQ/mihrab-cli), which matches the published timetables of 28 national and regional authorities to the minute — including Diyanet (Türkiye & worldwide), Islamiska Förbundet (Sweden), Saudi Arabia's Umm al-Qura, Morocco's Habous, Algeria, Indonesia's Kemenag, Egypt (EGAS), Norway, the Gulf states, UK Wifaqul Ulama, Pakistan (Banuri Town), Iran (Tehran), Austria (IGGÖ), South Africa (MJC), and more — and says so when it cannot.

### What it does at a glance

- **Dashboard widget & full prayer page:** Today's five prayers (`Fajr`, `Dhuhr`, `Asr`, `Maghrib`, `Isha`) plus `Sunrise`, Islamic **midnight**, and the **last third of the night**; a live countdown and progress bar to the next prayer; the **Hijri date** (using the authority's own Hijri calendar where available, and noting predicted months); and a navigable **monthly timetable** with today and Friday highlights.
- **Per-user settings & admin default:** Every Nextcloud user chooses their own city (by name or coordinates), Asr calculation (`printed`, `Shāfiʿī/Mālikī/Ḥanbalī`, or `Ḥanafī`), and 24-hour or 12-hour clock; administrators can set a default city for everyone.
- **Self-hosted Quran OpenSubsonic / Subsonic server:** 59 complete recitations by 50 reciters across four riwāyāt (`Ḥafṣ`, `Shu'bah`, `Warsh`, `Qālūn`; `murattal`, `mujawwad`, `muallim`) with in-browser audio preview, live reciter/reading search, background downloads, per-player revocable keys with last-used tracking, and read-only streaming to **Symfonium, Tempo, Amperfy, Feishin, DSub, Substreamer, and Home Assistant Music Assistant**.
- **Built for real Nextcloud homes & homelabs:** Plain PHP/CSS/JS with zero build step; works on Docker Compose, Nextcloud All-in-One (AIO), TrueNAS, HexOS, Unraid, Synology, CasaOS, Kubernetes, Snap, and bare-metal Linux; one-click updates (`occ mihrab:update`), full `occ` CLI management, multi-user storage deduplication & quotas, and **English, Arabic (RTL), and Swedish** translations.

![Choosing recitations for a music player](docs/img/quran.png)

## Install it

In Nextcloud, open **Apps**, look for **Mihrab** and press **Download and enable**. Nextcloud then tells of new versions and installs them. It is [Mihrab in the Nextcloud App Store](https://apps.nextcloud.com/apps/mihrab).

Without the app store: take `mihrab.tar.gz` from the [latest release](https://github.com/MihrabHQ/mihrab-nextcloud/releases/latest), unpack it into Nextcloud's `custom_apps` folder (`apps`, where there is no such folder), and enable **Mihrab** under **Apps**, or with `occ app:enable mihrab`:

```sh
cd /var/www/html/custom_apps
curl -fsSL https://github.com/MihrabHQ/mihrab-nextcloud/releases/latest/download/mihrab.tar.gz | tar -xz
```

The files should belong to the user the web server runs as, such as `www-data`.

## Update it

Installed from the app store, the app is updated by Nextcloud, under **Apps**. What follows is for one from GitHub, and for the mihrab program.

**Administration settings → Mihrab → Update.** It is there when there is something newer; until then, the same place has **Look for updates**. One press updates the app and, where it keeps one, the mihrab program. In a terminal, `occ mihrab:update` does the same, and `--check` only looks.

- The new version is held to its release's checksum. If Nextcloud does not take it, the one before is put back.
- With **Look on GitHub once a week** on, the program and its timetables keep themselves up to date, and an administrator is told on the Mihrab page of a newer app.
- A **server** is updated where it runs. The settings say when there is a newer one, and link to [how, on each platform](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#update).
- **From 0.1.0**, which has no such button, do as in [Install it](#install-it) once more.

## Connect it

The app needs [mihrab-cli](https://github.com/MihrabHQ/mihrab-cli), and reaches it in one of two ways. Both give the same times. Under **Administration settings → Mihrab**:

- **A server** beside Nextcloud: start it, and press **Look for it**.
- **A program** on Nextcloud's own machine: press **Download and use it**.

| Your Nextcloud | Easiest way | Address |
|---|---|---|
| **Docker Compose** (the `nextcloud` image, LinuxServer and others) | A server in the same Compose file | `http://mihrab:3847` |
| **All-in-One** | A server on the `nextcloud-aio` network | `http://mihrab:3847` |
| **HexOS, TrueNAS, Unraid, Synology, CasaOS** | A server as an app or container of its own, with its port open | `http://<the machine's address>:3847` |
| **Kubernetes** | A server as a Deployment with a Service | `http://mihrab.<namespace>:3847` |
| **Snap** | A server on the same machine | `http://127.0.0.1:3847` |
| **Directly on Linux** (Apache or nginx, NextcloudPi, a VM) | The program | none needed |
| **Web hosting without a terminal** | The program, if the host lets PHP start programs; otherwise a server elsewhere | |

- **[Connect the app to mihrab-cli](docs/connect.md)**: both ways step by step, `occ`, and what to do when it does not connect.
- **[Install a server](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#the-server)**: menu by menu for each of these.

## For each person

- **Today & live countdown**: The Mihrab page shows today's five prayers, sunrise, Islamic midnight, and the last third of the night, with a live countdown and progress rail between prayers, plus a card explaining the timetable authority, certification status, Hijri calendar (noting when a month is predicted), and local time zone.
- **Monthly timetable**: Browse previous and next months in a clean table with today and Fridays highlighted.
- **City**: Search by name, or give a latitude and longitude. Several cities can share a name, so each is shown with its country. Administrators can also set a default **City for everyone** for users who have not picked their own yet.
- **Asr & clock**: Choose Asr as the timetable prints it, or by either opinion (`Shāfiʿī, Mālikī and Ḥanbalī` / `Ḥanafī`), and a 24-hour or 12-hour clock.
- **On the dashboard**: Customize → Prayer times. It reloads automatically and appears in Nextcloud clients that show dashboard widgets.

Reminders and a calendar come from `mihrab-cli` itself: [Talk messages and CalDAV calendar sync](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/homelab.md#3-nextcloud).

## The Quran in a music player

The app is a read-only music server that speaks **Subsonic / OpenSubsonic** (also compatible with players that list **Navidrome**): Symfonium, DSub, Tempo, Substreamer, Amperfy, Feishin, Home Assistant Music Assistant, and others.

1. Open **Mihrab → Quran**, filter by reciter or reading, preview a reciter right in the browser, and choose the recitations you want. They are the ones the Mihrab app has: 59, by 50 reciters, in Hafs, Shu'bah, Warsh and Qalun, murattal, mujawwad and muallim.
2. They are downloaded to your server. The page shows how far each has come; close it if you like, and the background jobs go on with it.
3. **Make a key** for each player. It is shown once, and the list tracks when each key was created and last used.
4. In the player, add a server of the kind Subsonic, OpenSubsonic, or Navidrome, with the address and user name on the page, and the key as the password. A player that asks for an API key takes the same key alone.

A recitation is a playlist under its reciter's name, and a surah a track with its own number, 1 to 114. The reciters are not among your player's artists: those get one entry, Quran. If you would rather have each reciter as an artist and his recitations as albums, turn off **Show reciters as playlists** on the same page, then sync or refresh the library in the player. Each recitation has its cover, exact lengths and sizes, and the file itself carries the same tags, so a surah downloaded for a trip is named as it was on the server. Someone who uses Nextcloud in Arabic gets the names in Arabic. A search finds a surah in either language.

- **It is played from your server, and only from there.** A player has a recitation once all of it is downloaded. Nothing is fetched because somebody plays something.
- **One copy for everyone.** A recitation is downloaded and stored on the server once, however many people choose it. One that somebody else has chosen is ready at once for the next person, and it stays for them when the first person removes it or their account is deleted.
- **It is only read.** The playlists it gives cannot be changed from a player; a new playlist, star, rating or queue sent by a player is refused, and nothing a player reports about what is played is kept. Playlists a player keeps on the device itself still work.
- **A key opens only this.** It is not your Nextcloud password and does not open your files. Delete it on the same page, and its player stops working at once.
- **Space & cleanup.** Most recitations are 1 to 2 GB, and all of them about 100 GB. The administrator sets how much is allowed (`None`, `5 GB` to `100 GB`, or `No limit`; `20 GB` unless changed) and can delete unchosen recordings manually from **Administration settings → Mihrab**. When there is not room for a new one, those nobody has chosen any more are deleted for it; one somebody has chosen never is. They are in Nextcloud's data directory, under `appdata_…/mihrab-quran`, and are left there if the app is removed.
- Each player that is playing holds one PHP worker while the sound is sent, as a file download does.
- Some players put the key in the address they ask, so it can end up in your web server's log. The key can be deleted at any time.

The recordings are whole surahs from [mp3quran.net](https://mp3quran.net), as their reciters recorded them. Two reciters, Aziz Alili and Karim Mansouri, are only to be had ayah by ayah, from [EveryAyah.com](https://everyayah.com), and are joined on your server. Al-Bu'ayjan's recording has no whole surah 20, so his album is without it.

## Command line (`occ`)

| Command | What it does |
|---|---|
| `occ mihrab:status` | Show whether Nextcloud is connected to a `mihrab-cli` server or program, and its version |
| `occ mihrab:connect [url]` | Connect to a Mihrab server at `url`, auto-detect one if omitted, or pass `--program` to use the local binary |
| `occ mihrab:install` | Download (or update) the released `mihrab-cli` program for this machine, verified by checksum, and use it |
| `occ mihrab:update [--check]` | Update the app and managed `mihrab-cli` program to the latest releases (`--check` only checks) |
| `occ mihrab:download` | Download chosen Quran recitations immediately instead of waiting for background cron jobs |

## Languages

The interface is translated into **English**, **Arabic** (`ar`, with full RTL layout and Arabic reciter/surah names in Subsonic), and **Swedish** (`sv`).

## Privacy

Nothing is counted, reported or looked up. Nextcloud asks the server you name, with a person's city and never who they are; GitHub is asked only when an administrator presses **Download** / **Update**, or turns on the weekly check. Recordings are downloaded from mp3quran.net and EveryAyah.com by Nextcloud itself, once: those sites see your server's address and which recitation, and not who chose it, nor when anybody listens.

## Related projects

- [**Mihrab**](https://github.com/MihrabHQ/Mihrab) — the open-source prayer times, Quran, and hadith app for Android, iOS, macOS, Linux, Windows, and Web.
- [**mihrab-cli**](https://github.com/MihrabHQ/mihrab-cli) — the offline-first prayer times CLI, status-bar widget (Waybar, Polybar, tmux, Starship), and self-hosted Docker / Home Assistant / Nextcloud / OpenSubsonic server that powers this app.
- [**mihrab-methods**](https://github.com/MihrabHQ/mihrab-methods) — the underlying prayer-time calculation library (TypeScript, Python, Swift, Kotlin, Dart) and free HTTP API.

Mihrab is independent and not affiliated with any religious authority.

## Licence

[AGPL-3.0-or-later](LICENSE)
