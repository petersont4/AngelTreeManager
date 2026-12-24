# Angel Tree Manager

Open source software for running an angel tree program: household registration,
gift tags, tag tracking and pickup day.

**Working now:** logins, customizable permission levels, locations, the yearly
setup, household registration with automatic pickup times, gift tags, "Forgotten Angel"
tags for spare gifts and bag tags with a print log, receiving donations and marking bags ready by scanning, a list of the tags
that are not returned, scanning the tags left over at a location, checking households in and calling them up on pickup day, gift
cards with a signature, a display for the warehouse, and a season report with charts.

Built with [Laravel](https://laravel.com/docs) and
[Filament](https://filamentphp.com/docs). Each organization runs its own copy.

## Run it on a server

You need Docker with the Compose plugin, and git.

```sh
git clone https://github.com/petersont4/AngelTreeManager.git
cd AngelTreeManager
cp docker/env.example .env
```

Edit `.env` and fill in `APP_KEY`, `APP_URL`, `APP_TIMEZONE` and `DB_PASSWORD`.
The file explains each one. Then start it and create your first account:

```sh
docker compose up -d --build
docker compose exec app php artisan app:create-administrator
```

Open the address you set as `APP_URL`. To update later, run `git pull` and
`docker compose up -d --build`. Database changes are applied on start.

The app itself serves plain HTTP. Put a reverse proxy that handles HTTPS in
front of it before entering real information, and set `TRUSTED_PROXIES`.

The database lives in the `db-data` Docker volume. To back it up:

```sh
docker compose exec db pg_dump -U angeltree angeltree > backup.sql
```

### Address suggestions

While somebody types an address, the site can suggest matching ones. It searches
a copy of your area's addresses in its own database, so nothing that is typed
leaves your server. Typing the whole address by hand always works.

Set `ADDRESS_ZIP_CODES` in `.env` to the first digits of your zip codes, then run:

```sh
docker compose up -d
docker compose exec app php artisan app:load-addresses
```

Run the second command again once a year to pick up new homes. It replaces the
old list, and keeps it if anything goes wrong. The addresses are a free download
from [Overture Maps](https://docs.overturemaps.org/attribution/#addresses), and
some parts of the country are more complete than others.

### Set up the warehouse display

On pickup day, this screen shows the numbers of the bags to get. Create a user
with a permission level that only has "See the warehouse display", so the screen
can't open anything else. On the TV's computer, log in with "Remember me"
checked, which opens the display, and click "Full screen". To log it out, go to
`/dashboard`. Over HTTPS the page also keeps the screen from going to sleep; otherwise,
turn sleep off on that computer.

### Set up the waiting room display

This screen plays your videos, with the households that have been called in a strip
beside them. Set it up the same way, with a second user whose permission level only
has "See the waiting room display". Clicking "Full screen" also turns the sound on.

Upload the videos under "Waiting room videos" in the menu: MP4 (H.264) or WebM files,
up to 2 GB each. If your reverse proxy limits the size of uploads, raise that limit.
The TV downloads each
video once and keeps it, which needs HTTPS and enough free space on that computer;
otherwise it plays them from the server each time. The files are in the `uploads` Docker volume. Anyone who has the long, random address
of a video can open it without logging in.

## Try it with made-up data

This fills a test site with a whole program in the middle of its pickup day: 500
households with 2,000 children, 10 locations, printed and returned tags, and households
that are waiting, called up and picked up.

```sh
docker compose exec app php artisan migrate:fresh --seeder=DemoSeeder
```

**It first deletes everything in the database, including all accounts, the
addresses for the suggestions and the list of waiting room videos.** It asks you to
confirm. Afterwards, run `app:load-addresses` again if you want address suggestions,
and upload the videos again.

The accounts are `admin`, `staff`, `volunteer`, `warehouse` and `waitingroom`, and
each password is the same as the username. **Never do this on a site with real
households, or on one that people can reach from the internet.**

Pickup is on the day you run it, around that time. On another day, run it again to
have households waiting.

To go back to an empty site, run the two commands below:

```sh
docker compose exec app php artisan migrate:fresh --seed
docker compose exec app php artisan app:create-administrator
```

## Work on the code

You need PHP 8.3 or newer and Composer. This uses a SQLite file, so there is no
database to install.

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan app:create-administrator
php artisan serve
```

For made-up data to work with, run `php artisan migrate:fresh --seeder=DemoSeeder` instead
of the `migrate` and `app:create-administrator` lines.

Loading addresses also needs [DuckDB](https://duckdb.org/docs/installation/), which the
Docker setup already has.

Run the tests with `php artisan test`, and tidy the code style with
`vendor/bin/pint`.

## Where things are

| Folder | What is in it |
| --- | --- |
| `app/Models` | The data: `ProgramYear`, `PickupDay`, `Household`, `Child`, `Note`, `PaperForm`, `Wish` (each one is a tag), `PrintRun`, `ForgottenAngel` (tags for spare gifts), `ForgottenAngelTag` (one copy of them), `TagStep`, `TagLayout`, `HouseholdMember`, `GiftCardAmount`, `GiftCard`, `SiteSetting`, `WaitingRoomVideo`, `Location`, `LocationYear` (a location in one year), `StreetAddress`, `User`, `Role` |
| `app/Enums/Permission.php` | The list of permissions |
| `app/Enums/ColorScheme.php` | The colors people can choose from. `resources/views/theme.blade.php` has the styles that go with them |
| `app/Enums/TagStepType.php` | What can happen to a tag after it is printed |
| `app/Policies` | Who may do what |
| `app/Filament` | The staff screens. `TopSearch.php` is what the search bar at the top finds. `Alert.php` has the alerts behind the bell, and who gets each one |
| `app/Filament/Forms` | Our own form fields, such as the address box with suggestions |
| `app/Console/Commands` | Commands to run on the server, such as loading addresses |
| `app/Livewire` | The scan button next to the search bar |
| `resources/views` | Pages for printing, the pickup day displays, and the scan button |
| `public/js/scanner.js` | Reads barcodes with the camera, in the browser |
| `public/js/saved-videos.js` | Keeps the waiting room videos on the TV |
| `app/Support` | Small helpers, such as making barcodes and comparing addresses |
| `database/migrations` | The database tables |
| `database/factories` | Make made-up records, for the tests and the demo data |
| `database/seeders` | The starting permission levels, and the demo data |
| `tests/Feature` | The tests |

## Version numbers

The version is at the bottom of every page once you are logged in. Mention it
when you report a problem. It has three numbers, such as 0.8.2:

- A new feature raises the middle number and sets the last one to 0.
- A fix raises the last number.
- The first number stays 0 until the first live season, which becomes 1.0.0.
  After that, it goes up when an update needs more from you than the normal
  update steps.

The number is kept in `config/app.php`. Every pull request that changes the
software raises it, as the last step before merging: bring the branch up to date
with `main`, then set the next number. Raising it earlier makes open pull
requests conflict with each other.

When a new number reaches `main`, GitHub creates a
[release](https://github.com/petersont4/AngelTreeManager/releases) with a list of
the pull requests in it.

## License

[MIT](LICENSE)
