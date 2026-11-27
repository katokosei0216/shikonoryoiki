<?php
// ログイン状態の確認(GET)とログアウト(POST)
require_once __DIR__ . '/session_init.php';
json_headers();
$method = request_method();
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    json_response(['ok' => false], 405);
}
if ($method === 'POST' && !is_json_request()) {
    json_response(['ok' => false], 415);
}
start_app_session();
if ($method === 'POST') {
    clear_app_session();
    json_response(['ok' => true]);
}
json_response([
    'loggedIn' => session_user_id() !== null,
    'user_name' => session_user_name(),
]);
