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

In local development (`APP_ENV=local`) the sign-in page has "Sign in as test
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

## Tests

```bash
php artisan test   # PHP, uses the avoidulez_test database
npm test           # JavaScript: graph builder, route-finder, planner text
```

## Hosting under a sub-path

The site works at a path such as `https://example.com/avoidulez`. Set
`APP_URL=https://example.com/avoidulez` and `APP_ENV=production`, then point
nginx at the `public` folder:

```nginx
location = /avoidulez { return 301 /avoidulez/; }

location /avoidulez/ {
    alias /var/www/avoidulez/public/;
    try_files $uri $uri/ @avoidulez;

    # The road graph: serve compressed, cache for good (the name changes when it does).
    location ~ ^/avoidulez/graph/london-[0-9a-f]+\.bin$ {
        alias /var/www/avoidulez/public/graph/;
        try_files $1 =404;
        gzip on;
        gzip_types application/octet-stream;
        add_header Cache-Control "public, max-age=31536000, immutable";
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/avoidulez/public/index.php;
        fastcgi_param SCRIPT_NAME /avoidulez/index.php;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
}

location @avoidulez {
    rewrite ^/avoidulez/(.*)$ /avoidulez/index.php?/$1 last;
}
```

This sample has not been run on a real server yet; treat it as a starting
point. On the server, also run `php artisan migrate --force`,
`php artisan config:cache` and upload `public/build` and `public/graph`.

## How the routing works

- `tools/graph/` turns OpenStreetMap roads into one compact binary file: every
  drivable road, one-way streets, speed limits and turn restrictions. Roads
  that cannot be driven both to and from the rest of London are left out.
- `resources/js/router/` runs in a Web Worker. It downloads the graph and the
  camera list, marks every road within 20 metres of a camera, and finds the
  fastest route that passes the fewest cameras.
- Cameras reported destroyed or covered are passed with a warning unless
  "Avoid disabled cameras too" is ticked.
- LEZ-only cameras are stored but never used by the planner.

Journey times come from speed limits, with no traffic, so they are rougher
than a sat-nav's.

## Credits and licences

- Camera locations: [juliemaps.co.uk](https://juliemaps.co.uk), via the public
  "London ULEZ" map, plus reports from this site's users. This is someone
  else's crowd-sourced data; ask them before building anything paid on it.
- Roads and map data: © OpenStreetMap contributors, ODbL.
- Map tiles: OpenFreeMap. Place search: Photon and postcodes.io.
- Page components: GOV.UK Frontend (MIT), used without the crown, the GOV.UK
  header and footer, or the GDS Transport font, which are reserved for
  government services.
- This project's own code has no licence chosen yet.
