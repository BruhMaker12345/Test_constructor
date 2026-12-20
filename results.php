<?php
require 'inc/db.php'; require 'inc/layout.php'; need_login();
$f = own_form($_GET['id'] ?? 0); $id = (int)$f['id'];
$qs = q('SELECT * FROM questions WHERE form_id=? ORDER BY position,id', [$id])->fetchAll();
$done = q('SELECT * FROM attempts WHERE form_id=? AND submitted_at IS NOT NULL ORDER BY id', [$id])->fetchAll();
head('Ответы: '.$f['title']);
echo '<h4>'.h($f['title']).'</h4><p class="text-muted">Принятых ответов: '.count($done).'</p>';
if ($f['type'] === 'survey') {
    foreach ($qs as $i => $qq) {
        $c = [];
        foreach (q('SELECT answer_json v,COUNT(*) c FROM answers WHERE question_id=? GROUP BY answer_json', [$qq['id']]) as $r) $c[$r['v']] = (int)$r['c'];
        echo '<div class="card mb-3"><div class="card-body"><h6>'.($i + 1).'. '.h($qq['text']).'</h6><table class="table table-sm mb-0">';
        foreach (q('SELECT id,text FROM options WHERE question_id=? ORDER BY position,id', [$qq['id']])->fetchAll() as $o) {
            $n = $c[(string)$o['id']] ?? 0; $pc = count($done) ? round($n * 100 / count($done)) : 0;
            echo '<tr><td style="width:45%">'.h($o['text']).'</td><td><div class="progress"><div class="progress-bar" style="width:'.$pc.'%"></div></div></td><td style="width:90px"><b>'.$n.'</b> ('.$pc.'%)</td></tr>';
        }
        echo '</table></div></div>';
    }
} else {
    $max = array_sum(array_column($qs, 'max_score'));
    echo '<div class="table-responsive"><table class="table table-sm table-bordered bg-white"><tr><th>№</th><th>Дата</th>';
    foreach ($qs as $i => $qq) echo '<th>В'.($i + 1).' ('.$qq['max_score'].')</th>';
    echo '<th>Итого из '.$max.'</th></tr>';
    foreach ($done as $a) {
        $e = []; foreach (q('SELECT question_id,earned FROM answers WHERE attempt_id=?', [$a['id']]) as $r) $e[$r['question_id']] = $r['earned'];
        echo '<tr><td>'.$a['id'].'</td><td>'.date('d.m.Y H:i:s', $a['submitted_at']).'</td>';
        foreach ($qs as $qq) echo '<td>'.($e[$qq['id']] ?? 0).'</td>';
        echo '<td><b>'.(int)$a['score'].'</b></td></tr>';
    }
    echo '</table></div>';
}
foot();
