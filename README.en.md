[Deutsch](README.md) · **English**

# Infoterminal

**The screen in the lobby that answers guests' questions, even when nobody is at reception.**

A TV with a touch frame shows what guests want to know on holiday: weather, webcams, hikes, buses, events,
breakfast times. A QR code takes any page along on the phone, with no app and no sign-up. A project by
[T-Wolf.it](https://t-wolf.it/en/), the digital studio from Naturns in South Tyrol, Italy.

**[See it live: infoterminal.t-wolf.it](https://infoterminal.t-wolf.it/terminal#/en)**, ideally on a laptop. Scan a QR
code there to see the same page the way your guests get it on their phones.

[![Start page on the TV](docs/bilder/start.jpg)](https://infoterminal.t-wolf.it/terminal#/en)

> The **Berghotel Muster** does not exist. Its name, rooms, prices and partners are made up, and the photos are
> freely licensed. The Martell Valley, the tours with their routes and elevations, and all live data are real.

## What guests get

- **14 topics at a glance:** weather and webcams, events, hiking, cycling, sights, bus and train, guest pass,
  traffic, hotel, rooms, partners, and TV if you want it.
- **Always up to date:** weather, avalanche danger, departures, lifts, traffic reports and events come live from
  the public sources of the province.
- **The whole area:** events within 40 km and 34 webcams up to 100 km away. Guests who find that too much
  narrow the radius themselves.
- **15 checked tours** with a map, elevation profile, places to eat, how to get there by bus and a GPX file. In
  winter the page says so when avalanche danger rules a tour out for the day.
- **Three languages:** German, Italian and English, one tap away.
- **To go:** the QR code opens exactly the page that is on the screen.

| A tour on the TV | The weather on the TV |
|---|---|
| ![Tour with map and elevation profile](docs/bilder/tour.jpg) | ![Weather with mountain view](docs/bilder/wetter.jpg) |

<p align="center">
  <img src="docs/bilder/handy-start.jpg" width="30%" alt="Start page on a phone">
  <img src="docs/bilder/handy-tour.jpg" width="30%" alt="A tour on a phone">
  <img src="docs/bilder/handy-haus.jpg" width="30%" alt="Hotel information on a phone">
</p>

## What your business gets

- **Relief at reception:** the screen answers questions about buses, Wi-Fi and breakfast times.
- **Editing in the browser:** your team enters the notice of the day, its own events and the Wi-Fi details.
- **Privacy from the start:** no cookies, no tracking, nowhere to enter personal data. All it counts is how often
  a topic was opened.
- **Off-the-shelf hardware:** an ordinary TV, a touch frame and a small Linux PC. The display adapts itself to
  anything from a tablet to 65 inches.
- **Runs by itself:** it switches on in the morning and off at night, picks up new versions on its own and keeps
  showing its pages when the internet is down.

## A terminal like this for your place?

We set up the name, colours, photos, tours and topics for your business, whether it is a hotel, a campsite, a
tourist office or a museum. Tell us what your guests ask most often.

**[Get in touch, no obligation](mailto:digitalwerkstatt@t-wolf.it?subject=Infoterminal)** ·
[digitalwerkstatt@t-wolf.it](mailto:digitalwerkstatt@t-wolf.it) · [+39 351 3642110](tel:+393513642110) ·
[+49 177 1481418](tel:+491771481418) · [t-wolf.it](https://t-wolf.it/en/)

---

## Technology

Code comments and the documents in this repository are in German, identifiers in English.

| Folder | Contents |
|---|---|
| `inhalte/` | all texts, tours, rooms and pictures as YAML files, validated by the build |
| `web/` | user interface in Svelte 5 and TypeScript, one view for the terminal, one for phones, maps with MapLibre |
| `server/` | PHP without a database or third-party libraries, runs on ordinary web hosting |
| `geraet/` | the program on the device, Python standard library only: full screen, webcam, TV, kiosk |
| `paket/` | builds a `.deb` for the computer at the screen |
| `werkzeuge/` | build, test, upload and map tools |

The pages load nothing from other servers: map, fonts and photos sit on your own web space, and the server
fetches the live data and caches it briefly. The only exception is the live stream of a TV station. It is
switched off by default and needs the station's written permission.

### Try it

The quickest way is [infoterminal.t-wolf.it](https://infoterminal.t-wolf.it/terminal#/en). To run it on your
own computer, you need Linux, Node 22, PHP 8.1 with `curl` and `mbstring`, Python 3.11 and Chromium, each or newer.

```
werkzeuge/bauen.sh                    # builds everything into dist/, npm fetches the packages the first time
./infoterminal start --fenster        # server and display in a window, without --fenster in full screen
./infoterminal stopp                  # stops everything
```

The view for the big screen is then at `http://localhost:8085/`, a phone page for example at
`http://localhost:8085/en/wandern`. If something is missing, `./infoterminal diagnose` tells you.

### Tests

```
werkzeuge/pruefen.sh                  # everything
werkzeuge/pruefen.sh --ohne-browser   # content, interface, server and device only
```

About 900 automated tests cover the interface, the server and the device, with recorded answers standing in for
the live sources. A browser run then visits every page in three languages and ten screen sizes and looks at
contrast, font size, touch targets and clipped text. Another one checks operation without any network.

## Licence and sources

The code is public to read and try out, all rights remain with T-Wolf.it. If you would like to use it in your
business, get in touch: [LICENSE.md](LICENSE.md). It also lists the licences of photos, maps and fonts.

Map © OpenStreetMap contributors · Weather, traffic, events and trails: Autonomous Province of Bozen/Bolzano and
Open Data Hub South Tyrol · Avalanche bulletin: Avalanche.report · Webcams: foto-webcam.eu · Photos: Wikimedia
Commons, authors in [inhalte/bilder.yaml](inhalte/bilder.yaml)
