<?php
/**
 * dashboard/login.php
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/layout.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: /dashboard');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $lockout_until = $_SESSION['login_lockout_until'] ?? 0;
    if ($lockout_until && time() < $lockout_until) {
        $error = 'Too many failed attempts. Try again in ' . ceil(($lockout_until - time()) / 60) . ' minute(s).';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username && $password) {
            $db   = get_db();
            $stmt = $db->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['hashed_password'])) {
                unset($_SESSION['login_attempts'], $_SESSION['login_lockout_until']);
                session_regenerate_id(true);
                $_SESSION['user_id']      = $user['id'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['role']         = $user['role'];
                $_SESSION['workspace_id'] = '00000000-0000-0000-0000-000000000001';
                header('Location: /dashboard');
                exit;
            }
            $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
            if ($_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_lockout_until'] = time() + 900; // 15 minutes
                $_SESSION['login_attempts']      = 0;
                $error = 'Too many failed attempts. Try again in 15 minutes.';
            } else {
                $error = 'Username atau password salah.';
            }
        } else {
            $error = 'Username dan password wajib diisi.';
        }
    }
}

layout_start('Login', false);
?>
<div class="row justify-content-center mt-5">
    <div class="col-sm-10 col-md-5 col-lg-4">
        <div class="card shadow p-4">
            <h4 class="text-center fw-bold mb-1">NanoContent Pro</h4>
            <p class="text-center text-muted small mb-4">Dashboard Login</p>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Username</label>
                    <input type="text" name="username" class="form-control" autofocus required
                           value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                </div>
                <div class="mb-4">
                    <label class="form-label fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Login</button>
            </form>
        </div>
    </div>
</div>
<?php layout_end(); ?>
