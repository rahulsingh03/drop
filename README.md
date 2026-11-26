# Drop

A flash-sale system built to stay correct under heavy load: many buyers, few units, zero oversold.

Stack: Laravel 13, Inertia + Vue, Octane on FrankenPHP, MySQL, Redis, Kafka (KRaft), Horizon. Everything runs in Docker from one hand-written image.

## Run locally

Requires Docker with Compose v2.

```bash
# 1. Create the env file Compose reads, then fill in the DB values
cp .env.example .env

# 2. Build the app image
docker compose build

# 3. Generate an app key and paste it into APP_KEY in .env
docker compose run --rm --no-deps web php artisan key:generate --show

# 4. Start everything
docker compose up -d
```

Open http://localhost:8000.

`docker compose up` runs migrations (`migrate`) and creates the Kafka topics (`kafka-init`) before the app roles start. Check that everything is up with `docker compose ps -a`: the long-running services should be `Up` (healthy where a healthcheck exists), and `migrate` and `kafka-init` should show `Exited (0)`.

### Services

| Service | Role |
| --- | --- |
| `web` | Octane (FrankenPHP) on port 8000 |
| `consumer` | Kafka consumer for `orders.reserved`, commits offsets manually after each event |
| `horizon` | Queue workers |
| `scheduler` | Scheduled tasks |
| `migrate` | One-off: runs migrations, then exits |
| `kafka-init` | One-off: creates Kafka topics, then exits |
| `mysql`, `redis`, `kafka` | Infrastructure |

### Development

By default the app runs from the built image. For development, `docker-compose.dev.yaml` bind-mounts `./backend` into the app containers so code changes apply without a rebuild. It needs `vendor/` and `node_modules/` installed in `./backend` first, because the mount hides the image's copies. Turn it on by adding this line to `.env`:

```bash
COMPOSE_FILE=docker-compose.yaml:docker-compose.dev.yaml
```

Then, after a code change:

- `web`: `docker compose exec web php artisan octane:reload`
- `consumer`, `horizon`: `docker compose restart consumer horizon`

Tests need the development setup, because the built image installs Composer packages without dev dependencies such as Pest. With the dev mounts on, run `docker compose exec web php artisan test`. The suite uses a separate `drop_testing` MySQL database, which is created on MySQL's first start by `docker/mysql/init/01-testing-database.sh`.
