<?php
/* Creates a quote from the Order Assistant on the cart page. Prices are always taken from the server's product data. */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function out($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['error' => 'Use POST']);
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) out(400, ['error' => 'Invalid request']);
if (!empty($in['website'])) out(200, ['error' => 'Thank you']);                       // spam trap
if (!md_rate_limit('quote', 12, 3600)) out(429, ['error' => 'Too many quotes from this connection. Please try again later or WhatsApp us.']);

$f = function ($k, $max = 160) use ($in) { return trim(mb_substr(preg_replace('/[\x00-\x1F\x7F<>]/u', ' ', (string)($in['customer'][$k] ?? '')), 0, $max)); };
$cust = [
    'name' => $f('name', 100), 'organisation' => $f('organisation'), 'phone' => $f('phone', 30), 'email' => $f('email'),
    'address' => $f('address', 200), 'city' => $f('city', 120), 'postal_code' => $f('postal_code', 4), 'notes' => $f('notes', 1000),
];
$method = ($in['method'] ?? '') === 'collect' ? 'collect' : 'deliver';
$err = [];
if (mb_strlen($cust['name']) < 2) $err[] = 'name';
if (!filter_var($cust['email'], FILTER_VALIDATE_EMAIL)) $err[] = 'email';
if (strlen(preg_replace('/\D/', '', $cust['phone'])) < 9) $err[] = 'phone';
if ($method === 'deliver' && ($cust['address'] === '' || $cust['city'] === '' || !preg_match('/^\d{4}$/', $cust['postal_code']))) $err[] = 'address';
if (empty($in['consent'])) $err[] = 'consent';
if ($err) out(422, ['error' => 'Please complete: ' . implode(', ', $err), 'fields' => $err]);
$items = array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 200);
if (!$items) out(422, ['error' => 'Your order list is empty.']);

try {
    $q = md_quote_create($items, $cust, $method);
} catch (RuntimeException $e) {
    out(422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('quote error: ' . $e->getMessage());
    out(500, ['error' => 'Sorry, the quote could not be created. Please try again or WhatsApp us.']);
}
$s = md_settings();
out(200, [
    'id' => $q['id'], 'total' => $q['total'], 'goods' => $q['goods'], 'delivery' => $q['delivery_fee'], 'delivery_label' => $q['delivery_label'],
    'valid_until' => date('d M Y', strtotime($q['valid_until'])), 'skipped' => $q['skipped'], 'lines' => count($q['lines']),
    'view' => '/q/?id=' . rawurlencode($q['id']) . '&t=' . $q['token'],
    'pdf' => '/q/pdf.php?id=' . rawurlencode($q['id']) . '&t=' . $q['token'],
    'pay' => $q['total'] !== null && $q['total'] >= 5 && md_config() && !md_cfg_problems(md_config()) ? '/q/pay.php?id=' . rawurlencode($q['id']) . '&t=' . $q['token'] : null,
    'eft' => !empty($s['bank_account_number']),
]);
