# Annual Recap Roll-Forward

The 2025 archive uses its original Blade views under `resources/views/annual-recap/2025`.
The 2026 recap uses the authenticated Inertia reader with `AnnualRecap.vue` and a
separate 1080 × 1350 (4:5) feed-friendly export component. `AnnualRecapService::VUE_RECAP_YEAR` identifies
the Vue recap year for discovery, localization, and event capture.

When adding a recap year:

1. Decide how the previous year will remain accessible before changing year selection.
2. Review the account-local reading window, repeat book completion rules, and compatibility
   with existing snapshots. The live recap only includes activity through the reader’s current day.
3. Verify Dashboard discovery from December 21 through January 7. Early January points to
   the previous year. The 2026 card requires activity in the recap year. Dismissal
   hides the invitation for the season. Opening the finished recap hides the January
   invitation. Before December 21, the profile opens the 2025 archive. December
   previews unlock share and save on January 1.
4. Check the recap and actual PNG in English and French with empty, sparse, and substantial activity.
   Verify the phone share sheet and the image-save fallback. The public link carries a campaign tag
   without reader information.

For a phone check on a local or approved staging installation, set
`RECAP_TEST_DATE=2027-01-01` in that environment and refresh its configuration.
Only this recap uses the override. It is ignored in production, and override
visits bypass the cache and do not save snapshots or mark the final recap seen.
Remove the setting and refresh configuration after testing.

## Aggregate events

`AnnualRecapMetric::totalsForYear()` returns counts keyed by observed event.
Opens count client page mounts, including revisits. Share taps count preview opens.
Native handoffs count successful Web Share API resolutions. Save initiations count
activation of the download link. Read today counts action clicks. Each interaction
makes one best-effort request without an automatic retry. Tagged landing requests
are counted separately and can include link previews. These are event totals.
An unobserved event is absent from the returned map.

The recap launches event capture independently of the Admin Analytics report.

## Bible completion for 2027 (DEL-407)

Reuse the 2026 page, share card and `AnnualRecapService::bibleCompletion` from DEL-408.
Pass only the account’s 2027 dated logs through the local cutoff. Start every chapter
at zero, including extended Esther and Daniel when the larger canon is enabled.
The reading log has a unique key per account, book, chapter and date. A reread on
another day counts again. Exclude undated external totals and all earlier years,
even when a book completion uses earlier activity.

Each full pass adds 100%. For the next pass, add the percentage of chapters read
more often than the least-read chapter. Round that fraction to one decimal place
and cap it at 99.9%. Verify that skipping Jonah cannot be offset by rereads, and
that a full pass plus 40% displays as 140%.

Keep 2026 routing and on-visit enrichment available when changing the discovery
year. Existing snapshots retain their generation time and every saved field.
Only a missing `bible_completion` is filled, with visits and invalidation serialized
on the same account. Check the 2025 archive, 2026 saved results, fresh 2027
previews, January 2028 share/save unlock and year-specific events separately.
