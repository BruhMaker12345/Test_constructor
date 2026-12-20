<?php
// Все действия автора (только POST + CSRF + проверка владельца + блокировка после ответов)
require 'inc/db.php'; need_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: dashboard.php'); exit; }
csrf_check();
$do = $_POST['do'] ?? ''; $id = (int)($_POST['id'] ?? 0);
function back($m, $to = 'dashboard.php') { $_SESSION['flash'] = $m; header('Location: '.$to); exit; }
const LOCKMSG = 'У формы уже есть принятые ответы — изменения запрещены. Создайте копию без ответов.';

if ($do === 'create') {
    $title = trim($_POST['title'] ?? ''); $type = ($_POST['type'] ?? '') === 'survey' ? 'survey' : 'test';
    if ($title === '') back('Введите название');
    q('INSERT INTO forms(author_id,title,type,public_id,created_at) VALUES(?,?,?,?,?)', [uid(), mb_substr($title, 0, 200), $type, bin2hex(random_bytes(16)), time()]);
    header('Location: form_edit.php?id='.db()->lastInsertId()); exit;
}

$f = own_form($id); $to = 'form_edit.php?id='.$id;

if ($do === 'save_settings') {
    if (locked($id)) back(LOCKMSG, $to);
    $title = trim($_POST['title'] ?? ''); $type = ($_POST['type'] ?? '') === 'survey' ? 'survey' : 'test';
    $dur = $type === 'test' ? max(0, min(86400, (int)($_POST['duration'] ?? 0))) : 0;
    if ($title === '') back('Введите название', $to);
    if ($type === 'survey' && q("SELECT 1 FROM questions WHERE form_id=? AND kind<>'single' LIMIT 1", [$id])->fetch())
        back('Опрос может содержать только вопросы «Один вариант». Удалите остальные вопросы.', $to);
    q('UPDATE forms SET title=?,type=?,duration_sec=? WHERE id=?', [mb_substr($title, 0, 200), $type, $dur, $id]);
    if ($type !== $f['type']) q('UPDATE questions SET max_score=? WHERE form_id=?', [$type === 'test' ? 1 : 0, $id]);
    back('Настройки сохранены', $to);
}

if ($do === 'save_question') {
    if (locked($id)) back(LOCKMSG, $to);
    $kind = $_POST['kind'] ?? 'single';
    if (!in_array($kind, ['single', 'order', 'match'], true) || ($f['type'] === 'survey' && $kind !== 'single')) back('Недопустимый формат вопроса', $to);
    $text = trim($_POST['text'] ?? '');
    $score = $f['type'] === 'test' ? max(1, min(100, (int)($_POST['score'] ?? 1))) : 0;
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)($_POST['data'] ?? ''))), 'strlen'));
    if ($text === '') back('Введите текст вопроса', $to);
    $pairs = [];
    if ($kind === 'match') {
        foreach ($lines as $l) { $p = explode('=', $l, 2); if (count($p) === 2 && trim($p[0]) !== '' && trim($p[1]) !== '') $pairs[] = [trim($p[0]), trim($p[1])]; }
        if (count($pairs) < 2) back('Нужно минимум 2 пары вида «слева = справа»', $to);
    } elseif (count($lines) < 2) back('Нужно минимум 2 строки', $to);
    $correct = (int)($_POST['correct'] ?? 0);
    if ($kind === 'single' && $f['type'] === 'test' && ($correct < 1 || $correct > count($lines))) back('Укажите номер правильного варианта (от 1 до '.count($lines).')', $to);
    $qid = (int)($_POST['qid'] ?? 0);
    db()->beginTransaction();
    if ($qid) {
        if (!q('SELECT 1 FROM questions WHERE id=? AND form_id=?', [$qid, $id])->fetch()) { db()->rollBack(); back('Вопрос не найден', $to); }
        q('UPDATE questions SET kind=?,text=?,max_score=? WHERE id=?', [$kind, $text, $score, $qid]);
        foreach (['options', 'order_items', 'match_pairs'] as $t) q("DELETE FROM $t WHERE question_id=?", [$qid]);
    } else {
        $pos = 1 + (int)q('SELECT COALESCE(MAX(position),0) FROM questions WHERE form_id=?', [$id])->fetchColumn();
        q('INSERT INTO questions(form_id,position,kind,text,max_score) VALUES(?,?,?,?,?)', [$id, $pos, $kind, $text, $score]);
        $qid = (int)db()->lastInsertId();
    }
    if ($kind === 'single') foreach ($lines as $i => $l) q('INSERT INTO options(question_id,position,text,is_correct) VALUES(?,?,?,?)', [$qid, $i + 1, mb_substr($l, 0, 500), ($f['type'] === 'test' && $i + 1 === $correct) ? 1 : 0]);
    if ($kind === 'order') foreach ($lines as $i => $l) q('INSERT INTO order_items(question_id,text,correct_pos) VALUES(?,?,?)', [$qid, mb_substr($l, 0, 500), $i + 1]);
    if ($kind === 'match') foreach ($pairs as $p) q('INSERT INTO match_pairs(question_id,left_text,right_text) VALUES(?,?,?)', [$qid, mb_substr($p[0], 0, 500), mb_substr($p[1], 0, 500)]);
    db()->commit();
    back('Вопрос сохранён', $to);
}

if ($do === 'delete_question') {
    if (locked($id)) back(LOCKMSG, $to);
    q('DELETE FROM questions WHERE id=? AND form_id=?', [(int)($_POST['qid'] ?? 0), $id]);
    back('Вопрос удалён', $to);
}

if ($do === 'publish') {
    if ($f['status'] !== 'draft') back('Опубликовать можно только черновик');
    if (!q('SELECT 1 FROM questions WHERE form_id=? LIMIT 1', [$id])->fetch()) back('Добавьте хотя бы один вопрос', $to);
    q("UPDATE forms SET status='published' WHERE id=?", [$id]);
    back('Форма опубликована. Скопируйте ссылку для участников.');
}

if ($do === 'close') {
    q("UPDATE forms SET status='closed' WHERE id=? AND status='published'", [$id]);
    back('Приём ответов закрыт');
}

if ($do === 'copy') {
    db()->beginTransaction();
    q("INSERT INTO forms(author_id,title,type,status,duration_sec,public_id,created_at) VALUES(?,?,?,'draft',?,?,?)",
      [uid(), mb_substr($f['title'], 0, 185).' (копия)', $f['type'], $f['duration_sec'], bin2hex(random_bytes(16)), time()]);
    $nid = (int)db()->lastInsertId();
    foreach (q('SELECT * FROM questions WHERE form_id=? ORDER BY position,id', [$id])->fetchAll() as $qq) {
        q('INSERT INTO questions(form_id,position,kind,text,max_score) VALUES(?,?,?,?,?)', [$nid, $qq['position'], $qq['kind'], $qq['text'], $qq['max_score']]);
        $nq = (int)db()->lastInsertId();
        q('INSERT INTO options(question_id,position,text,is_correct) SELECT ?,position,text,is_correct FROM options WHERE question_id=? ORDER BY id', [$nq, $qq['id']]);
        q('INSERT INTO order_items(question_id,text,correct_pos) SELECT ?,text,correct_pos FROM order_items WHERE question_id=? ORDER BY id', [$nq, $qq['id']]);
        q('INSERT INTO match_pairs(question_id,left_text,right_text) SELECT ?,left_text,right_text FROM match_pairs WHERE question_id=? ORDER BY id', [$nq, $qq['id']]);
    }
    db()->commit();
    back('Копия создана (черновик, без ответов)', 'form_edit.php?id='.$nid);
}

if ($do === 'delete') { q('DELETE FROM forms WHERE id=?', [$id]); back('Форма удалена'); }
back('Неизвестное действие');
