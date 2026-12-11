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

## Phase 1

- **Doctrine entities in `Domain/`.** The mapping lives in attributes (`#[ORM\Entity]`,
  `#[ORM\Column]`), and `enumType: TicketStatus::class` stores a backed enum as a string. Mapping
  the entity's `id` as `guid` makes PostgreSQL use its native `UUID` type.
- **Derived identity.** `Classification` uses a `OneToOne` association as its `#[ORM\Id]`, so the
  primary key *is* `ticket_id`: one classification per ticket comes from the schema, not from
  application checks.
- **`flush()` runs in a transaction.** Doctrine's unit of work opens a transaction, so a unique
  violation aborts it and Doctrine closes the entity manager. That is why the repository calls
  `resetManager()` before re-reading, rather than catching the exception and reusing the manager.
- **Insert-first idempotency.** The unique index decides which concurrent request wins. Catching
  `UniqueConstraintViolationException` and then reading the winner avoids the classic
  check-then-insert race (see ADR 0002).
- **Kernel event listener for auth.** `ApiKeySubscriber` listens to `kernel.request`; a
  `RequestEvent` can carry a response, which short-circuits the controller with a `401`. It only
  runs for main requests and matches the `/api` prefix.
- **`KernelTestCase` versus `WebTestCase`.** `createClient()` lives on `WebTestCase`; calling
  `bootKernel()` first makes it refuse to boot a second kernel. The test database setup therefore
  uses its own `new Kernel('test', true)` instance and shuts it down afterwards.
- **PHPUnit environment precedence.** `KernelTestCase` reads `$_ENV['APP_ENV']` before
  `$_SERVER`, so `<server>` entries lose against real container environment variables. `<env
  force="true">` updates `$_ENV` and `putenv`, which makes the test environment win.
- **Test database lifecycle.** The suite creates `app_test` (`doctrine:database:create`) and runs
  migrations once per process, then truncates the tables before each test. No mocking of
  PostgreSQL.

