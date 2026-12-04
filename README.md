# BELSTREAM CRM Connector (WordPress Plugin)

Reusable WordPress plugin to save subscription & trial requests in WordPress (`CRM Requests`) and forward them to your Central CRM Webhook.

## 1. Push to a Private GitHub Repository
Run these commands inside this folder:
```bash
git init
git add .
git commit -m "Initial CRM Connector plugin"
gh repo create belstream-crm-connector --private --source=. --push
```

## 2. Install on Any WordPress Website
1. Download the repo as a `.zip` from GitHub (or clone it into `wp-content/plugins/belstream-crm-connector/`).
2. Activate **BELSTREAM CRM Connector** in **WP Admin → Plugins**.
3. Go to **WP Admin → Settings → CRM Connector** and enter your **Site Name**, **CRM Webhook URL**, and **CRM API Key**.
4. In any theme's form handler, call:
```php
if ( function_exists( 'bscrm_send_request' ) ) {
    bscrm_send_request( array(
        'email'  => $email,
        'phone'  => $phone,
        'plan'   => $plan_label,
        'source' => 'Checkout Page',
    ) );
}
```
