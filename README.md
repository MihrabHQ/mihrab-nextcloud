# Mihrab Prayer Times for Nextcloud

Today's prayer times on your Nextcloud dashboard, and the month on a page of its own, for the city each person chooses.

![The page with today's times](docs/img/page.png)

The times come from [mihrab-cli](https://github.com/MihrabHQ/mihrab-cli), which matches the published timetables of 28 national and regional authorities to the minute, and says so when it cannot. Nextcloud 32 to 35.

> **Not released yet.** Until this app is in the Nextcloud app store and mihrab-cli has its first release, the container image and the download below do not exist; build mihrab-cli from its repository.

## Connect it

The app needs mihrab-cli, and reaches it in one of two ways. Both give the same times. Choose one under **Administration settings → Prayer times**, or with `occ`.

| Your Nextcloud | Easiest way | Address |
|---|---|---|
| **Docker Compose** (the `nextcloud` image, LinuxServer and others) | A server in the same Compose file | `http://mihrab:3847` |
| **All-in-One** | A server on the `nextcloud-aio` network | `http://mihrab:3847` |
| **HexOS, TrueNAS, Unraid, Synology, CasaOS** | A server as an app or container of its own, with its port open | `http://<the machine's address>:3847` |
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
      MIHRAB_CITY: Stockholm   # for people who have not chosen a city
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

<details><summary><b>HexOS, TrueNAS and other home servers</b></summary>

Add a custom app from Compose YAML. Apps there are on networks of their own, so open the port and use the machine's address:

```yaml
services:
  mihrab:
    image: ghcr.io/mihrabhq/mihrab-cli:latest
    restart: unless-stopped
    command: ["serve", "--host", "0.0.0.0"]
    environment:
      MIHRAB_CITY: Stockholm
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
```

## For each person

- **City**: search by name, or give a latitude and longitude. Several cities can share a name, so each is shown with its country.
- **Asr** as the timetable prints it, or by either opinion, and a 24 or 12-hour clock.
- **On the dashboard**: Customize → Prayer times. It is also in the Nextcloud apps that show dashboard widgets.

Reminders and a calendar come from mihrab-cli itself: [Talk messages and calendar sync](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/homelab.md#3-nextcloud).

## Privacy

Nothing is counted, reported or looked up. Nextcloud asks the server you name, with a person's city and never who they are; GitHub is asked only when an administrator presses **Download**, or turns on the weekly check.

Mihrab is independent and not affiliated with any religious authority.

## Licence

[AGPL-3.0-or-later](LICENSE)
