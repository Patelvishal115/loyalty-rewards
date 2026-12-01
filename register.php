<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('customer/dashboard.php');
}

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $old = [
        'name'  => trim($_POST['name'] ?? ''),
        'email' => strtolower(trim($_POST['email'] ?? '')),
        'phone' => trim($_POST['phone'] ?? ''),
    ];
    $errors = validate_registration($_POST + $old);

    if (!$errors) {
        $exists = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([$old['email']]);
        if ($exists->fetch()) {
            $errors['email'] = 'An account with this email already exists.';
        }
    }

    if (!$errors) {
        $stmt = db()->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?,?,?,?,\'customer\')');
        $stmt->execute([$old['name'], $old['email'], $old['phone'] ?: null, password_hash($_POST['password'], PASSWORD_DEFAULT)]);
        $after = $_SESSION['after_login'] ?? '';
        login_user(['id' => db()->lastInsertId(), 'role' => 'customer']);
        flash('success', 'Account created! Scan the code on your first box to start earning.');
        if ($after && strpos($after, '/') === 0 && strpos($after, '//') !== 0) {
            unset($_SESSION['after_login']);
            header('Location: ' . $after);
            exit;
        }
        redirect('customer/dashboard.php');
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';

$field = function (string $name) use ($errors) {
    return isset($errors[$name]) ? '<span class="field-error">' . e($errors[$name]) . '</span>' : '';
};
?>
<div class="auth-wrap">
    <div class="card auth-card">
        <h1>Create your account</h1>
        <p class="muted">Start earning points from every box.</p>
        <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <label>Full name
                <input type="text" name="name" value="<?= e($old['name']) ?>" required maxlength="100" autocomplete="name">
                <?= $field('name') ?>
            </label>
            <label>Email
                <input type="email" name="email" value="<?= e($old['email']) ?>" required maxlength="150" autocomplete="email">
                <?= $field('email') ?>
            </label>
            <label>Phone <span class="muted">(optional)</span>
                <input type="tel" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" autocomplete="tel">
                <?= $field('phone') ?>
            </label>
            <label>Password
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
                <small class="muted">At least 8 characters, with letters and numbers.</small>
                <?= $field('password') ?>
            </label>
            <label>Confirm password
                <input type="password" name="password_confirm" required autocomplete="new-password">
                <?= $field('password_confirm') ?>
            </label>
            <button type="submit" class="btn btn-primary btn-block">Create account</button>
        </form>
        <p class="muted center">Already registered? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
