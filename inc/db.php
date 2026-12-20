<?php
if (!file_exists(__DIR__.'/config.php')) exit('Создайте inc/config.php по образцу config.example.php');
require __DIR__.'/config.php';
ini_set('display_errors', DEBUG ? '1' : '0');
session_start();
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { preg_match_all('/./us', (string)$s, $m); return implode('', array_slice($m[0], $a, $l)); } }
function db(): PDO {
    static $p;
    if (!$p) $p = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $p;
}
function q($sql, $a = []) { $s = db()->prepare($sql); $s->execute($a); return $s; }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function uid() { return $_SESSION['uid'] ?? 0; }
function need_login() { if (!uid()) { header('Location: index.php'); exit; } }
function csrf() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_check() { if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Ошибка CSRF. Обновите страницу.'); } }
// Форма принадлежит текущему автору, иначе 404
function own_form($id) {
    $f = q('SELECT * FROM forms WHERE id=? AND author_id=?', [(int)$id, uid()])->fetch();
    if (!$f) { http_response_code(404); exit('Форма не найдена'); }
    return $f;
}
// Есть ли хотя бы один принятый ответ (после него правки запрещены)
function locked($fid) { return (bool)q('SELECT 1 FROM attempts WHERE form_id=? AND submitted_at IS NOT NULL LIMIT 1', [$fid])->fetch(); }
function js($d, $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
