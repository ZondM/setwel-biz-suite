<?php
/* "Ask us" chat: one customer message in, one assistant reply out (JSON). */
define('MD_APP', 1);
require __DIR__ . '/../lib/docs.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function out($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

$s = md_settings();
$wa = 'https://wa.me/' . preg_replace('/^0(\d{9})$/', '27$1', preg_replace('/\D/', '', (string)($s['whatsapp'] ?? '')));
$human = ['type' => 'whatsapp', 'label' => 'Chat with a person on WhatsApp', 'url' => $wa];

if (version_compare(PHP_VERSION, '8.1.0', '<')) out(200, ['enabled' => false, 'reason' => 'php']);
require_once __DIR__ . '/../lib/ai.php';
@set_time_limit(180);          // AI replies with several steps can take a while
ignore_user_abort(true);       // finish (and save) even if the customer closes the page

if ($_SERVER['REQUEST_METHOD'] === 'GET') out(200, ['enabled' => md_ai_enabled()]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['error' => 'Use POST']);
$in = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($in)) out(400, ['error' => 'Invalid request']);
if (!empty($in['website'])) out(200, ['reply' => 'Thank you.']);                       // spam trap

$text = trim(mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)($in['message'] ?? '')), 0, 2000));
$cart = array_slice(is_array($in['cart'] ?? null) ? $in['cart'] : [], 0, 100);

$chat = null;
if (!empty($in['chat'])) $chat = md_chat_load($in['chat'], $in['token'] ?? '');
$isNew = !$chat;
if ($isNew) { $chat = md_chat_new(); $chat['page'] = mb_substr((string)($in['page'] ?? ''), 0, 200); }
$ids = ['chat' => $chat['id'], 'token' => $chat['token']];

/* "Talk to a person" button: works even without the AI */
if (!empty($in['human'])) {
    $actions = [];
    if ($text !== '') $chat['transcript'][] = [md_now(), 'user', $text];
    md_ai_handoff($chat, 'Customer pressed "Talk to a person"', mb_substr((string)($in['name'] ?? ''), 0, 100), mb_substr((string)($in['contact'] ?? ''), 0, 160), $actions);
    md_chat_save($chat);
    out(200, $ids + ['reply' => 'A team member has been notified and will contact you' . (!empty($in['contact']) ? ' on ' . mb_substr((string)$in['contact'], 0, 160) : '') . '. For the fastest reply, tap WhatsApp below' . (!empty($s['hours']) ? ' (we\'re available ' . $s['hours'] . ')' : '') . '.', 'actions' => $actions]);
}

if ($text === '') out(422, ['error' => 'Please type a message.']);
if (!md_ai_enabled()) out(200, ['enabled' => false, 'reply' => 'Our online assistant is not switched on yet. Please WhatsApp us or call ' . ($s['phone_1'] ?? '') . '.', 'actions' => [$human]]);
if (!md_rate_limit('chat', 30, 3600)) out(429, ['error' => 'Too many messages. Please WhatsApp us instead.', 'actions' => [$human]]);
$userTurns = count(array_filter($chat['transcript'], function ($t) { return $t[1] === 'user'; }));
if ($userTurns >= MD_AI_MAX_TURNS) out(200, $ids + ['reply' => 'This chat is very long now. A person can help you further on WhatsApp.', 'actions' => [$human]]);
if (md_ai_count_today() > md_ai_config()['daily_limit']) out(200, $ids + ['reply' => 'Our online assistant is very busy today. Please WhatsApp us and a person will help you.', 'actions' => [$human]]);

$before = count($chat['messages']);
try {
    $r = md_ai_reply($chat, $text, $cart);
    md_chat_save($chat);
    out(200, $ids + $r);
} catch (Throwable $e) {
    error_log('Ask us error: ' . get_class($e) . ': ' . $e->getMessage());
    // keep the transcript and any quote made, but drop the unfinished turn so the conversation stays valid
    $chat['messages'] = array_slice($chat['messages'], 0, $before);
    if ($chat['quotes']) $chat['messages'][] = ['role' => 'user', 'content' => '[Note from the website: quote(s) ' . implode(', ', $chat['quotes']) . ' were already created and emailed in this chat.] ' . $text];
    $chat['transcript'][] = [md_now(), 'system', 'Assistant error: ' . mb_substr($e->getMessage(), 0, 200)];
    md_chat_save($chat);
    out(200, $ids + ['reply' => 'Sorry, I\'m having a technical problem right now. Please try again in a minute, or tap WhatsApp to talk to a person.', 'actions' => [$human]]);
}
