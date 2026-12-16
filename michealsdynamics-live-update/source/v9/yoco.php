<?php
/* Yoco online payments (Checkout API): https://developer.yoco.com
   The secret key lives in md-payfast-config.php in the HOME folder:  'yoco_secret_key' => 'sk_live_...'
   The webhook secret (for checking Yoco's payment notices) is created by Admin > Dashboard > Connect Yoco
   and kept privately in md-data/yoco-webhook.json. */
if (!defined('MD_APP')) { http_response_code(404); exit; }

const MD_YOCO_API = 'https://payments.yoco.com/api';

function md_yoco_key($c = null) {
    $c = $c ?? md_config();
    $k = trim((string)($c['yoco_secret_key'] ?? ''));
    return preg_match('/^sk_(live|test)_[A-Za-z0-9]+$/', $k) ? $k : null;
}
function md_yoco_mode($c = null) { $k = md_yoco_key($c); return $k ? (strpos($k, 'sk_test_') === 0 ? 'test' : 'live') : null; }
function md_yoco_base() { return rtrim(getenv('MD_YOCO_API') ?: MD_YOCO_API, '/'); }   // MD_YOCO_API: testing only

/* One call to the Yoco API. Returns [http status, decoded JSON body]. Throws on network errors. */
function md_yoco_call($method, $path, $body = null, $idempotencyKey = null) {
    $key = md_yoco_key();
    if (!$key) throw new RuntimeException('Yoco secret key is not set.');
    $headers = ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'Accept: application/json'];
    if ($idempotencyKey) $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    $ch = curl_init(md_yoco_base() . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
    $raw = curl_exec($ch);
    if ($raw === false) { $e = curl_error($ch); curl_close($ch); throw new RuntimeException('Could not reach Yoco: ' . $e); }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$code, json_decode((string)$raw, true)];
}

/* Create a Yoco checkout for an amount in rand. $ref goes to Yoco as externalId; $meta comes back with the payment. */
function md_yoco_checkout($amount, $ref, array $meta, array $urls) {
    $cents = (int)round($amount * 100);
    if ($cents < 200) throw new RuntimeException('Yoco cannot take payments under R2.00.');
    $body = ['amount' => $cents, 'currency' => 'ZAR', 'externalId' => (string)$ref, 'metadata' => $meta] + $urls;
    // same quote + same amount + same 30-minute window = same checkout (a double click doesn't make two)
    $idem = substr(hash('sha256', $ref . '|' . $cents . '|' . floor(time() / 1800)), 0, 40);
    [$code, $r] = md_yoco_call('POST', '/checkouts', $body, $idem);
    if ($code !== 200 || empty($r['id']) || empty($r['redirectUrl'])) {
        throw new RuntimeException('Yoco did not create the payment (' . $code . ': ' . substr(json_encode($r), 0, 200) . ')');
    }
    return $r;
}
function md_yoco_get_checkout($id) {
    if (!preg_match('/^[A-Za-z0-9_\-]{4,80}$/', (string)$id)) return null;
    [$code, $r] = md_yoco_call('GET', '/checkouts/' . rawurlencode($id));
    return $code === 200 && is_array($r) ? $r : null;
}

/* A page on OUR domain that forwards to Yoco. Yoco needs the visit to come from the verified website,
   so this must be a real page (not a server redirect) and must send the referrer. */
function md_yoco_forward($redirectUrl, $label) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    $u = htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="en-ZA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="referrer" content="strict-origin-when-cross-origin"><meta name="robots" content="noindex"><title>Secure payment | Micheals Dynamics</title>'
        . '<style>body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#10202A;background:#F4F7F8;display:grid;place-items:center;min-height:100vh;text-align:center;padding:16px}a{color:#0B6E78;font-weight:700}</style></head>'
        . '<body><div><p><b>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</b></p><p>Taking you to the secure Yoco payment page…</p>'
        . (md_yoco_mode() === 'test' ? '<p style="color:#B42318">TEST MODE: no real money will be taken.</p>' : '')
        . '<p><a href="' . $u . '">Continue to secure payment</a></p></div>'
        . '<script>window.location.replace(' . json_encode($redirectUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ');</script></body></html>';
    exit;
}

/* ---------- Webhook (Yoco tells us a payment succeeded) ---------- */
function md_yoco_hook_file() { return md_dir() . '/yoco-webhook.json'; }
function md_yoco_hook() { return md_json_read(md_yoco_hook_file()); }
function md_yoco_hook_url() { $c = md_config() ?: []; return rtrim($c['site_url'] ?? 'https://michealsdynamics.co.za', '/') . '/pay/yoco-webhook.php'; }

/* Register our webhook with Yoco (replacing any old one for the same address) and keep its secret privately. */
function md_yoco_connect() {
    $url = md_yoco_hook_url();
    [$code, $list] = md_yoco_call('GET', '/webhooks');
    if ($code === 200) foreach (($list['subscriptions'] ?? []) as $w) {
        if (($w['url'] ?? '') === $url && !empty($w['id'])) md_yoco_call('DELETE', '/webhooks/' . rawurlencode($w['id']));
    }
    [$code, $r] = md_yoco_call('POST', '/webhooks', ['name' => 'michealsdynamics-website', 'url' => $url]);
    if (!in_array($code, [200, 201], true) || empty($r['secret'])) throw new RuntimeException('Yoco did not register the notification address (' . $code . ': ' . substr(json_encode($r), 0, 200) . ')');
    md_json_write(md_yoco_hook_file(), ['id' => $r['id'] ?? '', 'secret' => $r['secret'], 'mode' => $r['mode'] ?? md_yoco_mode(),
        'url' => $url, 'key' => substr(hash('sha256', md_yoco_key()), 0, 16), 'at' => md_now()], false);
    return $r;
}
/* Connected = a webhook was registered with the key that is in the config now. */
function md_yoco_connected() {
    $h = md_yoco_hook(); $k = md_yoco_key();
    return $h && $k && ($h['key'] ?? '') === substr(hash('sha256', $k), 0, 16);
}

/* Check a webhook's signature (Standard Webhooks: id.timestamp.body, HMAC-SHA256, base64). */
function md_yoco_verify($id, $timestamp, $body, $sigHeader, $secret) {
    if ($id === '' || !ctype_digit((string)$timestamp) || abs(time() - (int)$timestamp) > 300) return false;
    $key = base64_decode(preg_replace('/^whsec_/', '', (string)$secret), true);
    if ($key === false || $key === '') return false;
    $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
    foreach (preg_split('/\s+/', trim((string)$sigHeader)) as $part) {
        $sig = substr($part, strpos($part, ',') === false ? 0 : strpos($part, ',') + 1);
        if (hash_equals($expected, $sig)) return true;
    }
    return false;
}

/* The single place a Yoco payment is accepted: we ask Yoco for the checkout ourselves, and only a
   completed checkout of the right amount, in the key's mode, marks the quote paid. Safe to call many times. */
function md_yoco_settle($checkoutId) {
    $ch = md_yoco_get_checkout($checkoutId);
    if (!$ch || ($ch['status'] ?? '') !== 'completed') return [false, 'not completed'];
    $meta = (array)($ch['metadata'] ?? []);
    $amount = ((int)$ch['amount']) / 100;
    if (($meta['kind'] ?? '') === 'quote') {
        $q = md_quote_load((string)($meta['quote'] ?? ''));
        if (!$q || !in_array($checkoutId, $q['yoco'] ?? [], true)) return [false, 'unknown quote'];
        if ($q['status'] === 'paid') return [true, 'already paid'];
        md_quote_mark_paid($q['id'], 'Yoco', $ch['paymentId'] ?? $checkoutId, $amount);
        return [true, 'paid'];
    }
    if (($meta['kind'] ?? '') === 'link') {             // payment link made in pay/link.php
        $ref = (string)($meta['ref'] ?? '');
        $c = md_config();
        if (!hash_equals(md_pay_sig($c, $ref, number_format($amount, 2, '.', '')), (string)($meta['sig'] ?? ''))) {
            md_log("YOCO MISMATCH ref=$ref checkout=$checkoutId amount=$amount");
            md_send_mail(md_owner_email(), "WARNING: Yoco payment for $ref does not match the link",
                "A Yoco payment of " . md_r($amount) . " for order $ref did not match the payment link you created. Check it in your Yoco account before dispatching.");
            return [false, 'mismatch'];
        }
        if (md_log_has("PAID ref=$ref yoco=$checkoutId ")) return [true, 'already paid'];
        md_log("PAID ref=$ref yoco=$checkoutId amount=$amount");
        md_send_mail(md_owner_email(), "PAID: order $ref - " . md_r($amount) . " (Yoco)",
            "Payment received through Yoco.\n\nOrder: $ref\nAmount: " . md_r($amount) . "\nCustomer: " . ($meta['name'] ?? '') . "\nEmail: " . ($meta['email'] ?? '')
            . "\nYoco payment ID: " . ($ch['paymentId'] ?? '') . "\n\nYou can dispatch the order.");
        return [true, 'paid'];
    }
    return [false, 'not ours'];
}
