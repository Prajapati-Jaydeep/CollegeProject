# Database Architecture

## Central Database

Import `database/cq2_platform.sql` into MySQL. It creates `cq2_platform`.

## Existing Database

The existing `cq2_portal` database is preserved and used by the baseline single-college application.

## Tenant Schema

The provisioning service applies:

1. `database/cq2_database.sql`;
2. every SQL file in `database/migrations/` in filename order;
3. the College Head Admin account.

The service validates required tenant tables and only marks provisioning successful after validation passes.
