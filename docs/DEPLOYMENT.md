# Deployment: Docker on a VPS

The API runs as four containers from one image, plus Redis, defined in [`docker-compose.yml`](../docker-compose.yml). Nginx on the host terminates TLS in front of them, with the example config in [`docker/nginx/aram.conf`](../docker/nginx/aram.conf).

| Container | Runs | Reached by |
| --- | --- | --- |
| `app` | `php-fpm` | Host Nginx, at `127.0.0.1:9000` |
| `queue` | `php artisan queue:work --queue=broadcasts,default` | Nothing; it reads the `jobs` table |
| `reverb` | `php artisan reverb:start` (Laravel Reverb, the WebSocket server) | Host Nginx, at `127.0.0.1:8080` |
| `scheduler` | `php artisan schedule:work`, which runs the schedule in `routes/console.php` | Nothing |
| `redis` | Redis, the cache store, capped at 256 MB (it evicts the least recently used entries that expire) | The other containers, at `redis:6379` on the Docker network only |

The `queue` container sends the live chat and notification events (queue `broadcasts`), every email, and Stripe fulfillment (`default`). If it is not running, users get no live updates, no email, and paid orders are not fulfilled. The `scheduler` container expires subscriptions and owned cards on time.

Before each app container starts its command, `docker/entrypoint.sh` caches the config, routes and events from the `.env` it was given.

## Server `.env`

Compose passes the server's `.env` to the four app containers (`env_file`). `.dockerignore` keeps it out of the image. Besides the usual keys (see `.env.example`), set:

| Key | Value |
| --- | --- |
| `APP_ENV`, `APP_DEBUG`, `LOG_LEVEL` | `production`, `false`, `warning`. With `APP_ENV=local` the API docs at `/docs/api` are public, and with debug on an error page shows the code and settings. |
| `APP_URL` | The API's public URL, for example `https://api.example.com`. Links in emails (email verification, newsletter confirm and unsubscribe) start with it. |
| `FRONTEND_URL` | The frontend's URL, for example `https://example.com`. Google sign-in, Stripe checkout, email verification and newsletter links send the browser back there. |
| `GOOGLE_REDIRECT_URI` | `APP_URL` followed by `/api/auth/google/callback`, the same address as in the Google Cloud console. |
| `CORS_ALLOWED_ORIGINS` | The frontend's origins, comma separated, for example `https://example.com,https://www.example.com`. Leave out `localhost`. |
| `QUEUE_CONNECTION` | `database` |
| `BROADCAST_CONNECTION` | `reverb` |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Random strings, made once (for example `openssl rand -hex 16`). The frontend gets the key, never the secret. |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `reverb`, `8080`, `http`. The API publishes events to the `reverb` container over the Docker network, without TLS. |
| `REVERB_ALLOWED_ORIGINS` | The frontend's host names, comma separated, for example `example.com,www.example.com` |
| `CACHE_STORE` | `redis` |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | `redis`, `6379`, `null`. Redis has no port on the host, so only the containers reach it. |
| `BACK_END_URL` | The API's public URL, for example `https://api.example.com`. Uploaded file links start with it. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` | `smtp`, `smtp.resend.com`, `465`, `smtps` (Resend's SMTP service) |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | `resend`, and a Resend API key |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | An address on the domain you verified in Resend, and the name readers see |

### Mail through Resend

Mail goes out over Resend's SMTP service, so no extra package is needed ([Resend's SMTP settings](https://resend.com/docs/send-with-smtp)). Add and verify your sending domain in Resend before the first deploy. The free plan sends up to 100 emails a day and 3,000 a month ([Resend's limits](https://resend.com/docs/knowledge-base/account-quotas-and-limits)); a newsletter sent to many subscribers counts one email per subscriber, so a large list can use up the day's quota.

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

The API block runs no PHP file other than `index.php`, and sends `X-Content-Type-Options: nosniff` and a `Content-Security-Policy` with `sandbox` for `/images`, `/uploads`, `/videos` and `/storage`, so an uploaded file is only ever displayed or downloaded. `/attachments` has a rule of its own without `sandbox`, which can stop the browser's PDF viewer. Keep these rules if you change the config.

PHP's upload limits are in `docker/php/uploads.ini`, copied into the image, and Nginx's is `client_max_body_size`. Raise them together, and rebuild the image after a change.

Files uploaded for a service order stay in `storage/app/private/pending-uploads` until the order is paid or an admin starts its tracking. The scheduler runs `uploads:prune-pending` daily to delete the ones that never went ahead, a week after they expire.

## Each deploy

```bash
git pull
docker compose build
docker compose up -d --force-recreate
docker compose exec app php artisan migrate --force
```

`--force-recreate` starts every container again, so the worker, Reverb and the scheduler run the new code, and each container caches the current `.env` again. Compose reads `.env` only when it creates a container, so `docker compose restart` does not pick up a changed `.env`.

## Checks

- `docker compose ps`: `reverb` and `redis` show `healthy` (Reverb's check calls `GET /up`, Redis's runs `redis-cli ping`).
- `docker compose exec app php artisan schedule:list` lists the scheduled commands, and `docker compose logs scheduler` shows them running.
- `curl -fsS https://ws.example.com/up` answers through Nginx (Reverb's health route takes GET only).
- `docker compose logs -f queue` shows `App\Events\Messaging\...` jobs as `DONE` when a message or notification is sent.
