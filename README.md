# Mihrab for Nextcloud

Prayer times for the city each person chooses, on the dashboard and on a page of their own, and the Quran in any music player, served by your own Nextcloud.

![The page with today's times](docs/img/page.png)

The times come from [mihrab-cli](https://github.com/MihrabHQ/mihrab-cli), which matches the published timetables of 28 national and regional authorities to the minute, and says so when it cannot. Nextcloud 32 to 35.

![Choosing recitations for a music player](docs/img/quran.png)

## Install it

It is not in the Nextcloud app store yet. Take `mihrab.tar.gz` from the [latest release](https://github.com/MihrabHQ/mihrab-nextcloud/releases/latest), unpack it into Nextcloud's `custom_apps` folder (`apps`, where there is no such folder), and enable **Mihrab** under **Apps**, or with `occ app:enable mihrab`:

```sh
cd /var/www/html/custom_apps
curl -fsSL https://github.com/MihrabHQ/mihrab-nextcloud/releases/latest/download/mihrab.tar.gz | tar -xz
```

The files should belong to the user the web server runs as, such as `www-data`.

## Update it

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

- **City**: search by name, or give a latitude and longitude. Several cities can share a name, so each is shown with its country.
- **Asr** as the timetable prints it, or by either opinion, and a 24 or 12-hour clock.
- **On the dashboard**: Customize → Prayer times. It is also in the Nextcloud apps that show dashboard widgets.

Reminders and a calendar come from mihrab-cli itself: [Talk messages and calendar sync](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/homelab.md#3-nextcloud).

## The Quran in a music player

The app is a music server that speaks Subsonic, which many players do: Symfonium, DSub, Tempo, Substreamer, Amperfy, Feishin, Music Assistant and others.

1. Open **Mihrab → Quran** and choose recitations. They are the ones the Mihrab app has: 59, by 50 reciters, in Hafs, Shu'bah, Warsh and Qalun, murattal, mujawwad and muallim.
2. They are downloaded to your server. The page shows how far each has come; close it if you like, and the background jobs go on with it.
3. **Make a key** for the player. It is shown once.
4. In the player, add a server of the kind Subsonic or OpenSubsonic, with the address and user name on the page, and the key as the password. A player that asks for an API key takes the same key alone.

A recitation is a playlist under its reciter's name, and a surah a track with its own number, 1 to 114. The reciters are not among your player's artists: those get one entry, Quran. If you would rather have each reciter as an artist and his recitations as albums, turn off **Show reciters as playlists** on the same page, then sync or refresh the library in the player. Each recitation has its cover, exact lengths and sizes, and the file itself carries the same tags, so a surah downloaded for a trip is named as it was on the server. Someone who uses Nextcloud in Arabic gets the names in Arabic. A search finds a surah in either language.

- **It is played from your server, and only from there.** A player has a recitation once all of it is downloaded. Nothing is fetched because somebody plays something.
- **Once for everyone.** What two people choose is downloaded once.
- **It is only read.** The playlists it gives cannot be changed from a player; a new playlist, star, rating or queue sent by a player is refused, and nothing a player reports about what is played is kept. Playlists a player keeps on the device itself still work.
- **A key opens only this.** It is not your Nextcloud password and does not open your files. Delete it on the same page, and its player stops working at once.
- **One copy for everyone.** A recitation is on the server once, however many people have it. One that somebody else has chosen is there at once for the next person, and it stays for them when the first one takes it away or their account is deleted.
- **Space.** Most recitations are 1 to 2 GB, and all of them about 100 GB. The administrator sets how much is allowed, 20 GB unless changed. When there is not room for a new one, those nobody has chosen any more are deleted for it; one somebody has chosen never is. They are in Nextcloud's data directory, under `appdata_…/mihrab-quran`, and are left there if the app is removed.
- Each player that is playing holds one PHP worker while the sound is sent, as a file download does.
- Some players put the key in the address they ask, so it can end up in your web server's log. The key can be deleted at any time.

The recordings are whole surahs from [mp3quran.net](https://mp3quran.net), as their reciters recorded them. Two reciters, Aziz Alili and Karim Mansouri, are only to be had ayah by ayah, from [EveryAyah.com](https://everyayah.com), and are joined on your server. Al-Bu'ayjan's recording has no whole surah 20, so his album is without it.

For a server without background jobs, or in a hurry: `occ mihrab:download` downloads what has been chosen, now.

## Privacy

Nothing is counted, reported or looked up. Nextcloud asks the server you name, with a person's city and never who they are; GitHub is asked only when an administrator presses **Download**, or turns on the weekly check. Recordings are downloaded from mp3quran.net and EveryAyah.com by Nextcloud itself, once: those sites see your server's address and which recitation, and not who chose it, nor when anybody listens.

Mihrab is independent and not affiliated with any religious authority.

## Licence

[AGPL-3.0-or-later](LICENSE)
