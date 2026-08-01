# Necu Invoicer

A small Laravel application for preparing repeat invoices and creating them through the [Facturează.ro GraphQL API](https://factureaza.ro/documentatie-api).

## Current workflow

1. Register or sign in.
2. Configure the Facturează API key and GraphQL endpoint in `.env`.
3. Add a company using its display name and Facturează client ID.
4. Create that company's invoice template. The stored fields match the Facturează `createInvoice` mutation: currency, series ID, VAT mode, description, unit, quantity, VAT rate, product code, due days, and header/footer notes.
5. Start a new invoice. Template values are prefilled, while the amount is intentionally blank. Every field remains editable.
6. Save the invoice as a local draft or submit it to Facturează.

Facturează credentials are application configuration and are never stored in the database. Companies and all invoice records are isolated by application user.

## Facturează configuration

```dotenv
FACTUREAZA_API_KEY=your-api-key
FACTUREAZA_API_URL=https://sandbox.factureaza.ro/graphql
```

For real invoices, change `FACTUREAZA_API_URL` to `https://factureaza.ro/graphql` and use the production account's API key.

## Annexes and email

An optional annex can already be uploaded and stored privately with the local invoice. The email checkbox is also persisted. Uploading the annex to Facturează and sending the invoice email are intentionally deferred to their next implementation phases; the interface states this explicitly and does not imply that either action was performed.

## Development

```bash
composer install
npm install
php artisan migrate
npm run build
php artisan test
```

The default application timezone is `Europe/Bucharest`; override it with `APP_TIMEZONE` when needed.
