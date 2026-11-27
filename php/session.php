<?php
// 旧API互換用: userName のキーは変更しない。
require_once __DIR__ . '/session_init.php';
json_headers();
if (request_method() !== 'GET') {
    header('Allow: GET');
    json_response(['loggedIn' => false], 405);
}
start_app_session();
if (session_user_id() === null) json_response(['loggedIn' => false]);
json_response(['loggedIn' => true, 'userName' => session_user_name()]);
