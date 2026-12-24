# Headers of the React app. The Stripe addresses are those of docs.stripe.com/security/guide (Stripe.js).
add_header Content-Security-Policy "default-src 'self'; script-src 'self' https://js.stripe.com https://*.js.stripe.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob: https://{{API_DOMAIN}} https://*.stripe.com; connect-src 'self' https://{{API_DOMAIN}} https://api.stripe.com; frame-src https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" always;
add_header Strict-Transport-Security "max-age=31536000" always;
add_header X-Content-Type-Options nosniff always;
add_header X-Frame-Options DENY always;
add_header Referrer-Policy strict-origin-when-cross-origin always;
# The camera, the microphone and the place of a visitor are never needed. Paying is for us and the card field of Stripe.
add_header Permissions-Policy 'camera=(), microphone=(), geolocation=(), usb=(), payment=(self "https://js.stripe.com")' always;
