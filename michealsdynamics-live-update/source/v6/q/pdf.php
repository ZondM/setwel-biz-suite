<?php
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';
$q = md_quote_access($_GET['id'] ?? '', $_GET['t'] ?? '');
$doc = ($_GET['doc'] ?? 'quote') === 'invoice' ? 'invoice' : 'quote';
if (!$q || ($doc === 'invoice' && $q['status'] !== 'paid')) { http_response_code(404); echo 'Not found'; exit; }
$name = $doc === 'invoice' ? $q['invoice_no'] : $q['id'];
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $name . '.pdf"');
header('Cache-Control: private, no-store');
echo md_doc_pdf($q, $doc);
