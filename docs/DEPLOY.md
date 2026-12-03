# Deploying to Hostinger (or any PHP host)

## Before you start
- **PHP 8.3 or newer** (Laravel 13). In hPanel: Websites > Manage > PHP Configuration. If the plan only offers 8.2, this will not run. Use a VPS or another host.
- PHP extensions: mbstring, openssl, pdo_mysql, tokenizer, xml, ctype, json, fileinfo, curl, bcmath.
- A MySQL database and user (hPanel > Databases).
- SSH access (Premium and Business plans have it) so you can run `composer` and `php artisan`.

## Steps
1. Upload the code (or `git clone` over SSH). Point the domain's document root to the `public` folder. If you cannot change the root, keep the app one level above `public_html` and copy the contents of `public/` into `public_html/`, then fix the two paths in `public_html/index.php`.
2. `composer install --no-dev --optimize-autoloader`
3. `cp .env.example .env` and set:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`
   - `APP_TIMEZONE=Asia/Kolkata`
   - `DB_*` from hPanel
   - `MAIL_*` (SMTP details). With `MAIL_MAILER=log` no email is sent.
   - `SELLER_NAME`, `SELLER_ADDRESS`, `SELLER_GSTIN` (printed on subscription invoices)
   - Optional keys: `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, `WHATSAPP_*`, `VAPID_*`
4. `php artisan key:generate`
5. `php artisan migrate --force`
6. Demo only: `php artisan db:seed --force` loads the sample hotels, rooms and bookings. **Do not seed a hotel's real database**; use Chain & SaaS > Add hotel instead.
7. `php artisan storage:link`
8. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
9. Cron (hPanel > Advanced > Cron Jobs), every minute:
   `* * * * * cd /home/USER/path/to/app && php artisan schedule:run >> /dev/null 2>&1`
   This runs the nightly job and the iCal sync (every 30 minutes).
10. Razorpay webhook (when live keys exist): `https://your-domain/webhooks/razorpay`.

## After the first deploy
- Sign in with a demo account and **change every demo password** (all are `password`), or delete the demo users.
- Remove the demo data (the Go-live checklist has a step for it).
- Work through the Go-live checklist for each hotel.

## Honest limits
- **GST slabs, SAC codes and restaurant rates** in `config/hotel.php` have not been signed off by a CA. IGST is not handled.
- **Tally XML** has not been imported into a live Tally. Test on a copy of a company first and adjust the ledger names on the Tally export screen.
- **OTA two-way sync** needs a channel-manager vendor. Channex, SiteMinder and eZee adapters are not written. Today: iCal import and export, demo mode, and a `custom_http` driver that has not been tried against a real endpoint.
- **WhatsApp Cloud API, Razorpay live and phone push** are demo or log modes until you add the keys.
- **Form C** is a printable sheet and a 24-hour clock. It is not filed on the government portal.
- **Subscriptions** are bookkeeping only: plans, limits, invoices and "mark paid". No online collection.
- The seeded plan prices (Starter 2,999, Standard 4,999, Premium 7,999) are placeholders.
- One app timezone for all hotels.
- iCal suits hotels with a few rooms per room type. It does not carry room counts.
- PDFs (guest invoice, banquet quote and invoice, supplier statement, purchase order) come from a small built-in writer: plain A4 layout, standard fonts, rupee shown as "Rs.". Use the print view if you want the full branded layout.
- Banquet menus are a per-plate rate, not a costed menu. Spa has no packages, memberships or product sales. Supplier payments do not post to Tally or reconcile with a bank statement. Recipe cost uses each item's last purchase cost, not a weighted average.
- Printer hardware is not driven; use the browser print dialog.
