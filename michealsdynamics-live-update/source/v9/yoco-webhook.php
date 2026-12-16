<?php
/* Yoco calls this after a payment. We check Yoco's signature, then ask Yoco for the checkout
   ourselves before marking anything paid (see md_yoco_settle). */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';
require __DIR__ . '/../lib/yoco.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$body = (string)file_get_contents('php://input');
$hook = md_yoco_hook();
$ok = $hook && md_yoco_verify($_SERVER['HTTP_WEBHOOK_ID'] ?? '', $_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '', $body, $_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '', $hook['secret']);
if (!$ok) { md_log('YOCO webhook rejected (bad signature)'); http_response_code(401); exit; }

$e = json_decode($body, true);
$type = $e['type'] ?? '';
if ($type !== 'payment.succeeded') { http_response_code(200); exit; }       // refunds etc.: nothing to do
$checkout = (string)($e['payload']['metadata']['checkoutId'] ?? '');
try {
    [$done, $why] = md_yoco_settle($checkout);
    md_log("YOCO webhook checkout=$checkout result=$why");
    http_response_code(200);
} catch (Throwable $ex) {
    md_log("YOCO webhook error checkout=$checkout " . $ex->getMessage());
    http_response_code(500);                                             // Yoco retries later
}
