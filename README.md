# PharmaFlow

Ward-to-pharmacy medication ordering and stock management for hospitals.
Information Systems Architecture, Assignment 2 (MVP) · Maria Silaghi

- What it does: [SPEC.md](SPEC.md)
- How it is built: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/DECISIONS.md](docs/DECISIONS.md)
- What is tested: [docs/TRACEABILITY.md](docs/TRACEABILITY.md)
- Live app: https://gnomo.fe.up.pt/~up202603524/pharmaflow/public/

## Run locally (macOS)

```bash
brew install php postgresql@16 composer node
brew services start postgresql@16
createdb pharmaflow && createdb pharmaflow_test
psql -d pharmaflow -f db/schema.sql -f db/seed.sql
cp config.example.php config.local.php          # then edit the DB user/password
php -S localhost:8000 -t public                 # open http://localhost:8000
```

## Tests

```bash
composer install && composer test               # PHPUnit: unit + integration (uses pharmaflow_test)
npm install && npx playwright install chromium webkit   # WebKit = Safari engine (UX review #31)
npx playwright test                             # end-to-end in Chromium + WebKit, app must be running on :8000
```

## Demo accounts (seed data only)

All use the password `PharmaFlow2026!`

| Username     | Role          | Ward              |
|--------------|---------------|-------------------|
| admin.01     | Administrator | –                 |
| pharm.01     | Pharmacist    | –                 |
| nurse.im01   | Nurse         | Internal Medicine |
| nurse.onc01  | Nurse         | Oncology          |
| nurse.ort05  | Nurse (inactive, cannot sign in) | Orthopedics |

## Deploy to the FEUP server

1. Create the tables on the FEUP PostgreSQL: run `db/schema.sql` then `db/seed.sql`.
2. Upload the project (without `vendor/`, `node_modules/`, `tests/`) to `~/public_html/pharmaflow/`.
3. Create `config.local.php` on the server with `env => 'prod'` and the FEUP database credentials.
4. Check that `src/`, `templates/`, `db/` and `config.local.php` return 403 in the browser.
5. A3 (MedAsset): set `api.inbound_keys.medasset` in `config.local.php` to a new key
   (`php -r 'echo bin2hex(random_bytes(24));'`) and give it to Iara privately. Check:
   `curl -H "X-API-Key: <key>" "https://gnomo.fe.up.pt/~up202603524/pharmaflow/public/api/v1/equipment-demand?type=infusion_pump"`
   returns JSON, and the same URL without the header returns `401`.
6. A3 F1/F3: set `medasset.base_url` (`https://gnomo.fe.up.pt/~up202400750/medasset/api/v1`) and `medasset.api_key`
   (the key Iara issued) in `config.local.php`. Locally they point at the stub (see `config.example.php`), which
   `npx playwright test` starts on :8090.

> **Note:** Demo accounts with a shared documented password are live on the FEUP server for grading.
> After grading: reset all passwords or reload without seed users.
