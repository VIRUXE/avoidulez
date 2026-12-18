# Avoid ULEZ Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A locally running website where anyone plans an A-to-B driving route in Greater London that avoids known ULEZ cameras, signed-in users submit camera reports, and an admin reviews them.

**Architecture:** A Laravel app serves pages, accounts, camera data and the admin panel. Route-finding runs in the browser: a Node script builds a binary road graph from OpenStreetMap, and a Web Worker runs A* over it with the camera list from `/api/cameras`. The graph's binary layout is private to one shared JS module used by both the builder and the router.

**Tech Stack:** PHP 8.4, Laravel (current stable), Laravel Socialite, Filament (current stable), MariaDB 13.2, PHPUnit; Node 24, Vite, `govuk-frontend` 6.x, MapLibre GL JS, OpenFreeMap tiles, Node's built-in test runner (`node --test`).

**Spec:** `docs/superpowers/specs/2026-12-18-avoidulez-design.md`. Read it before any task.

## Global Constraints

- No Java, no extra long-running services. PHP, nginx, MariaDB only at runtime.
- Never use the GOV.UK header, GOV.UK footer, crown, "GOV.UK" wordmark or GDS Transport font. Use the Generic header, service name "Avoid ULEZ", Arial, own footer.
- Footer on every public page: juliemaps.co.uk credit, "© OpenStreetMap contributors", "Not affiliated with TfL or the UK government", links to About and Privacy.
- Copy never says a route is guaranteed camera-free; say "no known cameras".
- No passwords stored. No analytics. One session cookie.
- Every generated URL goes through `url()`, `route()`, `asset()` or Vite helpers; JavaScript reads the base from `<meta name="base-url">`. No hard-coded leading-slash paths.
- Constants: camera radius 20 m; snap limit 300 m; camera penalty 3600 s; 20 submissions per user per day; note max 1,000 characters; graph target 10 MB over the wire.
- Camera statuses: `live`, `unknown`, `obscured`, `destroyed`, `removed`. "Disabled" means `obscured` or `destroyed`.
- Zone `lez` cameras are never sent to the planner.
- Tests run against MariaDB database `avoidulez_test` (the PHP SQLite driver is not installed).
- Commit after each task, locally only. Never push.

## Review Focus

1. **A or B snaps to a road island with no connection to the other point** (gated estate fragment): the planner shows "No route found" promptly; the search must terminate. Test in Task 9.
2. **Facebook returns no email:** an account is still created, keyed on the provider id, and is never merged with another user. Test in Task 4.
3. **A submission is reviewed twice, or its camera was removed meanwhile:** the second review is refused; approving an update for a `removed` camera is refused with a message. Tests in Task 5.
4. **A placemark with no usable coordinates or a non-numeric id in the KML:** skipped and counted in the summary, import continues. Test in Task 2.
5. **Graph or camera download fails, or the place search service is down:** the planner shows the kit's error summary with a retry, and place search failure still allows clicking the map. Tests in Task 10.

Also pinned: submitted coordinates outside the graph's bounding box are rejected (Task 5).

---

## File Structure

```
app/Enums/CameraStatus.php
app/Models/{User,SocialAccount,Camera,CameraChange,CameraSubmission}.php
app/Services/Cameras/{StatusMapper,KmlCameraParser,ParsedCamera,CameraImporter}.php
app/Services/Submissions/SubmissionReviewer.php
app/Console/Commands/{ImportCameras,MakeAdmin}.php
app/Http/Controllers/{PlannerController,PageController,CameraApiController,
                      AuthController,LocalAuthController,SubmissionController}.php
app/Http/Middleware/EnsureNotBanned.php
app/Filament/...                       admin resources, widgets
config/cameras.php                     status map, layer names, coverage bbox
resources/views/layouts/app.blade.php  Generic header, footer
resources/views/{planner,about,privacy,sign-in}.blade.php
resources/views/submissions/{create,update,index}.blade.php
resources/js/router/graph-format.js    encode/decode, the only file that knows the binary layout
resources/js/router/router.js          createRouter
resources/js/router/geo.js             distance, bearing, point-to-segment, grid index
resources/js/router/worker.js          Web Worker wrapper
resources/js/planner/{main,geocode,map,results,gmaps}.js
tools/graph/{build.js,osm-filter.js,build-graph.js}
tests/Feature/..., tests/Unit/...      PHP
tests/js/*.test.js                     Node test runner
data/raw/london-ulez.kml               committed
data/osm/                              git-ignored
public/graph/                          built output, git-ignored
```

---

### Task 1: Tooling and project scaffold

**Files:** whole Laravel skeleton at repo root; `.gitignore`; `.env`, `.env.example`; `config/cameras.php`; `tests/Feature/SubPathTest.php`.

**Produces:** a booting Laravel app, databases `avoidulez` and `avoidulez_test`, `npm test` running `node --test tests/js`, `php artisan test` green.

- [ ] **Step 1:** Install Composer (winget `Composer.Composer` or the official installer). Enable `extension=intl` in the active `php.ini` (`php --ini` shows which). Verify: `composer -V` prints a version and `php -m` lists `intl`.
- [ ] **Step 2:** `git init` in `C:\dev\www\avoidulez`. Create the Laravel project in a temporary sibling folder with `composer create-project laravel/laravel`, then move its contents into the repo root beside `data/` and `docs/`.
- [ ] **Step 3:** Create databases `avoidulez` and `avoidulez_test` (utf8mb4). Try `mariadb -u root`; if a password is required, stop and ask the owner. Point `.env` at `avoidulez` and `phpunit.xml` at `avoidulez_test`.
- [ ] **Step 4:** `composer require laravel/socialite filament/filament`; `npm install govuk-frontend maplibre-gl`. Add `"test": "node --test tests/js"` to `package.json`. Add `data/osm/` and `public/graph/` to `.gitignore`.
- [ ] **Step 5:** Create `config/cameras.php` returning `layers` (`Juliemaps2705-1`, `JulieMaps2705-2`, `croydon sutton.csv`, `Bromley.csv`), `status_map` (Task 2 fills it), and `bbox` `[-0.52, 51.28, 0.34, 51.70]` as `[minLng, minLat, maxLng, maxLat]`.
- [ ] **Step 6:** Write `tests/Feature/SubPathTest.php`:

```php
public function test_links_respect_a_sub_path(): void
{
    URL::forceRootUrl('https://example.test/avoidulez');
    $html = $this->get('/')->assertOk()->getContent();
    $this->assertStringContainsString('content="https://example.test/avoidulez"', $html); // base-url meta
    $this->assertStringNotContainsString('href="/about"', $html);
}
```

  It fails until Task 6 adds the layout; mark it incomplete (`markTestIncomplete`) now and Task 6 removes the mark.
- [ ] **Step 7:** Run `php artisan migrate`, `php artisan test`, `npm test`. Expected: all pass or report zero tests.
- [ ] **Step 8:** Commit `chore: scaffold Laravel app and tooling`.

---

### Task 2: Cameras table and KML import

**Files:** migration for `cameras`; `app/Enums/CameraStatus.php`; `app/Models/Camera.php`; `app/Services/Cameras/*`; `app/Console/Commands/ImportCameras.php`; `config/cameras.php`; `tests/Unit/StatusMapperTest.php`; `tests/Unit/KmlCameraParserTest.php`; `tests/Feature/ImportCamerasTest.php`; fixture `tests/fixtures/cameras.kml`.

**Produces:**
- `enum CameraStatus: string { Live, Unknown, Obscured, Destroyed, Removed }` with `isDisabled(): bool`.
- `Camera` with the columns in the spec's table (`lat`, `lng` as `decimal(9,6)`; unique index on `source`,`source_ref`; `locally_modified` boolean default false; `last_observed_at` nullable datetime).
- `StatusMapper::map(?string $raw): CameraStatus`.
- `KmlCameraParser::parse(string $path): Generator<ParsedCamera>`; `ParsedCamera` is a readonly class with `sourceRef:int`, `lat:float`, `lng:float`, `rawStatus:?string`, `mount:?string`, `zoneCode:?string`, `borough:?string`, `bearing:?int`, `observedAt:?CarbonImmutable`, `rawName:string`.
- `CameraImporter::import(string $path): array{created:int, updated:int, skipped_modified:int, unparsed:int, skipped_invalid:int}`.
- Command `cameras:import {path}` printing those five counts.

- [ ] **Step 1:** Fill `status_map` in `config/cameras.php` exactly from the spec's "Status mapping" list. Write `StatusMapperTest`:

```php
#[DataProvider('words')]
public function test_maps(?string $raw, CameraStatus $want): void
{ $this->assertSame($want, (new StatusMapper)->map($raw)); }

public static function words(): array { return [
    [null, CameraStatus::Unknown], ['', CameraStatus::Unknown],
    ['LIVE', CameraStatus::Live], ['cleaned', CameraStatus::Live], ['Replaced', CameraStatus::Live],
    ['Painted', CameraStatus::Obscured], ['stickered', CameraStatus::Obscured],
    ['polecut', CameraStatus::Destroyed], ['nocam', CameraStatus::Destroyed], ['Missing', CameraStatus::Destroyed],
    ['polecut/missing', CameraStatus::Destroyed], ['replaced/live', CameraStatus::Live],
    ['possiblecamera', CameraStatus::Unknown], ['greylez', CameraStatus::Unknown], ['zzz', CameraStatus::Unknown],
]; }
```

- [ ] **Step 2:** Run it; expect failure (class missing). Implement `CameraStatus` and `StatusMapper` (case-insensitive; split on `/`, take last part). Run; expect pass.
- [ ] **Step 3:** Build `tests/fixtures/cameras.kml` by copying real placemarks from `data/raw/london-ulez.kml` (use ripgrep to find them): `#1`, `#2`, `#4` from `Juliemaps2705-1`; `#30` from `Bromley.csv`; one row present in both a `.csv` layer and a Juliemaps layer; one `.csv` row with a "my obs" value dated after "Latest obs"; one `lez` row; one placemark from the `near me` layer; plus two hand-made bad rows in a Juliemaps layer: one with empty `<coordinates>`, one named `garbage`.
- [ ] **Step 4:** Write `KmlCameraParserTest` asserting, for the fixture: `#1` → rawStatus `Painted`, mount `traf`, zoneCode `exp`, bearing `130`, borough `HOUNSLOW`, observedAt `2024-03-28 00:21`, lng `-0.399838`, lat `51.445418`; `#4` → rawStatus `null`; `#30` → zoneCode `lez`, borough `BROMLEY`, observedAt `2024-03-03 01:02`; the `near me` placemark is not yielded; the "my obs" row's rawStatus and observedAt come from "my obs". Run; expect failure.
- [ ] **Step 5:** Implement `KmlCameraParser` with `XMLReader` (streaming). Only folders named in `config('cameras.layers')`. Juliemaps name pattern: `#<id>, <STATUS?> <mount>-<type>-<zone>-<n>-<bearing>, <ddMonyy>@<HH:MM>`; `.csv` layers read the `ExtendedData` values. A row whose id and coordinates are valid but whose name does not parse is yielded with only `sourceRef`, position and `rawName`. Rows without a numeric id or coordinates are not yielded; the parser exposes `invalidCount(): int`. Run; expect pass.
- [ ] **Step 6:** Write `ImportCamerasTest`:

```php
public function test_import_is_deduplicated_and_rerunnable(): void
{
    $this->artisan('cameras:import', ['path' => base_path('tests/fixtures/cameras.kml')])->assertSuccessful();
    $n = Camera::count();
    $this->assertSame(1, Camera::where('source_ref', /* the duplicated id */)->count());
    $this->artisan('cameras:import', ['path' => base_path('tests/fixtures/cameras.kml')])->assertSuccessful();
    $this->assertSame($n, Camera::count());
}
public function test_import_never_overwrites_locally_modified_rows(): void
{ /* import; set #1 status=removed, locally_modified=true; import again; assert still removed */ }
public function test_bad_rows_are_counted_not_fatal(): void
{ /* expectsOutputToContain('skipped_invalid: 2') */ }
```

- [ ] **Step 7:** Run; expect failure. Implement the migration, `Camera`, `CameraImporter` (group by `sourceRef`, newest `observedAt` wins, null loses; `source = 'juliemaps'`; upsert skipping `locally_modified`) and the command. Run; expect pass.
- [ ] **Step 8:** Run `php artisan cameras:import data/raw/london-ulez.kml` against the dev database. Expected: `created: 3551` or within a handful of it, `skipped_invalid` under 10. Record the actual numbers in the commit message.
- [ ] **Step 9:** Commit `feat: cameras table and KML import`.

---

### Task 3: Camera API

**Files:** `app/Http/Controllers/CameraApiController.php`; `routes/web.php`; `tests/Feature/CameraApiTest.php`.

**Produces:** `GET /api/cameras` (route name `api.cameras`) →
`{"updated_at": "<ISO 8601>", "cameras": [{"id":1,"lat":51.445418,"lng":-0.399838,"status":"obscured","raw_status":"Painted","last_observed_at":"2024-03-28T00:21:00Z"}]}` with an `ETag`.

- [ ] **Step 1:** Write tests: `removed` cameras absent; `zone_code = 'lez'` cameras absent; shape matches the example exactly (keys and types); `updated_at` equals the newest `cameras.updated_at`; a second request with `If-None-Match` returns 304.
- [ ] **Step 2:** Run; expect failure. Implement. Register the route in `routes/web.php` so it shares the sub-path handling. Run; expect pass.
- [ ] **Step 3:** Commit `feat: camera API`.

---

### Task 4: Accounts

**Files:** migrations (alter `users`: drop `password`, add `avatar_url`, `role` default `user`, `banned_at`; create `social_accounts` with unique `provider`,`provider_user_id`); `app/Models/{User,SocialAccount}.php`; `AuthController`, `LocalAuthController`; `EnsureNotBanned` middleware (alias `not-banned`); `MakeAdmin` command; `config/services.php`; `.env.example`; `tests/Feature/{SocialSignInTest,LocalSignInTest,MakeAdminTest}.php`.

**Produces:**
- Routes: `GET /sign-in` (`sign-in`), `GET /auth/{provider}/redirect` (`auth.redirect`), `GET /auth/{provider}/callback` (`auth.callback`), `POST /sign-out` (`sign-out`), `POST /auth/local/{role}` (`auth.local`, registered only when `app()->isLocal()`). `{provider}` is constrained to `google|facebook`.
- `User::isAdmin(): bool`, `User::isBanned(): bool`.
- Command `user:make-admin {email}`.

- [ ] **Step 1:** Write `SocialSignInTest` using `Socialite::shouldReceive('driver->user')` fakes:
  - first Google sign-in creates one user and one social account and logs in;
  - a later Facebook sign-in with the same email attaches to the same user (one user, two social accounts);
  - **Facebook with a null email creates a separate user with null email, and a second null-email account from another provider id creates another, never merging;**
  - a repeat sign-in with the same provider id reuses the account;
  - provider `twitter` returns 404;
  - a banned user is logged in and can open `/my-submissions`.
- [ ] **Step 2:** Write `LocalSignInTest`: in `local` environment `POST /auth/local/admin` logs in a user with role `admin`, `/auth/local/user` a plain user; in `production` both return 404 and the sign-in page HTML does not contain "test user".
- [ ] **Step 3:** Write `MakeAdminTest`: promotes an existing email; unknown email exits non-zero with a message.
- [ ] **Step 4:** Run all three; expect failure. Implement. `users.email` becomes nullable and stays unique. Run; expect pass.
- [ ] **Step 5:** Add `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` to `.env.example` with a comment giving the callback URL form `<APP_URL>/auth/google/callback`.
- [ ] **Step 6:** Commit `feat: Google and Facebook sign-in`.

---

### Task 5: Submissions and review

**Files:** migrations for `camera_submissions`, `camera_changes`; `app/Models/{CameraSubmission,CameraChange}.php`; `app/Services/Submissions/SubmissionReviewer.php`; `SubmissionController`; `tests/Feature/{SubmitCameraTest,ReviewSubmissionTest}.php`.

**Produces:**
- `camera_submissions`: `user_id`, `type` (`new`|`update`), `camera_id` nullable, `proposed` JSON, `note` nullable, `state` (`pending`|`approved`|`rejected`) default `pending`, `reviewed_by` nullable, `reviewed_at` nullable, `review_note` nullable.
- `proposed` keys, all optional except as validated: `lat`, `lng`, `status` (`live`|`obscured`|`destroyed`|`removed`), `mount`, `bearing`.
- `camera_changes`: `camera_id`, `user_id` (who caused it), `submission_id` nullable, `before` JSON, `after` JSON, `created_at`.
- `SubmissionReviewer::approve(CameraSubmission $s, User $admin, ?string $note = null): Camera` and `::reject(CameraSubmission $s, User $admin, string $note): void`; both throw `DomainException` when not allowed.
- Routes (all `auth`): `GET|POST /cameras/report` (`submissions.create`, `submissions.store`), `GET|POST /cameras/{camera}/update` (`submissions.edit`, `submissions.update`), `GET /my-submissions` (`submissions.index`). The two POSTs also use `not-banned`.

- [ ] **Step 1:** Write `SubmitCameraTest`:
  - guest is redirected to `sign-in`;
  - valid new report stores a `pending` row and changes no camera;
  - new report needs `lat`, `lng`, `status`; `removed` is not allowed for type `new`;
  - **`lat`/`lng` outside `config('cameras.bbox')` is a validation error;**
  - note over 1,000 characters is a validation error;
  - update needs at least one changed field;
  - banned user gets 403 on both POSTs;
  - the 21st submission in a day gets 429 and stores nothing;
  - `/my-submissions` lists only the user's own rows.
- [ ] **Step 2:** Write `ReviewSubmissionTest`:
  - approving `new` creates a camera with `source = community`, `source_ref = null`, `locally_modified = true`, writes one `camera_changes` row with `before = null`, sets state, reviewer and time;
  - approving `update` changes only the proposed fields, sets `locally_modified`, records before and after;
  - reject stores the note and changes no camera;
  - **approving or rejecting a submission that is not `pending` throws `DomainException`;**
  - **approving an update whose camera is now `removed` throws `DomainException`** (an admin can still reject it);
  - approve runs in a transaction: if writing `camera_changes` fails, the camera is unchanged.
- [ ] **Step 3:** Run; expect failure. Implement models, reviewer, controller and form requests. Views are plain placeholders until Task 6. Run; expect pass.
- [ ] **Step 4:** Commit `feat: camera submissions and review`.

---

### Task 6: Public layout and pages

**Files:** `resources/views/layouts/app.blade.php`; `resources/views/{planner,about,privacy,sign-in}.blade.php`; `resources/views/submissions/*`; `resources/css/app.scss` or `app.css`; `resources/js/app.js`; `vite.config.js`; `PageController`, `PlannerController`; `tests/Feature/{PublicPagesTest,SubPathTest}.php`.

**Produces:** routes `GET /` (`planner`), `/about` (`about`), `/privacy` (`privacy`); a layout with `@yield('content')`, `<meta name="base-url" content="{{ url('/') }}">`, and a `@stack('scripts')`. The planner view contains `<div id="planner" data-cameras-url data-graph-manifest-url>` for Task 10.

- [ ] **Step 1:** First read the guide "Using GOV.UK Frontend without GOV.UK branding" on frontend.design-system.service.gov.uk and the Generic header component page; follow them. Check the LICENSE file in `alphagov/govuk-frontend` and note the licence in the README.
- [ ] **Step 2:** Write `PublicPagesTest`:
  - `/`, `/about`, `/privacy`, `/sign-in` return 200;
  - every one contains "Not affiliated with TfL or the UK government", "juliemaps.co.uk" and "OpenStreetMap";
  - none contains `govuk-header__logotype`, "GDS Transport" or the text "GOV.UK";
  - `/about` contains the sentence that the charge is due whether or not a camera records the vehicle;
  - none contains "guaranteed";
  - signed-out header shows "Sign in"; signed-in shows the name, "My submissions" and "Sign out"; admins also see "Admin".
- [ ] **Step 3:** Remove `markTestIncomplete` from `SubPathTest`. Run both; expect failure.
- [ ] **Step 4:** Implement. Wire `govuk-frontend` CSS and JS through Vite with the font family overridden to Arial, and call `initAll()`. Build the submission forms with kit components (error summary, radios for status, text input, textarea with character count) and a `<div data-map-picker>` that Task 10 turns into a map; until then the forms take typed `lat` and `lng`.
- [ ] **Step 5:** Run `npm run build` and `php artisan test`; expect pass. Open `php artisan serve` and look at each page once.
- [ ] **Step 6:** Commit `feat: public layout and pages`.

---

### Task 7: Admin panel

**Files:** `app/Providers/Filament/AdminPanelProvider.php`; `app/Filament/Resources/{CameraResource,SubmissionResource,UserResource}`; `app/Filament/Widgets/StatsOverview.php`; `tests/Feature/AdminPanelTest.php`.

**Consumes:** `SubmissionReviewer::approve/reject`, `User::isAdmin()`.

- [ ] **Step 1:** Write `AdminPanelTest`:
  - guest → redirected to `sign-in` (not Filament's own login page, which is disabled);
  - non-admin → 403; admin → 200 on `/admin`, and on each resource's list page;
  - the Approve action on a pending submission calls through to an approved state and a changed camera (use Filament's Livewire testing helpers);
  - Reject without a note fails validation;
  - editing a camera in the panel sets `locally_modified = true` and writes a `camera_changes` row;
  - ban and unban set and clear `banned_at`; an admin cannot ban or demote themself.
- [ ] **Step 2:** Run; expect failure. Implement:
  - panel path `admin`, no Filament login, access via `User::canAccessPanel()` returning `isAdmin()`;
  - **Submissions:** default filter `pending`; record view shows current and proposed values side by side and a static map image or small MapLibre embed; Approve and Reject actions; `DomainException` messages surface as notifications;
  - **Cameras:** table with search on id, `source_ref`, borough; filters for status, zone, source, `locally_modified`; create and edit with numeric `lat`/`lng`; "Mark removed" action; relation manager listing `camera_changes`;
  - **Users:** table; actions make admin, remove admin, ban, unban; relation manager listing submissions;
  - **Dashboard widget:** pending submissions, cameras per status, users, date of the last camera change.
- [ ] **Step 3:** Run; expect pass. Sign in locally as test admin and click through once.
- [ ] **Step 4:** Commit `feat: admin panel`.

---

### Task 8: Graph format and builder

**Files:** `resources/js/router/graph-format.js`; `resources/js/router/geo.js`; `tools/graph/{osm-filter.js,build-graph.js,build.js}`; `tests/js/{graph-format,geo,osm-filter,build-graph}.test.js`.

**Produces:**

```js
// graph-format.js
// RawGraph: { nodes:[{lng,lat}], edges:[{from,to,lengthM,speedKph,cls,name,geom:[[lng,lat],...]}],
//             restrictions:[{fromEdge,viaNode,toEdge,only}], meta:{version:1,builtAt,osmDate,bbox} }
//   edges are directed; geom holds intermediate points only, in travel order; name '' when unnamed.
export function encodeGraph(raw)            // -> Uint8Array
export function decodeGraph(arrayBuffer)    // -> Graph
// Graph: { nodeCount, edgeCount, nodeLng:Float64Array, nodeLat:Float64Array,
//          edgeOffset:Uint32Array(nodeCount+1), edgeSource:Uint32Array, edgeTarget:Uint32Array,
//          edgeLengthM:Float32Array, edgeSpeedKph:Uint8Array, edgeClass:Uint8Array,
//          edgeName(e)->string, edgeGeom(e)->[[lng,lat],...] including both end nodes,
//          restrictions:[{fromEdge,viaNode,toEdge,only}], meta }
//   out-edges of node n are edge ids edgeOffset[n] .. edgeOffset[n+1]-1.

// geo.js
export function haversineM(lng1,lat1,lng2,lat2)
export function pointToSegmentM(p,a,b)      // p,a,b = [lng,lat]; returns {distM, t}
export function makeGrid(cellDeg)           // -> { insert(id, minLng,minLat,maxLng,maxLat), query(lng,lat,radiusM) -> ids }

// osm-filter.js
export function isDrivable(tags)            // -> boolean
export function speedKph(tags)              // -> integer
export function oneway(tags)                // -> 1 | -1 | 0
export const ROAD_CLASSES                   // ordered list; index is the edge class

// build-graph.js
export function buildGraph({nodes, ways, relations}, meta)   // -> RawGraph
//   nodes: Map<id,{lng,lat}>, ways: [{id,nodes:[ids],tags}], relations: [{tags,members:[{type,ref,role}]}]

// build.js (CLI)  node tools/graph/build.js data/osm/greater-london-latest.osm.pbf public/graph
//   writes public/graph/london-<sha1 first 10>.bin and public/graph/manifest.json:
//   { version:1, file:"london-xxxx.bin", bytes, builtAt, osmDate, bbox, nodes, edges }
```

Default speeds in kph when `maxspeed` is absent or unparsable: motorway 97, trunk 64, primary 48, secondary 40, tertiary 32, unclassified 32, residential 24, living_street 16, service 16; `_link` as its parent minus 16. `maxspeed` in mph ("30 mph") converts; bare numbers are kph.

- [ ] **Step 1:** Write `geo.test.js`: haversine between `[-0.1276,51.5072]` and `[-0.1426,51.5010]` is 1,245 m ± 15; `pointToSegmentM` returns distance 0 and `t = 0.5` at a midpoint and clamps `t` to 0..1 beyond the ends; grid `query` returns an inserted box within the radius and not one 500 m away. Run; fail; implement; pass.
- [ ] **Step 2:** Write `graph-format.test.js`: a 4-node, 6-edge raw graph with one named edge, one edge with two intermediate points, one restriction, round-trips through `decodeGraph(encodeGraph(raw).buffer)` with coordinates equal to 6 decimal places, lengths to 0.1 m, names, speeds, classes, restriction and `meta` equal; `edgeGeom` returns end nodes plus intermediates in order; `decodeGraph` on a buffer with a wrong magic throws `Error('Not a graph file')`. Run; fail; implement; pass.
- [ ] **Step 3:** Write `osm-filter.test.js`: `highway=residential` drivable; `footway`, `cycleway`, `construction` not; `access=private`, `access=no`, `motor_vehicle=no` not; `service` drivable but `service=parking_aisle` and `service=driveway` not; `oneway=yes` → 1, `oneway=-1` → -1, `junction=roundabout` → 1, `highway=motorway` → 1; speeds per the table, `maxspeed=20 mph` → 32. Run; fail; implement; pass.
- [ ] **Step 4:** Write `build-graph.test.js` on a hand-made fixture (a crossroads, a one-way street, a mid-way node used by one way only, a footway, a `no_left_turn` relation with a via node, a restriction with a via way):
  - the footway produces no edges;
  - the mid-way node is folded into `geom`, not a graph node;
  - the two-way street yields two directed edges, the one-way yields one in the right direction;
  - `lengthM` equals the summed haversine of the shape;
  - the via-node restriction appears with correct directed edge ids and `only: false`; the via-way one is dropped;
  - a way crossing itself or another way mid-way splits at the shared node.
  Run; fail; implement; pass.
- [ ] **Step 5:** Implement `build.js` with an npm PBF reader (`osm-pbf-parser` or equivalent that works on Node 24; try it on the real file before settling). Two passes: ways and relations first to learn the needed node ids, then nodes. `osmDate` from the PBF header's replication timestamp, else the file's modified time.
- [ ] **Step 6:** Commit `feat: road graph format and builder`.

---

### Task 9: Router

**Files:** `resources/js/router/router.js`; `tests/js/router.test.js`; `tests/js/helpers/tiny-graph.js`.

**Consumes:** `Graph` from Task 8, `geo.js`.

**Produces:**

```js
export const CAMERA_RADIUS_M = 20, SNAP_MAX_M = 300, CAMERA_PENALTY_S = 3600;
export function createRouter(graph, cameras)   // cameras: the "cameras" array from /api/cameras
// -> { route(from, to, {avoidDisabled=false}={}) }   from/to = {lng,lat}
// success: { ok:true, geometry:[[lng,lat],...], distanceM, durationS,
//            steps:[{name, distanceM}],            // consecutive edges with the same name merged; '' -> 'Unnamed road'
//            camerasPassed:[camera], disabledPassed:[camera],
//            startOnCamera:boolean, endOnCamera:boolean,
//            direct:{distanceM, durationS, cameraCount} }   // fastest route ignoring cameras; cameraCount counts live+unknown
// failure: { ok:false, error:'from_too_far'|'to_too_far'|'no_route' }
```

- [ ] **Step 1:** Write `tiny-graph.js`: a helper `tinyGraph({nodes, roads, restrictions})` that builds a `RawGraph` from a short description and returns `decodeGraph(encodeGraph(raw).buffer)`.
- [ ] **Step 2:** Write `router.test.js`:
  - picks the faster of two paths by time, not distance (a longer 97 kph road beats a shorter 16 kph one);
  - never travels a one-way edge backwards;
  - obeys a `no_*` restriction, and an `only_*` restriction;
  - with a `live` camera 5 m from the short path and a detour available: route takes the detour, `camerasPassed` is empty, `direct.cameraCount` is 1;
  - an `unknown` camera behaves like `live`;
  - with a `destroyed` camera on the short path and `avoidDisabled` false: route takes the short path and `disabledPassed` has that camera; with `avoidDisabled` true it detours;
  - with cameras on both of two possible paths, one path having 1 and the other 2: route passes 1 and `camerasPassed.length === 1`;
  - a camera 25 m from the road marks nothing;
  - a camera within 20 m of a junction node marks every edge touching it;
  - `from` 301 m from any road → `from_too_far`; 299 m → ok;
  - `from` on a marked segment → `startOnCamera: true`;
  - **`to` on a two-node island unreachable from `from` → `{ok:false, error:'no_route'}`, and the call returns in under 200 ms on a 2,000-node generated grid;**
  - `from` equal to `to` → ok with `distanceM` under 1;
  - `steps` merges consecutive same-name edges and sums to `distanceM` within 1 m;
  - a generated 100×100 grid corner to corner completes in under 500 ms.
- [ ] **Step 3:** Run; expect failure. Implement:
  - at creation, index every edge's shape in a grid; mark edges within `CAMERA_RADIUS_M` of each camera in two sets, "avoid" (`live`, `unknown`) and "disabled" (`obscured`, `destroyed`), keeping edge → camera ids;
  - snapping: nearest edge by `pointToSegmentM`; start the search from both ends of the snapped edge with partial costs, respecting one-way;
  - search: A* over directed edges (state = edge id) with a binary heap; cost = `lengthM / (speedKph/3.6)` + `CAMERA_PENALTY_S` if the edge is in the active avoid set; heuristic = straight-line distance / (97/3.6);
  - reaching the target is tested by edge id, so an unreachable target exhausts the reachable set and returns `no_route`;
  - `direct` is a second search with an empty avoid set;
  - the same camera reached over two adjacent edges is listed once.
- [ ] **Step 4:** Run; expect pass.
- [ ] **Step 5:** Commit `feat: in-browser route-finder`.

---

### Task 10: Planner page

**Files:** `resources/js/router/worker.js`; `resources/js/planner/{main,geocode,map,results,gmaps}.js`; `resources/views/planner.blade.php`; `resources/js/submissions/map-picker.js`; `tests/js/{geocode,gmaps,results}.test.js`.

**Consumes:** `createRouter`, `decodeGraph`, `/api/cameras`, `public/graph/manifest.json`.

**Produces:**

```js
// worker.js messages
//  in : {type:'init', manifestUrl, camerasUrl}
//  out: {type:'progress', loaded, total} | {type:'ready', meta, cameras, updatedAt} | {type:'error', error:'graph_failed'|'cameras_failed'}
//  in : {type:'route', id, from, to, avoidDisabled}
//  out: {type:'result', id, result}
// geocode.js
export async function search(query, bbox, fetchFn = fetch)   // -> [{label, lng, lat}]; throws Error('search_failed')
export function inBbox(lng, lat, bbox)                       // -> boolean
// gmaps.js
export function googleMapsUrl(result)                        // -> string
// results.js
export function renderResult(result, {formatDate})           // -> HTML string
export function renderError(code)                            // -> HTML string
```

- [ ] **Step 1:** Write `geocode.test.js` with a fake `fetchFn`: `SW1A 1AA` (any spacing or case) calls `https://api.postcodes.io/postcodes/SW1A1AA` and returns one result; other text calls `https://photon.komoot.io/api/` with `q`, `limit=5` and `bbox=<bbox>` and maps `features[].geometry.coordinates` with a label built from name, street, city; a 404 from postcodes.io returns `[]`; **a network error or 5xx throws `search_failed`**; `inBbox` true and false cases. Run; fail; implement; pass.
- [ ] **Step 2:** Write `gmaps.test.js`: URL starts `https://www.google.com/maps/dir/?api=1`, has `travelmode=driving`, `origin` and `destination` as `lat,lng` to 5 decimals, and at most 9 `waypoints` spaced evenly along the route by distance; a 2-point route has no `waypoints` parameter. Run; fail; implement; pass.
- [ ] **Step 3:** Write `results.test.js`:
  - no cameras, none disabled → contains "No known cameras on this route", distance in miles to 1 decimal, "about N min", and "N min longer than the direct route, which passes M cameras" (omitted when the difference is under 1 minute and M is 0);
  - `camerasPassed` of 2 → warning text "This route passes 2 known cameras" and both listed; no "No known cameras" text;
  - `disabledPassed` of 3 → "Take care: this route passes 3 cameras reported disabled. They may have been repaired since." with each camera's `raw_status` and formatted last-observed date;
  - `startOnCamera` → "Your start point is next to a known camera";
  - `renderError` for `from_too_far`, `to_too_far`, `no_route`, `outside_area`, `not_found`, `search_failed`, `graph_failed`, `cameras_failed` each returns a kit error summary with distinct text; **`graph_failed` and `cameras_failed` include a "Try again" button**;
  - output never contains "guaranteed"; camera text is HTML-escaped.
  Run; fail; implement; pass.
- [ ] **Step 4:** Implement `worker.js`: fetch the manifest, stream the graph with progress, fetch cameras, build the router, answer route messages. Any fetch failure posts the matching `error`.
- [ ] **Step 5:** Implement `map.js` and `main.js`:
  - MapLibre with the OpenFreeMap "liberty" style, fitted to the manifest bbox, attribution on;
  - camera dots from a GeoJSON source, coloured by status group (avoided, disabled); click opens a popup with status, raw status, last observed, the juliemaps report link `https://juliemaps.co.uk/report/<source_ref>` when present, and a "Suggest an update" link to `submissions.edit`;
  - "From" and "To" inputs with a suggestion list (debounced 300 ms, minimum 3 characters), "Use my location", and click-the-map to set whichever point is empty or last focused;
  - **if place search throws, show an inline message under the input and keep map-click working;**
  - a point outside the bbox shows `outside_area` without calling the router;
  - "Plan route" posts to the worker; the result is rendered with `renderResult`, the line drawn, cameras passed highlighted, the map fitted to the route; a progress bar shows while the graph loads; the button is disabled until `ready`;
  - "Open in Google Maps" link from `googleMapsUrl` with the hint "Google may change the route between points";
  - "Camera data updated <date>" from `updatedAt`;
  - "Try again" re-sends `init`.
- [ ] **Step 6:** Implement `map-picker.js` for the submission forms: a map that sets hidden `lat`/`lng` on click and shows the existing camera on the update form. The typed inputs remain as the no-JavaScript fallback.
- [ ] **Step 7:** `npm test` and `npm run build`; expect pass.
- [ ] **Step 8:** Commit `feat: route planner page`.

---

### Task 11: Real data, end-to-end check, README

**Files:** `README.md`; `public/graph/*` (not committed).

- [ ] **Step 1:** Download `https://download.geofabrik.de/europe/united-kingdom/england/greater-london-latest.osm.pbf` to `data/osm/` (about 100 MB). Run `node tools/graph/build.js data/osm/greater-london-latest.osm.pbf public/graph`. Record node count, edge count, raw bytes and gzip bytes.
- [ ] **Step 2:** If gzip size is over 10 MB, move street names to a second file loaded after the first route (spec fallback), re-run Task 8 and 9 tests, rebuild.
- [ ] **Step 3:** With `php artisan serve`, in a browser check and note the outcome of each:
  - Westminster (SW1A 1AA) → Croydon: a route appears in under 2 seconds after load; no camera dot lies within 20 m of the line (zoom in at five places);
  - a short hop across a camera-dense junction: detours or reports the cameras passed;
  - "Avoid disabled cameras too" changes a route that had a disabled-camera caution;
  - a postcode outside London (e.g. M1 1AE) → "outside the covered area";
  - sign in as test user, report a new camera by clicking the map, see it in My submissions; sign in as test admin, approve it; reload the planner and see the new dot and a changed route past it;
  - throttle to "Slow 4G" and reload: progress bar shows; block the graph URL: error with "Try again";
  - phone-width viewport: form and map usable.
- [ ] **Step 4:** If the cross-London route takes over 2 seconds on a throttled CPU (4× slowdown), switch the search to bidirectional A* and re-run Task 9 tests.
- [ ] **Step 5:** Write `README.md`: prerequisites; setup commands in order (`composer install`, `npm install`, `.env`, databases, `migrate`, `cameras:import`, graph build, `npm run build`, `user:make-admin`); how to create the Google and Facebook OAuth apps and which callback URLs to enter; a sample nginx `location /avoidulez` block (alias to `public/`, PHP-FPM pass, `gzip_static` or `gzip_types application/octet-stream` for `/graph/`, long cache headers for hashed files); data credits and the `govuk-frontend` licence.
- [ ] **Step 6:** Run `php artisan test` and `npm test`; both pass. Commit `docs: README and deployment notes`.
