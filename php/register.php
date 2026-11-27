<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validation.php';

// 登録画面へエラー付きで戻す（このPHPは php/ フォルダ、HTMLは html/ フォルダにある）
function redirect_error(string $message): void {
    header('Location: ../html/register.html?error=' . urlencode($message));
    exit;
}

// POST以外でアクセスされた場合は登録画面へ戻す
if (request_method() !== 'POST') {
    header('Location: ../html/register.html');
    exit;
}

$user_name        = trim(input_string($_POST, 'user_name'));
$email            = trim(input_string($_POST, 'email'));
$password         = input_string($_POST, 'password');
$confirm_password = input_string($_POST, 'confirm_password');

// ===== バリデーション =====
if ($user_name === '' || $email === '' || $password === '' || $confirm_password === '') {
    redirect_error('すべての項目を入力してください。');
}
if (!valid_user_name($user_name)) {
    redirect_error('ユーザー名は50文字以内で入力してください。');
}
if (!valid_email($email)) {
    redirect_error('有効なメールアドレスを入力してください。');
}
if (($error = new_password_error($password)) !== null) {
    redirect_error($error);
}
if ($password !== $confirm_password) {
    redirect_error('パスワードが一致しません。');
}

try {
    $pdo = db();
    // メールアドレスの重複チェック（★ users ではなく user_id を取得する）
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        redirect_error('このメールアドレスは既に使用されています。');
    }

    // パスワードのハッシュ化
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // データベースへ登録
    $stmt = $pdo->prepare('INSERT INTO users (user_name, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$user_name, $email, $password_hash]);

    // 登録成功時はログイン画面へ
    header('Location: ../html/login.html');
    exit;

} catch (PDOException $e) {
    // 同時登録などでメールが重複した場合（UNIQUE制約違反）
    if ($e->getCode() === '23000') {
        redirect_error('このメールアドレスは既に使用されています。');
    }
    error_log('会員登録エラー: ' . $e->getMessage());
    redirect_error('データベースエラーが発生しました。');
}
