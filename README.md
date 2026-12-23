# Morrow

[![CI](https://github.com/eugenebednik/morrow/actions/workflows/ci.yml/badge.svg)](https://github.com/eugenebednik/morrow/actions/workflows/ci.yml)
[![Deploy](https://github.com/eugenebednik/morrow/actions/workflows/deploy.yml/badge.svg)](https://github.com/eugenebednik/morrow/actions/workflows/deploy.yml)

A demo site for the WordPress block editor.

Morrow is a night-train railroad in the eastern United States that does not exist. The
site is a block theme and a plugin with 3 custom blocks, built to show how a site is
put together in the block editor: what is a block, what is a pattern, what is a setting in
`theme.json`, and where core blocks are enough.

**Live site:** https://morrow.eugenebednik.com

![The home page: a royal blue opening section with a split-flap departure board](docs/screenshots/home.png)

## What to look at

| What | Where | Why it is built this way |
|---|---|---|
| Design tokens | [`theme.json`](wp-content/themes/morrow/theme.json) | Colors, the type scale and spacing are set once. The editor offers the same choices the design uses and nothing else. |
| Section styles | [`styles/sections/`](wp-content/themes/morrow/styles/sections) | The royal blue, navy and near-black bands are styles of the Group block. An editor changes a section's scheme with one click. |
| Style variation | [`styles/day-service.json`](wp-content/themes/morrow/styles/day-service.json) | The site is dark by default. "Day service" is the same site on a light page, chosen in the Site Editor. |
| Patterns | [`patterns/`](wp-content/themes/morrow/patterns) | Every section of the home page can be inserted on any page. The header and footer are patterns too, so their text can be translated. |
| Templates | [`templates/`](wp-content/themes/morrow/templates) | No PHP templates. The route template prints its facts with block bindings. |
| Departure board block | [`src/departure-board/`](wp-content/plugins/morrow-blocks/src/departure-board) | Dynamic and interactive. PHP prints a complete board; a 1.4 KB script on the Interactivity API keeps the clock and turns the flaps. |
| Journey block | [`src/journey/`](wp-content/plugins/morrow-blocks/src/journey) | Dynamic. In the editor it is the form for a route's stops, which are saved as post meta, because other blocks read them too. |
| Ticket block | [`src/ticket/`](wp-content/plugins/morrow-blocks/src/ticket) | Static. Rich text edited in place, with the core Buttons block inside it. |
| Route list | [`route-list-variation.js`](wp-content/plugins/morrow-blocks/src/editor/route-list-variation.js), [`bindings.php`](wp-content/plugins/morrow-blocks/includes/bindings.php) | Not a block. It is the core Query Loop as a variation, with paragraphs bound to route data. |
| Route details panel | [`route-panel.js`](wp-content/plugins/morrow-blocks/src/editor/route-panel.js) | Train number, fare and distance are fields in the editor sidebar. |
| Time format | [`time.php`](wp-content/plugins/morrow-blocks/includes/time.php) | Times are stored on the 24-hour clock and printed in the format set under Settings. The board reads 8:10P here and would read 20:10 on a site set to the 24-hour clock. |
| Timetable logic | [`class-schedule.php`](wp-content/plugins/morrow-blocks/includes/class-schedule.php), [`ScheduleTest.php`](wp-content/plugins/morrow-blocks/tests/ScheduleTest.php) | One class without WordPress calls works out every board, timeline and journey time. It has its own unit tests. |
| Photographs | [`media.php`](wp-content/plugins/morrow-blocks/includes/media.php), [`functions.php`](wp-content/themes/morrow/functions.php), [`seed/images.php`](seed/images.php) | Every route, post and page has a featured image, printed by the core Featured Image and Cover blocks in a blue duotone that is a preset in `theme.json`. WordPress cuts each size as WebP, and the theme tells the browser how wide a picture is drawn, so it takes the smallest file that fits. |
| Demo content | [`seed/`](seed) | 12 trains, 4 pages, 3 posts and 15 photographs, loaded by one script that is safe to run again. |

## How the data moves

A route is a post of the type `morrow_route` with 4 fields: a train number, a fare, a
distance and an ordered list of stops. Each stop is a station, an arrival time and a
departure time.

Nothing else is stored. Origin, destination, journey time, "next day" and the board of
every station are worked out from the stops by `Schedule`. 4 things read the result:

* the blocks on the front end,
* the block bindings source `morrow/route`, which fills plain paragraphs in the route
  template and the route list,
* the block bindings source `morrow/network`, which counts the published trains and
  stations. "12 trains every night, calling at 22 stations" and "See all 12 trains" on
  the home page are bound to it, so no count is typed into a page: add or unpublish a
  route and the numbers follow,
* a REST endpoint, which the departure board uses for its preview in the editor.

Change one time on one route and the boards of every station it calls at change with it.

## In the editor

![The journey block in the editor: stops with time fields, move and remove buttons](docs/screenshots/editor-journey.png)

The journey block on a route. The line and the stops look as they do on the site, with
fields where the text will be. The same stops feed the departure boards.

| Route page | Home page on a phone |
|---|---|
| ![A route page with its stops on a line](docs/screenshots/route.png) | ![The home page on a phone](docs/screenshots/home-phone.png) |

## Speed

Measured in Chrome on a local copy, in a window 1440 pixels wide, as each page first
loads. Sizes are compressed with gzip:

| Page | Requests | Transferred |
|---|---|---|
| Home | 5 | about 95 KB |
| Route list | 3 | about 69 KB |
| A journal post | 4 | about 95 KB |
| Journal | 6 | about 141 KB |
| A route | 4 | about 191 KB |

The font is 56 KB of each. A route page carries the widest photograph, about 120 KB at
this width; a phone takes a 37 KB file for the same picture. What keeps the rest small:

* All styles are printed in the page, so no stylesheet holds up the first paint. Each
  block's styles are sent only on pages that use the block.
* One variable font, cut down to the characters the site uses, preloaded, with fallback
  metrics so the text does not move when it arrives.
* JavaScript only on the home page: the Interactivity API runtime and the board's 1.4 KB
  module. Both are modules, so neither blocks the page.
* Photographs are WebP in 5 widths, and none wider than 1536 pixels is offered. Those
  below the first screen load when they are scrolled to, so the home page first loads
  no picture at all.
* The board, the ticket and the journey line are drawn in CSS.
* The board sends the browser only the stations it offers.
* nginx serves pages from a cache that is emptied when content changes.
* Text is compressed on its way out: pages with gzip, and stylesheets, scripts and SVG
  with Brotli or gzip, whichever the browser takes.

## Run it

With Docker:

```sh
docker build -t morrow .
docker run --rm -p 8080:8080 -e ADMIN_GATE=off morrow
```

Then open http://localhost:8080. `ADMIN_GATE=off` opens `/wp-admin` without the header
the live site requires, so use it only on your own machine.

To work on the blocks:

```sh
cd wp-content/plugins/morrow-blocks
npm ci
npm run start                        # or: npm run build
npm run lint:js && npm run lint:css
composer install && composer test    # the timetable tests
```

## Pipeline

Every push and every pull request runs [`ci.yml`](.github/workflows/ci.yml) on GitHub
Actions:

```
Lint blocks ───────┐
Build blocks ──────┤
PHP syntax check ──┼──> Build image ──> Smoke test the container ──> Summary
PHP unit tests ────┘
```

* The 4 checks on the left run side by side. The image is built only when all of them
  pass.
* The image is built once. The same image is then started with a volume, as it runs in
  production, and tested from the outside by [`bin/smoke-test.sh`](bin/smoke-test.sh):
  headers, the page cache and its purge after a save, the gate in front of wp-admin,
  blocked paths, and a restart that must keep the data.
* Headless Chrome then opens every public page
  ([`bin/browser-check.mjs`](bin/browser-check.mjs)) and fails the run on a console
  error, a failed request or anything the Content Security Policy blocked. The list of
  pages comes from WordPress, so new content is covered without editing the workflow.

A push to `main` runs [`deploy.yml`](.github/workflows/deploy.yml): all of the above
again, then `flyctl deploy`, then [`bin/check-live.sh`](bin/check-live.sh) against the
live address, which confirms that the site answers and that wp-admin, the login page and
the REST API are closed to the public. One deployment runs at a time.

With Bot Fight Mode on, Cloudflare answers GitHub's runners with 403. From there the
script asks the new machine the same questions under the public host name, with
Cloudflare left out, and the summary says that Cloudflare itself was not checked. Run
from a home or office network, the same script goes through Cloudflare.

Each run ends with a summary table: what every stage covered, the image size, and the
versions of WordPress, PHP and nginx inside it. The deploy token is a repository secret
limited to this one app; the workflows have read-only access to the repository.

### Updates

WordPress cannot update itself here: its version is pinned in the
[`Dockerfile`](Dockerfile) and its files cannot be changed on the server. So the
pipeline looks for updates instead:

* [`update-check.yml`](.github/workflows/update-check.yml) runs daily. It asks
  api.wordpress.org the way a WordPress site does, and checks the releases of SQLite
  Database Integration and WP-CLI. When one is newer it opens a pull request with the new
  version and checksum, runs the whole pipeline against that branch, and writes the
  result on the pull request.
* [Dependabot](.github/dependabot.yml) does the same weekly for the GitHub Actions, the
  npm and Composer packages and the base images.
* [`audit.yml`](.github/workflows/audit.yml) checks the locked npm and Composer packages
  for known vulnerabilities every night and on every push to `main`. A finding fails the
  run, and GitHub sends an email.
* Nothing merges itself. `bin/update-versions.py` shows what is newer and changes
  nothing.

The update check needs one repository setting to open its pull requests: Settings >
Actions > General > Workflow permissions > "Allow GitHub Actions to create and approve
pull requests".

GitHub switches off scheduled workflows in a public repository after 60 days without
activity in it, and sends a warning by email first. Merging any pull request counts as
activity. If they are switched off, turn each back on under Actions > Update check, and
Actions > Audit, with Enable workflow.

## Hosting

One small container: nginx, PHP-FPM and SQLite, built from the [`Dockerfile`](Dockerfile).
The theme, the plugin and the demo content are built into the image. The database and
uploads live on a volume, so edits made in wp-admin survive a deploy.

`/wp-admin`, `/wp-login.php` and the REST API answer only to requests that come through
Cloudflare with a secret header, and Cloudflare asks for a sign-in before it passes them
on. Everyone else gets a 404 from those addresses.

`/wp-cron.php` is closed too. The container runs WordPress's due tasks itself every 5
minutes through WP-CLI (`CRON_INTERVAL`, in seconds, or `off`), so a scheduled post
publishes itself and the page cache is emptied when it does.

Uploaded pictures are served straight by nginx with a one-year cache, and nothing in the
uploads folder is ever run as PHP. The seeded photographs carry a piece of their hash in
the file name, so a replaced one gets a new address.

## Credits

* [Archivo](https://github.com/Omnibus-Type/Archivo) by Omnibus-Type, under the SIL Open
  Font License ([`OFL-Archivo.txt`](wp-content/themes/morrow/assets/fonts/OFL-Archivo.txt)).
* [SQLite Database Integration](https://wordpress.org/plugins/sqlite-database-integration/)
  by the WordPress performance team.

* The photographs in [`seed/images/`](seed/images) are in the public domain (CC0) or
  under a Creative Commons Attribution license. Author, license and source of each one
  are in [`seed/images.php`](seed/images.php) and on the site's "How it's built" page.
  They were resized, and the site shows them cropped and in 2 tones of blue.

Built by [Eugene Bednik](https://eugenebednik.com). The code is under the
[GPL, version 2 or later](LICENSE), like WordPress; the photographs keep their own
licenses.
