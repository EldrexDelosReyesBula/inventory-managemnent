# OnePass and Firestore setup

## OnePass sign-in

The application uses the OnePass authorization-code flow with PKCE. Keep the client secret server-side in `.env`; never add it to Blade, JavaScript, or a committed file.

Set `APP_URL` to the public application origin and register this exact callback URI in the OnePass developer console:

```text
{APP_URL}/auth/onepass/callback
```

The requested scopes default to `openid profile email`. The app uses the access token to read `/oauth/userinfo`, then stores the returned OnePass subject and profile in the Laravel session.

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
