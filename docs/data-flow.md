# System Data Flow

How information moves through Stockroom. Companion docs:
[Architecture](architecture.md) · [Database](database.md) · [API reference](api-reference.md)

## 1. General request lifecycle

```mermaid
sequenceDiagram
    autonumber
    actor User as Staff browser
    participant Route as routes/web.php
    participant MW as onepass.auth middleware
    participant FR as Form Request
    participant C as Controller
    participant DB as FirestoreStore → Firestore REST
    alt Protected route, no valid session
        MW-->>User: 302 → /login (intended URL stored)
    else Authenticated
        User->>Route: GET/POST/PUT/DELETE + session cookie
        Route->>FR: validate (where a Form Request applies)
        alt Validation failed
            FR-->>User: redirect back, input + errors
        else Valid
            FR->>C: validated data
            C->>DB: read / write (service account)
            DB-->>C: documents / commit result
            C-->>User: Blade page (GET) or 302 + flash (writes); JSON for lookup/notification endpoints
        end
    end
```

## 2. OnePass sign-in sequence

```mermaid
sequenceDiagram
    autonumber
    actor U as User
    participant L as Stockroom login page
    participant C as OnePassAuthController
    participant OP as OnePass
    U->>L: Click “Sign in with OnePass” (.onepass-btn)
    L->>C: GET /auth/onepass
    C->>C: generate PKCE verifier/challenge (S256) + state; store in session
    C-->>U: 302 → {ONEPASS_BASE_URL}/oauth/authorize?client_id&redirect_uri&scope&state&code_challenge
    U->>OP: authenticate + consent
    OP-->>U: 302 → {APP_URL}/auth/onepass/callback?code&state
    U->>C: GET callback
    C->>C: verify state (hash_equals), pull verifier
    C->>OP: POST /oauth/token (code + code_verifier + client_secret, server-side)
    OP-->>C: access token
    C->>OP: GET /oauth/userinfo (Bearer)
    OP-->>C: { sub, name, email, picture }
    C->>C: regenerate session; store onepass_user + admin_* + server-only access token; clear any revocation
    C-->>U: 302 → intended URL or /dashboard
```

Failures at any step return to `/login` with a generic error (details are
logged server-side only). The button's `href` is always the Laravel route
above — never a hand-built authorize URL — so PKCE/state handling cannot be
bypassed from the markup.

## 3. Stock In (receiving, incl. purchase-order receipts)

```mermaid
flowchart TD
    A[Submit Stock In: SKU, qty, notes, optional PO] --> B{SKU exists?}
    B -- No --> B1[Back with “No product matches that SKU”]
    B -- Yes --> C{PO linked?}
    C -- Yes --> D{PO belongs to this product<br/>and received + qty ≤ ordered?}
    D -- No --> D1[Validation error]
    D -- Yes --> E[Atomic commit: qty += qty<br/>movement type=in<br/>PO received_quantity/status<br/>notification]
    C -- No --> E
    E --> F{RequestException?}
    F -- Yes --> F1[Back with “could not be saved” + report]
    F -- No --> G[Success flash<br/>+ OnePass stock-received notice if enabled]
```

## 4. Stock Out (dispatch with safety + threshold crossing)

```mermaid
flowchart TD
    A[Submit Stock Out: SKU, qty, dispatch_to, reference, notes] --> B{SKU exists?}
    B -- No --> B1[Back with error]
    B -- Yes --> C{On hand ≥ requested?}
    C -- No --> C1[Back: “Insufficient stock… Available: N” — quantity unchanged]
    C -- Yes --> D{Which boundary did this cross?}
    D -- ≤ critical → previously above --> D1[critical_stock notification<br/>OnePass urgent alert]
    D -- ≤ reorder point --> D2[low_stock notification<br/>OnePass high alert]
    D -- ≤ 2× reorder point --> D3[approaching_low_stock notification<br/>OnePass low alert]
    D -- None --> D4[stock_out notification<br/>OnePass normal notice]
    D1 --> E[Atomic commit: qty −= qty, movement with<br/>dispatch details, notification]
    D2 --> E
    D3 --> E
    D4 --> E
    E --> F[Success flash → Stock tab]
```

Thresholds are computed from the *effective* reorder point (custom per
product, else workspace default); critical = `max(1, intdiv(reorder, 2))`.
Only the **crossing** movement emits the escalated OnePass alert — staying
below a threshold does not re-alert on every dispatch.

## 5. Purchase order flow

```mermaid
flowchart TD
    A[Low-stock item → Create order] --> B[Custom quantity + notes<br/>POST /stock/{product}/reorder]
    B --> C{Product has assigned supplier?}
    C -- No --> C1[Validation error: assign a supplier first]
    C -- Yes --> D[Create purchase_orders doc<br/>status=pending, received_quantity=0]
    D --> E[On-hand quantity UNCHANGED]
    E --> F[Delivery arrives → Stock In with purchase_order_id]
    F --> G{Full quantity received?}
    G -- Yes --> H[status=received]
    G -- Partial --> I[status=partial, remainder still open]
```

## 6. Supplier management & email campaigns

```mermaid
flowchart TD
    A[Add/Edit supplier modal] --> B[POST/PUT /suppliers{/:id}]
    B --> C{Name unique? email/phone/items valid?}
    C -- No --> C1[Back with errors]
    C -- Yes --> D[Supplier document saved]
    D --> E[Live table updated]
    F[Email composer: recipients, subject, body] --> G{ ≤100 recipients<br/>and a real mailer configured?}
    G -- No --> G1[Refused with explanation<br/>no silent log/array fallback]
    G -- Yes --> H[One individual message per supplier<br/>no Cc/Bcc — addresses stay private]
    H --> I[Sent/failed counts reported; failures logged]
```

## 7. Notifications feed (polling)

```mermaid
sequenceDiagram
    participant B as Browser topbar.js
    participant API as GET /api/notifications
    participant DB as Firestore
    B->>API: poll every 60 s (authenticated session required)
    API->>DB: settings/system, all products, all notifications, all movements (legacy fill-in)
    API->>API: recompute live alerts (critical ≤ low ≤ approaching, deduped vs stored at same qty/threshold)
    API-->>B: { count, unread, notifications[≤20] } (icon/colour/page allowlisted)
    B->>B: update bell badge + panel
    B->>API: POST /api/notifications/{id}/read
    API->>DB: set read_at (workspace-wide) → { id, read: true }
```

## 8. Workspace settings flow

```mermaid
flowchart LR
    A[Settings tab: currency, low-stock threshold,<br/>default location, display name/email] --> B{POST /settings}
    B --> C[Save currency/threshold/location<br/>to settings/system]
    B --> D[Display name/email → session only]
    C --> E[Products without custom reorder<br/>follow the new threshold immediately]
    C --> F[Blank product location on<br/>create/update → default_location]
```

## 9. OnePass webhook flow (revocation)

```mermaid
sequenceDiagram
    participant OP as OnePass
    participant W as POST /webhooks/onepass
    participant G as OnePassAccessGuard (cache)
    participant M as EnsureOnePassAuthenticated
    OP->>W: event + X-OnePass-Signature: t=…,v1=HMAC_SHA256(“{t}.{body}”, client_secret)
    W->>W: verify format, |now−t| ≤ 300 s, hash_equals signature
    alt Invalid / expired / unconfigured
        W-->>OP: 400 / 401 / 503 (no state change)
    else Valid revocation event
        W->>G: revokeUser(identifiers from sub/user_id/student_id/member_number)
        W-->>OP: 200 { status: received }
        Note over M: next request → session invalidated → /login with revocation message
        Note over OP: fresh sign-in clears the revocation (re-consent)
    end
```

Events: `app.revoked`, `user.deleted`, `token.revoked`, and
`user.status_changed` to a non-active status (clearing on `active`).

## 10. Scheduled OnePass analytics/health push

```mermaid
flowchart LR
    Cron[Host cron: schedule:run<br/>every minute] --> S{ONEPASS_ANALYTICS_ENABLED<br/>and token configured?}
    S -- No --> X[Skipped]
    S -- Yes --> C[php artisan onepass:push-analytics --health<br/>every 15 min via routes/console.php]
    C --> M[Aggregate metrics from Firestore<br/>counts only — no names/SKUs/PII, ≤25 metrics]
    C --> H[Health: real Firestore list + latency]
    C -->|optional --register-card| R[Register CardShell card<br/>inventory-overview, pending approval]
    M --> OP[OnePass Admin Dashboard]
    H --> OP
    R --> OP
```

## 11. Tool Operator detection

On pages rendering the topbar, if the session holds a OnePass access token,
`AppServiceProvider` asks `OnePassOperatorService` for
`GET /api/v1/operator-access` permissions (cached `ONEPASS_OPERATOR_CACHE_SECONDS`,
default 30 s — never session-long). Results render in the profile panel as
detection only; permission *enforcement* lives in OnePass. No token → no
outbound call, empty list.
