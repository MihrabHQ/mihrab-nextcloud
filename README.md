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

The files should belong to the user the web server runs as, such as `www-data`. To update, do the same again.

## Connect it

The app needs mihrab-cli, and reaches it in one of two ways. Both give the same times. Choose one under **Administration settings → Mihrab**, or with `occ`.

mihrab-cli's [install guide](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md) has the steps for each kind of server, menu by menu.

| Your Nextcloud | Easiest way | Address |
|---|---|---|
| **Docker Compose** (the `nextcloud` image, LinuxServer and others) | A server in the same Compose file | `http://mihrab:3847` |
| **All-in-One** | A server on the `nextcloud-aio` network | `http://mihrab:3847` |
| **HexOS** | The Mihrab app for HexOS, then **Look for it** | found for you |
| **TrueNAS, Unraid, Synology, CasaOS** | A server as an app or container of its own, with its port open | `http://<the machine's address>:3847` |
| **Kubernetes** | A server as a Deployment with a Service | `http://mihrab.<namespace>:3847` |
| **Snap** | A server on the same machine | `http://127.0.0.1:3847` |
| **Directly on Linux** (Apache or nginx, NextcloudPi, a VM) | The program: **Download and use it** | none needed |
| **Web hosting without a terminal** | The program, if the host lets PHP start programs; otherwise a server elsewhere | |

The download works in containers too, and is kept in Nextcloud's data directory, so it survives an update of the container.

### A server

<details open><summary><b>Docker Compose</b></summary>

Add this beside your `nextcloud` service, then press **Look for it**:

```yaml
  mihrab:
    image: ghcr.io/mihrabhq/mihrab-cli:latest
    restart: unless-stopped
    read_only: true
    command: ["serve", "--host", "0.0.0.0"]
    environment:
      MIHRAB_CITY: Stockholm   # optional: for people who have not chosen a city
      # MIHRAB_COUNTRY: SE     # where several cities share the name
      # MIHRAB_AUTO_SYNC: "1"  # weekly check for newer corrections
    volumes:
      - mihrab_cache:/home/node/.cache/mihrab
```

and `mihrab_cache:` under `volumes:`. It needs no open port: Nextcloud reaches it inside the Compose network.
</details>

<details><summary><b>Nextcloud All-in-One</b></summary>

```sh
docker run -d --name mihrab --network nextcloud-aio --restart unless-stopped --read-only \
  -e MIHRAB_CITY=Stockholm ghcr.io/mihrabhq/mihrab-cli serve --host 0.0.0.0
```
</details>

<details><summary><b>HexOS</b></summary>

1. Install **Mihrab** from HexOS's apps, once it is [in its catalogue](https://github.com/eshtek/hexos-app-catalog/pull/318). Until then, [through TrueNAS](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#hexos), which HexOS runs on.
2. [Install this app](#install-it) in Nextcloud, and press **Look for it** in its settings.

The recitations people choose are kept in Nextcloud's data folder, so in the location you have for large application data. HexOS sets up Nextcloud's background jobs itself, and they go on with the downloads.
</details>

<details><summary><b>TrueNAS and other home servers</b></summary>

Add a custom app from Compose YAML ([the steps](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#the-server)). Apps there are on networks of their own, so open the port. **Look for it** finds it there, and the address is the machine's own:

```yaml
services:
  mihrab:
    image: ghcr.io/mihrabhq/mihrab-cli:latest
    restart: unless-stopped
    command: ["serve", "--host", "0.0.0.0"]
    ports:
      - "3847:3847"
```
</details>

<details><summary><b>Without Docker</b></summary>

`mihrab serve --city Stockholm` answers on `127.0.0.1:3847`. For Nextcloud on another machine: `--host 0.0.0.0`.
</details>

### A program

**Download and use it** fetches the program for this machine from mihrab-cli's releases, holds it to the release's checksum and sees that it runs. A `mihrab` already in `/usr/local/bin`, `/usr/bin`, `/opt/mihrab`, `/opt/homebrew/bin` or `/snap/bin` is found by itself. For one elsewhere, say where in `config/config.php` (this cannot be set from a web page):

```php
'mihrab_program' => '/srv/tools/mihrab',
```

A server without the internet can take the download from a mirror of the release's files: `'mihrab_release_url' => 'https://mirror.example/mihrab'`.

### With `occ`

```sh
occ mihrab:connect                     # look for a server at the usual addresses
occ mihrab:connect http://mihrab:3847  # use this one
occ mihrab:install                     # download the program, or update it, and use it
occ mihrab:connect --program           # use the program instead of a server
occ mihrab:status                      # what is answering
occ mihrab:download                    # download the chosen recitations now
```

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

A reciter is an artist, a recitation an album, and a surah a track with its own number, 1 to 114. Each has its cover, exact length and size, and the file itself carries the same tags, so a surah downloaded for a trip is named as it was on the server. Someone who uses Nextcloud in Arabic gets the names in Arabic. A search finds a surah in either language.

- **It is played from your server, and only from there.** A player has a recitation once all of it is downloaded. Nothing is fetched because somebody plays something.
- **Once for everyone.** What two people choose is downloaded once.
- **It is only read.** A playlist, star, rating or queue sent by a player is refused, and nothing a player reports about what is played is kept. Playlists a player keeps on the device itself still work.
- **A key opens only this.** It is not your Nextcloud password and does not open your files. Delete it on the same page, and its player stops working at once.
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
