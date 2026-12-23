# Angel Tree Manager

Open source software for running an angel tree program: family registration,
gift tags, tag tracking and pickup day.

**Working now:** logins, customizable permission levels, locations, the yearly
setup, family registration with automatic pickup times, gift tags and bag tags with a
print log, receiving donations and marking bags ready by scanning, a list of the tags
that are not returned, and checking families in and calling them up on pickup day.
Displays come next.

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

While somebody types an address, the site suggests matching ones from
[OpenStreetMap](https://www.openstreetmap.org/copyright). It asks a
[Photon](https://github.com/komoot/photon) server, and sends it only what is typed
in the address box and a rough area. No key is needed, and typing the whole
address by hand always works.

The normal server is Photon's public one. It is meant for occasional searches and
can be down at any time. For heavy use, run your own Photon server and set
`ADDRESS_SEARCH_URL` in `.env`, or leave that empty to turn the suggestions off.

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

Run the tests with `php artisan test`, and tidy the code style with
`vendor/bin/pint`.

## Where things are

| Folder | What is in it |
| --- | --- |
| `app/Models` | The data: `ProgramYear`, `PickupDay`, `Family`, `Child`, `Note`, `PaperForm`, `Wish` (each one is a tag), `PrintRun`, `TagStep`, `TagLayout`, `HouseholdMember`, `SiteSetting`, `Location`, `User`, `Role` |
| `app/Enums/Permission.php` | The list of permissions |
| `app/Enums/ColorScheme.php` | The colors people can choose from. `resources/views/theme.blade.php` has the styles that go with them |
| `app/Enums/TagStepType.php` | What can happen to a tag after it is printed |
| `app/Policies` | Who may do what |
| `app/Filament` | The staff screens. `TopSearch.php` is what the search bar at the top finds |
| `app/Filament/Forms` | Our own form fields, such as the address box with suggestions |
| `app/Livewire` | The scan button next to the search bar |
| `resources/views` | Pages for printing, and the scan button |
| `public/js/scanner.js` | Reads barcodes with the camera, in the browser |
| `app/Support` | Small helpers, such as making barcodes and comparing addresses |
| `database/migrations` | The database tables |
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
