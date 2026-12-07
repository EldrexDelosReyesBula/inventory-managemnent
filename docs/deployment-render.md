# Render deployment

The repository includes a Render Blueprint and Docker image for the Laravel application. The image builds the Vite assets, installs production PHP dependencies, serves only Laravel's `public/` directory with Apache, and binds to Render's assigned `PORT`.

## Required account setup

1. Push this repository to the `EldrexDelosReyesBula` GitHub account and connect that repo to Render.
2. In Render, create the Blueprint from the repository's `render.yaml` and review the selected web service plan before applying it. The configured `0.5c-512mb` plan is paid and avoids the idle spin-down behavior of a free web service.
3. Add these OnePass values in the Render service environment when the Blueprint prompts:
   - `ONEPASS_CLIENT_ID`
   - `ONEPASS_CLIENT_SECRET`
4. Add a Render secret file named `firebase-service-account.json` containing the Firebase service-account JSON. The Blueprint sets `FIREBASE_CREDENTIALS=/etc/secrets/firebase-service-account.json`.
5. Register this exact callback URL in the OnePass application settings: `https://inventory-managemnent.onrender.com/auth/onepass/callback`. Keep it identical to `ONEPASS_REDIRECT_URI` in Render. If the service URL changes or a custom domain is added, update both values.

The Blueprint sets `APP_KEY` to a Render-generated value. The startup script adds Laravel's required `base64:` prefix to Render's 44-character Base64 secret. Keep that value stable after deployment; changing it invalidates existing encrypted sessions. Firebase project ID and Firestore database are configured in the Blueprint, while all private credentials remain in Render.

## Runtime notes

- Product, supplier, and stock movement data are stored in Firestore. This deployment does not require SQL migrations.
- Sessions use Laravel's encrypted cookie driver so logins survive container restarts and do not depend on Render's ephemeral filesystem.
- Laravel cache and compiled views live in the container filesystem. They can be recreated on each deploy.
- The health check uses Laravel's `/up` endpoint. Laravel logs go to standard error for Render's log viewer.
- `APP_URL` and `ONEPASS_REDIRECT_URI` are set to the production Render URL in the Blueprint. Update both if you use a custom domain.

## Deploy from the dashboard

Once `render.yaml` has been pushed, open [Render Blueprints](https://dashboard.render.com/blueprints) and select **New Blueprint Instance**. Connect the GitHub repository, provide the OnePass values when prompted, review the plan, and apply the Blueprint. Upload the Firebase secret file before relying on inventory endpoints.
