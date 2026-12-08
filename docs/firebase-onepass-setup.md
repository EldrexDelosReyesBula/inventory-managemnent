# OnePass and Firestore setup

## OnePass sign-in

The application uses the OnePass authorization-code flow with PKCE. Keep the client secret server-side in `.env`; never add it to Blade, JavaScript, or a committed file.

Set `APP_URL` to the public application origin and register this exact callback URI in the OnePass developer console:

```text
{APP_URL}/auth/onepass/callback
```

The requested scopes default to `openid profile email`. The app uses the access token to read `/oauth/userinfo`, then stores the returned OnePass subject and profile in the Laravel session.

## Optional OnePass notifications

Stockroom can send an in-app OnePass notification to the signed-in user when an issue transaction moves a product from above its reorder point to at or below it. Notifications are disabled by default. Inventory updates continue to work if OnePass delivery fails.

To enable this feature, register/approve the Stockroom app in the OnePass Developer Console, request the `notification.send` scope, and declare the `inventory` notification category. Add the resulting server-side access token to Render's environment (never put it in browser code or commit it):

```env
ONEPASS_NOTIFICATIONS_ENABLED=true
ONEPASS_ACCESS_TOKEN=your-approved-server-access-token
ONEPASS_NOTIFICATION_SOURCE_APP=Stockroom
```

Redeploy after setting the variables so Laravel reloads its configuration. OnePass only delivers to users who have an active connection to the app and have not blocked or unsubscribed from the category. A missing token, unapproved scope, or temporary OnePass error will be logged without exposing the token or interrupting the stock transaction.

## Firestore

Create a Firestore database in Native mode and a service account with permission to read and write Firestore documents. Download its JSON key into `storage/app/firebase/service-account.json`. This credential file is excluded from Git.

Set these values in `.env`:

```env
FIREBASE_PROJECT_ID=ics-inventory-2be91
FIREBASE_DATABASE=(default)
FIREBASE_CREDENTIALS=storage/app/firebase/service-account.json
```

The Firebase web SDK config (`apiKey`, `authDomain`, `appId`, and related values) is not used by this Laravel app. Inventory reads and writes run on the server through Firestore REST using the service-account credential. The web API key is not a substitute for that credential.

The repository's `firestore.rules` denies all direct browser and mobile SDK access. This is intentional because the Laravel server is the only app data path. Firestore server client libraries authenticate with Google credentials and bypass Firestore Security Rules; their access is controlled by Google Cloud IAM. Give the service account only the Firestore permissions the app requires.

Deploy the rules to the configured Firebase project with the Firebase CLI:

```bash
firebase deploy --only firestore:rules --project ics-inventory-2be91
```

These rules apply to Firestore client SDK requests. They do not authorize or restrict the Laravel service account.

The app stores records in these Firestore collections:

- `products` — product details, quantity, pricing, and supplier document ID
- `suppliers` — supplier contacts and supplied product lines
- `stock_movements` — stock-in, stock-out, and reorder audit entries

Stock adjustments update the product and append the corresponding movement in one Firestore commit. Product and supplier documents use generated string IDs. The application uses Firestore REST directly and does not require Firebase credentials in the browser.

`FIREBASE_CREDENTIALS` can also contain the service-account JSON content, though a local credential file is preferable. Do not commit either form of the credential.
