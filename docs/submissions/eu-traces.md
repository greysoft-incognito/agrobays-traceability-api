# Filing with the EU Information System (TRACES)

Pathway `eu-traces` files an issued EU Deforestation package (`EDD-`) as a due-diligence
statement (DDS) through the EUDR DDS web service, version 4. Each workspace files under its own
TRACES operator account. No credentials ship with the platform.

## 1. Get the workspace's credentials

The operator (the workspace's company) does this once per environment:

1. Register the company in TRACES as an EUDR operator or trader with an EU Login account.
   Use the acceptance site (`acceptance.eudr.webcloud.ec.europa.eu`) first; it is a separate
   registration from production.
2. In the TRACES user profile, open **Web Services Access** and request access. Once granted,
   the profile shows the **authentication key**.
3. Note the EU Login **username** and the **web service client id** shown there. Acceptance
   normally uses `eudr-test` and production `eudr-repository`; those are used when no client id
   is saved.

## 2. Save them in the workspace

A client admin saves them:

```http
PUT /api/v1/submission-credentials/eu-traces
{"environment": "acceptance", "username": "...", "authentication_key": "...", "client_id": "eudr-test"}
```

Secrets are stored encrypted with `APP_KEY` and never returned. `GET /api/v1/submission-credentials`
shows whether each pathway is configured and in which environment. Saving again replaces them,
which is also how a workspace moves from acceptance to production.

## 3. File a document

Operators and client admins file from a document:

```http
POST /api/v1/documents/{document}/submissions
{"activity_type": "EXPORT", "border_cross_country": "NL"}
```

| Input | Needed |
| --- | --- |
| `activity_type` | `IMPORT`, `EXPORT` or `DOMESTIC` |
| `country_of_activity` | EU member state of the activity (ISO alpha-2) |
| `border_cross_country` | Entry country for an import, exit country for an export |
| `description_of_goods` | Optional; defaults to the commodity name |
| `net_weight_kg` | Only when the batch is not counted in kg or tonnes |
| `geolocation_confidential` | Optional; leaves plot geometry out of the statement |
| `comment` | Optional |

The statement uses the document number as its internal reference, the package's HS heading and
quantity, and one producer entry per country of production with that country's plots as GeoJSON.
Producer names are not sent.

The queue sends the filing, so a worker must be running. The reply moves it to `submitted` with
the DDS identifier, or to `failed` with TRACES's reason. A failed filing is never resent on its
own: fix the cause and call `POST /api/v1/submissions/{id}/retry`.

## 4. Reference numbers

TRACES issues the reference and verification numbers after it has processed the statement.
`submissions:check` runs hourly and asks about filings submitted more than an hour ago;
`POST /api/v1/submissions/{id}/check` asks straight away. A filing ends as `available`,
`rejected` or `withdrawn`.

## Before going live

Test the whole flow against acceptance first. These were built from the published
specification and have not yet been exercised against TRACES:

- The password digest: `Base64(SHA-1(nonce + created + authentication key))`.
- The default client ids and the `WebServiceClientId` header.
- The status names mapped to `available`, `rejected` and `withdrawn`.

If a filing fails on the network after TRACES received it, look the document number up in
TRACES before retrying, or the statement is filed twice.

## Settings

| Variable | Use |
| --- | --- |
| `TRACES_ACCEPTANCE_URL` | Overrides the acceptance DDS endpoint |
| `TRACES_PRODUCTION_URL` | Overrides the production DDS endpoint |

Both default to the endpoints in `App\Profiles\EuDeforestation\Traces\TracesClient`.
