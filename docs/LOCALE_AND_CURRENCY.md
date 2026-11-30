# Dynamic languages and currencies

## Admin

Super Admin manages languages and currencies at `/admin/locales-currencies`. Language and currency records are stored in MySQL and can be enabled/disabled. A single default language and currency can be selected through the admin interface.

## Language behavior

The locale middleware reads the active locale from the session and falls back to the configured default. The public locale switch accepts only active locale records. Product and category translation tables remain separate, so adding a language does not fabricate translations. Missing translated content must fall back to the source-language content.

## Currency behavior

Product prices remain stored per explicit ISO currency code. Currency records control availability, symbols and decimal precision. A manually entered reference rate is marked as manual with its update timestamp. The application must not describe it as a live rate or silently convert a seller's price. Live rates require a real, configured exchange-rate provider and a recorded source/time.

## Shared hosting

The feature uses standard Laravel web requests and MySQL. It requires no queue worker, Redis, Node.js or external daemon. Apply the migration after taking a database backup.

## Financial correctness

Do not use floating-point arithmetic for payment settlement. Use decimal database columns and a decimal arithmetic library/BCMath where supported. Preserve the original transaction currency and amount. FX conversion, if introduced, must store source amount, target amount, rate, source, timestamp and rounding policy.
