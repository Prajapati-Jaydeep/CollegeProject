# CQ2 Multi-Tenant Architecture

## Databases

- `cq2_platform`: platform users, college registrations, tenant registry, domains, and audit logs.
- `cq2_college_0001`, `cq2_college_0002`, ...: independent operational tenant databases.

## Tenant Resolution

A tenant is resolved only from:

1. an authenticated session `college_id`;
2. the central tenant registry;
3. an ACTIVE/APPROVED college status;
4. a SUCCESSFUL provisioning status.

Ordinary request parameters cannot select a tenant database.

## Provisioning

Approval creates a database named `cq2_college_<tenant-id>`, applies the existing tenant schema, applies migrations, validates required tables, creates the proposed Head Admin, and activates the college only after all checks pass.

If provisioning fails, the registry stores `FAILED`, the college remains inactive, and the operation can be retried safely.
