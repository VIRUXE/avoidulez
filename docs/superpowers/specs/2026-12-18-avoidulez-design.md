# Avoid ULEZ: design

Date: 2026-12-18
Status: awaiting approval (revised after review)

Items marked **(decided)** were chosen by the site owner. Items marked **(my call)** were chosen by the designer and can be overturned.

## Intent

A free website, "Avoid ULEZ", where a driver enters a start (A) and a destination (B) in London and gets a driving route that passes no known ULEZ camera. Camera locations come from a crowd-sourced list. Signed-in users keep that list current by reporting new cameras and changes to existing ones; an admin reviews those reports.

Why: the owner has a list of camera locations and wants to turn it into a tool anyone can use. It must cost nothing to use and close to nothing to run. A paid feature may come later.

## Goals

- Anyone can plan an A-to-B driving route inside the coverage area without an account. **(decided)**
- The route avoids every camera the site knows about, or says clearly when it cannot.
- People sign in with Google or Facebook. **(decided)** For now the only thing an account unlocks is submitting a new camera or an update to an existing one. **(decided)**
- An admin panel to review submissions and manage cameras and users. **(decided)**
- Runs on PHP, nginx and MariaDB only. No Java, no separate routing service. **(decided)**
- Develop locally first. **(decided)** Later hosted temporarily at `flaviopereira.dev/avoidulez`, so the app must work under a URL sub-path. **(decided)**

## Non-goals (this version)

- Payments or any paid feature. Nothing is built for it now.
- Live traffic, or journey times as accurate as Google's.
- Routes that start or end outside the coverage area.
- Voice or live turn-by-turn navigation.
- Photo uploads on submissions.
- A mobile app.
- Deployment. This version ends with the site working locally.

## Anti-goals

- **Looking like an official government or TfL site.** No crown, no "GOV.UK" wordmark, no GDS Transport font, no GOV.UK header or footer component.
- **Promising a route is camera-free.** The data is crowd-sourced and partly dated 2023–24. The site says "no known cameras", shows when the data was last updated, and never says "guaranteed".
- **Implying the charge is not owed.** The About page and the results area state that the ULEZ charge is legally due for a non-compliant vehicle driven in the zone whether or not a camera records it.
- Storing passwords.

## Constraints

- Local machine: Windows 11, PHP 8.4, nginx, MariaDB 13.2, Node 24, Git. Composer is not installed and the PHP `intl` extension is not enabled; both are needed (Filament requires `intl`).
- Hosting target ("juniper") has nginx and MariaDB. Its PHP version, extensions and shell access are unknown and deliberately left for later. **(decided)** Assume no ability to run long-lived extra services. Risk accepted: if it cannot run Laravel with Filament, the admin panel choice is revisited at deployment time.
- The owner has approved installing whatever is needed on the local machine. **(decided)**
- GOV.UK Design System rules for sites off gov.uk: use the Generic header, an alternative typeface, and an own footer. Follow the guide "Using GOV.UK Frontend without GOV.UK branding". Confirm the code licence from the `alphagov/govuk-frontend` LICENSE file before any public release.
- Camera data is an export of the public My Maps "London ULEZ" map, which mirrors juliemaps.co.uk. It is saved at `data/raw/london-ulez.kml`. The site credits juliemaps.co.uk. The owner has said the data may be used freely within this project. **(decided)**

## Approaches

How the route gets calculated was the main choice.

1. **In the visitor's browser. (chosen, decided)** A build script turns London's OpenStreetMap roads into a compact graph file. The browser downloads and caches it and finds the route in a background worker. Nothing but PHP runs on the server; camera changes apply without rebuilding anything. Cost: a multi-MB first download, and the route-finder is our own code, so time estimates are rougher.
2. **A routing engine (GraphHopper, OSRM, Valhalla).** Better estimates and directions, but a separate background service (Java or C++), which the owner does not want and the hosting may not allow.
3. **Route-finding in PHP per request.** Loading a graph of several hundred thousand road segments on every request is too slow and memory-hungry.

The route-finder sits behind one small interface (`findRoute(from, to, options)` returning a route object), so approach 2 could replace it later without changing the rest.

## Architecture

| Piece | Choice |
|---|---|
| App framework | Laravel, current stable **(my call; "use PHP" decided)** |
| Sign-in | Laravel Socialite, Google and Facebook **(providers decided)** |
| Public pages | Blade views using `govuk-frontend` v6.x components **(kit decided)** |
| Admin panel | Filament, at `/admin`, in Filament's own look **(my call)** |
| Database | MariaDB, locally and in production **(decided: "we have MariaDB")** |
| Map | MapLibre GL JS with OpenFreeMap vector tiles **(my call)** |
| Place search | Photon (photon.komoot.io) for addresses, postcodes.io for UK postcodes, called from the browser **(my call)** |
| Front-end build | Vite (Laravel default); `govuk-frontend` and MapLibre from npm **(my call)** |
| Graph build | A Node script, run by hand, not part of the web app **(my call)** |

Four units, each testable alone:

1. **Graph builder** (`tools/graph/`, Node): OSM extract in, binary graph file out.
2. **Router** (browser, `resources/js/router/`): graph + camera list + A + B in, route out. No DOM, no network; runs in a Web Worker and under Node for tests.
3. **Planner page** (browser): inputs, map, results. Talks to the router and to the search services.
4. **Laravel app**: cameras, accounts, submissions, admin, and the JSON endpoints the planner reads.

## Road graph

- **Source:** Geofabrik "Greater London" OpenStreetMap extract (`.osm.pbf`). **(my call)**
- **Coverage:** Greater London, which is the ULEZ. A and B must both fall inside it; outside, the page says the place is out of the covered area. Widening to the M25 is a later change to the builder's input only.
- **Included roads:** ways a private car may use: `motorway` down to `residential`, `unclassified`, `living_street`, their `_link` forms, and `service` roads that are not parking aisles or driveways. Exclude `access=private|no`, `motor_vehicle=no`, and ways under construction.
- **Kept per road segment:** length, speed (from `maxspeed`, else a default per road class), one-way direction, road class, street name, and the shape for drawing.
- **Turn bans:** `restriction=no_*` and `only_*` relations with a single via node are kept and honoured. Via-way restrictions are ignored in this version.
- **Simplification:** nodes that are not junctions are folded into segment shapes, so the graph has junction nodes only.
- **Format:** one binary file plus a small JSON header (version, build date, OSM data date, bounding box, counts). Exact layout is the builder's choice. Target: at most 10 MB over the wire with compression. If the target is missed, drop street names into a second file loaded on demand.
- **Delivery:** static file with a content hash in its name, served with long-lived caching. The planner shows a progress bar on first load.
- OpenStreetMap attribution ("© OpenStreetMap contributors") appears on the map and the About page.

## Route-finding

- A* search over road segments (edge-based, so turn bans work), weighted by travel time.
- **Cameras:** on load the router gets the camera list and marks every road segment that passes within 20 metres of a camera, in both directions. **(my call)** The camera names carry a number that looks like a compass bearing, but its meaning is unconfirmed, so it is stored and not used for routing in this version.
- **Which cameras count:**
  - `live` and `unknown` cameras are always avoided.
  - `obscured` and `destroyed` cameras ("disabled") are **not** avoided by default: the route may pass them. **(decided)** When it does, the result carries a caution listing each one with its reported condition and the date it was last observed, and they are marked on the map. **(decided)**
  - A checkbox "Avoid disabled cameras too" makes the router treat them like live ones. **(my call)**
  - `removed` cameras are ignored.
  - LEZ cameras (zone `lez`, 169 of them) are out of scope: the site is about ULEZ only. **(decided)** They are imported and visible in the admin panel but are not sent to the planner, not drawn, and not avoided.
- **Avoidance is a heavy penalty, not a wall.** Each marked segment costs an extra hour. The search therefore returns a camera-free route when one exists and otherwise the route passing the fewest cameras.
- **Result object:** line shape, distance, estimated time, ordered list of streets with distances, the list of avoided-class cameras passed (empty in the good case), and the list of disabled cameras passed.
- **Start and end:** each snapped to the nearest included road within 300 metres; farther than that is an error message. If A or B itself sits on a marked segment, the result says so.
- **Speed target:** a cross-London route in under 2 seconds on a mid-range phone. If missed, switch to bidirectional A*.
- A faster direct route is also computed without camera avoidance, only to show the comparison "X minutes longer than the direct route, which passes N cameras".

## Camera data

Table `cameras`:

| Field | Notes |
|---|---|
| `id` | |
| `source` | `juliemaps` or `community` |
| `source_ref` | the `#number` from the KML; unique per source; null for community cameras |
| `lat`, `lng` | decimal degrees |
| `status` | `live`, `unknown`, `obscured`, `destroyed`, `removed` (mapping below) |
| `mount` | `traf`, `pole`, `high` or other text from the data; nullable |
| `raw_status` | the status word exactly as found in the source (about 40 distinct values), nullable |
| `zone_code` | `exp`, `exb`, `inn`, `inb`, `cen`, `lez` or null, kept as found; not used for routing except as stated under "Which cameras count" |
| `borough` | nullable |
| `bearing` | 0–359 or null; stored, not yet used |
| `last_observed_at` | nullable |
| `raw_name` | the original placemark name, for reference |
| `locally_modified` | true once an admin or an approved submission has changed it |

**Import:** `php artisan cameras:import data/raw/london-ulez.kml`.
- Reads the layers `Juliemaps2705-1`, `JulieMaps2705-2`, `croydon sutton.csv` and `Bromley.csv`. Skips the boundary and other layers.
- Parses the name pattern `#<id>, <STATUS?> <mount>-<type>-<zone>-<n>-<bearing>, <date>@<time>`; the two `.csv` layers hold the same facts in a description block instead. A blank status imports as `unknown`. A row that cannot be parsed is imported with its position and `raw_name` and status `unknown`, and is counted in the command's summary.
- The same `#id` appearing in more than one layer is one camera; the newest observation wins. The source holds 4,262 camera placemarks that reduce to 3,551 unique ids.
- The two `.csv` layers have a "my obs" field, filled on 23 rows with a dated note such as "15/05/24 Missing". Where it is dated later than "Latest obs" it sets the status and the observed date. It does not set `locally_modified`. **(my call)**
- **Status mapping from the source's words (my call):**
  - `live`: live, cleaned, repaired, replaced.
  - `unknown`: blank, possiblecamera, and anything unrecognised.
  - `obscured`: painted, stickered, covered, foamed, sprayed.
  - `destroyed`: polecut, cut, dead, nocam, burnt, toasted, missing, poleonly, cabinetonly, cabinetdamaged.
  - Combined words such as "polecut/missing" or "replaced/live" take the last word.
  - For zone `lez` rows the status position holds a camera type (greylez, vectorlez), not a state; these import as `unknown`.
  - The mapping lives in one config table so it can be corrected without code changes.
- Borough comes from the link text, e.g. `exp:CROYDON2481`.
- Safe to re-run: matches on `source` + `source_ref`, and never overwrites a row with `locally_modified` set.

**Endpoint:** `GET /api/cameras` returns id, position, status, raw status word and last-observed date for all cameras that are not `removed` and not zone `lez`, as compact JSON with an ETag. The planner draws them as dots and passes them to the router. A second field gives "data last updated".

## Accounts

- "Sign in with Google" and "Sign in with Facebook" only. No passwords, no email sign-up.
- Table `users`: name, email, avatar URL, `role` (`user` or `admin`), `banned_at`. Table `social_accounts`: user, provider, provider user id.
- Signing in with a second provider that reports the same verified email joins the same user. **(my call)**
- First admin is made from the command line: `php artisan user:make-admin <email>`.
- A banned user can sign in but cannot submit, and sees why.
- **Local development:** the owner must create the Google and Facebook OAuth apps and supply the keys. So work is not blocked on that, when `APP_ENV=local` a "Sign in as test user" and "Sign in as test admin" option appears. It does not exist in any other environment.
- Privacy page lists what is stored: name, email, avatar link, submissions. One session cookie, no analytics, so no cookie banner is needed.

## Submissions

A signed-in user can:

- **Report a new camera:** click the map to place it, choose a status (live, obscured, destroyed), optionally a mount type and facing direction, and add a note.
- **Suggest an update to a camera:** open a camera from the map, then change its status or position, or mark it removed, with a note.

Table `camera_submissions`: user, `type` (`new` or `update`), camera (null for new), proposed values as JSON, note (max 1,000 characters), `state` (`pending`, `approved`, `rejected`), reviewer, reviewed time, reviewer note.

- Nothing a user submits changes the live camera list until an admin approves it.
- Approving applies the proposed values to `cameras` (creating the row for a new camera with source `community`), sets `locally_modified`, and writes a row to `camera_changes` (camera, who, when, before, after).
- Limit: 20 submissions per user per day. **(my call)**
- "My submissions" page lists the user's reports and their state, with the reviewer's note when rejected.

## Admin panel

Filament at `/admin`, reachable only by `role = admin`.

- **Dashboard:** pending submissions, cameras by status, users, date of last camera change.
- **Submissions:** queue of pending items, each showing current against proposed values and a small map; approve or reject with a note; filter by state.
- **Cameras:** searchable, filterable table; create, edit (with a map to set position), mark removed; change history per camera.
- **Users:** list, make or unmake admin, ban or unban, see a user's submissions.

## Public pages

All use `govuk-frontend` components with the Generic header (service name "Avoid ULEZ"), Arial via the kit's non-branded setup, and an own footer carrying: the juliemaps.co.uk credit, the OpenStreetMap credit, "Not affiliated with TfL or the UK government", and links to About and Privacy.

- **Plan a route** (home): "From" and "To" inputs with suggestions, "Use my location", click-the-map to set either point, the "Avoid disabled cameras too" checkbox, a "Plan route" button. Below or beside: the map with camera dots and the route.

  ```
  Avoid ULEZ                                   Sign in
  ───────────────────────────────────────────────────
  Plan a route that avoids ULEZ cameras
  From  [ SW1A 1AA                  ]  Use my location
  To    [ Croydon, High Street      ]
  [ ] Avoid disabled cameras too
  [ Plan route ]

  ┌ No known cameras on this route ──────────────────┐
  │ 14.2 miles · about 52 min                        │
  │ 11 min longer than the direct route (7 cameras)  │
  └──────────────────────────────────────────────────┘
  ! Take care: this route passes 3 cameras reported disabled.
    They may have been repaired since.
    - Mitcham Road: pole cut, last seen 4 Mar 2024  ...
  [ map: route line, camera dots ]
  Directions: 1. Head south on Whitehall, 0.3 mi ...
  [ Open in Google Maps ]   Camera data updated 12 Dec 2026
  ```

  When no camera-free route exists, the green panel becomes a warning: "This route passes 2 known cameras", listing them and marking them on the map.
- **Open in Google Maps:** a link carrying the route as waypoints. Google re-plans between waypoints and may leave our route, so the link is labelled with that warning.
- **Camera details:** opened by clicking a dot: status, last observed, source link, "Suggest an update".
- **Report a camera**, **My submissions**, **Sign in**.
- **About:** how it works, where the data comes from, its limits, the statement about the charge.
- **Privacy.**

Errors use the kit's error summary and messages: place not found, place outside the covered area, no road within 300 metres, graph failed to download.

## Running under a sub-path

Every URL the app generates, including assets, API calls from JavaScript, OAuth callback addresses and the Filament path, must respect a base path taken from configuration, so the same code runs at `http://localhost:8000/` and at `https://flaviopereira.dev/avoidulez/`. A sample nginx `location` block for the sub-path case is included in the repo's README.

## Testing

- **PHP:** import command (name parsing, duplicates across layers, re-run safety, `locally_modified` respected); sign-in callbacks with a faked provider, including the same-email join and the banned case; submission rules and the daily limit; approve and reject effects; admin area refused to non-admins; `/api/cameras` shape.
- **Router (Node test runner):** on small hand-made graphs: shortest-time path, one-way respected, turn ban respected, camera segment avoided when a detour exists, fewest-cameras route when none exists, snapping limits.
- **Graph builder:** on a tiny OSM fixture: included and excluded road types, junction folding, restriction extraction.
- **By hand:** one end-to-end check in a browser on the real London graph, with a handful of routes inspected against the camera dots.

## Left to the builder

- Binary layout of the graph file and how the builder script reads PBF.
- Internal structure of the router beyond its one entry point.
- Laravel version details, package choices for tests, migration and class naming.
- Exact wording of page copy, within the anti-goals above.
- Map styling and camera dot colours per status.
- The order of work.

## Needed from the owner before sign-in can be tested for real

- A Google OAuth client and a Facebook app, with their keys. Local work proceeds without them using the test sign-in.
