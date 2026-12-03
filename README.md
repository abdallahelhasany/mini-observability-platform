# Mini Observability Platform

A small, self-hosted observability service built with Laravel 13 and PHP 8.3. Applications send it **errors** and **request metrics**; it groups the errors into issues, computes request rate, p50, p95 and error rate per endpoint, and raises **alerts** with a recovery notice. A demo client page exercises the whole loop against the real ingest API.

Built by Abdallah Elhasany | عبدالله الحسني.

## What it does

**Errors**
- `POST /api/v1/errors` takes the exception class, message, stack trace, endpoint, release and a user reference.
- Identical errors are grouped by a fingerprint: `sha256(exception class | normalised message | top in-app frame)`.
  - The message is normalised: numbers, uuids, emails, hex ids and quoted values become placeholders, so "Charge for order 4821 timed out" and "... order 77 ..." are one bug.
  - The top frame is the first frame outside `vendor/` and `node_modules/`, identified by file and function only. Line numbers and release directories are ignored, so a deploy that shifts lines does not split an issue.
  - The trace parser reads PHP, Node/JS, Python and Java traces.
- One issue row per bug holds the occurrence count, first and last seen, first and last release, and the latest message and stack trace. The timeline and per-release counts come from per-minute buckets. Only the 25 most recent occurrences are kept as samples (user, endpoint, release), so a bug reported a million times is one row plus a bounded amount of detail.
- Issue states: `open`, `resolved`, `ignored`. A **resolved** issue that occurs again **reopens** (and counts `reopened_count`). An **ignored** issue stays ignored while it keeps counting.

**Metrics**
- `POST /api/v1/metrics` takes up to 1000 samples per call: `endpoint`, `status`, `duration_ms`, optional `recorded_at`.
- The dashboard shows request rate, p50, p95, average and error rate overall and per endpoint, with trend charts, for 1h, 6h, 24h, 7d or 30d. Each endpoint has its own trend page.
- Error rate is the share of responses with status 500 or above. 4xx responses are client errors and are not counted.
- Percentiles use the **nearest-rank** method (for 1..100, p50 = 50 and p95 = 95).

**Alerts**
- Three rule types: error rate above N %, p95 latency above N ms (both optionally per endpoint, with a minimum request count so a quiet window cannot trip them), and an issue occurring more than N times in a window.
- A rule moves ok -> firing when breached and firing -> ok when it clears. Only those transitions create events, so an ongoing breach does not re-fire on every ingest. A "fired" event carries the observed value, the threshold and a message with the numbers. A "recovered" event follows once.
- As a second guard there is a unique key on (rule, subject, kind, window), so a rule flapping inside one window stays quiet.
- Rules are evaluated after every ingest call and by `php artisan observe:evaluate-alerts`, which is scheduled every minute so recoveries are noticed even when no traffic arrives. Events are shown in the UI and logged. Set `OBSERVE_ALERT_WEBHOOK_URL` to also POST each event as JSON.

## Architecture

| Concern | Class |
|---|---|
| Fingerprint, message normaliser, trace parser | `App\Services\Errors\{Fingerprinter, MessageNormalizer, StackTraceParser}` |
| Percentile and summary maths (pure) | `App\Services\Metrics\{Percentile, SampleSummarizer}` |
| Range aggregation and trends | `App\Services\Metrics\MetricsAggregator` |
| Alert evaluation and notifications | `App\Services\Alerts\{AlertEvaluator, AlertNotifier}` |
| Ingest and state changes (transactions) | `App\Actions\{IngestError, IngestMetrics, ChangeIssueStatus, CreateProject}` |
| Validation | `App\Http\Requests\*` |
| Authorisation | `App\Policies\{ProjectPolicy, IssuePolicy, AlertRulePolicy}` |

All of these run without HTTP and are tested directly.

Access: the ingest API uses a per-project token (`Authorization: Bearer <token>` or `X-Observe-Token`). The token is looked up by its SHA-256 hash and stored encrypted so admins can see it again. The dashboard needs a login. **Viewers** can read everything; **admins** can also resolve or ignore issues, manage alert rules and projects, rotate tokens and use the demo client.

Storage uses plain columns and indexes only, so the same migrations run on sqlite (demo) and MySQL. Percentiles are computed in PHP, not in SQL, for the same reason.

## Run it

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # prints demo logins and the ingest token
php artisan serve
php artisan schedule:work       # in a second terminal, runs the alert sweep and pruning
```

The seeder creates `admin@example.test` and `viewer@example.test`. Their password is taken from `OBSERVE_DEMO_PASSWORD`, or generated and printed when that is empty. It also creates the project "Shop API" with 24 hours of traffic, four issues over two releases, three alert rules, and an incident that fires and recovers.

Send data yourself:

```bash
curl -X POST http://127.0.0.1:8000/api/v1/errors \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"exception_class":"RuntimeException","message":"Order 91 failed","stack_trace":"#0 /srv/app/app/Pay.php(10): App\\Pay->run()","endpoint":"POST /pay","release":"v1.0.0","user_ref":"user-7"}'

curl -X POST http://127.0.0.1:8000/api/v1/metrics \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"metrics":[{"endpoint":"GET /api/products","status":200,"duration_ms":42}]}'
```

Or open **Demo client** as an admin. It times real requests against the app, runs failing application code, and reports both to the ingest API with the project token.

## Tests

```bash
php artisan test
```

Covered: fingerprint grouping (same error, changing ids, different class, different frame, line-number and release-path changes, vendor frames, four trace formats), nearest-rank percentiles on known sets, error-rate maths, range aggregation excluding outside data, a resolved issue reopening, ignored staying ignored, alerts firing once per breach and once per window, recovery firing once, token and payload validation, authorisation, login throttling, the demo client, retention and the scheduled sweep.

## Honest limits

- Metrics are stored as one row per request sample and aggregated on read. That is simple and exact, and fine for demo and small-service volumes. For high volume you would pre-aggregate into histogram buckets, which would trade exact percentiles for scale.
- Alert evaluation is a trailing window re-computed on each evaluation, not a streaming engine. Alerts need the scheduler running to notice a recovery when traffic stops.
- A rule with too few requests (`min_requests`) counts as not breached, so a firing rule can recover simply because traffic stopped.
- Source maps, release health, performance tracing and email or Slack delivery are out of scope. The webhook is the delivery hook.
- Every signed-in user sees every project. There are no per-project memberships.
- Times are stored and shown in UTC.
