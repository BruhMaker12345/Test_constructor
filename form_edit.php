<?php
require 'inc/db.php'; require 'inc/layout.php'; need_login();
$f = own_form($_GET['id'] ?? 0); $id = (int)$f['id']; $lk = locked($id); $isT = $f['type'] === 'test';
$qs = q('SELECT * FROM questions WHERE form_id=? ORDER BY position,id', [$id])->fetchAll();
$kinds = ['single' => 'Один вариант', 'order' => 'Порядок действий', 'match' => 'Сопоставление пар'];
$edit = null;
foreach ($qs as $x) if (isset($_GET['q']) && $x['id'] == $_GET['q']) $edit = $x;
// строки данных вопроса для вывода/редактирования
function qlines($qq) {
    if ($qq['kind'] === 'single') { $r = q('SELECT text,is_correct FROM options WHERE question_id=? ORDER BY position,id', [$qq['id']])->fetchAll(); return [array_column($r, 'text'), array_search(1, array_column($r, 'is_correct')) + 1]; }
    if ($qq['kind'] === 'order') return [q('SELECT text FROM order_items WHERE question_id=? ORDER BY correct_pos', [$qq['id']])->fetchAll(PDO::FETCH_COLUMN), 0];
    $r = q('SELECT left_text,right_text FROM match_pairs WHERE question_id=? ORDER BY id', [$qq['id']])->fetchAll();
    return [array_map(fn($p) => $p['left_text'].' = '.$p['right_text'], $r), 0];
}
head('Редактор: '.$f['title']);
?>
<h4><?= h($f['title']) ?> <span class="badge bg-secondary fs-6"><?= $f['status'] ?></span></h4>
<?php if ($lk): ?>
 <div class="alert alert-warning">У формы есть принятые ответы — редактирование заблокировано. <?= pb('copy', $id, 'Создать копию без ответов', 'primary') ?></div>
<?php endif; ?>

<div class="card mb-4"><div class="card-body">
 <h6>Настройки</h6>
 <form method="post" action="actions.php" class="row g-2">
  <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="save_settings"><input type="hidden" name="id" value="<?= $id ?>">
  <div class="col-md-5"><input class="form-control" name="title" value="<?= h($f['title']) ?>" required <?= $lk ? 'disabled' : '' ?>></div>
  <div class="col-md-2"><select class="form-select" name="type" <?= $lk ? 'disabled' : '' ?>><option value="test" <?= $isT ? 'selected' : '' ?>>Тест</option><option value="survey" <?= $isT ? '' : 'selected' ?>>Опрос</option></select></div>
  <div class="col-md-3"><input class="form-control" type="number" min="0" name="duration" value="<?= (int)$f['duration_sec'] ?>" title="секунд" <?= ($lk || !$isT) ? 'disabled' : '' ?>><div class="form-text">Время теста, сек (0 — без лимита)</div></div>
  <div class="col-md-2"><button class="btn btn-primary w-100" <?= $lk ? 'disabled' : '' ?>>Сохранить</button></div>
 </form>
</div></div>

<h6>Вопросы (<?= count($qs) ?>)<?= $isT ? ', сумма баллов: '.array_sum(array_column($qs, 'max_score')) : '' ?></h6>
<?php foreach ($qs as $i => $qq): [$ln, $cor] = qlines($qq); ?>
<div class="card mb-2"><div class="card-body py-2">
 <div class="d-flex justify-content-between">
  <div><b><?= $i + 1 ?>.</b> <?= h($qq['text']) ?> <span class="badge bg-info text-dark"><?= $kinds[$qq['kind']] ?></span><?= $isT ? ' <span class="badge bg-secondary">'.$qq['max_score'].' б.</span>' : '' ?></div>
  <?php if (!$lk): ?><div>
   <a class="btn btn-sm btn-outline-primary" href="form_edit.php?id=<?= $id ?>&q=<?= $qq['id'] ?>#qf">Изменить</a>
   <form method="post" action="actions.php" class="d-inline" onsubmit="return confirm('Удалить вопрос?')"><input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="delete_question"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="qid" value="<?= $qq['id'] ?>"><button class="btn btn-sm btn-outline-danger">×</button></form>
  </div><?php endif; ?>
 </div>
 <ol class="small text-muted mb-0 mt-1"><?php foreach ($ln as $k => $l) echo '<li>'.h($l).(($qq['kind'] === 'single' && $isT && $k + 1 === $cor) ? ' ✔' : '').'</li>'; ?></ol>
</div></div>
<?php endforeach; ?>

<?php if (!$lk): [$el, $ec] = $edit ? qlines($edit) : [[], 1]; $ek = $edit['kind'] ?? 'single'; ?>
<div class="card mt-4" id="qf"><div class="card-body">
 <h6><?= $edit ? 'Изменить вопрос' : 'Добавить вопрос' ?></h6>
 <form method="post" action="actions.php">
  <input type="hidden" name="csrf" value="<?= csrf() ?>"><input type="hidden" name="do" value="save_question"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="qid" value="<?= $edit['id'] ?? 0 ?>">
  <div class="row g-2 mb-2">
   <div class="col-md-4"><select class="form-select" name="kind" id="kind" onchange="hint()" <?= $isT ? '' : 'style="display:none"' ?>>
     <?php foreach ($kinds as $k => $n) echo '<option value="'.$k.'"'.($k === $ek ? ' selected' : '').'>'.$n.'</option>'; ?></select></div>
   <div class="col-md-6"><input class="form-control" name="text" placeholder="Текст вопроса" required value="<?= h($edit['text'] ?? '') ?>"></div>
   <?php if ($isT): ?><div class="col-md-2"><input class="form-control" type="number" min="1" max="100" name="score" title="Баллы" value="<?= (int)($edit['max_score'] ?? 1) ?>"></div><?php endif; ?>
  </div>
  <textarea class="form-control mb-1" name="data" rows="5" required></textarea>
  <div class="form-text mb-2" id="hint"></div>
  <div class="mb-2" id="cor" <?= $isT ? '' : 'style="display:none"' ?>>Номер правильного варианта: <input type="number" min="1" name="correct" value="<?= (int)$ec ?>" style="width:80px"></div>
  <button class="btn btn-primary"><?= $edit ? 'Сохранить вопрос' : 'Добавить' ?></button>
  <?php if ($edit) echo '<a class="btn btn-link" href="form_edit.php?id='.$id.'">Отмена</a>'; ?>
 </form>
</div></div>
<script>
document.querySelector('[name=data]').value = <?= json_encode(implode("\n", $el), JSON_UNESCAPED_UNICODE) ?>;
function hint(){ var k=document.getElementById('kind').value;
 document.getElementById('hint').textContent={single:'Каждый вариант ответа — на новой строке.',order:'Шаги в ПРАВИЛЬНОЙ последовательности, по одному на строке (участнику они покажутся перемешанными).',match:'Каждая пара на новой строке: слева = справа.'}[k];
 document.getElementById('cor').style.display=(k==='single'&&<?= $isT ? 'true' : 'false' ?>)?'':'none'; }
hint();
</script>
<?php endif; foot();
