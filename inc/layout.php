<?php
function head($t) {
    $nav = uid() ? '<a class="btn btn-sm btn-outline-light" href="dashboard.php">Кабинет</a> <a class="btn btn-sm btn-outline-light" href="logout.php">Выйти</a>' : '';
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($t).'</title>'
        .'<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light">'
        .'<nav class="navbar navbar-dark bg-dark mb-4"><div class="container"><a class="navbar-brand" href="dashboard.php">Конструктор тестов</a><div>'.$nav.'</div></div></nav><div class="container pb-5" style="max-width:920px">';
    if (!empty($_SESSION['flash'])) { echo '<div class="alert alert-info">'.h($_SESSION['flash']).'</div>'; unset($_SESSION['flash']); }
}
function foot() { echo '</div></body></html>'; }
// Кнопка-форма POST в actions.php
function pb($do, $id, $label, $cls = 'outline-secondary', $cf = '') {
    return '<form method="post" action="actions.php" class="d-inline"'.($cf ? ' onsubmit="return confirm(\''.$cf.'\')"' : '').'>'
        .'<input type="hidden" name="csrf" value="'.csrf().'"><input type="hidden" name="do" value="'.$do.'"><input type="hidden" name="id" value="'.(int)$id.'">'
        .'<button class="btn btn-sm btn-'.$cls.'">'.$label.'</button></form> ';
}
