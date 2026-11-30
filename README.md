# Saptana Hotel PMS

Laravel 13 hotel management system: public booking website, front desk, billing (GST), housekeeping,
restaurant POS, staff HR, rates and OTA calendar sync, and multi-hotel / SaaS tools.

Built in phases. See `docs/PHASES.md` for what each phase contains and what needs live keys.

## Run locally (WAMP)

1. `composer install`
2. `copy .env.example .env`, set the MySQL database (`saptana_hotel`) and run `php artisan key:generate`
3. `php artisan migrate --seed`
4. `php artisan serve`, then open http://localhost:8000 (site) and /admin (back office)

Demo login (after seeding): `owner@example.com` / `password`

Deploying to Hostinger and known limits: `docs/DEPLOY.md`.
