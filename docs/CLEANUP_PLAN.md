# Domain cleanup plan

The API is cleaned up one domain at a time. Each phase is one branch and one PR, and the next phase starts only after the owner has reviewed the previous one. The rules each phase follows are in [CODING_RULES.md](CODING_RULES.md); this file says what each phase covers.

## What every domain phase does

1. **Remove unused code:** controller methods, Requests, Resources, services and imports that no route or class uses. Check with `grep` and `php artisan route:list` before deleting.
2. **Merge duplicated code:** repeated queries, upload handling and response building move into the domain's Service, a model scope or a shared helper.
3. **Validation in Form Requests:** inline `$request->validate()` and `Validator::make()` calls move into Form Requests, which also lets Scramble document the request body.
4. **Responses:** controllers build JSON through `ApiResponse` and return Resources, not raw models.
5. **REST URLs:** action-style URLs move to resource URLs and HTTP verbs, following "Changing a URL" in the coding rules. Old URLs stay as deprecated aliases until Phase 11.
6. **Comments:** a short comment on each non-obvious point (a business rule, an ordering constraint, a security check), saying why rather than what.
7. **API docs:** a one-line PHPDoc summary on every action, and `php artisan scramble:analyze` clean for the domain.
8. **Tests:** a feature test for every changed URL, plus a case in `tests/Feature/Security` for any new protected route.
9. **Guards:** clean-code-guard, test-guard and docs-guard on the whole diff, with the results in the PR.

Every PR lists each changed URL (method, old URL, new URL) so the frontend can follow.

## Phases

| Phase | Domain | Route file | Status | Notes |
| --- | --- | --- | --- | --- |
| 0 | Foundation | none | Done (PR #12) | Scramble, these rules, this plan. |
| 1 | Auth | `routes/api/auth.php` | Done (PR #13) | New URLs under `/api/auth`. The Breeze routes and controllers were removed later, with the owner's OK. |
| 2 | Users | `routes/api/users.php` | Done (PR #14) | Admin routes move under `/dashboard/users`. The old verify-email link stays until links in sent emails are no longer used. |
| 3 | Cards | `routes/api/cards.php` | Done (PR #15) | Public reads under `/api/cards` and `/api/card-categories`; admin writes under `/dashboard`. Owned cards move to `/api/owned-cards`. |
| 4 | Blog | `routes/api/blog.php` | Done (PR #17) | Public reads under `/api/articles`, `/api/article-categories` and `/api/tags`; reactions and comments under `/api/articles/{article}` and `/api/comments`; admin writes under `/dashboard`. |
| 5 | Marketing | `routes/api/marketing.php` | Done (PR #19) | |
| 6 | Messaging | `routes/api/messaging.php` | Done (PR #21) | |
| 7 | Organizations | `routes/api/organizations.php` | Done (PR #29) | Public reads under `/api/organizations` and `/api/offers`; appointments under `/api/appointments` and `/api/accounts/{type}/{id}/appointments`; reviews under `/api/organization-reviews`; admin writes under `/dashboard`, including new routes for the organization terms points. |
| 8 | Billing | `routes/api/billing.php` | Done (PR #32) | Wallets, withdraw requests and currencies moved to REST paths with deprecated aliases. Checkout and the Stripe webhook were already clean and keep their URLs. Payment behavior changes only with the owner's OK. |
| 9 | Services | `routes/api/services.php` | Done (PR #34) | Moved to REST paths with deprecated aliases. Owners and admins share one show action for orders, trackings and form submissions. Four routes that pointed at missing actions were removed. `ServiceFormSubmissionController::submit` builds its rules at runtime, so Scramble cannot document its body. |
| 10 | Content | `routes/api/content.php` | Done (PR #36) | Moved to REST paths with deprecated aliases. The catch-all `try`/`catch` wrappers are gone, so validation answers 422 and missing records 404. Category, sub-category and service category share `SearchesTitle`. `HomePageController::updateSection` builds its rules at runtime, so Scramble cannot document its body. |
| 11 | Admin and final pass | `routes/api/admin.php` | Done (Phase 11 PR), aliases left | Dashboard numbers and charts moved to `/dashboard/stats` and `/dashboard/charts`. `scramble:analyze` runs on the whole API with only the two known warnings on the form submit action. `AGENTS.md` updated. The 283 deprecated aliases stay until the frontend calls only the new URLs (the 24 it never called went in PR #31); the old verify-email link stays until sent emails no longer use it. |
