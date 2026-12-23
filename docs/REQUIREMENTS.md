# Requirements: environment variables

The `.env` keys a production server must set before the API runs correctly. Every key below is read in `config/*.php`; [`.env.example`](../.env.example) lists them all with safe local values, and [`DEPLOYMENT.md`](DEPLOYMENT.md) explains the Docker setup.

After changing `.env`, restart the containers: `docker/entrypoint.sh` caches the config when each container starts.

## Required

### Application

| Key | Value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false`. With `true`, an error page shows code and settings. |
| `APP_KEY` | Made once with `php artisan key:generate --show`. Never change it: encrypted data and sessions depend on it. |
| `APP_URL` | The API's public URL, for example `https://api.example.com`. Links in emails and uploaded file links start with it. |
| `FRONTEND_URL` | The frontend's URL, for example `https://example.com`. Google sign-in, Stripe checkout, email verification and newsletter links send the browser there. |
| `CORS_ALLOWED_ORIGINS` | The frontend's origins, comma separated, for example `https://example.com,https://www.example.com`. Without it, only `aram-gulf.com` and `www.aram-gulf.com` may call the API. |
| `LOG_LEVEL` | `warning` |

### Database (MySQL)

| Key | Value |
| --- | --- |
| `DB_CONNECTION` | `mysql`. The default is `sqlite`. |
| `DB_HOST`, `DB_PORT` | The MySQL server, for example `127.0.0.1` and `3306` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The database and its user |

### Cache and queue

| Key | Value |
| --- | --- |
| `CACHE_STORE` | `redis` |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | `redis`, `6379`, `null` in the Docker setup |
| `QUEUE_CONNECTION` | `database`. The `queue` container sends email, live events and Stripe fulfillment. |

### Live chat and notifications (Reverb)

| Key | Value |
| --- | --- |
| `BROADCAST_CONNECTION` | `reverb`. The default is `null`, which sends no live events. |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Random strings, made once (for example `openssl rand -hex 16`). The frontend gets the key, never the secret. |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `reverb`, `8080`, `http` in the Docker setup |
| `REVERB_ALLOWED_ORIGINS` | The frontend's host names, comma separated. The default `*` allows any site. |

### Email (Resend)

| Key | Value |
| --- | --- |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` | `smtp`, `smtp.resend.com`, `465`, `smtps`. The default mailer `log` sends nothing. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | `resend`, and a Resend API key |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | An address on the domain verified in Resend, and the sender name |

### Payments (Stripe)

| Key | Value |
| --- | --- |
| `STRIPE_SECRET` | The Stripe secret key |
| `STRIPE_WEBHOOK_SECRET` | The signing secret of the webhook endpoint that points at `POST /api/stripe/webhook` |
| `STRIPE_CURRENCY` | The charge currency in lower case. The default is `omr`. |

### Google sign-in

| Key | Value |
| --- | --- |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | From the Google Cloud console |
| `GOOGLE_REDIRECT_URI` | `APP_URL` followed by `/api/auth/google/callback`, the same address as in the Google Cloud console |

## Needed only for one feature

| Key | When |
| --- | --- |
| `ISMARTSMS_URL`, `ISMARTSMS_USER`, `ISMARTSMS_PASS`, `ISMARTSMS_HEADER` | To send SMS through the iSmartSMS gateway |
| `SMS_API_KEY` | To call `POST /api/internal/send-sms` from another service. Empty refuses every call. |
| `BACK_END_URL` | Only when uploaded file links must use another host than `APP_URL` |
| `API_DOCS_PUBLIC` | `true` to show the API docs at `/docs/api` outside `APP_ENV=local` |
| `AUTH_SESSION_IDLE_DAYS`, `AUTH_SESSION_MAX_DAYS`, `AUTH_SESSION_MAX_DEVICES` | To change the sign-in limits: 30 days unused, 90 days at most, 10 devices per account |

## Before the first start

1. Set every key under Required.
2. Run `php artisan migrate`. It stops if two users or two organizations share a phone number.
3. In Stripe, point a webhook at `APP_URL/api/stripe/webhook` and copy its signing secret to `STRIPE_WEBHOOK_SECRET`.
