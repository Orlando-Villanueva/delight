# Annual Recap Roll-Forward

The 2025 archive uses its original Blade views under `resources/views/annual-recap/2025`.
The 2026 recap uses the authenticated Inertia reader with `AnnualRecap.vue` and a
separate 1080 × 1920 export component. `AnnualRecapService::VUE_RECAP_YEAR` identifies
the Vue recap year for discovery, localization, and event capture.

When adding a recap year:

1. Decide how the previous year will remain accessible before changing year selection.
2. Review the account-local reading window, repeat book completion rules, and compatibility
   with existing snapshots. The live recap only includes activity through the reader’s current day.
3. Verify Dashboard discovery from December 1 through January 7. Early January points to
   the previous year. The 2026 card requires activity in the recap year.
4. Check the recap and actual PNG in English and French with empty, sparse, and substantial activity.
   Verify the phone share sheet and the image-save fallback. The public link carries a campaign tag
   without reader information.

## Aggregate events

`AnnualRecapMetric::totalsForYear()` returns counts keyed by observed event.
Opens count client page mounts, including revisits. Share taps count preview opens.
Native handoffs count successful Web Share API resolutions. Save initiations count
activation of the download link. Read today counts action clicks. Each interaction
makes one best-effort request without an automatic retry. Tagged landing requests
are counted separately and can include link previews. These are event totals.
An unobserved event is absent from the returned map.

The recap launches event capture independently of the Admin Analytics report.
