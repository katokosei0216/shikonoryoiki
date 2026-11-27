<?php
declare(strict_types=1);

// 登録・プロフィール更新で同じルールを使う。
function valid_user_name(string $name): bool {
    return $name !== '' && mb_check_encoding($name, 'UTF-8') && mb_strlen($name, 'UTF-8') <= 50;
}

function valid_email(string $email): bool {
    return strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_password_encoding(string $password): bool {
    return !str_contains($password, "\0") && mb_check_encoding($password, 'UTF-8');
}

function new_password_error(string $password): ?string {
    if (!valid_password_encoding($password)) return 'パスワードに使用できない文字が含まれています。';
    if (mb_strlen($password, 'UTF-8') < 8) return 'パスワードは8文字以上で入力してください。';
    if (strlen($password) > 72) return 'パスワードは72バイト以内（半角で72文字程度）で入力してください。';
    return null;
}

function verify_account_password(string $password, string $hash): bool {
    if (strlen($password) > 1024 || !valid_password_encoding($password)) return false;
    if (password_get_info($hash)['algoName'] === 'bcrypt' && strlen($password) > 72) return false;
    return password_verify($password, $hash);
}
