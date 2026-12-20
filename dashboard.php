<?php
require 'inc/db.php'; require 'inc/layout.php'; need_login();
$rows = q('SELECT f.*,(SELECT COUNT(*) FROM attempts a WHERE a.form_id=f.id AND a.submitted_at IS NOT NULL) n FROM forms f WHERE author_id=? ORDER BY id DESC', [uid()])->fetchAll();
$base = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'].rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$st = ['draft' => ['Черновик', 'secondary'], 'published' => ['Опубликована', 'success'], 'closed' => ['Закрыта', 'dark']];
head('Кабинет');
?>
<div class="card mb-4"><div class="card-body">
 <h5>Новая форма</h5>
 <form method="post" action="actions.php" class="row g-2">
  <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="create">
  <div class="col-md-6"><input class="form-control" name="title" placeholder="Название" required maxlength="200"></div>
  <div class="col-md-3"><select class="form-select" name="type"><option value="test">Тест</option><option value="survey">Опрос</option></select></div>
  <div class="col-md-3"><button class="btn btn-primary w-100">Создать</button></div>
 </form>
</div></div>
<?php if (!$rows) echo '<p class="text-muted">Форм пока нет.</p>'; ?>
<?php foreach ($rows as $f): ?>
<div class="card mb-3"><div class="card-body">
 <div class="d-flex justify-content-between">
  <h5 class="mb-1"><?= h($f['title']) ?></h5>
  <div><span class="badge bg-info text-dark"><?= $f['type'] === 'test' ? 'Тест' : 'Опрос' ?></span> <span class="badge bg-<?= $st[$f['status']][1] ?>"><?= $st[$f['status']][0] ?></span></div>
 </div>
 <p class="text-muted small mb-2">Принятых ответов: <?= (int)$f['n'] ?></p>
 <?php if ($f['status'] !== 'draft'): ?>
  <input class="form-control form-control-sm mb-2" readonly onclick="this.select()" value="<?= h($base.'/f.php?id='.$f['public_id']) ?>">
 <?php endif; ?>
 <a class="btn btn-sm btn-outline-primary" href="form_edit.php?id=<?= $f['id'] ?>">Редактор</a>
 <a class="btn btn-sm btn-outline-primary" href="results.php?id=<?= $f['id'] ?>">Ответы</a>
 <?php if ($f['status'] === 'draft') echo pb('publish', $f['id'], 'Опубликовать', 'success'); ?>
 <?php if ($f['status'] === 'published') echo pb('close', $f['id'], 'Закрыть приём', 'warning', 'Закрыть приём ответов?'); ?>
 <?= pb('copy', $f['id'], 'Копия без ответов') ?>
 <?= pb('delete', $f['id'], 'Удалить', 'outline-danger', 'Удалить форму вместе с ответами?') ?>
</div></div>
<?php endforeach; foot();
