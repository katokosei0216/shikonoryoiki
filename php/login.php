<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session_init.php';

require_once __DIR__ . '/validation.php';

start_app_session();

// 戻り先を安全な同一フォルダ内のHTMLパスに限定する
function resolve_login_redirect(?string $raw): string {
    if (!is_string($raw) || $raw === '') {
        return '../html/index.html';
    }

    if (
        preg_match('/^(?:[a-z][a-z0-9+.-]*:|\/\/|\\\\)/i', $raw) ||
        preg_match('/[\r\n]/', $raw)
    ) {
        return '../html/index.html';
    }

    $pathOnly = parse_url($raw, PHP_URL_PATH);

    if (
        !is_string($pathOnly) ||
        !preg_match('/^[A-Za-z0-9_-]+\.html$/', $pathOnly)
    ) {
        return '../html/index.html';
    }

    if (
        $pathOnly === 'login.html' ||
        $pathOnly === 'register.html'
    ) {
        return '../html/index.html';
    }

    return '../html/' . $raw;
}

// ログイン画面へエラー付きで戻す
function redirect_error(
    string $message,
    ?string $rawRedirect = null
): void {
    $query = 'error=' . urlencode($message);

    if (
        is_string($rawRedirect) &&
        $rawRedirect !== ''
    ) {
        $query .= '&redirect=' . urlencode($rawRedirect);
    }

    header(
        'Location: ../html/login.html?' . $query
    );

    exit;
}

// POST以外でアクセスされた場合はログイン画面へ戻す
if (request_method() !== 'POST') {
    header('Location: ../html/login.html');
    exit;
}

$rawRedirect = input_string($_POST, 'redirect');

$email = trim(input_string($_POST, 'email'));
$password = input_string($_POST, 'password');

// ===== 入力チェック =====

if ($email === '' || $password === '') {
    redirect_error(
        'メールアドレスとパスワードを入力してください。',
        $rawRedirect
    );
}

if (
    strlen($email) > 255 ||
    strlen($password) > 1024 ||
    !valid_password_encoding($password)
) {
    redirect_error(
        'メールアドレスまたはパスワードが違います。',
        $rawRedirect
    );
}

try {
    $pdo = db();

    $sql = "
        SELECT user_id, user_name, password_hash
        FROM users
        WHERE email = :email
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':email', $email);
    $stmt->execute();

    $account = $stmt->fetch();

    if ($account) {
        $ok = verify_account_password(
            $password,
            $account['password_hash']
        );
    } else {
        // 固定のダミーハッシュで
        // 未登録時も同様の検証コストにする
        password_verify(
            $password,
            '$2y$12$Mm02QGtT7Ik4L4cuKG2UPOJZQedf0Re55J6UHE5loUwmrRrVE/yfm'
        );

        $ok = false;
    }

    if (!$ok) {
        redirect_error(
            'メールアドレスまたはパスワードが違います。',
            $rawRedirect
        );
    }

    if (
        strlen($password) <= 72 &&
        password_needs_rehash(
            $account['password_hash'],
            PASSWORD_DEFAULT
        )
    ) {
        $upd = $pdo->prepare(
            'UPDATE users
             SET password_hash = ?
             WHERE user_id = ?
             AND password_hash = ?'
        );

        $upd->execute([
            password_hash($password, PASSWORD_DEFAULT),
            $account['user_id'],
            $account['password_hash']
        ]);
    }

    // ログイン成功
    // セッションIDを再生成してセッション固定攻撃を防ぐ
    session_regenerate_id(true);

    $_SESSION = [];

    $_SESSION['user_id'] =
        (int)$account['user_id'];

    $_SESSION['user_name'] =
        $account['user_name'];

    // タイムアウト判定用の最終操作時刻を記録
    $_SESSION['last_activity'] = time();

    $redirectTo =
        resolve_login_redirect($rawRedirect);

    header('Location: ' . $redirectTo);

    exit;

} catch (PDOException $e) {

    error_log(
        'ログインエラー: ' . $e->getMessage()
    );

    redirect_error(
        'エラーが発生しました。しばらくしてからもう一度お試しください。',
        $rawRedirect
    );
}