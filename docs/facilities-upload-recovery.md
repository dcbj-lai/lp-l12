# Upload buffer recovery

## Incident and current verification

On December 2, 2026, Nginx rejected a valid 652,467-byte PNG before Laravel
received it. Production logs reported a missing `/tmp/nginx-client-body`
directory and HTTP 500 on the Livewire upload endpoint. Restoring the directory
as `www-data` with mode `0700` restored uploads. Why it was removed remains
undetermined; this is an application-side recovery safeguard, not a platform fix.

On December 4, the same PNG was accepted through production's public booking
form without submitting a reservation. The directory was present and owned by
`www-data` with mode `0700`.

## Safeguard

On production Linux, application boot checks the fixed Nginx upload buffer
directory. If missing, it creates it with mode `0700`. Existing directories,
permissions and uploads are retained. Files and symlinks are not replaced.
An unavailable directory produces a warning rather than preventing unrelated
pages from loading.

Page requests and application health checks trigger the check; no scheduler,
database migration, upload limit change or new storage bucket is needed. This
does not repair an upload already rejected before PHP starts. A normal page
request/health check must run before retrying that upload.

Do not rely on a `mkdir` deploy command: Laravel Cloud documents that filesystem
changes made by deploy commands do not persist to application instances:
https://laravel.com/cloud/docs/environments#deploy-commands

## Verification and release

- Production browser: exact reported PNG accepted; no booking submitted.
- Unit regressions: 3 tests, 10 assertions passed (recreation after removal,
  existing upload/permission retention, refusal to replace file or symlink).
- PHP provider syntax and Git whitespace checks passed.
- Source safeguard is local and not deployed as of this verification.

Deploy only the guard, provider integration, tests and this note if releasing
separately from the pending email layout work. After deployment, confirm `/up`
and the booking form load, then upload the reported PNG without submitting a
booking. Do not delete production's buffer directory to simulate the incident.
If the warning recurs or Nginx reports other temporary paths missing, collect
the logs for Laravel Cloud support; do not broaden directory permissions.
