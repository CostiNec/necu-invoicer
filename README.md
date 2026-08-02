# Necu Invoicer

A small Laravel application for preparing repeat invoices and creating them through the [Facturează.ro GraphQL API](https://factureaza.ro/documentatie-api).

## Current workflow

1. Register or sign in.
2. Configure the Facturează API key and GraphQL endpoint in `.env`.
3. Use **Sync from Facturează** to download clients and invoice series. Clients are upserted by their Facturează ID, so existing templates and invoice history remain attached. Companies can still be added manually.
4. Create that company's invoice template. The stored fields match the Facturează `createInvoice` mutation: currency, downloaded series ID, VAT mode, description, unit, quantity, VAT rate, product code, due days, and header/footer notes.
5. Start a new invoice. Template values are prefilled, while the amount is intentionally blank. Every field remains editable.
6. Save the invoice locally, or create it in Facturează explicitly as a draft.
7. Review the Facturează draft, then use **Emit + send to SPV**. This changes the Facturează document state to `open` and requests immediate e-Factura submission to SPV.

Facturează credentials are application configuration and are never stored in the database. Companies and all invoice records are isolated by application user.

## Facturează configuration

```dotenv
FACTUREAZA_API_KEY=your-api-key
FACTUREAZA_API_URL=https://sandbox.factureaza.ro/graphql
FACTUREAZA_EFACTURA_INVOICE_TYPE_CODE=380
FACTUREAZA_EFACTURA_PAYMENT_METHOD=30
FACTUREAZA_EFACTURA_VAT_TYPE=S
FACTUREAZA_EFACTURA_UNIT_CODE=H87
```

For real invoices, change `FACTUREAZA_API_URL` to `https://factureaza.ro/graphql` and use the production account's API key.

The e-Factura values are Peppol/UBL codes. The defaults mean commercial invoice (`380`), credit transfer (`30`), standard VAT (`S`), and unit/piece (`H87`). Change the unit code when the invoice template uses another unit type.

The Facturează production account must also have its e-Factura/SPV integration activated. SPV processing is asynchronous: the emit action confirms that Facturează accepted the immediate submission request, not that ANAF has already completed validation.

## Annex signing

Annexes can be signed directly with the DigiSign/SafeNet USB token connected to the Mac running the application. The **Sign with certificate** action asks for the token PIN, creates an embedded PAdES signature locally, verifies the resulting PDF, and stores the signed copy privately. The signed annex includes a visible signature field at the bottom-left of its final page; clicking that field in Adobe Acrobat/Reader opens the certificate and signature-validation details. The PIN is passed to the local signing process through standard input and is not persisted.

Install the local signing dependency once:

```bash
/opt/homebrew/bin/python3.11 -m venv .venv
.venv/bin/pip install -r requirements-signing.txt
```

The default SafeNet PKCS#11 module is `/usr/local/lib/libeTPkcs11.dylib`. Override `ANNEX_PKCS11_MODULE` when the middleware is installed elsewhere. Optional token and certificate labels can be configured through `ANNEX_PKCS11_TOKEN_LABEL` and `ANNEX_PKCS11_CERTIFICATE_LABEL`; when they are empty, the application discovers the connected token and signing certificate automatically.

Keep the Laravel development server bound to `127.0.0.1` because the signing endpoint is designed for this local-only application.

## Email

The email checkbox is persisted. Sending the invoice email is intentionally deferred to a later implementation phase.

## Development

```bash
composer install
npm install
php artisan migrate
npm run build
php artisan test
```

The default application timezone is `Europe/Bucharest`; override it with `APP_TIMEZONE` when needed.
