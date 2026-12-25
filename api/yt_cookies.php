<?php
/**
 * YouTube Cookies 管理接口（供页面上的「添加 Cookies」按钮调用）
 *
 * GET  /api/yt_cookies.php?action=status   读取当前 storage/yt/cookies.txt 的检测结果
 * POST /api/yt_cookies.php?action=save     请求体为 cookies.txt 文本；校验含 YouTube 登录态后才写入
 *
 * 判定规则与 youtube.php 的 cookieFileState() 保持一致：
 *   SID / __Secure-1PSID / SAPISID / LOGIN_INFO 之一且值长度 > 20，才算带登录态。
 * 校验不通过时不会覆盖原有 cookies.txt，页面上按钮也保持可见。
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function ytc_out($code, $msg, $data = [])
{
    echo json_encode([
        'code' => $code,
        'msg'  => $msg,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * 解析 Netscape cookies.txt 文本。
 * @return array{count:int, login:bool, loginNames:array, youtube:int, total:int, weak:array}
 */
function ytc_analyze($raw)
{
    $st = [
        'count'      => 0,   // 有效 Cookie 条数
        'total'      => 0,   // 所有有效行（含非 youtube 域）
        'youtube'    => 0,   // youtube.com 域的 Cookie 条数
        'login'      => false,
        'loginNames' => [],
    ];
    if (!is_string($raw) || $raw === '') {
        return $st;
    }
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }
    $auth = ['sid' => 1, '__secure-1psid' => 1, 'sapisid' => 1, 'login_info' => 1];
    $seenLogin = [];
    foreach (preg_split('/\r?\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $httpOnly = stripos($line, '#HttpOnly_') === 0;
        if ($line[0] === '#' && !$httpOnly) {
            continue;
        }
        if ($httpOnly) {
            $line = substr($line, strlen('#HttpOnly_'));
        }
        $p = explode("\t", $line);
        if (count($p) < 7) {
            continue;
        }
        $domain = strtolower(trim($p[0]));
        $name   = strtolower(trim($p[5]));
        $val    = trim($p[6]);
        if ($val === '' || $name === '') {
            continue;
        }
        $st['total']++;
        $isYt = (strpos($domain, 'youtube.com') !== false) || (strpos($domain, 'youtu.be') !== false)
            || (strpos($domain, 'google.com') !== false);
        if ($isYt) {
            $st['youtube']++;
            $st['count']++;
        }
        if (isset($auth[$name]) && strlen($val) > 20) {
            $st['login'] = true;
            if (!isset($seenLogin[$name])) {
                $seenLogin[$name] = true;
                $st['loginNames'][] = $name;
            }
        }
    }
    return $st;
}

$root = dirname(__DIR__);
$dir  = $root . '/storage/yt';
$file = $dir . '/cookies.txt';
$action = isset($_GET['action']) ? strtolower(trim((string)$_GET['action'])) : 'status';

if ($action === 'status') {
    $exists = @is_file($file);
    $raw = $exists ? (string)@file_get_contents($file) : '';
    $st = ytc_analyze($raw);
    ytc_out(200, 'ok', [
        'exists'     => $exists,
        'login'      => $exists && $st['login'],
        'count'      => $st['count'],
        'total'      => $st['total'],
        'loginNames' => $st['loginNames'],
        'path'       => str_replace('/', '\\', $file),
    ]);
}

if ($action === 'save') {
    if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
        ytc_out(405, '请使用 POST 提交 cookies.txt 内容');
    }
    $raw = file_get_contents('php://input');
    if (($raw === false || trim($raw) === '') && isset($_POST['content'])) {
        $raw = (string)$_POST['content'];
    }
    $raw = (string)$raw;
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }
    $len = strlen($raw);
    if ($len === 0) {
        ytc_out(400, '内容为空：请选择 cookies.txt 文件，或把文件内容粘贴到输入框里');
    }
    if ($len > 2 * 1024 * 1024) {
        ytc_out(413, '内容过大（' . round($len / 1024) . ' KB）：cookies.txt 通常只有几十 KB，请确认选对了文件');
    }

    $st = ytc_analyze($raw);
    if ($st['total'] === 0) {
        ytc_out(422, '没有识别到有效的 Cookie 行：请确认导出的是 Netscape 格式的 cookies.txt（制表符分列，不是 JSON）');
    }
    if ($st['youtube'] === 0) {
        ytc_out(422, '文件里没有 youtube.com / google.com 的 Cookie（共 ' . $st['total'] . ' 条）：请先打开 YouTube 再导出');
    }
    if (!$st['login']) {
        ytc_out(422, '解析到 ' . $st['youtube'] . ' 条 YouTube 域 Cookie，但没有检测到登录态（缺 SID / __Secure-1PSID / SAPISID / LOGIN_INFO）。'
            . '请确认浏览器右上角已登录 YouTube，用扩展「Get cookies.txt LOCALLY」导出 Netscape 格式后再试。原文件未被改动。', [
                'exists' => @is_file($file),
                'login'  => false,
                'count'  => $st['count'],
            ]);
    }

    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        ytc_out(500, '无法创建目录：' . str_replace('/', '\\', $dir));
    }

    // 统一成 UTF-8 无 BOM、LF 换行，结尾保留换行
    $clean = str_replace(["\r\n", "\r"], "\n", $raw);
    $clean = rtrim($clean, "\n") . "\n";

    $tmp = $file . '.tmp';
    if (@file_put_contents($tmp, $clean, LOCK_EX) === false) {
        ytc_out(500, '写入临时文件失败：' . str_replace('/', '\\', $file));
    }
    // Windows 上 rename 覆盖已存在文件可能失败，先尝试 rename，再退化到 copy
    $ok = @rename($tmp, $file);
    if (!$ok) {
        $ok = @copy($tmp, $file);
        @unlink($tmp);
    }
    if (!$ok) {
        @unlink($tmp);
        ytc_out(500, '保存 cookies.txt 失败，请检查文件权限或是否被其它程序占用');
    }

    // 让后续解析优先使用这份刚导入的 cookies.txt（覆盖上次成功的方案记忆）
    @file_put_contents($dir . '/.cookie', '--cookies ' . escapeshellarg($file));

    clearstatcache(true, $file);
    $verify = ytc_analyze((string)@file_get_contents($file));
    if (!$verify['login']) {
        ytc_out(500, '保存后复检未通过，请重新导出 cookies.txt 后再试');
    }

    ytc_out(200, '已保存并检测到登录态', [
        'exists'     => true,
        'login'      => true,
        'count'      => $verify['count'],
        'total'      => $verify['total'],
        'loginNames' => $verify['loginNames'],
        'path'       => str_replace('/', '\\', $file),
    ]);
}

ytc_out(400, '不支持的操作');
