# College Registration Guide

## Register

Open `http://localhost/CQ2/college-registration.php` and submit:

- institution information;
- branding and logo;
- proposed College Head Admin details.

The system creates a pending college registration and a unique reference number.

## Review

Log in as the Platform Super Admin through `platform/login.php`. Review registrations in the Platform Dashboard.

Approval starts tenant provisioning and activation. Rejection requires a reason.

## Local Setup

1. Start Apache and MySQL in XAMPP.
2. Import `database/cq2_platform.sql`.
3. If the platform database already exists, also import `database/migrations/2026_12_03_add_tenant_admin_accounts.sql`.
4. Set `CQ2_PLATFORM_SETUP_KEY` to a one-time random environment value.
5. Open `platform/setup.php?key=<the-same-value>`.
6. Create the first Platform Super Admin.
7. Remove or rotate `CQ2_PLATFORM_SETUP_KEY` after setup.
8. The setup route permanently rejects access after a Super Admin exists.

The tenant Admin email index is used to route College Head-created Admin accounts to
the correct tenant database at sign-in. New accounts are indexed automatically.
Existing Admin accounts must have a matching `(email, college_id)` row in
`cq2_platform.tenant_admin_accounts`; do not store passwords in this index.

## Approving a submitted registration

The preferred method is the Platform Super Admin dashboard:

1. Log in at `platform/login.php`.
2. Open `platform/dashboard.php`.
3. Find the registration reference.
4. Select **Approve**.

Approval provisions the tenant database and creates the Head Admin account.

For local CLI approval, run:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\CQ2\dev\approve-college.php CQ2-EE5293440A
```

The SQL-only phpMyAdmin equivalent records approval, but **does not create the tenant database or Head Admin account**:

```sql
UPDATE cq2_platform.colleges
SET registration_status = 'APPROVED',
    activation_status = 'ACTIVE',
    approved_at = CURRENT_TIMESTAMP
WHERE registration_reference = 'CQ2-EE5293440A';
```

Use the Platform dashboard or approval CLI to perform complete provisioning.
