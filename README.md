# Maho Debug Bar

Development debug bar for Maho Commerce. Records one profile per request, shows a
theme-independent toolbar on HTML responses and exposes the same profiles to coding agents
over CLI and a read-only MCP stdio server.

Install it in the project `require-dev`. It is intended to be absent from production
installs (`composer install --no-dev`).

## Features

- Request profile per request: UUID, `X-Maho-Debugbar-Profile` response header, private JSON
  storage under `var/debugbar/profiles`, bounded capture and retention (20 profiles and 60
  minutes by default).
- Modern glass toolbar injected into full HTML responses (storefront and admin) through a
  Shadow DOM. The compact launcher is draggable to the four corners, persists its position,
  shows status, duration, peak memory, query, cache and error metrics, and hides while the
  inspector is open.
- Inspector workspace with sidebar navigation, per-section counts, loading/error/empty states,
  request switcher across recent profiles, command palette (Ctrl/Cmd+Shift+P), light/dark theme,
  copy buttons, SQL highlighting and findings that jump to their related inspector. The panel
  is a wider centered floating modal (max width `1400px`, height `min(86vh, 860px)`, rounded
  corners, dimmed blurred backdrop) and full screen on narrow screens. Cards and tables wrap
  long values without horizontal overflow. The toolbar uses Maho lime `#d7df22` as its primary
  color with dark text for contrast and does not depend on theme layout blocks or Tailwind.
  Inspectors with no captured data are hidden from the sidebar and command palette, matching
  the populated-inspectors pattern of The New Debug Bar.
- Persistent request history: captured profiles are stored under `var/debugbar/profiles`
  with bounded retention and listed in History across reloads and navigations. Normal page
  loads keep the inspector closed; the topbar Reload page button writes a one-shot
  sessionStorage marker so the reloaded page reopens the workspace on the same section and
  active subtab.
- History inspector: retained request list with method/path/findings filters, one-click open
  of another profile, a **Persistent history** switch and a confirmed Clear history button
  that deletes all retained profile files through the signed `clear-history` tool action;
  automatic retention and the `debugbar:prune` CLI remain as fallback. Persistent history is
  on by default: when disabled, each capture clears older files and keeps only the latest
  request profile on disk; the switch writes `dev/debugbar/persistent_history` through a
  signed action (or set it in configuration).
- Events inspector: executed observers with call counts and durations from Profiler timers,
  mapped to configured events and areas; also shows configured event/observer totals. Full
  dispatch order still needs a core hook.
- Query preview: explicit read-only SELECT/WITH action returning up to 100 rows in a table with
  truncation flag, duration and note (not stored in the profile or MCP), using the same rules
  as EXPLAIN (full bindings, complete values, single read query).
- Platform inspector: PHP version/SAPI/limits/extensions, Maho version with build commit (`Maho\Build\Info`), developer mode, cache backend, template hints state, active module list, explicit signed developer tools and a Health tab running `health-check` checks (summary cards + check/status/details table). Also mirrors useful Maho MCP data directly: Stores hierarchy (websites -> groups -> store views), class Rewrites with original/rewritten classes and conflict flags, and Cron jobs from merged XML plus compiled attributes with schedules, modules, callbacks and source.
  Maho build commit is also shown in the sidebar footer and Overview runtime.
- Events inspector: observers with a dedicated Area column (`global`, `frontend`, `adminhtml`, ...) and area filter with counts (e.g. frontend 20 / global 33).
  flush cache and enable/disable template hints for frontend and admin (signed per-profile
  HMAC token, allowed IP and developer mode only).
- Models inspector: loaded models aggregated by class with resource, load, save and delete
  counts; collections grouped by class, type (`db`/`eav`), SQL shape, query type (`select`,
  `select+join`, `select+aggregate`, `unknown`), main table, loads, rows total/max,
  total/max duration and application call site. Collections can be filtered by backend type,
  query type and minimum total duration, and sorted by loads, total/max ms, rows or class.
  Incomplete collections are loads seen without a matching after-load event; EAV collections
  are reported this way because the core only dispatches `eav_collection_abstract_load_before`,
  so their query, rows and duration are unavailable.
- Layout inspector: handle list, update files, merged runtime layout update XML, nested block
  tree with class/template/render time and collapsible flat block table.
- Email inspector: metadata, template variables, headers and bounded rendered body (up to
  `max_body_bytes`) with sandboxed rendered HTML preview.
- Route inspector and launcher chip: recognized controller class and action method (`Controller::actionAction`),
  route name, full action name, module and controller module, controller/action names, original
  canonical path and rewritten internal path, request/response headers, separate query and POST
  parameters, status, timing, memory and store/design context. Credentials, cookies and
  authorization headers are captured as received.
- Optional **Hide core** switch, persisted per browser and enabled by default for fresh
  profiles: filters records originating from Maho
  core paths/classes in Queries, Events, Models/Collections, Cache Operations and Layout
  (Rendering tree promotes non-core descendants of hidden core ancestors, and the Blocks table).
  Core origin comes from callsite frames, class reflection paths and core template paths.
- Findings are high-signal only, evaluated at profile build from captured timers and events:
  N+1 candidates (5+ runs with varied value sets, counting bound parameters and inline SQL
  literals; max 10), slow queries (threshold, max 10), slow request (threshold), slow
  uncached template blocks (red template-hints scope, non-root template block own render
  time at/above `slow_block_ms`, max 10), high cache miss rate (5+ reads and 80%+ misses),
  exceptions (max 5), error log entries (ERROR and above or level >= 400) and layout
  template warnings. Ordinary repeated shapes stay in the Queries filter. Findings originating
  from core code carry a `core` flag and can be hidden with the same persisted Hide core
  switch in the Findings tab (enabled by default for fresh browser profiles).
- SQL inspector: master-detail layout with search, read/write/repeated/slow/error filters and
  sorting. Every query shows normalized SQL, bindings, duration, query share, row count, errors,
  call site and application stack. Repeated shapes include a run selector, distinct value
  count, average and total duration badges (`avg X ms`, `total Y ms`) and N+1 candidate
  guidance.
- EXPLAIN: explicit read-only action for a single SELECT or WITH query on the read connection
  (MySQL `EXPLAIN`, PostgreSQL `EXPLAIN (FORMAT JSON)`, SQLite `EXPLAIN QUERY PLAN`). It requires
  the full query bindings policy and complete retained values; mutating, multi-statement and
  locking queries are rejected. The plan is requested when opened and is not stored in the
  profile or available through MCP.
- Layout inspector: runtime handles, layout update files, blocks with template resolution and
  render timings.
- Timeline: categorized execution timeline (layout, events, database, cache, config, EAV, core)
  with color legend and a duration threshold input (default 3 ms), plus rendered block
  occurrences in order with a configurable duration threshold.
- Sidebar footer runtime: Profile, PHP version, database backend, cache backend and Maho version with build commit on separate compact rows.
- Collapsible sidebar: icon-only rail (60px) with persisted state, tooltips, toggle and count
  badges. The request switcher and page-reload button live in the topbar above the inspector, so
  they remain available when the sidebar is collapsed.
- Sub-tabs: Layout (Rendering tree, Blocks, Layout updates, Layout handles, Package information),
  Timeline (Execution timeline, Rendered blocks), Models (Models, Collections) and Platform
  (Runtime, Modules, PHP extensions, Developer tools).
- Block cache diagnosis: Layout > Blocks shows a Not cached summary card, a Cache column
  (not cached, inside cached ancestor, cacheable, cached hit, cache miss) with effective TTL
  (default lifetime when inherited from `global/cache/lifetime`), remaining TTL in seconds
  on hits, lifetime/key tooltip, filters by cache state, and colored cache badges plus TTL
  in Rendering tree rows. Cache scope follows `getCacheLifetime()` on the block and its
  parent chain; hit/miss and remaining TTL are matched against per-key cache operations
  when capture is active.
- Layout parity with `maho dev:frontend:layout:debug`: Request info (route, module,
  controller, action, store, design chain), handles in load order, layout XML files with
  theme, active handles and active/total count, merged update XML, removed blocks, block and
  template totals, warnings and a separate Orphan blocks section in the Rendering tree.
- Layout block tree: nested Rendering Tree with core-style colored dots and legend (green
  block name, orange block type, red template path, blue theme), colored cache badges
  (red/orange/green), effective and remaining TTL on hits, and a Cache filter (shared with
  Blocks), plus per-block duration and share percentage,
  a render-time threshold filter that keeps ancestors of matching branches visible and lists
  their below-threshold children inside a collapsed expansion accordion, and highlighting
  above 1% of render time.
- Threshold filters for timed data: timeline timers and rendered blocks, layout rendering tree,
  cache operations (minimum duration) and events (minimum total duration).
- Sessions: sub-tabs Sessions and Storage. Storage shows the session backend (save method,
  handler, save path or Redis DSN and key prefix, frontend/admin lifetimes, lazy start);
  Sessions lists already-instantiated session singletons with cookie attributes (domain, path,
  lifetime, Secure, HttpOnly, SameSite), resolved lifetime and storage target, validation
  flags, messages and bounded session data.
- Logs and exceptions: Monolog records and uncaught exceptions captured during the request.
- Emails: transactional email dispatches with template, subject, recipient, sender, bounded
  variables and headers.
- Full capture for development: request/response headers, cookies, parameters, session ids,
  query bindings, cache keys and data are stored without masking. Only size bounds and
  truncation markers apply.
- CLI commands and MCP tools for agents.

## Requirements

- PHP 8.5 or newer
- Maho 27.1 or newer

## Installation

Install the package as a development dependency of the project:

```bash
composer require --dev empiricompany/maho-debugbar
./maho cache:flush
```

Enable the module in the target store:

```bash
./maho config:set dev/debugbar/enabled 1 --scope default --scope-id 0
```

The Debug Bar uses the core Developer Client Restrictions field
(`dev/restrict/allow_ips`): comma-separated IPv4/IPv6 addresses or CIDR ranges, with empty
meaning access from any location. It does not define a separate IP field. The toolbar and profile endpoint also require developer
mode (`MAGE_IS_DEVELOPER_MODE` or developer mode in the admin).

The package never edits `app/etc/local.xml`: the snippets below are optional project-level
instructions for enabling features that depend on bootstrap-time configuration.

When the storefront runs behind a reverse proxy, configure the trusted header once in the
project `app/etc/local.xml` so the core helper resolves the real client IP:

```xml
<global>
    <remote_addr_headers>
        <header><![CDATA[HTTP_X_FORWARDED_FOR]]></header>
    </remote_addr_headers>
</global>
```

The debug bar reads the client IP through `Mage::helper('core/http')->getRemoteAddr()`, so the
same configuration applies to `isDevAllowed()`. Only list headers set by a trusted proxy.
Without this header setup, `dev/restrict/allow_ips` matches the direct connection address.

## Requirement for per-key cache capture

`Mage_Core_Model_App::_initCache()` runs before module configuration, so declare the cache
rewrite in the project `app/etc/local.xml` (inside `<global>`):

```xml
<models>
    <core>
        <rewrite>
            <cache>MM_DebugBar_Model_Cache</cache>
        </rewrite>
    </core>
</models>
```

Without this snippet the Cache inspector falls back to aggregate Profiler timers from `cache.*`
while the rest of the debug bar keeps working. In that state the Cache Operations sub-tab
shows the copyable `<models>` snippet and the `app/etc/local.xml` instruction inline.

## Configuration

System > Configuration > Advanced > Developer > Debug Bar:

| Field | Config path | Default | Description |
| --- | --- | --- | --- |
| Enabled | `dev/debugbar/enabled` | `0` | Capture profiles and expose the toolbar and profile endpoint. |
| Slow Query Threshold (ms) | `dev/debugbar/slow_query_ms` | `100` | Finding threshold for slow queries. |
| Slow Request Threshold (ms) | `dev/debugbar/slow_request_ms` | `1000` | Finding threshold for slow requests. |
| Slow Block Threshold (ms) | `dev/debugbar/slow_block_ms` | `50` | Own render time threshold for uncached template blocks. |
| Retained Profiles | `dev/debugbar/max_profiles` | `20` | Maximum retained profile files. |
| Persistent History | `dev/debugbar/persistent_history` | `1` | Keep captured profiles across requests; off keeps only the latest request profile on disk. |
| Profile Max Age (minutes) | `dev/debugbar/max_age_minutes` | `60` | Maximum profile age in minutes. |
| Excluded Paths | `dev/debugbar/excluded_paths` | `debugbar/*,skin/*,js/*,media/*` | Comma-separated path prefixes excluded from capture. |

The Debug Bar has no separate IP field: it uses the core Developer Client Restrictions
(`dev/restrict/allow_ips`), where empty means no IP filtering.

Additional capture limits are available in `app/code/community/MM/DebugBar/etc/config.xml`
(`max_items`, `max_string_length`, `max_sql_length`, `max_depth`, `max_findings`,
`repeated_min_count`, `n_plus_one_min_count`).

## Profile endpoints

- `GET /debugbar/profile/{uuid}/` returns the profile JSON.
- `GET /debugbar/profiles/` returns the recent retained profiles used by the request switcher.
- `GET /debugbar/explain/{uuid}/{seq}/` runs an explicit EXPLAIN for one read query and returns
  the plan rows or an error message.
- `GET /debugbar/result/{uuid}/{seq}/` runs an explicit SELECT/WITH preview (up to 100 rows).
- `GET /debugbar/platform/` returns PHP, Maho, extensions, hints state and active modules.
- `GET /debugbar/tool/{action}/{uuid}/{token}/` runs signed developer tools (flush cache,
  enable/disable template hints, clear retained history, toggle persistent history).

All endpoints require the same enabled, developer-mode and allowed-IP checks, respond with
`Cache-Control: no-store` and `X-Robots-Tag: noindex, nofollow`, and return `404` otherwise.

## CLI

```bash
./maho debugbar:profiles --limit=20
./maho debugbar:show <profile-uuid>
./maho debugbar:show <profile-uuid> --json
./maho debugbar:prune
```

## MCP server

The package ships a read-only stdio server:

```bash
./maho dev:debugbar:mcp
```

Configure it in the coding agent as a stdio MCP server with command `./maho` and argument
`dev:debugbar:mcp`. Available tools:

- `list_debug_profiles`
- `get_debug_profile_inspector`
- `inspect_debug_queries`
- `get_debug_findings`
- `get_debug_profile_data`

All tools accept bounded results with cursor/limit pagination and a byte cap. Profiles are
short-lived; use `list_debug_profiles` first to get a current profile id.

## Security and storage

- Capture requires enabled configuration, developer mode and an IP allowed by the core
  Developer Client Restrictions (`dev/restrict/allow_ips`; empty allows any location).
- Profiles are stored in `var/debugbar/profiles` with `0600` files in a `0700` directory; they
  are never served as static files.
- Profile data can contain SQL, session values, email content and request parameters. Keep the
  IP allowlist narrow and the retention short in shared environments.
- Profiles store complete request data by design: cookies, tokens, passwords, session ids,
  headers, SQL bindings and email bodies. Keep the module in development, restrict the IP
  allowlist and retention, and never commit `var/debugbar`.

## Current MVP scope

- Cache inspector captures per-key operations (load/save/remove/clean/flush/test with key,
  tags, hit/miss, TTL, duration and call site), with operation and tag filters; tags and TTL are
  read from cache item metadata plus sidecar metadata stored on writes. Cache types with enabled/disabled state,
  backend adapter class and `global/cache` configuration. Because `Mage_Core_Model_App::_initCache()`
  runs before module configuration, the cache rewrite must also be declared in the project
  `app/etc/local.xml` under `<global><models><core><rewrite><cache>MM_DebugBar_Model_Cache</cache></rewrite></core></models></global>`.
  Without that rewrite the inspector falls back to aggregate Profiler `cache.*` timers.
- Runtime event dispatch capture requires a core hook and is planned next.
- Model/EAV, outgoing HTTP client, queue, cron and CLI profiling, profile comparison and test
  assertions are planned for later phases.

## License

OSL-3.0
