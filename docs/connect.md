# Connect the app to mihrab-cli

The Mihrab app shows what [mihrab-cli](https://github.com/MihrabHQ/mihrab-cli) tells it, and works out no times itself. So it needs one, and reaches it in one of two ways:

| | A **server** | A **program** |
|---|---|---|
| What it is | mihrab-cli running by itself (`mihrab serve`), which Nextcloud asks over the network | mihrab-cli as a file on Nextcloud's own machine, which Nextcloud starts when it needs it |
| Best for | Nextcloud in a container: Docker, All-in-One, HexOS, TrueNAS, Unraid, Synology, Kubernetes | Nextcloud directly on Linux, or where you cannot start another container |
| You do | Start it, then press **Look for it** | Press **Download and use it** |
| Newer versions | [Update the container](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#update) | Press **Update**, or let it keep itself up to date |
| Also gives you | A page, a calendar and times for other apps | |

Both give the same times, the same cities and the same recitations. You can go from one to the other at any time, and nobody's choices are lost.

You need to be an administrator of the Nextcloud, with [the app installed](../README.md#install-it).

## Where it is set

**Administration settings → Mihrab.** The line at the top always says whether it is connected, to what, and which version answers.

![The settings, connected to a server](img/settings.png)

## Connect to a server

**1. Start the server.** For HexOS, TrueNAS, Unraid, Synology, CasaOS, Portainer, Kubernetes and Linux, follow [mihrab-cli's install guide](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#the-server). For Nextcloud in Docker, the shortest ways are [below](#nextcloud-in-docker).

**2. Press Look for it.** It asks at the usual addresses, one after the other, and connects to the first Mihrab that answers:

| Address | Finds a server |
|---|---|
| `http://mihrab:3847` | in a container named `mihrab`, on a network it shares with Nextcloud |
| `http://127.0.0.1:3847` | on the same machine, when Nextcloud is not in a container |
| `http://host.docker.internal:3847` | on the machine Docker runs on (Docker Desktop) |
| `http://172.17.0.1:3847` | on the machine Docker runs on (Linux) |
| the way out of Nextcloud's own container | in another app on the same HexOS or TrueNAS, with its port open |

**3. If it finds nothing, write the address**, and press **Connect**. Which one it is:

| Your Nextcloud | Address |
|---|---|
| Docker Compose, with Mihrab in the same file | `http://mihrab:3847` |
| All-in-One, with Mihrab on its network | `http://mihrab:3847` |
| HexOS, TrueNAS, Unraid, Synology, CasaOS | `http://<the machine's address>:3847` |
| Kubernetes | `http://mihrab.<namespace>:3847` |
| Snap, or directly on Linux | `http://127.0.0.1:3847` |
| Mihrab on another machine | `http://<that machine's address>:3847` |

An address behind a proxy works too, with `https` and with a path, as long as the proxy asks for no sign-in.

The address is kept only when Mihrab answers there. One that does not work changes nothing.

### Nextcloud in Docker

**Docker Compose.** Add this beside your `nextcloud` service, in the same file:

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

and `mihrab_cache:` under `volumes:` at the end. Then `docker compose up -d`, and **Look for it**. It needs no open port: Nextcloud reaches it inside the Compose network. If your services have `networks:` of their own, give `mihrab` the one `nextcloud` is on.

**All-in-One.** Put it on the network All-in-One made:

```sh
docker run -d --name mihrab --network nextcloud-aio --restart unless-stopped --read-only \
  -e MIHRAB_CITY=Stockholm ghcr.io/mihrabhq/mihrab-cli serve --host 0.0.0.0
```

**Nextcloud already runs, and you would rather not touch its file.** Find its network, and start Mihrab there:

```sh
docker inspect <nextcloud's container> --format '{{range $name, $_ := .NetworkSettings.Networks}}{{println $name}}{{end}}'
docker run -d --name mihrab --network <that network> --restart unless-stopped --read-only \
  ghcr.io/mihrabhq/mihrab-cli serve --host 0.0.0.0
```

## Connect to a program

**Let the app fetch it.** Press **Download and use it**. The app downloads the right one for the machine (about 160 MB) from [mihrab-cli's releases](https://github.com/MihrabHQ/mihrab-cli/releases), holds it to the release's checksum, sees that it runs, and connects. It is kept in Nextcloud's data directory, so it is still there after Nextcloud's container is updated. **Update**, at the top of the settings, does the same again when there is a newer one.

**Use one that is there already.** A `mihrab` in `/usr/local/bin`, `/usr/bin`, `/opt/mihrab`, `/opt/homebrew/bin` or `/snap/bin` is found by itself, and used when no server is set. For one anywhere else, name it in `config/config.php`; for safety this cannot be set from a web page:

```php
'mihrab_program' => '/srv/tools/mihrab',
```

It has to be a file that the web server's user may run.

**Without the internet.** Put the files of a release, with its `SHA256SUMS.txt`, on a web server of your own, and name that in `config/config.php`. **Download and use it** then takes them from there:

```php
'mihrab_release_url' => 'https://mirror.example/mihrab',
```

It cannot be used on 32-bit machines, or where the host does not let PHP start programs (`proc_open`). The settings page says so, and a server elsewhere works there too.

## From the command line

| Command | |
|---|---|
| `occ mihrab:status` | what is connected, and whether it answers |
| `occ mihrab:connect` | the same as **Look for it** |
| `occ mihrab:connect http://mihrab:3847` | use this server |
| `occ mihrab:install` | the same as **Download and use it** |
| `occ mihrab:update` | the same as **Update**: the app, and the program it keeps. `--check` only looks |
| `occ mihrab:connect --program` | use the program instead of a server |

They end with an error when it is not connected, so a script can tell. How `occ` is run depends on the Nextcloud:

| Your Nextcloud | |
|---|---|
| The `nextcloud` image | `docker exec -u www-data <container> php occ mihrab:status` |
| LinuxServer | `docker exec <container> occ mihrab:status` |
| All-in-One | `docker exec -u www-data nextcloud-aio-nextcloud php occ mihrab:status` |
| Snap | `nextcloud.occ mihrab:status`, as root |
| Directly on Linux | `php occ mihrab:status` in Nextcloud's folder, as the web server's user |

## See that it works

1. The settings say **Connected to the server at …** or **Connected to the program at …**, with a version.
2. Open **Mihrab** in Nextcloud's menu, and choose a city. Its times are there, with where they come from.

Everyone chooses their own city. For those who have not, the times are for **City for everyone** in the settings, or, without one, the city the server was started with.

## Keep the timetables fresh

Corrections and Hijri months published after a version came out are fetched only if you ask for it:

- **With a server**, on the server: `MIHRAB_AUTO_SYNC=1`.
- **With the program**: the box **Look on GitHub once a week** in the settings, which also updates the program itself.

## When it does not connect

What the settings, or `occ mihrab:status`, may say:

**No Mihrab server answers at the usual addresses.**
The server is not running, or not where the app looks. See first that it answers at all, with `http://<its machine>:3847/health` in a browser. Then write its address yourself.

**Mihrab does not answer at …: Could not resolve host: mihrab**
Nextcloud does not know that name. The two containers are not on the same network, or the container is not named `mihrab`. Put them on one network, or open Mihrab's port and use the machine's address.

**Mihrab does not answer at …: Failed to connect** or **Connection timed out**
Nothing listens there, or something stands between:
- The server was started without `--host 0.0.0.0`, and so answers only itself.
- Its port is not open. An app on HexOS, TrueNAS or Unraid needs `3847:3847`.
- `127.0.0.1` in a container is that container, and not the machine. Use the machine's address.
- A firewall on the machine keeps containers from its ports.

**Something answers at …, but it is not Mihrab.**
Another program uses that address, or a proxy in front of Mihrab shows a sign-in page. If Nextcloud itself goes out through a proxy (`proxy` in `config/config.php`), it asks that proxy for Mihrab too; except Mihrab from it:

```php
'proxyexclude' => ['mihrab'],
```

**Mihrab gave an answer this app does not understand. One of the two is probably too old.**
Update both: **Update** in the settings, and the server [where it runs](https://github.com/MihrabHQ/mihrab-cli/blob/main/docs/install.md#update).

**PHP is not allowed to start programs here (proc_open is disabled).**
Your host does not allow the program. Use a server.

**Could not download Mihrab from …**
Nextcloud does not reach GitHub. Use a server, or [a copy of your own](#connect-to-a-program).

**… could not be started**, or **… does not run here**
The file is there and the machine will not start it. A data directory on a disk mounted with `noexec` does that: put the program elsewhere and name it with `mihrab_program`, or use a server.

## What is sent, and to whom

Nextcloud asks the server for a city and a day, and never says who asks. The server has no sign-in and holds nothing about anyone: keep it on your home network, or on a network only Nextcloud shares. Recitations are not fetched through it. It only tells the app which there are, and Nextcloud downloads them itself.
