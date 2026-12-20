<?php
// Публичный API участника. Все решения (время, статус, баллы) принимает сервер.
require 'inc/db.php';
$a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
const NOLIMIT = 2147483647;

function pubform($pid) {
    $f = q('SELECT * FROM forms WHERE public_id=?', [(string)$pid])->fetch();
    if (!$f || $f['status'] === 'draft') js(['error' => 'Форма не найдена'], 404);
    return $f;
}
function attempt($tok) {
    $t = q('SELECT a.*,f.status,f.type,f.title FROM attempts a JOIN forms f ON f.id=a.form_id WHERE a.token=?', [(string)$tok])->fetch();
    if (!$t) js(['error' => 'Попытка не найдена'], 404);
    return $t;
}
function maxscore($fid) { return (int)q('SELECT COALESCE(SUM(max_score),0) FROM questions WHERE form_id=?', [$fid])->fetchColumn(); }
// Перемешивание, одинаковое при каждом обновлении страницы (seed хранится в попытке)
function shuf($arr, $seed) {
    $s = $arr; mt_srand($seed); shuffle($s);
    if (count($s) > 1 && $s === $arr) $s[] = array_shift($s);
    return $s;
}

if ($a === 'info') {
    $f = pubform($_GET['id'] ?? '');
    js(['title' => $f['title'], 'type' => $f['type'], 'status' => $f['status'], 'duration' => (int)$f['duration_sec'],
        'n' => (int)q('SELECT COUNT(*) FROM questions WHERE form_id=?', [$f['id']])->fetchColumn(), 'max' => maxscore($f['id'])]);
}

if ($a === 'start') {
    $f = pubform($_GET['id'] ?? '');
    $tok = (string)($_GET['tok'] ?? '');
    if ($tok !== '' && q('SELECT 1 FROM attempts WHERE token=? AND form_id=?', [$tok, $f['id']])->fetch()) js(['token' => $tok]); // та же попытка
    if ($f['status'] !== 'published') js(['error' => 'Приём ответов закрыт'], 403);
    $now = time(); $tok = bin2hex(random_bytes(16));
    $end = ($f['type'] === 'test' && $f['duration_sec'] > 0) ? $now + (int)$f['duration_sec'] : NOLIMIT;
    q('INSERT INTO attempts(form_id,token,seed,started_at,ends_at) VALUES(?,?,?,?,?)', [$f['id'], $tok, random_int(1, 1000000000), $now, $end]);
    js(['token' => $tok]);
}

if ($a === 'state') {
    $t = attempt($_GET['tok'] ?? '');
    if ($t['submitted_at'] !== null) js(['state' => 'done', 'type' => $t['type'], 'score' => $t['score'], 'max' => maxscore($t['form_id'])]);
    if ($t['status'] !== 'published') js(['state' => 'closed']);
    if (time() > $t['ends_at']) js(['state' => 'expired']);
    $out = [];
    foreach (q('SELECT * FROM questions WHERE form_id=? ORDER BY position,id', [$t['form_id']])->fetchAll() as $qq) {
        $r = ['id' => (int)$qq['id'], 'kind' => $qq['kind'], 'text' => $qq['text'], 'max_score' => (int)$qq['max_score']];
        $seed = $t['seed'] + $qq['id'];
        if ($qq['kind'] === 'single') $r['options'] = q('SELECT id,text FROM options WHERE question_id=? ORDER BY position,id', [$qq['id']])->fetchAll(); // без is_correct
        if ($qq['kind'] === 'order') $r['items'] = shuf(q('SELECT text FROM order_items WHERE question_id=? ORDER BY correct_pos', [$qq['id']])->fetchAll(PDO::FETCH_COLUMN), $seed);
        if ($qq['kind'] === 'match') {
            $p = q('SELECT id,left_text,right_text FROM match_pairs WHERE question_id=? ORDER BY id', [$qq['id']])->fetchAll();
            $r['left'] = array_map(fn($x) => ['id' => (int)$x['id'], 'text' => $x['left_text']], $p);
            $r['right'] = shuf(array_column($p, 'right_text'), $seed);
        }
        $out[] = $r;
    }
    js(['state' => 'run', 'questions' => $out, 'now' => time(), 'ends_at' => (int)$t['ends_at'], 'timed' => $t['ends_at'] < NOLIMIT]);
}

if ($a === 'submit') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') js(['error' => 'Только POST'], 405);
    $t = attempt($in['token'] ?? '');
    if ($t['submitted_at'] !== null) js(['error' => 'Ответ по этой попытке уже принят'], 409);
    if ($t['status'] !== 'published') js(['error' => 'Приём ответов закрыт'], 403);
    if (time() > $t['ends_at']) js(['error' => 'Время вышло'], 410);
    $ans = is_array($in['answers'] ?? null) ? $in['answers'] : [];
    $qs = q('SELECT * FROM questions WHERE form_id=? ORDER BY position,id', [$t['form_id']])->fetchAll();
    $ids = array_map('intval', array_column($qs, 'id'));
    foreach (array_keys($ans) as $k) if (!in_array((int)$k, $ids, true)) js(['error' => 'Ответы не соответствуют вопросам формы'], 400);
    $total = 0; $rows = [];
    foreach ($qs as $qq) {
        $v = $ans[$qq['id']] ?? null; $earned = 0; $max = (int)$qq['max_score'];
        if ($qq['kind'] === 'single') {
            $o = is_scalar($v) ? q('SELECT is_correct FROM options WHERE id=? AND question_id=?', [(int)$v, $qq['id']])->fetch() : false;
            if ($t['type'] === 'survey' && !$o) js(['error' => 'Ответьте на все вопросы'], 400);
            if ($o && $o['is_correct']) $earned = $max;
        } elseif ($qq['kind'] === 'order') {
            $good = q('SELECT text FROM order_items WHERE question_id=? ORDER BY correct_pos', [$qq['id']])->fetchAll(PDO::FETCH_COLUMN);
            if (is_array($v) && array_values($v) === $good) $earned = $max;
        } else {
            $p = q('SELECT id,right_text FROM match_pairs WHERE question_id=?', [$qq['id']])->fetchAll();
            $ok = is_array($v) && count($v) === count($p);
            if ($ok) foreach ($p as $x) if (!isset($v[$x['id']]) || $v[$x['id']] !== $x['right_text']) { $ok = false; break; }
            if ($ok) $earned = $max;
        }
        $total += $earned; $rows[] = [$qq['id'], json_encode($v, JSON_UNESCAPED_UNICODE), $earned];
    }
    db()->beginTransaction();
    // условие submitted_at IS NULL защищает от двойной отправки
    $u = q('UPDATE attempts SET submitted_at=?,score=? WHERE id=? AND submitted_at IS NULL', [time(), $t['type'] === 'test' ? $total : null, $t['id']]);
    if (!$u->rowCount()) { db()->rollBack(); js(['error' => 'Ответ по этой попытке уже принят'], 409); }
    foreach ($rows as $r) q('INSERT INTO answers(attempt_id,question_id,answer_json,earned) VALUES(?,?,?,?)', [$t['id'], $r[0], $r[1], $r[2]]);
    db()->commit();
    js(['ok' => true, 'type' => $t['type'], 'score' => $total, 'max' => maxscore($t['form_id'])]);
}
js(['error' => 'Неизвестный запрос'], 400);
