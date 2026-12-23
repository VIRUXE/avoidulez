# Avoid ULEZ

Plan a driving route across Greater London that passes as few ULEZ cameras as
possible. Signed-in users can report new cameras and suggest updates; admins
check those reports before they reach the map.

The route is worked out in the visitor's browser. The server only needs PHP,
nginx and MariaDB.

> Not affiliated with TfL or the UK government. By law, a vehicle that does not
> meet the ULEZ standard and has no exemption owes the charge for every day it
> drives in the zone. TfL can only send a penalty when a camera reads the number
> plate, and there may be cameras nobody has reported, including mobile ones.

## What you need

- PHP 8.4 with `intl`, `pdo_mysql`, `mbstring`, `xml`, `zip`
- Composer 2
- Node 24 and pnpm
- MariaDB 10.6 or later

## Set up locally

```bash
composer install
pnpm install
cp .env.example .env
php artisan key:generate
```

Create two empty databases, `avoidulez` and `avoidulez_test`, and put the
connection details in `.env` (`DB_*`). Then:

```bash
php artisan migrate
php artisan cameras:import data/raw/london-ulez.kml data/raw/bromley-croydon.kml data/raw/havering-barking.kml
pnpm run build
php artisan serve
```

Open http://127.0.0.1:8000.

### Build the road graph

The planner needs a road graph file, which is not in git. Download the Greater
London extract (about 115 MB) and build it:

```bash
curl -L -o data/osm/greater-london-latest.osm.pbf https://download.geofabrik.de/europe/united-kingdom/england/greater-london-latest.osm.pbf
curl -L -o data/osm/greater-london.poly https://download.geofabrik.de/europe/united-kingdom/england/greater-london.poly
node --max-old-space-size=6000 tools/graph/build.js data/osm/greater-london-latest.osm.pbf public/graph data/osm/greater-london.poly
```

The `.poly` file is the outline Geofabrik clips London with. It gives the
planner the Greater London boundary and the roads that cross it, which is how a
start or finish outside London is joined to the road map. To add that to a graph
you have already built, without rebuilding it:

```bash
node tools/graph/build-zone.js data/osm/greater-london.poly public/graph
```

The build takes about 30 seconds and writes `public/graph/london-<hash>.bin`
(19 MB, 9.3 MB gzipped) and `public/graph/manifest.json`. Rebuild it whenever
you want newer roads; camera changes do not need a rebuild.

### Refreshing the camera list

Camera locations come from three Google My Maps exports kept in `data/raw/`.
The main map, "London ULEZ" (juliemaps), stopped being updated in May 2024;
two volunteer maps carried on — Bromley & Croydon (with its Bexley folders)
and Havering, Barking & Dagenham. They share the main map's `#number`
numbering, so `cameras:import` merges all three files: the newest observation
of each camera wins, and rows an admin has edited (`locally_modified`) are
never overwritten. To pull a fresh export of any of them:

```bash
curl -L -o data/raw/london-ulez.kml "https://www.google.com/maps/d/kml?mid=1qJMWOnogYHTbfqdp2GUeAFDD5MksWqE&forcekml=1"
curl -L -o data/raw/bromley-croydon.kml "https://www.google.com/maps/d/kml?mid=1hJlBRNOCxZi89eHbIw4m7LmSr-KVA2g&forcekml=1"
curl -L -o data/raw/havering-barking.kml "https://www.google.com/maps/d/kml?mid=1eHiEqqLrH-KVs9yGP73_Gu7VPBa_c2o&forcekml=1"
php artisan cameras:import data/raw/london-ulez.kml data/raw/bromley-croydon.kml data/raw/havering-barking.kml
```

`php artisan cameras:refresh` does the fetch and the import in one go, and
the scheduler runs it every day at 04:00 UTC. The URLs and files it uses are
listed in `config/cameras.php` (`sources`).

Anything a later import adds or changes is written to the camera's history,
like edits made in the admin panel. The public page `/changes` lists that
history in everyday words, without saying who made a change.

### Checking cameras in Street View

`php artisan cameras:street-view` keeps its progress in the database, so each
run carries on from the last. It needs `GOOGLE_STREET_VIEW_KEY` in `.env`.

```bash
php artisan cameras:street-view status           # progress and images left this month
php artisan cameras:street-view lookup           # free: find a Street View link for every camera
php artisan cameras:street-view images --limit=50   # fetch pictures to look at (counts towards the limit)
php artisan cameras:street-view around --limit=25   # the rest of the circle for cameras not settled (7 images each)
php artisan cameras:street-view record results.json --enlarged # save what they showed, delete the pictures
```

`images` and `around` only fetch cameras whose Street View picture is newer than our
record, and take those the map calls destroyed first, then obscured, live and unknown.

Judge every picture from its enlarged view in `storage/app/private/street-view/large`:
cameras are easily missed at normal size. Without `--enlarged`, `record` refuses
`pole_cut`, `no_camera` and `unclear`.

The camera is often beside the first view. `around` fetches the other seven
views of the full circle for cameras recorded `unclear` or `no_camera`. Record those with
`--enlarged --around`, adding `"turn": -45` (or -135, -90, 45, 90, 135, 180) when the camera is in that
view, so links open facing it.

`results.json` maps camera IDs to `camera_seen`, `pole_cut`, `no_camera` or `unclear`, with
a note on where to look: `{"84": {"result": "camera_seen", "note": "on the arm left of the light"}}`.
The note is optional only for `unclear`. Results and check dates show on the re-check
page. The admin panel gives every camera's current state in words, note included, and says
when it disagrees with the map. Recording a check never changes a camera's status.
Change it on the camera's edit page, which keeps a history, and only on clear evidence:

| The newer picture shows | Set the status to |
|---|---|
| A camera standing where the map says destroyed | Live |
| Clean lens glass where the map says obscured | Live |
| A pole that has been cut down | Destroyed |
| Anything less certain | Leave it as it is |

A picture cannot show whether a camera is working. With `GOOGLE_MAPS_EMBED_KEY` (Maps Embed API, free,
restricted to this site) the admin edit page also shows Google's viewer at that angle. Images stop at `GOOGLE_STREET_VIEW_MONTHLY_IMAGES`
(5,000 by default, never more than 9,000) and start again the next month. The Google Cloud
project can also have its own daily limit; past it Google answers HTTP 403,
and the run can carry on the next day. Google's terms restrict
storing Street View images and building datasets from them.

### Signing in

In local development (`APP_ENV=local` and `ALLOW_TEST_SIGN_IN=true` in `.env`) the sign-in page has "Sign in as test
user" and "Sign in as test admin" buttons. They do not exist in any other
environment.

For real sign-in, create OAuth apps and fill in `.env`:

| Provider | Where | Callback URL |
|---|---|---|
| Google | Google Cloud console, OAuth client ID (web application) | `<APP_URL>/auth/google/callback` |
| Facebook | Meta for Developers, Facebook Login | `<APP_URL>/auth/facebook/callback` |

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
FACEBOOK_CLIENT_ID=
FACEBOOK_CLIENT_SECRET=
```

Make yourself an admin after signing in once:

```bash
php artisan user:make-admin you@example.com
```

The admin panel is at `/admin`.

## Deploying

`deploy/deploy.sh` runs on the server, inside the checkout: it pulls `main`,
installs PHP packages, builds the front end, migrates the database and
rebuilds Laravel's caches. It also makes sure a crontab entry runs
`php artisan schedule:run` every minute, which fires the daily
`cameras:refresh`. `deploy/nginx-avoidulez.conf` is the nginx block.
The road graph is built on a development machine and copied to
`public/graph/` on the server, since building it needs several GB of memory.

## Tests

```bash
php artisan test   # PHP, uses the avoidulez_test database
pnpm test          # JavaScript: graph builder, route-finder, planner text
```

## Hosting under a sub-path

The site works at a path such as `https://example.com/avoidulez`. Set
`APP_URL=https://example.com/avoidulez` and `APP_ENV=production`, then point
nginx at the `public` folder:

The nginx block for that is in `deploy/nginx-avoidulez.conf`; paste it inside
the site's `server { }` block. Built front-end files find each other by
relative path, so nothing needs rebuilding for a different path.

## How the routing works

- `tools/graph/` turns OpenStreetMap roads into one compact binary file: every
  drivable road, one-way streets, speed limits and turn restrictions. Roads
  that cannot be driven both to and from the rest of London are left out.
- `resources/js/router/` runs in a Web Worker. It downloads the graph and the
  camera list, marks every road within 20 metres of a camera, and finds the
  fastest route that passes the fewest cameras.
- Cameras reported destroyed or covered are avoided too, unless "Allow routes
  past cameras reported disabled" is ticked; then they are passed with a warning.
- LEZ cameras are avoided like any other.

Journey times come from speed limits, with no traffic, so they are rougher
than a sat-nav's.

## Credits and licences

- Camera locations: crowd-sourced. The starting list came from a public
  community map (`data/raw/london-ulez.kml`), carried on by two volunteer
  maps (`data/raw/bromley-croydon.kml`, `data/raw/havering-barking.kml`);
  reports from this site's users keep it up to date.
- Roads and map data: © OpenStreetMap contributors, ODbL.
- Map tiles: OpenFreeMap. Place search: Photon and postcodes.io.
- Page components: GOV.UK Frontend (MIT), used without the crown, the GOV.UK
  header and footer, or the GDS Transport font, which are reserved for
  government services.
- This project's own code is released into the public domain under the
  [Unlicense](UNLICENSE). That covers the code only, not the camera list in
  `data/raw/`, the OpenStreetMap data or the libraries it uses.
