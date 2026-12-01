# Facilities release — December 1, 2026

Prepared from production baseline 8310bc2 on codex/facilities-requester-revisions. Deployment is authorized by the user; production verification must be recorded separately after the Cloud deployment completes.

## User-visible changes

- Requesters can revise a reservation through their private email link without signing in. A submitted revision returns the linked booking/date to For Approval and clears its previous approval/calendar commitment. Editing closes 72 hours before the event; revisions are not guaranteed. Rooms remain selectable. Billing, proof files and change history are retained. Admin cards show the revision reason and Previous/Revised comparison. Revision submission notifies the requester and Facilities.
- Payment reminders retain the seven-day advance reminder and add day-one overdue reminders, repeating every seven days at 08:00 Manila time. Reminders pause for pending Finance verification, resume on eligible dates after a correction request, and stop when paid. Requester reminders contain the private proof-upload link.
- Booking Submit opens the room-use terms modal. Scroll to the bottom, acknowledge, then Agree & Submit. Acceptance time and version are recorded per recurring occurrence. Short terms do not trap the checkbox. The admin-only Facilities → Room-use terms editor supports title, subtext, rich-text headings/emphasis/lists, unsaved Preview, immutable publication history and stale-version protection. Published content is sanitized and uses shared display styles. Default title: Terms and Conditions of Room Reservation. The original source wording is retained, including its seven-day submission policy; editing availability remains 72 hours and does not guarantee approval.
- Correction Requested uses one compact expandable card per reservation; the latest correction is shown on expansion and prior submissions remain on the detail page. Finance selects a review decision explicitly. Request correction disables full-payment acknowledgement and requires a note; Confirm payment requires full-payment acknowledgement. Corrections leave billing unpaid.
- Removed displayed timezone labels while retaining Manila calculations. Requester revision submission is green. Phone-sized terms modals wrap content/actions within the viewport.

## Validation

- Complete isolated suite: 347 tests, 2,144 assertions passed. Fake mail, SQLite and no network; this does not establish PostgreSQL concurrency or production email transport.
- Forward migration rehearsal on isolated PostgreSQL database lp_dec1_forward_rehearsal: four migrations succeeded; second run had nothing pending. Counts and hashes preserved for 60 reservations, 8 edits, 23 proof records, 21 submissions, 4 SOA revisions, 2 billing emails and 36 requester links. This is a local copy, not a new production export.
- Browser: requester revision/upload/reload, admin change comparison, approve with note, reject and resulting status; rich-text editor/Preview/save/reload; terms modal scroll/reset; compact correction expansion/history; correction submission without full-payment acknowledgement; overdue magic-link navigation. Terms modal checked at 390×844 after correcting clipping. Real-device Safari and dark variants not certified.
- Five authorized template samples sent to paolo.ylag@life.edu.ph through Gmail, including a dummy SOA. This verifies sample appearance/buttons, not Cloud queue transport. Local browser file attachment was later blocked by extension file-URL access; earlier revision upload succeeded.

## Deployment

Four additive migrations: 2026_12_01_000000 through 000003. Existing reservations are not backfilled with acceptance. No new external package, bucket, role, environment variable or scheduler daemon. Existing database queue and daily scheduler are required; verify their current Cloud state. Restart workers with deployment. Do not replay old billing jobs automatically.

Before merging: verify a current recoverable production backup/restore point and Cloud deployment branch/build/migration settings. Main is push-to-deploy under the documented convention; verify the current console. Keep local test records, credentials, archives and generated guides out of this commit. Recovery should preserve the additive schema/history; prefer the compatible prior application revision, not migrate:rollback. Restore a database only into an isolated target and reconnect LP alone.

## Production verification

Pending: current Cloud sign-in, backup restore-point inspection, merge/deploy observation, migration/queue/scheduler status and post-deploy smoke checks. Do not treat this preparation record as proof of deployment.
