<?php
require_once __DIR__ . '/includes/auth.php';

if ($u = current_user()) {
    redirect($u['role'] === 'admin' ? 'admin/index.php' : 'customer/dashboard.php');
}

$rewards = db()->query('SELECT name, points_cost FROM rewards WHERE is_active = 1 ORDER BY points_cost LIMIT 4')->fetchAll();
$pageTitle = 'Welcome';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div class="hero-text">
        <span class="eyebrow">Loyalty rewards</span>
        <h1>Every box you buy earns you rewards.</h1>
        <p class="lead">Find the QR code or scratch code inside your product box, scan it, and collect points you can swap for gifts, vouchers and more.</p>
        <div class="hero-actions">
            <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-lg">Create free account</a>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-ghost btn-lg">I already have an account</a>
        </div>
    </div>
    <div class="hero-card" aria-hidden="true">
        <div class="mock-box">
            <div class="mock-qr"></div>
            <div class="mock-code">K7PM-QX3R-HW9A</div>
            <small>Scratch here or scan the QR</small>
        </div>
    </div>
</section>

<section class="steps">
    <div class="step card"><span class="step-num">1</span><h3>Buy</h3><p>Every box carries a unique, one-time code.</p></div>
    <div class="step card"><span class="step-num">2</span><h3>Scan</h3><p>Scan the QR with your phone or type the 12-character code.</p></div>
    <div class="step card"><span class="step-num">3</span><h3>Earn</h3><p>Points land in your account instantly.</p></div>
    <div class="step card"><span class="step-num">4</span><h3>Redeem</h3><p>Swap points for rewards from our catalogue.</p></div>
</section>

<?php if ($rewards): ?>
<section>
    <h2>Popular rewards</h2>
    <div class="grid grid-4">
        <?php foreach ($rewards as $r): ?>
            <div class="card reward-mini"><strong><?= e($r['name']) ?></strong><span class="pill"><?= e(format_points((int) $r['points_cost'])) ?></span></div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
