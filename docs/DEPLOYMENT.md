# Deployment: Docker on a VPS

The API runs as three containers from one image, defined in [`docker-compose.yml`](../docker-compose.yml). Nginx on the host terminates TLS in front of them, with the example config in [`docker/nginx/aram.conf`](../docker/nginx/aram.conf).

| Container | Runs | Reached by |
| --- | --- | --- |
| `app` | `php-fpm` | Host Nginx, at `127.0.0.1:9000` |
| `queue` | `php artisan queue:work --queue=broadcasts,default` | Nothing; it reads the `jobs` table |
| `reverb` | `php artisan reverb:start` (Laravel Reverb, the WebSocket server) | Host Nginx, at `127.0.0.1:8080` |

The `queue` container sends the live chat and notification events (queue `broadcasts`) and Stripe fulfillment (`default`). If it is not running, users get no live updates and paid orders are not fulfilled.

## Server `.env`

Compose passes the server's `.env` to all three containers (`env_file`). `.dockerignore` keeps it out of the image. Besides the usual keys (see `.env.example`), set:

| Key | Value |
| --- | --- |
| `QUEUE_CONNECTION` | `database` |
| `BROADCAST_CONNECTION` | `pusher` until the frontend uses Reverb, then `reverb` |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Random strings, made once (for example `openssl rand -hex 16`). The frontend gets the key, never the secret. |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `reverb`, `8080`, `http`. The API publishes events to the `reverb` container over the Docker network, without TLS. |
| `REVERB_ALLOWED_ORIGINS` | The frontend's host names, comma separated, for example `example.com,www.example.com` |

The frontend connects to the public WebSocket host instead: `wss://ws.example.com` on port 443, with the same app key.

## First run

```bash
# On the server, in the repo checkout (the path Nginx's root points at).
mkdir -p public/images public/videos public/uploads public/attachments
# 82 is www-data in the php Alpine image; the containers write uploads and logs as that user.
sudo chown -R 82:82 storage public/images public/videos public/uploads public/attachments

docker compose build
docker compose up -d
docker compose exec app php artisan migrate --force
```

Then add the two server blocks from `docker/nginx/aram.conf` to the host's Nginx, with your domains and certificate paths, and reload it.

## Each deploy

```bash
git pull
docker compose build
docker compose up -d --force-recreate
docker compose exec app php artisan migrate --force
```

`--force-recreate` starts all three containers again, so the worker and Reverb run the new code and read the current `.env`. Compose reads `.env` only when it creates a container, so `docker compose restart` does not pick up a changed `.env`.

## Checks

- `docker compose ps`: `reverb` shows `healthy` (its health check calls `GET /up`).
- `curl -fsS https://ws.example.com/up` answers through Nginx (Reverb's health route takes GET only).
- `docker compose logs -f queue` shows `App\Events\Messaging\...` jobs as `DONE` when a message or notification is sent.

## Switching from Pusher to Reverb

Step 4 of [REVERB_PLAN.md](REVERB_PLAN.md): set `BROADCAST_CONNECTION=reverb` in the server `.env`, run `docker compose up -d --force-recreate`, and deploy the frontend with the Reverb settings in the same window. To go back, set `BROADCAST_CONNECTION=pusher` and run the same command.
