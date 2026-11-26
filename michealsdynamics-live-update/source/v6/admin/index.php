<?php
/* Micheals Dynamics — Admin panel:  https://michealsdynamics.co.za/admin/  */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';
require __DIR__ . '/../lib/products.php';

session_name('mdadmin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_start();
header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');

/* ---------- Login ---------- */
function admin_account() {
    $a = md_json_read(MD_DATA . '/admin.json');
    if ($a) return $a;
    $c = md_config() ?: [];
    return ['username' => $c['admin_username'] ?? 'admin', 'password' => (string)($c['admin_password'] ?? ''), 'hash' => null];
}
function admin_check($user, $pass) {
    $a = admin_account();
    if (!hash_equals(strtolower($a['username']), strtolower(trim($user)))) return false;
    if (!empty($a['hash'])) return password_verify($pass, $a['hash']);
    return strlen($a['password']) >= 10 && hash_equals($a['password'], $pass);
}
function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function flash($msg, $ok = true) { $_SESSION['flash'][] = [$ok, $msg]; }
function go($q = '') { header('Location: ./' . ($q ? '?' . $q : '')); exit; }

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Page expired. Go back, refresh and try again.'); }
$page = preg_replace('/[^a-z]/', '', $_GET['p'] ?? 'home');

if ($page === 'logout' && $post) { $_SESSION = []; session_destroy(); go(); }
if (!empty($_SESSION['ok']) && time() - ($_SESSION['seen'] ?? 0) > 3 * 3600) { $_SESSION = []; }   // log out after 3 idle hours
$_SESSION['seen'] = time();

if (empty($_SESSION['ok'])) {
    $msg = '';
    $acc = admin_account();
    if (empty($acc['hash']) && strlen($acc['password']) < 10) {
        $msg = '<p class="err">Admin login is not set up yet. In cPanel, open <b>md-payfast-config.php</b> in your home folder and set <b>admin_username</b> and <b>admin_password</b> (at least 10 characters).</p>';
    }
    if ($post && isset($_POST['user'])) {
        if (!md_rate_limit('admin-login', 6, 900)) { $msg = '<p class="err">Too many attempts. Wait 15 minutes and try again.</p>'; }
        elseif (admin_check((string)$_POST['user'], (string)$_POST['pass'])) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['seen'] = time(); go(); }
        else { sleep(1); $msg = '<p class="err">Wrong username or password.</p>'; }
    }
    layout('Log in', '<div class="card narrow"><h1>Admin log in</h1>' . $msg . '<form method="post">' . csrf_field()
        . '<label>Username<input name="user" required autocomplete="username"></label><label>Password<input type="password" name="pass" required autocomplete="current-password"></label>'
        . '<button class="btn">Log in</button></form></div>', false);
    exit;
}

/* ---------- Pages ---------- */
try {
    switch ($page) {
        case 'products': page_products(); break;
        case 'product': page_product(); break;
        case 'add': page_add(); break;
        case 'quotes': page_quotes(); break;
        case 'quote': page_quote(); break;
        case 'settings': page_settings(); break;
        case 'account': page_account(); break;
        case 'cleanup': page_cleanup(); break;
        default: page_home();
    }
} catch (RuntimeException $e) {
    flash($e->getMessage(), false);
    go($_SERVER['QUERY_STRING'] ?? '');
}

function layout($title, $body, $nav = true) {
    $flash = '';
    foreach ($_SESSION['flash'] ?? [] as $f) $flash .= '<p class="' . ($f[0] ? 'ok' : 'err') . '">' . md_e($f[1]) . '</p>';
    unset($_SESSION['flash']);
    $menu = $nav ? '<nav class="nav"><a href="./">Dashboard</a><a href="?p=products">Products</a><a href="?p=add">Add product</a><a href="?p=quotes">Quotes &amp; invoices</a>'
        . '<a href="?p=settings">Settings</a><a href="?p=account">Password</a><a href="/" target="_blank">View site ↗</a>'
        . '<form method="post" action="?p=logout">' . csrf_field() . '<button class="link">Log out</button></form></nav>' : '';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . md_e($title) . ' · Admin</title><style>
        *{box-sizing:border-box}body{margin:0;font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#10202A;background:#F3F6F7}
        a{color:#0B6E78}.top{background:#073D6D;color:#fff;padding:12px 16px;font-weight:700}.wrap{max-width:1100px;margin:0 auto;padding:16px}
        .nav{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}.nav a,.nav .link{background:#fff;border:1px solid #D5DEE1;border-radius:20px;padding:6px 12px;text-decoration:none;color:#10202A;font:inherit;cursor:pointer}
        .card{background:#fff;border:1px solid #DCE4E6;border-radius:12px;padding:18px;margin-bottom:14px}.narrow{max-width:420px;margin:30px auto}
        h1{font-size:1.4rem;margin:0 0 12px}h2{font-size:1.1rem;margin:0 0 10px}
        label{display:block;font-weight:600;margin:10px 0 4px}input,select,textarea{width:100%;min-height:42px;border:1px solid #9AABB0;border-radius:8px;padding:8px 10px;font:inherit;background:#fff}
        textarea{min-height:110px}.row{display:grid;gap:12px}@media(min-width:700px){.row{grid-template-columns:1fr 1fr}}
        .check{display:flex;gap:8px;align-items:center;font-weight:400}.check input{width:20px;min-height:20px}
        .btn{display:inline-block;background:#0B6E78;color:#fff;border:0;border-radius:8px;padding:10px 16px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;margin-top:12px}
        .btn--ghost{background:#fff;color:#0B6E78;border:2px solid #0B6E78}.btn--danger{background:#B42318}.link{background:none;border:0;color:#0B6E78;text-decoration:underline;cursor:pointer;font:inherit;padding:0}
        .ok{background:#E9F6EE;border-left:4px solid #1F7A3A;padding:10px 12px;border-radius:6px}.err{background:#FDECEA;border-left:4px solid #B42318;padding:10px 12px;border-radius:6px}
        .muted{color:#5A6A70;font-size:.9rem}table{width:100%;border-collapse:collapse;background:#fff}th,td{text-align:left;padding:8px;border-bottom:1px solid #E3E8EA;vertical-align:middle}
        th{background:#EEF3F4;font-size:.85rem}.thumb{width:52px;height:52px;object-fit:contain;background:#F6F8F8;border-radius:6px}
        .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px}.stat{background:#fff;border:1px solid #DCE4E6;border-radius:12px;padding:14px;text-decoration:none;color:#10202A}
        .stat b{display:block;font-size:1.7rem;color:#0B6E78}.tag{display:inline-block;padding:2px 8px;border-radius:12px;font-size:.8rem;background:#EEF3F4}
        .tag--paid{background:#E9F6EE;color:#1F7A3A}.tag--out{background:#FDECEA;color:#B42318}.tag--wait{background:#FFF6E5;color:#8A5300}
        .tw{overflow-x:auto}.preview{max-width:220px;max-height:220px;object-fit:contain;border:1px solid #DCE4E6;border-radius:8px;background:#F6F8F8}
        </style></head><body><div class="top">Micheals Dynamics · Admin</div><div class="wrap">' . $menu . $flash . $body . '</div></body></html>';
}

function money_in($v) {
    $v = trim(str_replace([' ', ',', 'R', 'r'], '', (string)$v));
    if ($v === '') return null;
    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) throw new RuntimeException('Price must be a number like 125.50 (or empty for "price on request").');
    return round((float)$v, 2);
}
function status_tag(array $q) {
    if ($q['status'] === 'paid') return '<span class="tag tag--paid">Paid · ' . md_e($q['invoice_no']) . '</span>';
    if ($q['status'] === 'cancelled') return '<span class="tag">Cancelled</span>';
    if (md_quote_expired($q)) return '<span class="tag">Expired</span>';
    if ($q['total'] === null) return '<span class="tag tag--out">Delivery fee needed</span>';
    return '<span class="tag tag--wait">Awaiting payment</span>';
}
function all_quotes() {
    $out = [];
    foreach (glob(md_dir('quotes') . '/*.json') ?: [] as $f) { $q = md_json_read($f); if ($q) $out[] = $q; }
    usort($out, function ($a, $b) { return strcmp($b['created'] . $b['id'], $a['created'] . $a['id']); });
    return $out;
}

/* Old General Merchandise pages still on the server (the shop is medical/surgical only). */
function gm_leftovers($limit = PHP_INT_MAX) {
    $list = md_json_read(MD_ROOT . '/lib/removed-gm.json');
    if (!$list) return [];
    $out = [];
    foreach ($list['products'] as $s) { if (preg_match('/^[a-z0-9-]+$/', $s) && is_dir(MD_ROOT . '/product/' . $s)) { $out[] = 'product/' . $s; if (count($out) >= $limit) return $out; } }
    foreach ($list['shop'] as $s) { if (preg_match('/^[a-z0-9-]+$/', $s) && is_dir(MD_ROOT . '/shop/' . $s)) { $out[] = 'shop/' . $s; if (count($out) >= $limit) return $out; } }
    foreach ($list['lists'] as $c) { if (preg_match('/^\d{3}(-\d{3})?$/', $c) && is_file(MD_ROOT . '/data/list/' . $c . '.json')) { $out[] = 'data/list/' . $c . '.json'; if (count($out) >= $limit) return $out; } }
    return $out;
}
function page_cleanup() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $dest = md_dir('removed-general-merchandise');
        $moved = 0; $t0 = microtime(true);
        foreach (gm_leftovers(3000) as $rel) {
            $to = $dest . '/' . str_replace('/', '__', $rel);
            if (@rename(MD_ROOT . '/' . $rel, $to)) $moved++;
            if (microtime(true) - $t0 > 20) break;
        }
        $left = count(gm_leftovers());
        flash('Moved ' . $moved . ' old General Merchandise page(s) off the website.' . ($left ? ' ' . $left . ' left - click the button again.' : ' All done.'));
    }
    go();
}

function page_home() {
    $qs = all_quotes();
    $s = md_settings(); $c = md_config();
    $need = count(array_filter($qs, function ($q) { return $q['status'] === 'quoted' && $q['total'] === null && !md_quote_expired($q); }));
    $wait = count(array_filter($qs, function ($q) { return $q['status'] === 'quoted' && $q['total'] !== null && !md_quote_expired($q); }));
    $paid = array_filter($qs, function ($q) { return $q['status'] === 'paid' && substr($q['paid_at'], 0, 7) === date('Y-m'); });
    $check = [
        [is_numeric($s['cape_town_delivery_fee'] ?? null) && is_numeric($s['nationwide_delivery_fee'] ?? null), 'Delivery fees set (needed for fully automatic quotes)', '?p=settings'],
        [$c && !md_cfg_problems($c), 'PayFast connected (online payment on quotes)', ''],
        [!empty($s['bank_account_number']), 'Bank details set (EFT option on quotes)', '?p=settings'],
        [!empty(admin_account()['hash']), 'Own admin password set', '?p=account'],
    ];
    $todo = '';
    foreach ($check as $x) $todo .= '<li>' . ($x[0] ? '✅ ' : '⚠️ ') . md_e($x[1]) . (!$x[0] && $x[2] ? ' — <a href="' . $x[2] . '">fix</a>' : '') . '</li>';
    $rows = '';
    foreach (array_slice($qs, 0, 12) as $q) $rows .= quote_row($q);
    layout('Dashboard', '<h1>Dashboard</h1><div class="stats">'
        . '<a class="stat" href="?p=quotes&f=need"><b>' . $need . '</b>Quotes needing a delivery fee</a>'
        . '<a class="stat" href="?p=quotes&f=wait"><b>' . $wait . '</b>Quotes awaiting payment</a>'
        . '<a class="stat" href="?p=quotes&f=paid"><b>' . count($paid) . '</b>Paid this month · ' . md_r(array_sum(array_column($paid, 'total'))) . '</a>'
        . '<a class="stat" href="?p=products"><b>' . count(md_search_index()) . '</b>Products online</a></div>'
        . (($gm = count(gm_leftovers())) ? '<div class="card" style="margin-top:14px;border:2px solid #8A5300"><h2>Finish removing General Merchandise</h2><p>' . $gm . ' old General Merchandise page(s) are still on the server. Visitors already see "no longer available", but removing them keeps the site and Google clean. They are moved to md-data (not deleted).</p><form method="post" action="?p=cleanup">' . csrf_field() . '<button class="btn">Remove old pages now</button></form></div>' : '')
        . '<div class="card" style="margin-top:14px"><h2>Setup</h2><ul>' . $todo . '</ul></div>'
        . '<div class="card"><h2>Latest quotes</h2>' . ($rows ? '<div class="tw"><table><tr><th>Quote</th><th>Date</th><th>Customer</th><th>Total</th><th>Status</th></tr>' . $rows . '</table></div>' : '<p class="muted">No quotes yet.</p>') . '</div>');
}
function quote_row(array $q) {
    return '<tr><td><a href="?p=quote&id=' . md_e($q['id']) . '"><b>' . md_e($q['id']) . '</b></a></td><td>' . md_e(substr($q['created'], 0, 16)) . '</td><td>'
        . md_e($q['customer']['organisation'] ?: $q['customer']['name']) . '</td><td>' . ($q['total'] === null ? '—' : md_r($q['total'])) . '</td><td>' . status_tag($q) . '</td></tr>';
}

function page_products() {
    $q = trim((string)($_GET['q'] ?? ''));
    $res = md_admin_search($q);
    $rows = '';
    foreach ($res as $r) {
        $rows .= '<tr><td>' . ($r['photo'] ? '<img class="thumb" src="' . md_e(md_photo_url($r['photo'])) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '') . '</td><td><a href="?p=product&slug=' . md_e($r['slug']) . '">' . md_e($r['name']) . '</a></td>'
            . '<td>' . ($r['price'] === null ? 'On request' : md_r($r['price'])) . '</td><td>' . ($r['out'] ? '<span class="tag tag--out">Out of stock</span>' : '<span class="tag tag--paid">In stock</span>') . '</td>'
            . '<td><a class="btn btn--ghost" style="margin:0" href="?p=product&slug=' . md_e($r['slug']) . '">Edit</a></td></tr>';
    }
    layout('Products', '<h1>Products</h1><div class="card"><form method="get"><input type="hidden" name="p" value="products"><label>Find a product (name or code)</label>'
        . '<input name="q" value="' . md_e($q) . '" placeholder="e.g. nitrile gloves, 99591" autofocus><button class="btn">Search</button> <a class="btn btn--ghost" href="?p=add">+ Add new product</a></form></div>'
        . ($q === '' ? '' : ($rows ? '<div class="card tw"><table><tr><th></th><th>Product</th><th>Price</th><th>Stock</th><th></th></tr>' . $rows . '</table>'
        . (count($res) >= 60 ? '<p class="muted">Showing the first 60 matches. Type more words to narrow it down.</p>' : '') . '</div>' : '<div class="card"><p>No products match "' . md_e($q) . '".</p></div>')));
}

function page_product() {
    $slug = (string)($_GET['slug'] ?? '');
    $p = md_admin_product($slug);
    if (!$p) { flash('Product not found.', false); go('p=products'); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['remove'])) { md_product_remove($slug); flash('Removed: ' . $p['name']); go('p=products'); }
        $name = trim(preg_replace('/\s+/', ' ', (string)$_POST['name']));
        if (mb_strlen($name) < 2) throw new RuntimeException('Enter the product name.');
        $photo = md_save_photo($_FILES['photo'] ?? [], $slug);
        md_product_update($slug, ['name' => mb_substr($name, 0, 160), 'price' => money_in($_POST['price'] ?? ''), 'out' => !empty($_POST['out']),
            'description' => mb_substr(trim((string)$_POST['description']), 0, 5000), 'photo' => $photo]);
        flash('Saved. The website shows the change straight away.');
        go('p=product&slug=' . rawurlencode($slug));
    }
    layout('Edit ' . $p['name'], '<p><a href="?p=products">← Products</a></p><h1>Edit product</h1><div class="card"><form method="post" enctype="multipart/form-data">' . csrf_field()
        . '<label>Product name<input name="name" required maxlength="160" value="' . md_e($p['name']) . '"></label>'
        . '<div class="row"><div><label>Price (R) — leave empty for "Price on request"<input name="price" inputmode="decimal" value="' . ($p['price'] === null ? '' : number_format((float)$p['price'], 2, '.', '')) . '"></label>'
        . '<label class="check"><input type="checkbox" name="out" value="1"' . ($p['out'] ? ' checked' : '') . '> Out of stock</label></div>'
        . '<div><label>Photo</label>' . ($p['photo'] ? '<img class="preview" src="' . md_e(md_photo_url($p['photo'])) . '" alt="" referrerpolicy="no-referrer">' : '<p class="muted">No photo yet.</p>')
        . '<label>Upload a new photo (JPG, PNG or WebP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label></div></div>'
        . '<label>Description (shown on the product page)<textarea name="description" maxlength="5000">' . md_e($p['description']) . '</textarea></label>'
        . '<p class="muted">Describe what the product is. No medical claims.</p>'
        . '<button class="btn">Save changes</button> <a class="btn btn--ghost" href="/product/' . md_e($slug) . '/" target="_blank">View on site ↗</a></form></div>'
        . '<div class="card"><h2>Remove product</h2><p class="muted">Takes it off the website (shop, search and its page). A backup is kept.</p><form method="post" onsubmit="return confirm(\'Remove this product from the website?\')">' . csrf_field()
        . '<button class="btn btn--danger" name="remove" value="1">Remove from website</button></form></div>');
}

function page_add() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim(preg_replace('/\s+/', ' ', (string)$_POST['name']));
        if (mb_strlen($name) < 2) throw new RuntimeException('Enter the product name.');
        $photo = md_save_photo($_FILES['photo'] ?? [], $name);
        $slug = md_product_add((string)$_POST['cat'], ['name' => mb_substr($name, 0, 160), 'price' => money_in($_POST['price'] ?? ''), 'out' => !empty($_POST['out']),
            'description' => mb_substr(trim((string)$_POST['description']), 0, 5000), 'photo' => $photo]);
        flash('Product added and live on the website.');
        go('p=product&slug=' . rawurlencode($slug));
    }
    $opts = ''; $cats = md_categories();
    foreach ($cats as $code => $c) {
        $depth = substr_count($code, '-');
        if ($depth === 0) { $opts .= '<optgroup label="' . md_e($c['name']) . '">'; continue; }
        $opts .= '<option value="' . md_e($code) . '">' . str_repeat('— ', $depth - 1) . md_e($c['name']) . '</option>';
    }
    layout('Add product', '<h1>Add a product</h1><div class="card"><form method="post" enctype="multipart/form-data">' . csrf_field()
        . '<label>Category<select name="cat" required><option value="">Choose…</option>' . $opts . '</select></label>'
        . '<label>Product name<input name="name" required maxlength="160" placeholder="e.g. NITRILE GLOVES BLUE MEDIUM 100"></label>'
        . '<div class="row"><div><label>Price (R) — empty = "Price on request"<input name="price" inputmode="decimal"></label><label class="check"><input type="checkbox" name="out" value="1"> Out of stock</label></div>'
        . '<div><label>Photo (JPG, PNG or WebP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label></div></div>'
        . '<label>Description<textarea name="description" maxlength="5000"></textarea></label>'
        . '<button class="btn">Add product</button></form></div>');
}

function page_quotes() {
    $f = $_GET['f'] ?? '';
    $qs = array_filter(all_quotes(), function ($q) use ($f) {
        if ($f === 'paid') return $q['status'] === 'paid';
        if ($f === 'wait') return $q['status'] === 'quoted' && $q['total'] !== null && !md_quote_expired($q);
        if ($f === 'need') return $q['status'] === 'quoted' && $q['total'] === null && !md_quote_expired($q);
        return true;
    });
    $rows = ''; foreach ($qs as $q) $rows .= quote_row($q);
    $tabs = '';
    foreach (['' => 'All', 'need' => 'Delivery fee needed', 'wait' => 'Awaiting payment', 'paid' => 'Paid'] as $k => $l) $tabs .= '<a href="?p=quotes&f=' . $k . '"' . ($f === $k ? ' style="background:#0B6E78;color:#fff"' : '') . '>' . $l . '</a>';
    layout('Quotes', '<h1>Quotes &amp; invoices</h1><nav class="nav">' . $tabs . '</nav><div class="card tw">' . ($rows ? '<table><tr><th>Quote</th><th>Date</th><th>Customer</th><th>Total</th><th>Status</th></tr>' . $rows . '</table>' : '<p class="muted">Nothing here.</p>') . '</div>');
}

function page_quote() {
    $id = (string)($_GET['id'] ?? '');
    $q = md_quote_load($id);
    if (!$q) { flash('Quote not found.', false); go('p=quotes'); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a = $_POST['a'] ?? '';
        if ($a === 'fee' && $q['status'] === 'quoted') {
            $fee = money_in($_POST['fee'] ?? '');
            if ($fee === null) throw new RuntimeException('Enter the delivery fee (0 for free).');
            $q['delivery_fee'] = $fee; $q['delivery_label'] = preg_replace('/ — cost to be confirmed$/', '', $q['delivery_label']);
            $q['valid_until'] = date('Y-m-d', strtotime('+' . max(1, (int)md_settings()['quote_valid_days']) . ' days'));
            md_quote_totals($q); $q['history'][] = [md_now(), 'Delivery fee set to ' . md_r($fee)];
            md_quote_save($q);
            $s = md_settings();
            md_send_mail($q['customer']['email'], 'Updated quote ' . $q['id'] . ' - ready to pay', "Hi {$q['customer']['name']},\n\nWe've confirmed your delivery cost. Your updated quote is attached (total " . md_r($q['total']) . ").\n\nPay securely online:\n" . md_quote_url($q) . "\n\n" . ($s['trading_name'] ?? ''), [$q['id'] . '.pdf' => md_doc_pdf($q, 'quote')]);
            flash('Delivery fee saved. The customer was emailed the updated quote with a payment link.');
        } elseif ($a === 'paid' && $q['status'] === 'quoted' && $q['total'] !== null) {
            md_quote_mark_paid($q['id'], 'EFT', mb_substr(trim((string)($_POST['ref'] ?? '')), 0, 60));
            flash('Marked as paid. The invoice was emailed to the customer.');
        } elseif ($a === 'cancel' && $q['status'] === 'quoted') {
            $q['status'] = 'cancelled'; $q['history'][] = [md_now(), 'Cancelled in admin']; md_quote_save($q); flash('Quote cancelled.');
        } elseif ($a === 'resend') {
            $paid = $q['status'] === 'paid';
            md_send_mail($q['customer']['email'], ($paid ? 'Invoice ' . $q['invoice_no'] : 'Quote ' . $q['id']) . ' - ' . (md_settings()['trading_name'] ?? ''), "Hi {$q['customer']['name']},\n\nPlease find your " . ($paid ? 'invoice' : 'quote') . " attached.\nView online: " . md_quote_url($q) . "\n",
                [($paid ? $q['invoice_no'] : $q['id']) . '.pdf' => md_doc_pdf($q, $paid ? 'invoice' : 'quote')]);
            flash('Emailed to ' . $q['customer']['email'] . '.');
        }
        go('p=quote&id=' . rawurlencode($id));
    }
    $c = $q['customer']; $lines = '';
    foreach ($q['lines'] as $l) $lines .= '<tr><td>' . md_e($l['qty']) . ' × ' . md_e($l['name']) . '</td><td>' . md_r($l['unit']) . '</td><td><b>' . md_r($l['total']) . '</b></td></tr>';
    $hist = ''; foreach ($q['history'] as $h) $hist .= '<li>' . md_e($h[0]) . ' — ' . md_e($h[1]) . '</li>';
    $link = md_quote_url($q);
    $actions = '';
    if ($q['status'] === 'quoted' && $q['total'] === null) $actions .= '<div class="card"><h2>Set delivery fee</h2><form method="post">' . csrf_field() . '<input type="hidden" name="a" value="fee"><label>Delivery fee (R)<input name="fee" inputmode="decimal" required placeholder="e.g. 150"></label><button class="btn">Save &amp; email customer a payment link</button></form></div>';
    if ($q['status'] === 'quoted' && $q['total'] !== null) $actions .= '<div class="card"><h2>Received an EFT payment?</h2><p class="muted">Only when the money is in your bank account.</p><form method="post" onsubmit="return confirm(\'Mark as PAID and email the invoice?\')">' . csrf_field() . '<input type="hidden" name="a" value="paid"><label>Bank reference (optional)<input name="ref" maxlength="60"></label><button class="btn">Mark as paid &amp; send invoice</button></form></div>';
    $actions .= '<div class="card"><form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="a" value="resend"><button class="btn btn--ghost">Email ' . ($q['status'] === 'paid' ? 'invoice' : 'quote') . ' again</button></form> '
        . ($q['status'] === 'quoted' ? '<form method="post" style="display:inline" onsubmit="return confirm(\'Cancel this quote?\')">' . csrf_field() . '<input type="hidden" name="a" value="cancel"><button class="btn btn--danger">Cancel quote</button></form>' : '') . '</div>';
    layout('Quote ' . $q['id'], '<p><a href="?p=quotes">← Quotes</a></p><h1>Quote ' . md_e($q['id']) . ' ' . status_tag($q) . '</h1>'
        . '<div class="row"><div class="card"><h2>Customer</h2><p><b>' . md_e($c['name']) . '</b>' . ($c['organisation'] ? '<br>' . md_e($c['organisation']) : '') . '<br><a href="tel:' . md_e($c['phone']) . '">' . md_e($c['phone']) . '</a> · <a href="https://wa.me/' . md_e('27' . ltrim(preg_replace('/\D/', '', $c['phone']), '0')) . '" target="_blank">WhatsApp</a><br><a href="mailto:' . md_e($c['email']) . '">' . md_e($c['email']) . '</a></p>'
        . '<p>' . ($q['method'] === 'collect' ? 'Collect from Khayelitsha' : 'Deliver to: ' . md_e($c['address'] . ', ' . $c['city'] . ', ' . $c['postal_code'])) . '</p>' . ($c['notes'] ? '<p><b>Notes:</b> ' . md_e($c['notes']) . '</p>' : '') . '</div>'
        . '<div class="card"><h2>Documents</h2><p><a class="btn btn--ghost" href="' . md_e(str_replace('/q/?', '/q/pdf.php?', $link)) . '&doc=quote" target="_blank">Quote PDF</a> '
        . ($q['status'] === 'paid' ? '<a class="btn btn--ghost" href="' . md_e(str_replace('/q/?', '/q/pdf.php?', $link)) . '&doc=invoice" target="_blank">Invoice PDF</a>' : '') . '</p><p class="muted">Customer link: <a href="' . md_e($link) . '" target="_blank">open</a></p><h2>History</h2><ul>' . $hist . '</ul></div></div>'
        . '<div class="card tw"><table><tr><th>Item</th><th>Unit</th><th>Total</th></tr>' . $lines
        . '<tr><td>' . md_e($q['delivery_label']) . '</td><td></td><td>' . ($q['delivery_fee'] === null ? 'To confirm' : md_r($q['delivery_fee'])) . '</td></tr><tr><td><b>TOTAL</b></td><td></td><td><b>' . ($q['total'] === null ? '—' : md_r($q['total'])) . '</b></td></tr></table>'
        . ($q['skipped'] ? '<p class="muted">Not included: ' . md_e(implode(', ', array_map(function ($x) { return $x['name'] . ' (' . $x['why'] . ')'; }, $q['skipped']))) . '</p>' : '') . '</div>' . $actions);
}

function page_settings() {
    $fields = [
        'Contact' => [['phone_1', 'Main phone & WhatsApp (shown first)'], ['whatsapp', 'WhatsApp number in international format, digits only (e.g. 27747423962)'], ['phone_2', 'Alternative phone (empty = hide)'], ['email', 'Email'], ['hours', 'Trading hours']],
        'Delivery & quotes' => [['cape_town_delivery_fee', 'Cape Town delivery fee (R) — empty = confirm per quote', 'num'], ['nationwide_delivery_fee', 'Nationwide courier fee (R) — empty = confirm per quote', 'num'],
            ['free_delivery_from', 'Free delivery from (R)', 'num'], ['cape_town_postcodes', 'Cape Town postal codes (ranges)'], ['cut_off_time', 'Next-day cut-off time'], ['quote_valid_days', 'Quotes valid for (days)', 'int']],
        'Bank details for EFT' => [['bank_name', 'Bank'], ['bank_account_name', 'Account name'], ['bank_account_number', 'Account number'], ['bank_branch_code', 'Branch code'], ['bank_account_type', 'Account type']],
        'Legal' => [['directors', 'Director name(s)'], ['info_officer', 'POPIA Information Officer']],
    ];
    $s = md_settings();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ch = [];
        foreach ($fields as $group) foreach ($group as $f) {
            $v = trim((string)($_POST[$f[0]] ?? ''));
            if (($f[2] ?? '') === 'num') $v = money_in($v);
            elseif (($f[2] ?? '') === 'int') $v = max(1, min(60, (int)$v));
            elseif ($f[0] === 'whatsapp') $v = preg_replace('/\D/', '', $v);
            else $v = mb_substr($v, 0, 200);
            $ch[$f[0]] = $v;
        }
        md_settings_save($ch);
        flash('Settings saved. The website uses them straight away.');
        go('p=settings');
    }
    $html = '';
    foreach ($fields as $g => $group) {
        $html .= '<div class="card"><h2>' . md_e($g) . '</h2>';
        foreach ($group as $f) {
            $v = $s[$f[0]] ?? '';
            if (($f[2] ?? '') === 'num' && is_numeric($v)) $v = number_format((float)$v, 2, '.', '');
            $html .= '<label>' . md_e($f[1]) . '<input name="' . $f[0] . '" value="' . md_e($v === null ? '' : $v) . '"></label>';
        }
        $html .= '</div>';
    }
    layout('Settings', '<h1>Settings</h1><form method="post">' . csrf_field() . $html . '<button class="btn">Save settings</button></form>');
}

function page_account() {
    $a = admin_account();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $user = trim((string)($_POST['user'] ?? ''));
        if (!admin_check($a['username'], $cur)) throw new RuntimeException('Current password is wrong.');
        if (strlen($new) < 10) throw new RuntimeException('New password must be at least 10 characters.');
        if (!preg_match('/^[A-Za-z0-9._@-]{3,60}$/', $user)) throw new RuntimeException('Username: 3–60 letters or numbers.');
        md_json_write(MD_DATA . '/admin.json', ['username' => $user, 'hash' => password_hash($new, PASSWORD_DEFAULT), 'password' => ''], false);
        flash('Login details changed.');
        go('p=account');
    }
    layout('Password', '<h1>Admin login details</h1><div class="card"><form method="post">' . csrf_field()
        . '<label>Username<input name="user" required value="' . md_e($a['username']) . '"></label>'
        . '<label>Current password<input type="password" name="current" required autocomplete="current-password"></label>'
        . '<label>New password (at least 10 characters)<input type="password" name="new" required minlength="10" autocomplete="new-password"></label>'
        . '<button class="btn">Save</button></form></div>');
}
