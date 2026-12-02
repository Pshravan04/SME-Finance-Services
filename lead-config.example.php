<?php
/**
 * Copy this file to lead-config.php on the server, then fill in your values.
 * lead-config.php is ignored by Git and must never be committed.
 */
return [
    // SMTP settings (Gmail example: smtp.gmail.com, port 587, STARTTLS)
    'smtp_host'   => 'smtp.gmail.com',
    'smtp_port'   => 587,
    'smtp_user'   => 'your-address@gmail.com',
    'smtp_pass'   => 'your-16-character-app-password',
    'smtp_secure' => 'starttls', // use "smtps" for port 465

    // Sender shown on lead notification emails
    'from_email'  => 'your-address@gmail.com',
    'from_name'   => 'SME Finance Services Website',

    // Who receives the lead notifications
    'recipients'  => [
        'smefinance.manish@gmail.com',
        'tgmshravan@gmail.com',
        'thegrowthmonks@gmail.com',
    ],

    // Optional: Google Apps Script / Zapier webhook URL. Leave blank to disable.
    // For Google Sheets, deploy google-apps-script.gs as a Web App and paste
    // the /exec URL here.
    'webhook_url' => '',
];
