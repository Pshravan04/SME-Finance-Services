# SME Finance Services — NSIC SPRS Landing Page

Static landing page for NSIC Single Point Registration (SPRS) consultancy, plus a small PHP lead form handler.

## Pages

- `index.html` — landing page
- `thankyou.html` — confirmation page for non-JavaScript form posts
- `privacy-policy.html`, `terms-conditions.html`, `refund-policy.html`, `disclaimer.html`

## Lead forms

All three forms (`heroForm`, `finalForm`, `modalForm`) post to `send.php`.

1. Copy `lead-config.example.php` to `lead-config.php` on the server.
2. Fill in the SMTP account, app password and recipient addresses.
3. `lead-config.php` is ignored by Git — never commit it.

Alternatively, set these environment variables on the server:

- `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`
- `LEAD_FROM_EMAIL`, `LEAD_FROM_NAME`, `LEAD_RECIPIENTS` (comma-separated)
- `LEAD_WEBHOOK_URL` (optional)

### Email delivery

- PHPMailer is included in `PHPMailer/src/`, so `send.php` uses SMTP.
- If the library is removed, `send.php` falls back to PHP `mail()`.
- Configure the SMTP account in `lead-config.php` for Gmail delivery.

### Google Sheets

Leads can also be appended to a Google Sheet. The Google Sheets edit link is not a webhook, so use the bundled Apps Script:

1. Open the target sheet, then **Extensions → Apps Script**.
2. Paste the contents of `google-apps-script.gs` into the editor and save.
3. Set `CONFIG.sheetName` to the exact tab name (default `Sheet1`).
4. **Deploy → New deployment → Web app** with:
   - Execute as: **Me**
   - Who has access: **Anyone**
5. Copy the deployment `/exec` URL.
6. Add it to `lead-config.php`:

```php
'webhook_url' => 'https://script.google.com/macros/s/XXXXXXXX/exec',
```

or set `LEAD_WEBHOOK_URL` in the server environment.

Row 1 of the sheet is treated as headers and matched by name, so column order does not matter. If row 1 is empty, the script writes headers automatically. Each submission is appended once, and email delivery still happens independently.

If the `/exec` URL returns **HTTP 403 “You need access”**, the deployment is not public. Fix it in the Apps Script editor:

1. **Deploy → Manage deployments**.
2. Select the active deployment and click the pencil (edit) icon.
3. Set **Version → New version**.
4. Set **Execute as → Me** and **Who has access → Anyone**.
5. Click **Deploy** and use the same `/exec` URL.

If “Anyone” is not offered, the Google account is a Workspace account whose admin blocks public web apps; deploy from a personal Gmail account instead.

### Hosting note

`send.php` requires PHP hosting. A static host such as GitHub Pages cannot process form submissions; the page must be served from a PHP-capable server (cPanel, shared hosting, VPS, etc.).

Without JavaScript, the forms submit normally and redirect to `thankyou.html`.
