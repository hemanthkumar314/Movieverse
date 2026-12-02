# MovieVerse

MovieVerse is a PHP and MySQL/MariaDB app for discovering films, rating them, and sharing written reviews.

- Browse by title, cast, director, language, genre, or minimum IMDb score. Filtered views can be bookmarked.
- Open a film to see its synopsis, credits, age classification, IMDb score, community score, and reviews.
- Members can save one rating and one written review per film. They can edit either and remove their own review.
- Administrators can edit movie details, replace a poster, and delete a movie after confirmation.

## Local setup

Follow [the setup guide](docs/SETUP.txt) to configure the database, run migrations, create an administrator, and start the development server. For an existing installation, back up the database before running `scripts/migrate.php`.

Reviews and ratings appear when a movie page loads. Password reset emails require a configured HTTPS URL, sender, and mail transport.

### Automatic movie updates

The TMDB sync adds popular movies with posters from the last three months and the next 180 days. It checks worldwide releases and searches separately for original-language Telugu, Tamil, and Hindi titles. It refreshes tracked release dates and fills missing posters while preserving existing movie details, reviews, and IMDb scores. TMDB votes do not populate the IMDb field.

1. Run `php scripts/migrate.php` and set `TMDB_ACCESS_TOKEN` in the untracked `.env.local` file or in the server environment. Use the API Read Access Token from your [TMDB API settings](https://www.themoviedb.org/settings/api).
2. Run `php scripts/sync_movies.php --dry-run` to preview the database changes. Run the same command without `--dry-run` to apply them.
3. On Windows with XAMPP, run `powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\movie_sync.ps1 -Install` from the repo. The task starts once immediately and runs daily at 7 AM while your Windows account is signed in. If your PHP installation is elsewhere, add `-Php 'C:\path\to\php.exe'`. Check `.local/movie-sync.log` and `.local/movie-sync-error.log` for the most recent run. Keep MariaDB available for scheduled imports.

On a deployed host, run `php scripts/sync_movies.php` from your host's scheduler once a day. PHP needs cURL and write access to the persistent `uploads` folder. The schedule is independent of the web server and the Discover route reads only local data.

### Vercel deployment

Vercel builds `Dockerfile.vercel` with FrankenPHP. The container uses TLS for the MySQL-compatible database and stores sessions and uploaded posters in that database. Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` in the Vercel project. Give the runtime database account read and write access to the application schema. Use a separate schema owner for setup and migrations.

For a fresh hosted database, run `php scripts/setup.php --empty-catalog` with the hosted connection in the environment. Then run `php scripts/seed_hosted_catalog.php path/to/hosted.env` with the local catalog as the active source. The seed copies movie data and referenced uploaded artwork. User accounts, ratings, and reviews start fresh.

To sync the hosted catalog from a separate scheduler, use the hosted connection settings, `APP_POSTER_STORE=database`, `DB_TLS=1`, the system CA certificate path in `DB_SSL_CA`, and `TMDB_ACCESS_TOKEN`.
