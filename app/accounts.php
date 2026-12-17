<?php
$error = '';
if ($page === 'logout') {
    if (!$isPost) { abort_request(405, '請使用登出按鈕。'); }
    $_SESSION = [];
    session_regenerate_id(true);
    go('/');
}

if ($page === 'accounts') {
    require_user(['admin']);
    $title = '帳號審核';
    if ($isPost) {
        $decision = $_POST['decision'] ?? '';
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            abort_request(422, '無效的審核結果。');
        }
        $reason = $decision === 'rejected' ? trim((string) ($_POST['reason'] ?? '')) : null;
        if ($reason !== null && (!preg_match('/\S/u', $reason) || mb_strlen($reason) > 300)) {
            abort_request(422, '請填寫退件理由，最多 300 個字。');
        }
        $review = query("UPDATE users SET status = ?, rejection_reason = ? WHERE id = ? AND status = 'pending' AND role <> 'admin'",
            [$decision, $reason, (int) ($_POST['id'] ?? 0)]);
        if (($_POST['source'] ?? null) === 'dashboard') {
            $updated = $review->rowCount() > 0;
            $_SESSION['dashboard_feedback'] = [
                'section' => 'accounts',
                'ok' => $updated,
                'message' => $updated
                    ? ($decision === 'approved' ? '帳號已通過審核。' : '帳號已退件。')
                    : '帳號狀態已變更，請確認清單。',
            ];
            go('/#dashboard-accounts');
        }
        go('/?page=accounts');
    }
    $pending = query("SELECT id, name, email, role FROM users WHERE status = 'pending' ORDER BY id")->fetchAll();
    ?>
    <h1>帳號審核</h1>
    <div class="panel table-wrap"><table>
        <thead><tr><th>姓名</th><th>電子郵件</th><th>申請身分</th><th>決定</th></tr></thead>
        <tbody>
        <?php foreach ($pending as $account): ?>
        <tr>
            <td><?= e($account['name']) ?></td><td><?= e($account['email']) ?></td>
            <td><?= e(role_name($account['role'])) ?></td>
            <td><form method="post" class="actions"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= e($account['id']) ?>">
                <input name="reason" placeholder="退件理由（退件必填）" aria-label="退件理由" maxlength="300" required pattern=".*\S.*">
                <button name="decision" value="approved" formnovalidate>通過</button>
                <button name="decision" value="rejected" class="secondary">退件</button>
            </form></td>
        </tr>
        <?php endforeach ?>
        <?php if (!$pending): ?><tr><td colspan="4">目前沒有待審核帳號。</td></tr><?php endif ?>
        </tbody>
    </table></div>
    <?php
    return;
}

$register = $page === 'register';
$reapply = false;
$title = $register ? '申請帳號' : '登入';
if (current_user()) { go('/'); }
$email = '';
$name = '';
$role = 'borrower';
if ($isPost) {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($register) {
        $name = trim((string) ($_POST['name'] ?? ''));
        $role = (string) ($_POST['role'] ?? '');
        if ($name === '' || mb_strlen($name) > 60) {
            $error = '請填寫姓名，最多 60 個字。';
        } elseif (!in_array($role, ['teacher', 'borrower'], true)) {
            $error = '請選擇老師或借用者。';
        } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '請輸入完整的電子郵件地址，例如 name@example.com，最多 254 個字元。';
        } elseif (mb_strlen($password, 'UTF-8') < 8) {
            $error = '密碼至少需要 8 個字元。';
        } elseif (strlen($password) > 72) {
            $error = '密碼最多 72 位元組，請縮短密碼。';
        } elseif ($password !== ($_POST['confirm_password'] ?? '')) {
            $error = '兩次輸入的密碼不一致，請重新輸入。';
        } else {
            $result = query("INSERT INTO users (name, email, password_hash, role)
                VALUES (?, ?, ?, ?) ON CONFLICT(email) DO NOTHING",
                [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            if ($result->rowCount()) { go('/?page=login&registered=1'); }
            $error = '這個電子郵件已申請帳號，請登入查看審核結果或重新申請。';
        }
    } else {
        $account = query('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        if (!$account || !password_verify($password, $account['password_hash'])) {
            $error = '電子郵件或密碼有誤。';
        } elseif ($account['status'] === 'rejected' && $account['role'] !== 'admin') {
            $reapply = true;
            $title = '重新申請';
            $name = $account['name'];
            $role = $account['role'];
            $reason = $account['rejection_reason'] ?? '先前未記錄理由，請洽管理員。';
            if (isset($_POST['reapply'])) {
                $name = trim((string) ($_POST['name'] ?? ''));
                $role = $_POST['role'] ?? '';
                if ($name === '' || mb_strlen($name) > 60 || !in_array($role, ['teacher', 'borrower'], true)) {
                    $error = '請確認姓名及申請身分。';
                } else {
                    $result = query("UPDATE users SET name = ?, role = ?, status = 'pending', rejection_reason = NULL
                        WHERE id = ? AND status = 'rejected' AND role <> 'admin' AND password_hash = ?",
                        [$name, $role, $account['id'], $account['password_hash']]);
                    if ($result->rowCount()) { go('/?page=login&registered=1'); }
                    $error = '帳號狀態已變更，請重新登入。';
                }
            }
        } elseif ($account['status'] !== 'approved') {
            $error = $account['status'] === 'pending' ? '帳號仍在審核中。' : '帳號申請已退件。';
        } else {
            session_regenerate_id(true);
            $_SESSION = ['user_id' => $account['id'], 'csrf' => bin2hex(random_bytes(32))];
            go('/');
        }
    }
}
?>
<section class="auth panel">
<h1><?= e($title) ?></h1>
<?php if ($reapply): ?><p class="notice">上次申請已退件。退件理由：<?= e($reason) ?></p>
<p>請修改資料並輸入原密碼，送出後將重新審核。</p><?php endif ?>
<?php if ($error): ?><p class="notice error"><?= e($error) ?></p><?php endif ?>
<?php if (!$register && isset($_GET['registered'])): ?><p class="notice">申請已送出，審核通過後即可登入。</p><?php endif ?>
<form method="post" class="fields">
    <?= csrf_field() ?>
    <?php if ($reapply): ?><input type="hidden" name="reapply" value="1"><?php endif ?>
    <?php if ($register || $reapply): ?>
    <label>姓名<input name="name" required maxlength="60" value="<?= e($name) ?>"></label>
    <label>申請身分<select name="role">
        <option value="borrower">借用者</option>
        <option value="teacher" <?= $role === 'teacher' ? 'selected' : '' ?>>老師</option>
    </select></label>
    <?php endif ?>
    <label>電子郵件<input type="email" name="email" required maxlength="254" autocomplete="email" value="<?= e($email) ?>" <?= $reapply ? 'readonly' : '' ?>></label>
    <label>密碼<input type="password" name="password" required autocomplete="<?= $register ? 'new-password' : 'current-password' ?>"></label>
    <?php if ($register): ?><small>密碼至少 8 個字元，可用純數字，最多 72 位元組。</small><?php endif ?>
    <?php if ($register): ?><label>確認密碼<input type="password" name="confirm_password" required autocomplete="new-password"></label><?php endif ?>
    <button><?= e($title) ?></button>
</form>
<p><a href="/?page=<?= $register ? 'login' : 'register' ?>"><?= $register ? '已有帳號，前往登入' : '還沒有帳號，提出申請' ?></a></p>
</section>
