<?php
require 'inc/db.php'; require 'inc/layout.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $e = trim($_POST['email'] ?? ''); $p = (string)($_POST['password'] ?? '');
    if (isset($_POST['register'])) {
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) $err = 'Некорректный email';
        elseif (strlen($p) < 6) $err = 'Пароль — минимум 6 символов';
        elseif (q('SELECT 1 FROM users WHERE email=?', [$e])->fetch()) $err = 'Этот email уже зарегистрирован';
        else {
            q('INSERT INTO users(email,password_hash) VALUES(?,?)', [$e, password_hash($p, PASSWORD_DEFAULT)]);
            session_regenerate_id(true); $_SESSION['uid'] = (int)db()->lastInsertId();
            header('Location: dashboard.php'); exit;
        }
    } else {
        $u = q('SELECT * FROM users WHERE email=?', [$e])->fetch();
        if ($u && password_verify($p, $u['password_hash'])) {
            session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
            header('Location: dashboard.php'); exit;
        }
        $err = 'Неверный email или пароль';
    }
}
if (uid()) { header('Location: dashboard.php'); exit; }
head('Вход');
if ($err) echo '<div class="alert alert-danger">'.h($err).'</div>';
?>
<div class="row g-4">
 <?php foreach ([['Вход автора', false, 'Войти'], ['Регистрация автора', true, 'Зарегистрироваться']] as [$t, $reg, $b]): ?>
 <div class="col-md-6"><div class="card"><div class="card-body">
  <h5><?= $t ?></h5>
  <form method="post">
   <input type="hidden" name="csrf" value="<?= csrf() ?>">
   <?php if ($reg) echo '<input type="hidden" name="register" value="1">'; ?>
   <input class="form-control mb-2" type="email" name="email" placeholder="Email" required>
   <input class="form-control mb-3" type="password" name="password" placeholder="Пароль (от 6 символов)" required>
   <button class="btn btn-<?= $reg ? 'outline-primary' : 'primary' ?>"><?= $b ?></button>
  </form>
 </div></div></div>
 <?php endforeach; ?>
</div>
<p class="text-muted mt-4">Участникам регистрация не нужна: откройте ссылку на тест или опрос, которую дал автор.</p>
<?php foot();
