# Weekly Analytics Snapshots

This endpoint provides machine-readable weekly analytics snapshots for Codex automation and downstream analysis.

## Environment Setup

Set snapshot auth token in `.env`:

```bash
ANALYTICS_EXPORT_TOKEN=
```

- `ANALYTICS_EXPORT_TOKEN` is required and used for Bearer auth.

Generate a secure token:

```bash
php -r "echo bin2hex(random_bytes(32));"
```

## Endpoint

- Method: `GET`
- URL: `/admin/analytics/snapshot`
- Auth:
  - Admin session auth, or
  - `Authorization: Bearer <token>`
- Rate limit: `60` requests per minute

## Behavior

- Token-authenticated callers read the live endpoint snapshot response.
- Token-authenticated callers cannot request `fresh=1`.
- Admin-session callers keep live compute behavior, including `fresh=1`.
- Snapshot identity is canonicalized as `snapshot_id = audit_week.iso_week@metrics.generated_at`.
- Week metadata (`audit_week.iso_week`, `week_start`, `week_end`) is derived from the `metrics.generated_at` timestamp reference for cache-consistent identity across ISO-week rollover.
- Successful token responses include `X-Analytics-Snapshot-Id`, and it mirrors JSON `snapshot_id` exactly.

## Response Shape

```json
{
  "schema_version": "admin_analytics_weekly_v1",
  "snapshot_id": "2026-W08@2026-02-21T09:00:00-05:00",
  "snapshot_generated_at": "2026-02-21T09:00:00-05:00",
  "audit_week": {
    "timezone": "America/New_York",
    "iso_week": "2026-W08",
    "week_start": "2026-02-16",
    "week_end": "2026-02-22"
  },
  "metrics": {
    "generated_at": "2026-02-21T09:00:00-05:00",
    "onboarding": {},
    "activation": {},
    "churn_recovery": {},
    "current_stats": {},
    "weekly_activity_rate": 0,
    "insights": []
  }
}
```

## Error Responses

`422` when token caller passes `fresh=1`:

```json
{
  "error": {
    "code": "fresh_not_allowed_for_token",
    "message": "Query parameter fresh=1 is not allowed for token-authenticated callers."
  }
}
```

## QA Commands

Successful token fetch:

```bash
curl -sS \
  -H "Authorization: Bearer $ANALYTICS_EXPORT_TOKEN" \
  "http://delight.test/admin/analytics/snapshot" -D - | sed -n '1,20p'
```

Forbidden without auth:

```bash
curl -i "http://delight.test/admin/analytics/snapshot"
curl -i -H "Authorization: Bearer wrong" "http://delight.test/admin/analytics/snapshot"
```

Token caller `fresh=1` rejected:

```bash
curl -sS \
  -H "Authorization: Bearer $ANALYTICS_EXPORT_TOKEN" \
  "http://delight.test/admin/analytics/snapshot?fresh=1" | jq .
```

## Local Codex Automation Storage Convention

Store local analysis artifacts at:

`/Users/orlando/Projects/Agents/sentinel/knowledge/delight-weekly-audits/{YYYY}/{YYYY}-W{ww}.json`

## Agent report via Laravel Cloud

For interactive analysis or a scheduled agent review, use the official Laravel Cloud
run-command tool against the intended Delight environment:

```bash
php artisan analytics:report --no-interaction --no-ansi
```

The output is one JSON document with schema version `delight_analytics_report_v1`.
It is freshly calculated using the same aggregate services as the admin dashboard.
The report itself does not modify application data or the dashboard cache.
Configured diagnostic instrumentation, such as Telescope when enabled, may
record command and query entries separately. If strictly write-free execution
is required, verify the target environment's `TELESCOPE_ENABLED` and other
diagnostic settings first; the report does not change these settings.
It does not require a separate export token or user login, but the caller must
already be authorized to run commands in the selected Laravel Cloud environment.
It does not expose user-level records or change the snapshot endpoint contract.

- `weekly_readers`: two adjacent seven-calendar-date windows, new/returning/total
  distinct readers and the target of 20. The current window includes today, which
  may be incomplete; compare with care. It is not a login count.
- `week_two_retention`: the complete 28-day first-reading cohort, with the
  eligible and retained counts and a percentage (null for an empty cohort).
  Prior values are reconstructed from current reading dates, not historical
  snapshots; backdated and deleted readings can change them.
- `signups`: existing accounts with signup dates, plus count changes in the
  two adjacent windows, both derived from the same cumulative signup series. Add
  `--history` to include the full daily cumulative signup series.
- `dashboard_snapshot`: onboarding, activation, current stats, provisional churn
  recovery, and insights. Its legacy active-reader cutoff is not equivalent to
  the date-bounded growth metrics. Empty denominators produce null for rates, means, and experiment lift rather than a misleading zero.
- `annual_recap`: aggregate recorded events for the configured recap year,
  including zero counts for events not yet observed.

Generation timestamp, reporting time zone, explicit date boundaries, and
metric caveats are included. A calculation failure returns a sanitized JSON
error with a nonzero exit code; do not interpret it as zero activity.

Use synthetic data for local or preview verification. Do not use the
production environment for migrations, seeding, or execution of arbitrary
queries. Verify against production only after deployment has been approved.
