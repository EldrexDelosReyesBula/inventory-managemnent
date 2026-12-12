# System Architecture & Design

This page explains, in public terms, how Stockroom is put together — the same
design every project member works with. Implementation details, credentials,
and deployment runbooks are intentionally not published here.

## System at a glance

```mermaid
flowchart LR
    Member["Member / officer<br/>(browser or phone)"] --> App["Stockroom web app<br/>Laravel + Blade workspace"]
    App -->|"Sign-in (PKCE)"| OnePass["OnePass identity<br/>ICS single sign-on"]
    App -->|"Firestore REST<br/>(server-side service account)"| Store[("Workspace data<br/>Firestore")]
    App -->|"Stock alerts<br/>(Notification API)"| OnePass
    App -->|"Analytics / health<br/>(Admin Dashboard)"| OnePass
    OnePass -->|"Signed webhooks<br/>(revocations)"| App
    Cron["Built-in scheduler"] --> App
    Uptime["UptimeRobot ping<br/>GET /ping"] --> App
```

## Layers

| Layer | Role |
| --- | --- |
| **Presentation** | A single-page workspace: Dashboard, Inventory, Stock In/Out, Suppliers, Reports & Analytics, Notifications, Settings, and Public Docs are sections of one shell with a sidebar (drawer on mobile), a sticky topbar, and a mobile bottom tab bar. |
| **Application** | Server-side controllers and services own all business rules: stock adjustments are atomic, dispatches cannot exceed on-hand quantity, reorder thresholds decide alerts, and exports/search/notifications are computed on the server. |
| **Data** | One managed document database (Firestore) holds products, suppliers, stock movements, purchase orders, notifications, and workspace settings. See [Database Design](database-design). |
| **Identity** | OnePass OAuth 2.0/OIDC sign-in with PKCE. Stockroom keeps the resulting access token **server-side in the session only**; browsers never see OnePass credentials. |
| **Integrations** | OnePass Notification API for member alerts, analytics/health publishing for the Admin Dashboard, signed webhooks for revocations, and an embedded AdminShell canvas mode. |
| **Operations** | A built-in scheduler runs the analytics push and stock automations. UptimeRobot pings the lightweight `/ping` endpoint to keep the free-tier host awake without rendering pages. |

## Request lifecycle

```mermaid
sequenceDiagram
    participant M as Member
    participant A as Stockroom app
    participant O as OnePass
    participant D as Firestore
    M->>A: Open workspace
    A->>O: Redirect to sign-in (PKCE)
    O-->>A: Verified profile (callback)
    A-->>M: Signed-in workspace
    M->>A: Record a stock movement
    A->>D: Atomically update quantity + movement + notification
    A-->>M: Updated dashboard & alerts
```

## Key design properties

- **Server-authoritative stock.** The browser never writes quantities
  directly; every movement is validated and committed atomically with its
  audit record and notification, so a failed save cannot half-apply.
- **Local mirror + OnePass delivery.** Alerts are stored as workspace
  notifications (the bell, the Notifications page) and, when enabled,
  also delivered to the member's OnePass inbox. Either channel alone is
  enough to stay informed.
- **Aggregates-only external reporting.** Analytics pushed to OnePass
  contain counts and statuses only — never names, SKUs, or personal data.
- **Revocation-aware sessions.** Signed OnePass webhooks can revoke a
  member's session server-side; signing in again after re-consent works
  normally.
- **Offline-friendly reading.** The workspace is server-rendered per
  request; scheduled jobs (digest, auto-reorder, stale-stock) keep
  alerts flowing even when nobody has the page open.

## Deployment shape

Stockroom runs as a single Laravel web service with configuration supplied
through environment variables (OnePass client, Firebase project, feature
toggles). There is no separate database server to administer — data lives
in the managed document store behind the server-side service account.
