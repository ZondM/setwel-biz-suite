<?php
/* Quote and invoice PDFs, and what happens when a quote is created or paid. */
if (!defined('MD_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/pdf.php';

function md_doc_pdf(array $q, $kind) {
    $s = md_settings();
    $inv = $kind === 'invoice';
    $pdf = new MDPdf();
    $L = 40; $R = MDPdf::W - 40; $teal = [11, 110, 120]; $ink = [16, 32, 42]; $muted = [90, 106, 112];
    $title = $inv ? 'INVOICE' : 'QUOTATION';
    $number = $inv ? $q['invoice_no'] : $q['id'];

    $header = function () use ($pdf, $s, $L, $R, $teal, $ink, $muted, $title, $number) {
        $pdf->addPage();
        $pdf->rect(0, 0, MDPdf::W, 6, $teal);
        $pdf->font('B', 19); $pdf->color(...$teal); $pdf->text($L, 44, $s['trading_name'] ?? 'Micheals Dynamics');
        $pdf->font('R', 8.5); $pdf->color(...$muted);
        $y = 58;
        $phones = trim(($s['phone_1'] ?? '') . (!empty($s['phone_2']) ? '  /  ' . $s['phone_2'] : ''));
        foreach ([$s['business_name'] ?? '', 'Reg. no. ' . ($s['reg_no'] ?? '') . '   |   SAHPRA licence ' . ($s['sahpra_no'] ?? ''),
                  $s['address'] ?? '', 'Tel / WhatsApp: ' . $phones . '   |   ' . ($s['email'] ?? ''), 'Not VAT registered - no VAT charged'] as $l) {
            $pdf->text($L, $y, $l); $y += 11;
        }
        $pdf->font('B', 20); $pdf->color(...$ink); $pdf->textRight($R, 44, $title);
        $pdf->font('B', 10); $pdf->textRight($R, 60, ($title === 'INVOICE' ? 'Invoice no. ' : 'Quote no. ') . $number);
        $pdf->line($L, 120, $R, 120, [220, 228, 230], 1);
        return 134;
    };

    $y = $header();
    // Details: right column dates/status, left column customer
    $pdf->font('R', 9); $pdf->color(...$ink);
    $meta = $inv
        ? [['Invoice date', date('d M Y', strtotime($q['paid_at']))], ['Quote no.', $q['id']], ['Payment', $q['paid_method'] . ($q['paid_ref'] ? ' (' . $q['paid_ref'] . ')' : '')], ['Status', 'PAID']]
        : [['Quote date', date('d M Y', strtotime($q['created']))], ['Valid until', date('d M Y', strtotime($q['valid_until']))], ['Reference', $q['id']]];
    $my = $y;
    foreach ($meta as $m) { $pdf->font('R', 9); $pdf->color(...$muted); $pdf->text($R - 190, $my, $m[0]); $pdf->font('B', 9); $pdf->color(...$ink); $pdf->textRight($R, $my, $m[1]); $my += 14; }

    $c = $q['customer'];
    $pdf->font('B', 9); $pdf->color(...$muted); $pdf->text($L, $y, $inv ? 'BILLED TO' : 'PREPARED FOR');
    $pdf->font('R', 9.5); $pdf->color(...$ink);
    $cy = $y + 14;
    $addr = $q['method'] === 'collect' ? 'Collection from Khayelitsha' : trim($c['address'] . ', ' . $c['city'] . ', ' . $c['postal_code'], ', ');
    foreach (array_filter([$c['organisation'] ?? '', $c['name'], $c['phone'] . '   ' . $c['email'], ($q['method'] === 'collect' ? '' : 'Deliver to: ') . $addr]) as $l) {
        foreach ($pdf->wrap($l, 300) as $w) { $pdf->text($L, $cy, $w); $cy += 12; }
    }
    $y = max($cy, $my) + 14;

    // Items table
    $cols = ['#' => $L, 'Item' => $L + 22, 'Qty' => $R - 190, 'Unit price' => $R - 80, 'Total' => $R];
    $thead = function ($y) use ($pdf, $L, $R, $teal, $cols) {
        $pdf->rect($L, $y, $R - $L, 20, [232, 243, 244]);
        $pdf->font('B', 8.5); $pdf->color(...$teal);
        $pdf->text($cols['#'] + 4, $y + 13, '#'); $pdf->text($cols['Item'], $y + 13, 'ITEM');
        $pdf->textRight($cols['Qty'], $y + 13, 'QTY'); $pdf->textRight($cols['Unit price'], $y + 13, 'UNIT PRICE'); $pdf->textRight($cols['Total'] - 4, $y + 13, 'TOTAL');
        return $y + 30;
    };
    $y = $thead($y);
    $n = 0;
    foreach ($q['lines'] as $l) {
        $n++;
        $pdf->font('R', 9);
        $name = $l['name'] . ($l['sku'] ? '  [' . $l['sku'] . ']' : '') . ($l['pct'] ? '  (less ' . rtrim(rtrim(number_format($l['pct'], 2), '0'), '.') . '% bulk discount)' : '');
        $rows = $pdf->wrap($name, ($cols['Qty'] - 40) - $cols['Item']);
        $h = count($rows) * 11.5;
        if ($y + $h > MDPdf::H - 150) { $y = $thead($header()); }
        $pdf->color(...$ink);
        $pdf->text($cols['#'] + 4, $y, (string)$n);
        foreach ($rows as $i => $r) $pdf->text($cols['Item'], $y + $i * 11.5, $r);
        $pdf->textRight($cols['Qty'], $y, (string)$l['qty']);
        $pdf->textRight($cols['Unit price'], $y, md_r($l['unit']));
        $pdf->font('B', 9); $pdf->textRight($cols['Total'] - 4, $y, md_r($l['total']));
        $y += $h + 4;
        $pdf->line($L, $y - 8, $R, $y - 8, [235, 240, 241], 0.5);
    }

    // Totals
    if ($y > MDPdf::H - 230) $y = $header() + 10;
    $y += 6;
    $tot = function ($label, $value, $bold = false) use ($pdf, $R, &$y, $ink) {
        $pdf->font($bold ? 'B' : 'R', $bold ? 11 : 9.5); $pdf->color(...$ink);
        $pdf->textRight($R - 110, $y, $label); $pdf->textRight($R - 4, $y, $value); $y += $bold ? 18 : 14;
    };
    if ($q['discount'] > 0) $tot('Bulk discount included', '-' . md_r($q['discount']));
    $tot('Products', md_r($q['goods']));
    $tot('Delivery: ' . $q['delivery_label'], $q['delivery_fee'] === null ? 'To be confirmed' : ($q['delivery_fee'] == 0 ? 'Free' : md_r($q['delivery_fee'])));
    $pdf->line($R - 260, $y - 8, $R, $y - 8, [16, 32, 42], 0.8);
    $y += 4;
    $tot($inv ? 'TOTAL PAID (ZAR)' : 'TOTAL (ZAR)', $q['total'] === null ? 'To be confirmed' : md_r($q['total']), true);
    $pdf->font('R', 8); $pdf->color(...$muted); $pdf->textRight($R - 4, $y - 4, 'No VAT charged - supplier is not registered for VAT');
    $y += 14;

    $para = function ($head, $text, $boldHead = true) use ($pdf, $L, $R, &$y, $ink, $teal) {
        if ($y > MDPdf::H - 90) return;
        if ($head) { $pdf->font('B', 10); $pdf->color(...$teal); $pdf->text($L, $y, $head); $y += 14; }
        $pdf->font('R', 9); $pdf->color(...$ink);
        foreach ($pdf->wrap($text, $R - $L) as $w) { $pdf->text($L, $y, $w); $y += 12; }
        $y += 6;
    };
    if (!empty($q['skipped'])) {
        $para('Not included in this quote', implode('; ', array_map(function ($x) { return $x['name'] . ' (' . $x['why'] . ')'; }, $q['skipped'])) . '. Contact us if you need these items.');
    }
    if ($inv) {
        $para('Payment received - thank you', 'This invoice confirms full payment of ' . md_r($q['total']) . ' for quote ' . $q['id'] . '. We will let you know when your order is dispatched.');
    } else {
        if ($q['total'] !== null) {
            $para('How to pay', 'Pay online by card or instant EFT (PayFast): ' . md_quote_url($q) . "\nYour order is processed as soon as payment is received.");
            if (!empty($s['bank_account_number'])) {
                $para('Or pay by bank EFT', 'Bank: ' . $s['bank_name'] . '   |   Account name: ' . $s['bank_account_name'] . "\nAccount no.: " . $s['bank_account_number']
                    . '   |   Branch code: ' . $s['bank_branch_code'] . '   |   Type: ' . $s['bank_account_type'] . "\nReference: " . $q['id'] . '   (EFT orders are processed once the money reflects.)');
            }
        } else {
            $para('Delivery cost', 'We will confirm the delivery cost for your area by email, with a link to pay.');
        }
    }
    $para('Terms', 'Prices in South African Rand. ' . ($inv ? '' : 'This quote is valid until ' . date('d M Y', strtotime($q['valid_until'])) . ' and subject to stock availability. ')
        . 'Sterile items and opened packs cannot be returned unless faulty. Product information is for identification only and is not medical advice. '
        . 'Questions about payment? WhatsApp ' . ($s['phone_1'] ?? '') . ' or email ' . ($s['email'] ?? '') . '.');

    // Page numbers
    $total = $pdf->pageCount();
    for ($i = 1; $i <= $total; $i++) {
        $pdf->setPage($i); $pdf->font('R', 7.5); $pdf->color(...$muted);
        $pdf->text($L, MDPdf::H - 24, ($s['business_name'] ?? '') . '  |  ' . $title . ' ' . $number);
        $pdf->textRight($R, MDPdf::H - 24, 'Page ' . $i . ' of ' . $total);
    }
    return $pdf->output($title . ' ' . $number);
}

/* Create a quote from cart items + customer details. Returns the saved quote. */
function md_quote_create(array $items, array $cust, $method) {
    $priced = md_price_items($items);
    if (!$priced['lines']) throw new RuntimeException('None of the items in your order can be quoted online right now. Please contact us.');
    $d = md_delivery($method, $cust['postal_code'] ?? '', $priced['goods']);
    $s = md_settings();
    $q = [
        'id' => 'Q' . date('ymd') . '-' . md_next_number('quote'),
        'token' => bin2hex(random_bytes(16)),
        'created' => md_now(),
        'valid_until' => date('Y-m-d', strtotime('+' . max(1, (int)$s['quote_valid_days']) . ' days')),
        'status' => 'quoted',
        'customer' => $cust, 'method' => $method,
        'lines' => $priced['lines'], 'skipped' => $priced['skipped'], 'discount' => $priced['discount'],
        'delivery_label' => $d['label'], 'delivery_fee' => $d['fee'],
        'invoice_no' => null, 'paid_at' => null, 'paid_method' => null, 'paid_ref' => null, 'history' => [[md_now(), 'Quote created on website']],
    ];
    md_quote_totals($q);
    md_quote_save($q);
    $pdf = md_doc_pdf($q, 'quote');
    $c = $q['customer'];
    $payLine = $q['total'] !== null ? "Pay securely online (card or instant EFT):\n" . md_quote_url($q) . "\n" : "We'll confirm the delivery cost for your area by email, with a link to pay.\n";
    md_send_mail($c['email'], 'Your quote ' . $q['id'] . ' from ' . ($s['trading_name'] ?? 'Micheals Dynamics'),
        "Hi {$c['name']},\n\nThank you for your order request. Your quote {$q['id']} is attached" . ($q['total'] !== null ? ' (total ' . md_r($q['total']) . ')' : '') . ".\n\n"
        . $payLine . "\nYou can also view your quote, pay and download your invoice here:\n" . md_quote_url($q) . "\n\n"
        . "The quote is valid until " . date('d M Y', strtotime($q['valid_until'])) . ".\nOnly need help with payment? WhatsApp " . ($s['phone_1'] ?? '') . ".\n\n" . ($s['trading_name'] ?? ''),
        [$q['id'] . '.pdf' => $pdf]);
    md_send_mail(md_owner_email(), 'New website quote ' . $q['id'] . ' - ' . ($c['organisation'] ?: $c['name']) . ' - ' . ($q['total'] !== null ? md_r($q['total']) : 'delivery to confirm'),
        "A customer created a quote on the website.\n\nCustomer: {$c['name']}" . ($c['organisation'] ? " ({$c['organisation']})" : '') . "\nPhone: {$c['phone']}\nEmail: {$c['email']}\n"
        . ($method === 'collect' ? "Collect\n" : "Deliver to: {$c['address']}, {$c['city']}, {$c['postal_code']}\n")
        . "Total: " . ($q['total'] !== null ? md_r($q['total']) : 'delivery cost to confirm in Admin > Quotes') . "\nNotes: " . ($c['notes'] ?: '-') . "\n\nNo action needed until it is paid, unless the delivery cost must be confirmed.",
        [$q['id'] . '.pdf' => $pdf], $c['email']);
    return $q;
}

/* Mark a quote as paid, create the invoice and email it. Safe to call twice. */
function md_quote_mark_paid($id, $method, $ref, $amount = null) {
    md_lock();
    $q = md_quote_load($id);
    if (!$q || $q['status'] === 'paid') return $q;
    if ($amount !== null && $q['total'] !== null && abs((float)$amount - $q['total']) > 0.01) {
        md_send_mail(md_owner_email(), "WARNING: payment for $id does not match the quote",
            "A payment of " . md_r($amount) . " was received for quote $id, but the quote total is " . md_r($q['total']) . ".\nPlease check before dispatching.");
        return $q;
    }
    $q['status'] = 'paid';
    $q['paid_at'] = md_now(); $q['paid_method'] = $method; $q['paid_ref'] = (string)$ref;
    $q['invoice_no'] = 'INV-' . md_next_number('invoice');
    $q['history'][] = [md_now(), 'Paid by ' . $method . ($ref ? " ($ref)" : '') . ' - invoice ' . $q['invoice_no']];
    md_quote_save($q);
    $s = md_settings();
    $pdf = md_doc_pdf($q, 'invoice');
    $c = $q['customer'];
    md_send_mail($c['email'], 'Invoice ' . $q['invoice_no'] . ' - payment received',
        "Hi {$c['name']},\n\nThank you - we received your payment of " . md_r($q['total']) . ". Your invoice {$q['invoice_no']} is attached.\n\n"
        . "We'll let you know when your order is on its way. View your order and invoice any time:\n" . md_quote_url($q) . "\n\n" . ($s['trading_name'] ?? ''),
        [$q['invoice_no'] . '.pdf' => $pdf]);
    md_send_mail(md_owner_email(), 'PAID: ' . $q['id'] . ' / ' . $q['invoice_no'] . ' - ' . md_r($q['total']) . ' - please dispatch',
        "Paid by $method" . ($ref ? " (ref $ref)" : '') . ".\nCustomer: {$c['name']} " . ($c['organisation'] ? "({$c['organisation']})" : '') . ", {$c['phone']}, {$c['email']}\n"
        . ($q['method'] === 'collect' ? "Collect\n" : "Deliver to: {$c['address']}, {$c['city']}, {$c['postal_code']}\n") . "\nThe invoice is attached.",
        [$q['invoice_no'] . '.pdf' => $pdf], $c['email']);
    return $q;
}
