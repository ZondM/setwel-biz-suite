<?php
/* =====================================================================
   MICHEALS DYNAMICS — PAYFAST SETTINGS  (private file)

   Put this file in your cPanel HOME folder: the top folder that contains
   public_html and michealsdynamics.co.za — NOT inside michealsdynamics.co.za.
   There, nobody can download it from the internet.

   Fill in the values between the quote marks. Keep every quote mark and comma.
   ===================================================================== */
return [
    // From PayFast: Settings > Developer Settings (or your PayFast welcome email)
    'merchant_id'    => '',
    'merchant_key'   => '',
    // The passphrase you set in PayFast: Settings > Developer Settings > Salt Passphrase.
    // Must be exactly the same in both places. Leave '' only if NO passphrase is set in PayFast.
    'passphrase'     => '',

    // false = real payments.  true = PayFast sandbox testing (needs sandbox merchant details).
    'sandbox'        => false,

    // Admin login for https://michealsdynamics.co.za/admin/ (and /pay/link.php).
    // Password at least 10 characters. Don't reuse your cPanel or email password.
    // After the first login you can change both in Admin > Password.
    'admin_username' => 'admin',
    'admin_password' => '',

    // A long random secret that locks payment links (at least 32 characters).
    // Type random letters and numbers; you never need to remember it.
    // Changing it later makes old payment links stop working.
    'link_secret'    => '',

    // Where "PAID" notifications go
    'notify_email'   => 'michealsdynamicresults@gmail.com',
    // Sender address for emails (an address on your domain delivers best)
    'from_email'     => 'noreply@michealsdynamics.co.za',

    // "Ask us" AI assistant (optional). Paste your Anthropic API key between the quote marks.
    // Get it at console.anthropic.com > API keys (add billing credit there first). Leave '' to keep the AI off.
    'anthropic_api_key' => '',
    // Most messages the AI answers per day (protects your bill). Customers can always reach a person.
    'ai_daily_limit'    => 400,

    'site_url'       => 'https://michealsdynamics.co.za',
];
