# Release checklist

## Before deployment

* Rotate any real database, mail or ClickToPay credentials previously committed in `.env.test`. Verify the replacement credentials before disabling the old ones. If an application key was shared with a deployed environment, plan a key rotation and recovery of encrypted data before changing it.
* Review the two previously tracked Edge profiles for session exposure. Revoke affected sessions. Coordinate history cleanup with repository maintainers and anyone with a clone. Removing files from the next commit leaves earlier commits intact.
* Use PHP 8.2 or 8.3 and Node 22.12+ or 24. Configure production secrets separately from the example file. Keep the application key consistent across web and queue workers.
* Back up the database. Check pending migrations and outstanding ClickToPay orders before the release. The new payment columns must exist before checkout traffic resumes.

## Release

1. Install locked dependencies with `composer install --no-dev --optimize-autoloader` and `npm ci`. Run `npm run build`.
2. During a coordinated deployment run `php artisan migrate --force`, `php artisan config:cache` and `php artisan route:cache`. Restart the queue workers and signaling process.
3. Verify sign-in, patient booking, dashboard charts, country and city selection, video calls and an admin manual payment in staging.
4. Test web and mobile checkout with the provider sandbox. Check successful payment, decline, interrupted redirects and a repeated callback. Confirm the provider response includes the order number, amount in minor units and numeric currency.

## Pending payments

If registration times out or an existing order lacks a usable checkout URL, reconcile the merchant order number and gateway transaction ID with ClickToPay before allowing another attempt. Verify the actual settlement, amount, currency and appointment. A missing redirect alone does not establish a decline. Escalate uncertain settlements to the payment administrator.

For rollback, preserve payment records and the new columns until every outstanding order is reconciled. Avoid triggering new checkouts from an older release while pending orders exist.
