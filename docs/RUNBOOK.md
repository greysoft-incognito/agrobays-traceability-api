# Operations runbook

Day-to-day checks and fixes for a running install. Setup and deploys are in [DEPLOY.md](DEPLOY.md).

## Hourly check

The scheduler runs `php artisan ops:check` every hour. It logs a warning for each problem it finds, exits non-zero, and emails and texts the people listed in the `ops_alert_emails` and `ops_alert_phones` settings (web app Settings → Operations). The same problems are re-sent once a day until they clear; a new problem is sent at once. Run it by hand after any fix.

| Warning | What to do |
| --- | --- |
| `N queued jobs failed` | `php artisan queue:failed` to see them. Fix the cause (usually SMS credentials or the mailer), then `php artisan queue:retry <id>` or `queue:retry all`. |
| `N jobs have waited over 15 minutes` | The worker is down or stuck: `supervisorctl status traceability-worker:*`, then `supervisorctl restart traceability-worker:*`. Field sign-in codes wait in this queue. |
| `<profile> vX is not published` | `php artisan profiles:publish`. `/up` also returns 500 until a profile version is published. |
| `<workspace>: N events flagged in the last 24 hours` | See [Flagged events](#flagged-events). |

## Flagged events

A flagged event was stored but breaks a chain rule, for example more crates moved out of a batch than came in. List them with `GET /api/v1/events?status=flagged` in the workspace. Each event carries its `flags` with a code and message.

| Flag | Usual cause in the egg pilot |
| --- | --- |
| `over_allocated`, `mass_balance_mismatch`, `quantity_mismatch` | A crate count typed wrong at receiving, grading or packing. |
| `unit_mismatch`, `unknown_grade` | The phone sent a unit or grade the commodity doesn't define. Check the data dictionary. |
| `already_dispatched` | A crate was packed or assigned again after dispatch. |
| `fact_rejected` | A fact key or value failed the data dictionary. |
| `orphaned_batch` | A correction removed an output that had already moved on. |

Fix it by posting an `entry.corrected` event that `supersedes` the wrong one. Never edit or delete rows in `events` or `facts`. The database rejects it, and the audit trail depends on it.

## Field phones

- **Sign-in codes don't arrive.** Check `prefered_sms_channel` in the runtime configuration and the provider keys in `.env`, then look for failed jobs.
- **A phone stops syncing.** Field tokens last 30 days. After that the agent signs in again with a phone code, and the queued events sync once they're back in.
- **A phone runs out of crate label codes.** Phones top up their own blocks through `POST /api/v1/label-codes/reserve` when they sync. If a phone has been offline for a long time, connect it and sync before the next packing run.

## Certificates

An issued document never changes. If the lineage behind it was corrected, start a new validation run for the lot and issue a new document; the old number stays verifiable with its original content. Verify links on certificates use `WEB_URL`, so change it only together with a redirect from the old web address.

## Pilot rehearsal

`php artisan pilot:rehearse` plays one week of the egg cycle in the `eggs-agrobays` workspace (5 farms, 6 days, then a dispatch). It checks that every crate traces to a farm and a collection date and meets the active profile, then rolls everything back. Run it:

- before the pilot goes live, and
- after any deploy that changes capture, genealogy or profile rules.

It exits non-zero and prints the first problems if a crate fails. `--keep` leaves the data in place for a demo. Use it only in a staging workspace.

## Backups without managed recovery

When the database has no managed point-in-time recovery, run `scripts/backup.sh` daily from cron as the deploy user:

```cron
30 2 * * * cd /var/www/traceability-api && scripts/backup.sh /var/backups/traceability 14 >> storage/logs/backup.log 2>&1
```

It reads the connection from `.env` and writes a dated folder with a database dump, `storage/app` and the deployed commit. It also removes folders older than the given number of days. Copy the folder off the server. Keep `APP_KEY` with your secrets, not with the backup.

### Restoring

As the Postgres admin, into a new database:

```bash
createdb -O traceability traceability_restore
psql -c 'create extension postgis' traceability_restore
pg_restore --no-owner --no-comments --role=traceability --exit-on-error \
  -d traceability_restore /var/backups/traceability/<stamp>/traceability.dump
```

Then point `DB_DATABASE` at it, unpack `storage-app.tar.gz` into `storage/`, check out the commit in `commit`, and run `php artisan ops:check`. Restore into a scratch database once a quarter to prove the backups work.
