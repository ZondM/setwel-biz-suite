<?php
/* Micheals Dynamics — shared server code for the admin panel, quotes and invoices.
   Private data (quotes, invoices, admin login, backups) is kept in  md-data  in the cPanel
   HOME folder, one level above the website folder, so it can never be downloaded. */
if (!defined('MD_APP')) { http_response_code(404); exit; }
if (!defined('MD_PAY')) define('MD_PAY', 1);

define('MD_ROOT', dirname(__DIR__));                                   // the website folder
define('MD_DATA', getenv('MD_DATA_DIR') ?: dirname(MD_ROOT) . '/md-data');
require_once MD_ROOT . '/pay/_lib.php';                                // PayFast helpers + md_config()

date_default_timezone_set('Africa/Johannesburg');

function md_dir($sub = '') {
    $d = MD_DATA . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) { @mkdir($d, 0750, true); @file_put_contents(MD_DATA . '/.htaccess', "Require all denied\n"); }
    return $d;
}
function md_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function md_r($n) { return 'R' . number_format((float)$n, 2, '.', ','); }
function md_now() { return date('Y-m-d H:i'); }
function md_json_read($path, $default = null) {
    if (!is_file($path)) return $default;
    $d = json_decode((string)file_get_contents($path), true);
    return $d === null ? $default : $d;
}

/* ---------- Safe writes: one writer at a time, and a backup of every file before it changes ---------- */
function md_lock() {
    static $fh = null;
    if ($fh === null) { $fh = fopen(md_dir() . '/write.lock', 'c'); flock($fh, LOCK_EX); }
    return $fh;
}
function md_write($path, $content, $backup = true) {
    md_lock();
    if ($backup && is_file($path) && strpos(realpath($path), realpath(MD_ROOT)) === 0) {
        $rel = ltrim(substr(realpath($path), strlen(realpath(MD_ROOT))), '/');
        $dest = md_dir('backups/' . date('Y-m-d')) . '/' . date('His') . '-' . str_replace('/', '__', $rel);
        @copy($path, $dest);
    }
    $tmp = $path . '.tmp' . getmypid();
    if (file_put_contents($tmp, $content) === false) throw new RuntimeException('Could not write ' . basename($path));
    rename($tmp, $path);
}
function md_json_write($path, $data, $backup = true) {
    md_write($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $backup);
}

/* ---------- Shop settings (data/shop-data.js) ---------- */
function md_settings() {
    static $s = null;
    if ($s !== null) return $s;
    $s = [];
    $js = (string)@file_get_contents(MD_ROOT . '/data/shop-data.js');
    if (preg_match('/settings:\s*\{(.*?)\n\s*\},/s', $js, $m)) {
        preg_match_all('/^\s*([a-z0-9_]+):\s*("(?:[^"\\\\]|\\\\.)*"|null|true|false|-?\d+(?:\.\d+)?)/mi', $m[1], $mm, PREG_SET_ORDER);
        foreach ($mm as $x) $s[$x[1]] = json_decode($x[2], true);
    }
    $s += md_json_read(MD_DATA . '/settings.json', []);
    $s += ['quote_valid_days' => 7];
    return $s;
}
/* Change settings: public ones go into shop-data.js (one "key: value," per line), private ones into md-data. */
function md_settings_save(array $changes) {
    $path = MD_ROOT . '/data/shop-data.js';
    $js = (string)file_get_contents($path);
    $private = md_json_read(MD_DATA . '/settings.json', []);
    foreach ($changes as $k => $v) {
        if (!preg_match('/^[a-z0-9_]+$/', $k)) continue;
        $val = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $re = '/^(\s*' . $k . ':\s*)("(?:[^"\\\\]|\\\\.)*"|null|true|false|-?\d+(?:\.\d+)?)/m';
        if (preg_match($re, $js)) $js = preg_replace_callback($re, function ($m) use ($val) { return $m[1] . $val; }, $js, 1);
        else $private[$k] = $v;
    }
    md_write($path, $js);
    md_json_write(MD_DATA . '/settings.json', $private, false);
}

/* ---------- Catalogue ---------- */
function md_catalogue($reload = false) {
    static $c = null;
    if ($c !== null && !$reload) return $c;
    $t = (string)file_get_contents(MD_ROOT . '/data/catalogue.js');
    $a = strpos($t, '{'); $b = strrpos($t, '}');
    $c = ['head' => substr($t, 0, $a), 'tail' => substr($t, $b + 1), 'data' => json_decode(substr($t, $a, $b - $a + 1), true)];
    return $c;
}
function md_catalogue_save(array $data) {
    $c = md_catalogue();
    $data['version'] = preg_replace('/-u\d+$/', '', $data['version']) . '-u' . time();   // browsers fetch fresh lists
    md_write(MD_ROOT . '/data/catalogue.js', $c['head'] . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . $c['tail']);
    md_catalogue(true);
}
function md_list_path($code) {
    if (!preg_match('/^\d{3}(-\d{3})?$/', $code)) throw new InvalidArgumentException('bad list');
    return MD_ROOT . '/data/list/' . $code . '.json';
}
/* slug -> list code. Built from the lists when missing. */
function md_slug_index($rebuild = false) {
    static $idx = null;
    $path = MD_ROOT . '/data/slug-index.json';
    if (!$rebuild && $idx !== null) return $idx;
    if (!$rebuild && is_file($path)) return $idx = md_json_read($path, []);
    $idx = [];
    foreach (glob(MD_ROOT . '/data/list/*.json') as $f) {
        $code = basename($f, '.json');
        foreach (md_json_read($f, []) as $r) $idx[$r[0]] = $code;
    }
    md_json_write($path, $idx, false);
    return $idx;
}
/* Current product data, as the shop shows it. Returns null if unknown. */
function md_product($slug) {
    $c = md_catalogue();
    foreach ($c['data']['products'] as $p) {
        if ($p['slug'] === $slug) {
            $o = $p['options'][0];
            return ['slug' => $slug, 'name' => $p['name'], 'sku' => $p['sku'] ?? '', 'price' => isset($o['price']) && $o['price'] !== '' ? (float)$o['price'] : null,
                    'out' => ($o['stock'] ?? '') === 'out', 'bulk' => $p['bulk'] ?? [], 'featured' => true];
        }
    }
    $code = md_slug_index()[$slug] ?? null;
    if (!$code) return null;
    foreach (md_json_read(md_list_path($code), []) as $r) {
        if ($r[0] === $slug) {
            return ['slug' => $slug, 'name' => $r[1], 'sku' => strtoupper((string)(preg_match('/-(\d+ea)$/', $slug, $m) ? $m[1] : '')),
                    'price' => is_numeric($r[2]) ? (float)$r[2] : null, 'out' => ($r[3] ?? '') === 'out', 'bulk' => [], 'featured' => false];
        }
    }
    return null;
}

/* ---------- Delivery (same rules as the cart page) ---------- */
function md_delivery($method, $postal, $goods) {
    $s = md_settings();
    if ($method === 'collect') return ['fee' => 0.0, 'label' => 'Collect from Khayelitsha', 'known' => true];
    $free = is_numeric($s['free_delivery_from'] ?? null) ? (float)$s['free_delivery_from'] : null;
    $local = false;
    foreach (explode(',', (string)($s['cape_town_postcodes'] ?? '')) as $r) {
        $p = array_map('trim', explode('-', $r));
        if ($p[0] === '' || !ctype_digit($p[0])) continue;
        $lo = (int)$p[0]; $hi = isset($p[1]) && ctype_digit($p[1]) ? (int)$p[1] : $lo;
        if ((int)$postal >= $lo && (int)$postal <= $hi) $local = true;
    }
    $label = $local ? 'Cape Town next-day delivery' : 'Nationwide courier delivery';
    if ($free !== null && $goods >= $free) return ['fee' => 0.0, 'label' => $label . ' (free over ' . md_r($free) . ')', 'known' => true];
    $fee = $s[$local ? 'cape_town_delivery_fee' : 'nationwide_delivery_fee'] ?? null;
    if (!is_numeric($fee)) return ['fee' => null, 'label' => $label . ' — cost to be confirmed', 'known' => false];
    return ['fee' => (float)$fee, 'label' => $label, 'known' => true];
}

/* ---------- Quotes & invoices (stored privately as JSON) ---------- */
function md_next_number($kind) {
    md_lock();
    $f = MD_DATA . '/counters.json';
    $c = md_json_read($f, []);
    $c[$kind] = ($c[$kind] ?? 1000) + 1;
    md_json_write($f, $c, false);
    return $c[$kind];
}
function md_quote_path($id) {
    if (!preg_match('/^Q\d{6}-\d{4,}$/', (string)$id)) return null;
    return md_dir('quotes') . '/' . $id . '.json';
}
function md_quote_load($id) { $p = md_quote_path($id); return $p ? md_json_read($p) : null; }
function md_quote_save(array $q) { md_json_write(md_quote_path($q['id']), $q, false); }
function md_quote_access($id, $token) {
    $q = md_quote_load($id);
    return ($q && is_string($token) && hash_equals($q['token'], $token)) ? $q : null;
}
function md_quote_expired(array $q) { return $q['status'] === 'quoted' && time() > strtotime($q['valid_until'] . ' 23:59:59'); }
function md_quote_url(array $q, $path = '/q/') {
    $c = md_config();
    $base = rtrim($c['site_url'] ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'michealsdynamics.co.za')), '/');
    return $base . $path . '?id=' . rawurlencode($q['id']) . '&t=' . rawurlencode($q['token']);
}

/* Price the items on the server (never trust prices from the browser). */
function md_price_items(array $items) {
    $lines = []; $skipped = []; $goods = 0.0; $discount = 0.0;
    foreach ($items as $it) {
        $slug = (string)($it['slug'] ?? ''); $qty = (int)($it['qty'] ?? 0);
        if ($qty < 1 || $qty > 9999 || !preg_match('/^[a-z0-9-]{1,160}$/', $slug)) continue;
        $p = md_product($slug);
        if (!$p) { $skipped[] = ['name' => (string)($it['name'] ?? $slug), 'why' => 'no longer available']; continue; }
        if ($p['price'] === null) { $skipped[] = ['name' => $p['name'], 'why' => 'price on request']; continue; }
        if ($p['out']) { $skipped[] = ['name' => $p['name'], 'why' => 'out of stock']; continue; }
        $pct = 0;
        foreach ($p['bulk'] as $b) if ($qty >= (int)($b['from'] ?? 0)) $pct = max($pct, (float)($b['discount'] ?? 0));
        $gross = round($p['price'] * $qty, 2);
        $off = round($gross * $pct / 100, 2);
        $lines[] = ['slug' => $slug, 'name' => $p['name'], 'sku' => $p['sku'], 'qty' => $qty, 'unit' => $p['price'], 'pct' => $pct, 'total' => round($gross - $off, 2)];
        $goods += $gross - $off; $discount += $off;
    }
    return ['lines' => $lines, 'skipped' => $skipped, 'goods' => round($goods, 2), 'discount' => round($discount, 2)];
}
function md_quote_totals(array &$q) {
    $q['goods'] = round(array_sum(array_column($q['lines'], 'total')), 2);
    $q['total'] = $q['delivery_fee'] === null ? null : round($q['goods'] + $q['delivery_fee'], 2);
}

/* ---------- Simple per-visitor rate limit ---------- */
function md_rate_limit($key, $max, $seconds) {
    $f = md_dir('ratelimit') . '/' . hash('sha256', $key . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')) . '.json';
    $hits = array_filter(md_json_read($f, []), function ($t) use ($seconds) { return $t > time() - $seconds; });
    if (count($hits) >= $max) return false;
    $hits[] = time();
    file_put_contents($f, json_encode(array_values($hits)));
    return true;
}

/* ---------- Email with optional PDF attachments ---------- */
function md_send_mail($to, $subject, $text, array $attachments = [], $replyTo = null) {
    $c = md_config() ?: [];
    $s = md_settings();
    $from = $c['from_email'] ?? ('noreply@' . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'michealsdynamics.co.za'));
    if (getenv('MD_MAIL_LOG')) {
        file_put_contents(getenv('MD_MAIL_LOG'), json_encode(['to' => $to, 'subject' => $subject, 'text' => $text, 'files' => array_keys($attachments)]) . "\n", FILE_APPEND);
        foreach ($attachments as $name => $data) file_put_contents(dirname(getenv('MD_MAIL_LOG')) . '/' . $name, $data);
        return true;
    }
    $b = 'md' . bin2hex(random_bytes(8));
    $h = 'From: ' . ($s['trading_name'] ?? 'Micheals Dynamics') . " <$from>\r\nMIME-Version: 1.0\r\n";
    $rt = $replyTo ?: ($s['email'] ?? null);
    if ($rt && filter_var($rt, FILTER_VALIDATE_EMAIL)) $h .= "Reply-To: $rt\r\n";
    $h .= "Content-Type: multipart/mixed; boundary=\"$b\"";
    $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $text . "\r\n";
    foreach ($attachments as $name => $data) {
        $body .= "--$b\r\nContent-Type: application/pdf; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n"
               . chunk_split(base64_encode($data)) . "\r\n";
    }
    $body .= "--$b--";
    return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $h);
}
function md_owner_email() {
    $c = md_config() ?: [];
    return $c['notify_email'] ?? (md_settings()['email'] ?? '');
}
