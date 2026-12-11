# Learning notes

Plain-language notes on the constructs used in each phase. The owner reads these to be able to
explain the code.

## Phase 0

- **Symfony Flex recipes.** `composer require` does not only download code: Flex applies a recipe
  that creates `config/packages/*.yaml`, `bin/console`, `public/index.php` and the `.env` skeleton.
  Those files are ours to edit afterwards.
- **`symfony/runtime` and `public/index.php`.** The front controller returns a closure that builds
  the `Kernel`; the runtime decides whether to run it as a web request or a console command. That
  is why `bin/console` and `public/index.php` look so similar.
- **`config.platform.php`.** Composer resolves dependencies as if the host ran PHP 8.3, so the
  lockfile matches the `php:8.3-cli` image even though the host has PHP 8.5.
- **Doctrine transport.** Messenger stores each message as a row in `messenger_messages`; the
  worker polls the table. The schema came from `messenger:setup-transports` and was captured with
  `pg_dump`, then replayed as a migration so the table is versioned.
- **Compose health and dependency order.** `db` has a `pg_isready` healthcheck, `app` waits for it
  and runs migrations before serving, and `worker` waits for `app` to be healthy. That ordering is
  what makes `docker compose up` deterministic.
- **Healthcheck without curl.** The app healthcheck uses `php -r` with `fsockopen`, so the image
  does not need an extra HTTP client just to prove the server accepted a connection.
- **`.env` is not committed.** The image copies `.env.example` to `.env` at build time because
  Symfony's runtime requires the file to exist; real environment variables from Compose win.
