<?php
/* Sends the customer to PayFast for the exact quote total. */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';
$q = md_quote_access($_GET['id'] ?? '', $_GET['t'] ?? '');
$c = md_config();
$back = $q ? 'index.php?id=' . rawurlencode($q['id']) . '&t=' . rawurlencode($q['token']) : '/cart/';
if (!$q || $q['status'] !== 'quoted' || md_quote_expired($q) || $q['total'] === null || $q['total'] < 5 || !$c || md_cfg_problems($c)) { header('Location: ' . $back); exit; }
$amount = number_format($q['total'], 2, '.', '');
$name = preg_split('/\s+/', trim($q['customer']['name']), 2);
$site = rtrim($c['site_url'], '/');
$data = [
    'merchant_id' => (string)$c['merchant_id'], 'merchant_key' => (string)$c['merchant_key'],
    'return_url' => $site . '/q/' . $back . '&paid=1', 'cancel_url' => $site . '/q/' . $back, 'notify_url' => $site . '/pay/notify.php',
    'name_first' => mb_substr($name[0], 0, 100), 'name_last' => mb_substr($name[1] ?? '', 0, 100), 'email_address' => $q['customer']['email'],
    'm_payment_id' => $q['id'], 'amount' => $amount, 'item_name' => mb_substr('Quote ' . $q['id'] . ' - ' . (md_settings()['trading_name'] ?? 'Micheals Dynamics'), 0, 100),
    'custom_str1' => md_pay_sig($c, $q['id'], $amount),
];
$data['signature'] = md_pf_signature($data, $c['passphrase'] ?? '');
$fields = '';
foreach ($data as $k => $v) $fields .= '<input type="hidden" name="' . md_e($k) . '" value="' . md_e($v) . '">';
md_page('Pay ' . $q['id'], '<div class="card"><h1>Pay quote ' . md_e($q['id']) . '</h1><p class="amt">' . md_r($q['total']) . '</p>'
    . '<form id="pf" action="https://' . md_pf_host($c) . '/eng/process" method="post">' . $fields
    . '<button class="btn" type="submit">Continue to secure payment (PayFast)</button></form>'
    . '<p class="muted">Card or instant EFT. We never see your card details.</p>'
    . (!empty($c['sandbox']) ? '<p class="err">TEST MODE: no real money will be taken.</p>' : '') . '</div>');
