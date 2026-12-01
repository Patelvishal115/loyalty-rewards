<?php
require_once __DIR__ . '/includes/auth.php';

if ($u = current_user()) {
    redirect($u['role'] === 'admin' ? 'admin/index.php' : 'customer/dashboard.php');
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = trim($_POST['email'] ?? '');
    $result = attempt_login(db(), $email, $_POST['password'] ?? '');
    if (is_array($result)) {
        $after = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        login_user($result);
        flash('success', 'Welcome back, ' . $result['name'] . '!');
        // Only follow a saved local path (prevents open-redirect attacks).
        if ($result['role'] === 'customer' && $after && strpos($after, '/') === 0 && strpos($after, '//') !== 0) {
            header('Location: ' . $after);
            exit;
        }
        redirect($result['role'] === 'admin' ? 'admin/index.php' : 'customer/dashboard.php');
    }
    $error = $result;
    usleep(300000); // small delay slows down password guessing
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
    <div class="card auth-card">
        <h1>Log in</h1>
        <p class="muted">Access your points and rewards.</p>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <label>Email
                <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autofocus>
            </label>
            <label>Password
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" class="btn btn-primary btn-block">Log in</button>
        </form>
        <p class="muted center">New here? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
