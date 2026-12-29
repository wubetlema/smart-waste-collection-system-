# SmartWaste backend

This directory contains the Laravel 13 API for the SmartWaste Kombolcha
collection system. The client is a plain HTML, CSS, and JavaScript frontend.
The API handles authentication, citizen reports, bin collections, routes,
collector tasks, notifications, disposal centers, and administrative analytics.

## Local setup

From this directory, install the locked PHP dependencies and follow the root
README's backend setup instructions:

```sh
composer install
```

The setup steps include copying `.env.example`, configuring the database,
generating `APP_KEY`, running migrations, and optionally seeding development
data. Start the local API with:

```sh
php artisan serve
```

The local API base is `http://localhost:8000/api`. Analytics XLSX export requires
PHP's `zip` extension. Report-photo uploads require PHP's `gd` and `exif`
extensions, including GD's JPEG, PNG, and WebP encoders. Uploads fail with a
service-unavailable response if any required image-processing function is not
available; the original image is never stored unchanged.

## Tests

Run the API feature and unit tests with:

```sh
php artisan test
```

Feature tests default to in-memory SQLite for speed. Run the collection locking
and concurrency suite against a dedicated MySQL test database before release;
SQLite does not model InnoDB row locks. Configure the standard `DB_*` settings
for that disposable database and run `php artisan test`. The test database must
be safe for Laravel's `RefreshDatabase` trait to reset.

## Project documentation

- [Project setup, roles, and API overview](../README.md)
- [OpenAPI contract](../docs/openapi.yaml)
- [Database schema snapshot](database/smartwaste_kombolcha.sql)
