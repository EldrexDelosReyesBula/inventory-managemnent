# Stockroom Documentation

Production documentation for **Stockroom**, the ICS inventory management system
(Laravel 12 + Firebase Cloud Firestore + OnePass single sign-on).

| Audience | Start here |
|---|---|
| End users / warehouse staff | [User guide](user-guide.md) |
| Administrators / DevOps | [Operations](operations.md) · [Security](security.md) |
| Developers / maintainers | [Development](development.md) · [Architecture](architecture.md) |
| Auditors / students | [Database design](database.md) · [Data flow](data-flow.md) · [Beginner guide](beginner-guide.md) |

## Document index

| Document | Contents |
|---|---|
| [User guide](user-guide.md) | Sign-in, dashboard, products, stock in/out, barcode scanning, suppliers & email, purchase orders, reports, settings, notifications, FAQ |
| [Architecture](architecture.md) | System context, layers, request lifecycle, auth/session design, frontend, key decisions |
| [Database design](database.md) | Firestore collections and fields, relationships, atomic commits, rules & IAM, backup/restore |
| [Data flow](data-flow.md) | Sequence/flow diagrams: login, stock in/out, purchase orders, suppliers, notifications, webhooks, analytics push |
| [API reference](api-reference.md) | Every route, the JSON endpoints, the OnePass webhook contract, validation and error behavior |
| [OnePass & Firestore setup](firebase-onepass-setup.md) | Step-by-step registration: OnePass app, redirect URI, scopes, button, notifications, analytics, webhooks, AdminShell, Firebase service account |
| [OnePass deep integration](onepass-integration.md) | Integration behavior reference: notification payload contract, analytics/CardShell, signed webhooks, AdminShell bridge, operator access |
| [Deployment — Render](deployment-render.md) | Blueprint + Docker production deployment, secrets, custom domain, scheduler, rollback |
| [Deployment — Vercel](deployment-vercel.md) | Serverless deployment, required env, limitations (scheduler) |
| [Operations](operations.md) | Environment variables, production checklist, scheduler, backups, monitoring, secret rotation, incident runbook, known issues |
| [Security](security.md) | Trust boundaries, authentication, authorization model, secrets inventory, Firestore rules, webhook & framing security, pre-production checklist |
| [Development](development.md) | Local setup (incl. XAMPP/Windows), project structure, testing, conventions, how to add a feature |
| [Beginner guide](beginner-guide.md) | Taglish study guide: MVC explained file-by-file for new students |

## System at a glance

```mermaid
flowchart LR
    User[Staff browser] -->|HTTPS| Laravel[Laravel 12 monolith<br/>Render Docker / Vercel]
    Laravel -->|OAuth+PKCE, notifications,<br/>analytics, operator-access| OnePass[OnePass<br/>onepass-gdbe.onrender.com]
    OnePass -->|Signed webhooks| Laravel
    Laravel -->|Firestore REST<br/>service account| Firestore[(Cloud Firestore<br/>Native mode)]
    Laravel -->|SMTP / SES / Postmark / Resend| Mail[Supplier inboxes]
    AdminShell[OnePass AdminShell iframe] -.->|CSP frame-ancestors| Laravel
```

## Production rules (apply everywhere)

1. Inventory data lives **only in Firestore**, accessed server-side with a
   service account. Browser Firebase SDK access is denied by `firestore.rules`.
2. `ONEPASS_CLIENT_SECRET`, `ONEPASS_ACCESS_TOKEN`, `ONEPASS_SERVICE_TOKEN`,
   `APP_KEY`, and the Firebase service-account JSON are server secrets —
   never in Blade, JavaScript, git, or logs.
3. The OnePass redirect URI must match byte-for-byte in three places:
   `.env`/hosting env (`ONEPASS_REDIRECT_URI`), the OnePass Developer Console,
   and the deployed `APP_URL` origin.
4. `APP_DEBUG=false` and `SESSION_SECURE_COOKIE=true` in production.
5. The Laravel scheduler (`schedule:run` every minute) must be running on the
   host for the scheduled OnePass analytics/health push — see
   [Operations](operations.md#scheduler-required).

Last reviewed: 12 December 2026. Runtime baseline: PHP 8.3 (Docker image) /
PHP ≥ 8.2 locally, Laravel 12, Node 24 (asset build), Cloud Firestore Native mode.
