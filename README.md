# Avoid ULEZ

Plan a driving route across Greater London that passes as few ULEZ cameras as
possible. Signed-in users can report new cameras and suggest updates; admins
check those reports before they reach the map.

The route is worked out in the visitor's browser. The server only needs PHP,
nginx and MariaDB.

> Not affiliated with TfL or the UK government. The ULEZ charge is owed for
> driving a non-compliant vehicle in the zone whether or not a camera sees it.

## What you need

- PHP 8.4 with `intl`, `pdo_mysql`, `mbstring`, `xml`, `zip`
- Composer 2
- Node 24 and npm
- MariaDB 10.6 or later

## Set up locally

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create two empty databases, `avoidulez` and `avoidulez_test`, and put the
connection details in `.env` (`DB_*`). Then:

```bash
php artisan migrate
php artisan cameras:import data/raw/london-ulez.kml
npm run build
php artisan serve
```

Open http://127.0.0.1:8000.

### Build the road graph

The planner needs a road graph file, which is not in git. Download the Greater
London extract (about 115 MB) and build it:

```bash
curl -L -o data/osm/greater-london-latest.osm.pbf https://download.geofabrik.de/europe/united-kingdom/england/greater-london-latest.osm.pbf
node --max-old-space-size=6000 tools/graph/build.js data/osm/greater-london-latest.osm.pbf public/graph
```

This takes about 30 seconds and writes `public/graph/london-<hash>.bin`
(19 MB, 9.3 MB gzipped) and `public/graph/manifest.json`. Rebuild it whenever
you want newer roads; camera changes do not need a rebuild.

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
rebuilds Laravel's caches. `deploy/nginx-avoidulez.conf` is the nginx block.
The road graph is built on a development machine and copied to
`public/graph/` on the server, since building it needs several GB of memory.

## Tests

```bash
php artisan test   # PHP, uses the avoidulez_test database
npm test           # JavaScript: graph builder, route-finder, planner text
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
  community map (`data/raw/london-ulez.kml`); reports from this site's users
  keep it up to date.
- Roads and map data: © OpenStreetMap contributors, ODbL.
- Map tiles: OpenFreeMap. Place search: Photon and postcodes.io.
- Page components: GOV.UK Frontend (MIT), used without the crown, the GOV.UK
  header and footer, or the GDS Transport font, which are reserved for
  government services.
- This project's own code is released into the public domain under the
  [Unlicense](UNLICENSE). That covers the code only, not the camera list in
  `data/raw/`, the OpenStreetMap data or the libraries it uses.
