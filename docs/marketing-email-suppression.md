# Marketing email delivery suppression

A transport submission does not prove mailbox delivery or inbox placement. Brevo's event reports provide delivery outcomes; currently the application's capacity-only credential cannot read them. Do not add a broader credential or configure a webhook without approval.

This first DEL-390 slice provides an address-scoped, marketing-only suppression based on **operator-verified** email-provider evidence. A hard bounce is suppressed indefinitely until verified correction/release. Repeated storage quota or other temporary bounces may receive a cooldown with an explicit UTC expiry (recommend 30 days from last observed bounce). Do not treat an initial soft bounce as a permanent failure. Use only confirmed provider events, not open rate or conjecture. No user records or marketing consent are changed. Account mail and owner-directed test email remain unaffected.

Normalize the affected address by trimming whitespace and lowercasing, then calculate its SHA-256 digest locally. These hashes remain pseudonymous recipient information and must not be shared in tickets or logs unnecessarily. The command accepts a hash rather than an email address; the default invocation previews without changing application data.

```sh
php artisan marketing:email-suppression hard-bounce <sha256-address>
php artisan marketing:email-suppression repeated-soft-bounce <sha256-address> --until=2027-01-21
```

After verifying both the event and address, append `--apply` to persist. The exact expiry prevents replay of the same manual event from indefinitely extending a cooldown; a later verified event may extend it. A soft bounce cannot downgrade a permanent suppression. The operator can release a suppression after verifying recovery with `marketing:email-suppression release <sha256-address> --apply`. A changed email address does not inherit suppression from the old one.

New broadcast audiences exclude suppressed addresses. Already-frozen pending deliveries are skipped, not retried later. The 2026 recap preview reports explicit suppression counts; historic submitted, failed, and completed campaigns are untouched. Automated churn and onboarding outreach also check suppression, including before transport submission. An onboarding reminder may expire naturally; a dormant churn sequence is not extended automatically.

Next slice: provider delivery reporting and verified automatic suppression ingestion, source-event matching, reporting freshness, and cadence review. Keep the marketing suppression state separate from recipient consent and transactional account mail; do not infer that a Brevo delivered event means an inbox placement. Never resend a historical campaign for verification.
