# EU Deforestation v1.0

Profile `eu-deforestation`, for commodities placed on or exported from the EU market under
Regulation (EU) 2023/1115 (EUDR). Generate-only: it issues a due-diligence package
(`EDD-YYYY-NNNNNN`) that the operator submits with their due-diligence statement in the EU
Information System, or files it there directly (see [Filing with TRACES](../submissions/eu-traces.md)).

Enable it with `php artisan profiles:enable {workspace} eu-deforestation`. This adds the
dictionary keys below.

## Rules

| Rule | Passes when | Source |
| --- | --- | --- |
| `commodity.in_scope` | Every commodity on the path is cattle, cocoa, coffee, oil palm, rubber, soya or wood | Art. 1(1), 2(1), Annex I |
| `origin.exists` | Every harvest names a registered origin | Art. 9(1)(d) |
| `plot.geolocation` | Every origin is a plot (not a facility); a point plot has a known area of 4 ha or less; larger plots are polygons | Art. 2(28) |
| `plot.country` | Every plot has `eudr.country_of_production` (ISO alpha-2) | Art. 9(1)(b) |
| `harvest.production_date` | Every harvest has a date after 31 Dec 2020 and no later than the batch | Art. 9(1)(c), 2(13) |
| `plot.deforestation_free` | `eudr.deforestation_free` is true with evidence attached, on every plot | Art. 3(a), 2(13), 9(1)(g), 10 |
| `plot.legal_land_use` | `eudr.legal_land_use` is true with evidence attached, on every plot | Art. 3(b), 2(40)(a) |
| `actor.legality_declaration` | `eudr.legality_declaration` is true with evidence attached, on every producer | Art. 3(b), 2(40), 9(1)(h) |
| `actor.verified` | Every producer is verified | Art. 9(1)(e) |
| `links.balanced` | No quantity flags on the path | Art. 9(1)(a) |

`eudr.plot_area_ha` gives the size of a plot captured as a point. A polygon's area comes from its geometry.

## Package

`GET /documents/{id}/download?format=geojson` returns a GeoJSON FeatureCollection with one
feature per plot. Each feature's properties are `ProducerCountry`, `ProductionPlace` (the origin
code) and `Area` in hectares. The statement data sits under `due_diligence`: HS heading,
quantity, countries, production period and plots. Producers are not named, so the package
discloses no producer identity.

## For a compliance advisor to confirm

The same list is in the published contract under `advisor_review`.

- Plots of exactly 4 ha pass with a point; Art. 2(28) asks for polygons above four hectares.
- The cut-off in Art. 2(13) concerns land. This profile also checks that the production date falls after it, and treats deforestation-free status as plot evidence.
- Whether an attached evidence file is sufficient is not judged.
- Only raw-commodity HS headings are mapped. Derived Annex I products need their own heading.
- The GeoJSON property names follow EU Information System guidance and need checking against the current specification.
- Application dates and simplified obligations have been amended since 2023.
- Risk assessment, mitigation and country benchmarking (Art. 10, 11, 29) are not performed.
