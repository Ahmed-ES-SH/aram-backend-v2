# Frontend integration plans

One plan per API domain, for the agent that builds the frontend. Each plan lists every current endpoint of its domain with its access level, request fields and validation rules, a request example, the success answer, the main error answers, rate limits, and notes for the frontend. Every rule and response shape is taken from the routes, Form Requests, controllers, resources and middleware on `main`.

Read [conventions.md](conventions.md) first. It holds what every domain shares: headers, the Bearer token, error and pagination shapes, rate-limit answers, deprecated URLs and file uploads.

## Domains

Tick a box when that domain's plan is written and checked against the code.

- [x] [Auth](auth.md): sign-in, Google sign-in, password reset by code, the signed-in account, sign-out, signed-in devices. `routes/api/auth.php`
- [ ] Users: sign-up, email verification, profile, family members, to-dos, and the admin user screens. `routes/api/users.php`
- [ ] Organizations: organizations and their sign-up, appointments, offers, reviews, and their terms and privacy points. `routes/api/organizations.php`
- [ ] Cards: the public card catalogue, the cards an account owns, and the admin screens. `routes/api/cards.php`
- [ ] Billing: Stripe checkout, wallets and transactions, withdraw requests, currencies. `routes/api/billing.php`
- [ ] Marketing: promoters and referral activity, coupons, newsletters, commission ratios. `routes/api/marketing.php`
- [ ] Services: service pages and categories, service forms, orders and their tracking, uploads before an order. `routes/api/services.php`
- [ ] Blog: articles, categories, tags, reactions, comments, and the admin screens. `routes/api/blog.php`
- [ ] Messaging: chat, notifications, the contact form, and realtime channels over Reverb. `routes/api/messaging.php`, `routes/channels.php`
- [ ] Content: the website's editable texts, images, videos, slides, categories, FAQs, footer links, social accounts, keywords. `routes/api/content.php`
- [ ] Admin: the dashboard home page numbers and charts. `routes/api/admin.php`

## How each plan is laid out

1. The domain's scope, its route file and controllers.
2. A table of every current endpoint: method, path, access level and rate limit.
3. One section per endpoint or flow: request fields with their rules, a request example, the success answer, and an error table.
4. Frontend notes, including deprecated URLs to avoid.
5. A checklist the frontend agent can tick while it builds the screens.

Only current URLs are documented. Deprecated aliases are listed by name at most, so the frontend does not call them.
