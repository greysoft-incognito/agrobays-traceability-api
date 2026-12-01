# US Food Safety v1.0

Profile `us-food-safety`, for foods on the FDA Food Traceability List under the Food Traceability
Rule, 21 CFR Part 1 Subpart S (FSMA section 204). It issues traceability records
(`FTR-YYYY-NNNNNN`) for one lot. The client keeps them and produces them to FDA within 24 hours
of a request. Nothing is submitted proactively.

Enable it with `php artisan profiles:enable {workspace} us-food-safety`. This adds the
location-description keys `fsma.location_address`, `fsma.location_phone` (sites and origins) and
`fsma.business_name` (sites).

## Tracking events

| CTE | Event | Location |
| --- | --- | --- |
| Harvesting | `harvest.collected` | The farm: producer name, address or plot coordinates, phone |
| Receiving | `lot.received` | The event's site |
| Initial packing | `lot.graded`, which assigns the traceability lot code (TLC), the graded lot code | The event's site, which is the TLC source |
| Shipping | `dispatch.sent` | The event's site; the recipient comes from `destination` |

Packing graded goods into crates keeps the graded lot's TLC.

## Rules

| Rule | Passes when | Source |
| --- | --- | --- |
| `food.on_traceability_list` | The commodity matches a Food Traceability List entry | 21 CFR 1.1300 |
| `origin.exists` | Every harvest names a registered origin | 21 CFR 1.1325(a) |
| `tlc.assigned` | The batch traces to exactly one graded lot, graded at a site with a full location description | 21 CFR 1.1320, 1.1310 |
| `kde.harvesting` | Each harvest has a date, quantity, a farm with an address or coordinates and a phone, and a recipient | 21 CFR 1.1325(a) |
| `kde.receiving` | Each receipt has a date, quantity, location and previous source | 21 CFR 1.1330(a), 1.1345 |
| `kde.initial_packing` | The packing record is complete | 21 CFR 1.1330 |
| `kde.shipping` | Each dispatch has a ship-from location, recipient and TLC. Lots not yet shipped pass. | 21 CFR 1.1340 |
| `links.balanced` | No quantity flags on the path | 21 CFR 1.1340, 1.1345 |

## Package

`GET /documents/{id}/download?format=csv` returns the electronic sortable spreadsheet: one row per
tracking event, sorted by date, with the columns listed under `package.columns` in the document.

## For a compliance advisor to confirm

The same list is in the published contract under `advisor_review`.

- The compliance date is 20 July 2028, after FDA's extension.
- Grading is treated as initial packing. Crating is not treated as a transformation.
- A farm without a street address is located by its coordinates.
- The traceability record is cited as the reference document.
- The records name producers, as the rule requires. Buyers in the workspace can read documents.
- Exemptions, cooling and the traceability plan (21 CFR 1.1305, 1.1315) are not assessed.
