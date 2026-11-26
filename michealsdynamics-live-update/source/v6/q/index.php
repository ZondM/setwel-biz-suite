<?php
/* Customer's quote page: status, download quote / invoice, pay online or by EFT. */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';

$q = md_quote_access($_GET['id'] ?? '', $_GET['t'] ?? '');
$s = md_settings();
$help = 'Questions about payment? WhatsApp <a href="https://wa.me/' . md_e($s['whatsapp'] ?? '') . '">' . md_e($s['phone_1'] ?? '') . '</a> or email <a href="mailto:' . md_e($s['email'] ?? '') . '">' . md_e($s['email'] ?? '') . '</a>.';
if (!$q) { http_response_code(404); md_page('Quote not found', '<div class="card"><h1>Quote not found</h1><p class="err">This link is not valid. Please use the link in your quote email.</p><p class="muted">' . $help . '</p></div>'); exit; }

$t = '&t=' . rawurlencode($q['token']); $id = rawurlencode($q['id']);
$cfg = md_config();
$canPay = $q['status'] === 'quoted' && !md_quote_expired($q) && $q['total'] !== null && $q['total'] >= 5 && $cfg && !md_cfg_problems($cfg);
$rows = '';
foreach ($q['lines'] as $l) $rows .= '<tr><td>' . md_e($l['qty']) . ' &times; ' . md_e($l['name']) . '</td><td style="text-align:right;white-space:nowrap">' . md_r($l['total']) . '</td></tr>';
$rows .= '<tr><td>' . md_e($q['delivery_label']) . '</td><td style="text-align:right">' . ($q['delivery_fee'] === null ? 'To confirm' : ($q['delivery_fee'] == 0 ? 'Free' : md_r($q['delivery_fee']))) . '</td></tr>';

$status = ['quoted' => md_quote_expired($q) ? 'Expired' : 'Waiting for payment', 'paid' => 'Paid - thank you', 'cancelled' => 'Cancelled'][$q['status']] ?? $q['status'];
$body = '<div class="card"><h1>' . ($q['status'] === 'paid' ? 'Invoice ' . md_e($q['invoice_no']) : 'Quote ' . md_e($q['id'])) . '</h1>';
if (!empty($_GET['paid']) && $q['status'] !== 'paid') $body .= '<p class="ok">Thank you! Your payment is being confirmed by PayFast. Your invoice will be emailed to you in a few minutes. Refresh this page to download it.</p>';
$body .= '<dl><dt>Status</dt><dd>' . md_e($status) . '</dd><dt>Name</dt><dd>' . md_e($q['customer']['name']) . '</dd>'
    . ($q['status'] === 'quoted' ? '<dt>Valid until</dt><dd>' . md_e(date('d M Y', strtotime($q['valid_until']))) . '</dd>' : '') . '</dl>'
    . '<table style="width:100%;border-collapse:collapse;margin:14px 0">' . $rows . '</table>'
    . '<p class="amt">' . ($q['total'] === null ? 'Total to be confirmed' : md_r($q['total'])) . '</p><p class="muted">Prices in ZAR. No VAT charged (not VAT registered).</p>';
if ($q['status'] === 'paid') {
    $body .= '<a class="btn" href="pdf.php?id=' . $id . $t . '&doc=invoice">Download invoice (PDF)</a>';
} elseif ($canPay) {
    $body .= '<a class="btn" href="pay.php?id=' . $id . $t . '">Pay ' . md_r($q['total']) . ' now (card or instant EFT)</a>';
} elseif (md_quote_expired($q)) {
    $body .= '<p class="err">This quote has expired. Prices may have changed.</p><a class="btn" href="/cart/">Get a new quote</a>';
} elseif ($q['total'] === null && $q['status'] === 'quoted') {
    $body .= '<p class="ok">We are confirming the delivery cost for your area and will email you a payment link shortly.</p>';
}
$body .= '<a class="btn btn--ghost" href="pdf.php?id=' . $id . $t . '&doc=quote">Download quote (PDF)</a></div>';
if ($q['status'] === 'quoted' && !md_quote_expired($q) && $q['total'] !== null && !empty($s['bank_account_number'])) {
    $body .= '<div class="card"><h1 style="font-size:1.15rem">Prefer bank EFT?</h1><dl>'
        . '<dt>Bank</dt><dd>' . md_e($s['bank_name']) . '</dd><dt>Account name</dt><dd>' . md_e($s['bank_account_name']) . '</dd>'
        . '<dt>Account no.</dt><dd>' . md_e($s['bank_account_number']) . '</dd><dt>Branch code</dt><dd>' . md_e($s['bank_branch_code']) . '</dd>'
        . '<dt>Reference</dt><dd>' . md_e($q['id']) . '</dd></dl><p class="muted">Your invoice is emailed once the payment reflects in our account.</p></div>';
}
$body .= '<p class="muted">' . $help . '</p>';
md_page($q['status'] === 'paid' ? 'Invoice ' . $q['invoice_no'] : 'Quote ' . $q['id'], $body);
