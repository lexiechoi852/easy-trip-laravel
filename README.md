# Easy Trip API

The API behind [Easy Trip](https://easy-trip.lexiechoi.com), a site for planning trips to Toronto. It stores accounts, trips, attractions and each trip's schedule.

The website lives in [easy-trip-next](https://github.com/lexiechoi852/easy-trip-next).

## Built with

- [Laravel 13](https://laravel.com) on PHP 8.5
- PostgreSQL
- Laravel Sanctum for login tokens
- Pest for tests
- Docker, deployed to Google Cloud Run

## Run it on your computer

You need PHP 8.5 with the `pdo_pgsql` extension, [Composer](https://getcomposer.org) and a PostgreSQL database. With Docker, this starts a database that matches the sample settings:

```bash
docker run -d --name easy-trip-db -p 127.0.0.1:5432:5432 -e POSTGRES_USER=root -e POSTGRES_DB=easy_trip_laravel -e POSTGRES_HOST_AUTH_METHOD=trust postgres:17
```

Then set up and start the API:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

The API runs at http://localhost:8000/api. `--seed` adds six Toronto attractions, and running it again adds no duplicates.

If you use your own database, change the `DB_` settings in `.env`. You can leave `WEBSITE_SECRET` empty.

## Import attractions

This saves places from Wikidata, Wikipedia and Wikimedia Commons as drafts, which visitors do not see. It takes about 90 seconds.

```bash
php artisan attractions:import toronto
```

Then open http://localhost:8000/drafts to publish or reject each one. This page has no login, so it only exists when `APP_ENV` is `local`. You can also decide from the terminal, with one or more Wikidata IDs:

```bash
php artisan attractions:publish Q934422
php artisan attractions:publish --reject Q12058971
```

Running the import again refreshes the drafts you have not decided on. It never changes a published attraction. Cities and kinds of place are listed in `config/destinations.php`.

### Put approved places on the live site

1. Save them to `database/data/attractions.json`:

   ```bash
   php artisan attractions:export
   ```

2. Look at what changed with `git diff`, then commit the file.
3. Release as usual. The last step of `scripts/deploy.sh release` adds the places.

To correct a place, edit the file and run `php artisan attractions:load`, which also updates your own database. The next release then updates the live site. Attractions that were entered by hand are never changed.

A release never removes a place, because someone may have it in a trip. It names places that are live but no longer in the file.

The descriptions in the file come from Wikipedia under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Each `source_url` is the article to credit.

Wikimedia asks programs to say how to reach their owner. Set `WIKIMEDIA_USER_AGENT` to a name and a contact page or email before you run this regularly.

## Run the tests

```bash
./vendor/bin/pest
```

Tests use a temporary SQLite database in memory, so they never touch your data. GitHub Actions runs them on PostgreSQL, checks for known security problems in packages and builds the Docker image. It does this on every pull request and every push to `main`.

## Routes

All routes start with `/api`. Everything except signing up and logging in needs an `Authorization: Bearer <token>` header. Send `Accept: application/json` with every request.

| Route                     | What it does                                                            |
| ------------------------- | ----------------------------------------------------------------------- |
| `POST /signup`            | Creates an account from `name`, `email` and `password`                  |
| `POST /login`             | Returns the account and an `accessToken` that lasts 7 days              |
| `POST /logout`            | Ends the token                                                          |
| `GET /user`               | Returns the account                                                     |
| `GET /attractions`        | Lists attractions with opening hours                                    |
| `GET /trips`              | Lists your trips                                                        |
| `POST /trips`             | Creates a trip from `name`, `city`, `startDate` and `endDate`           |
| `GET /trips/{id}`         | Returns one trip                                                        |
| `PATCH /trips/{id}`       | Changes the fields you send. Send both dates together                   |
| `DELETE /trips/{id}`      | Deletes a trip and its places                                           |
| `GET /trips/{id}/items`   | Lists every place in a trip, scheduled or not                           |
| `POST /trip-items`        | Adds a place from `tripId` and `attractionId`, with `start` and `end` if you have them |
| `PATCH /trip-items/{id}`  | Sets `start` and `end`. Send `null` for both to unschedule the place    |
| `DELETE /trip-items/{id}` | Removes a place from its trip                                           |

A few older routes stay until the website stops using them: `GET /trips/user/{id}`, `GET /trip-items/trip/{id}`, `GET /schedule-items/trip/{id}`, and `POST` and `DELETE` on `/schedule-items`.

Someone else's trip answers "not found" (404), the same as one that does not exist. Bad input gets a 422 with a message for each field. Five wrong passwords in a minute block that visitor from that account until the minute is over.

## Good to know

- A place is saved to a trip first and scheduled later. Both are one row in `trip_items`, and a row without `start` and `end` is not scheduled yet.
- The `schedule_items` table is no longer used. It stays as a backup of the data from before the two tables were merged.
- The website passes on each visitor's address, so the login limit counts visitors separately. The API only believes that address when `WEBSITE_SECRET` matches.

## Deploy

[`scripts/deploy.sh`](scripts/deploy.sh) deploys to Cloud Run. It needs the `gcloud` command line tool, and it lists its changes and asks before it makes them.

| Command                     | When to use it                                                                |
| --------------------------- | ----------------------------------------------------------------------------- |
| `scripts/deploy.sh setup`   | Once: secrets, access, clean-up of old versions and a budget email            |
| `scripts/deploy.sh link`    | Once: makes the secret that the website shares, and copies it for Vercel      |
| `scripts/deploy.sh release` | Each time: builds the image, updates the tables, starts the new version and adds approved places |
| `scripts/deploy.sh seed`    | Once, for a new database: adds the starter attractions                        |

`release` and `seed` read `DB_HOST`, `DB_DATABASE` and `DB_USERNAME` from your terminal. Passwords and keys live in Google Secret Manager.
