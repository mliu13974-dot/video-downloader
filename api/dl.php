<?php
/**
 * 下载任务接口
 *
 * GET /api/dl.php?action=start&url=<mediaUrl>&name=<fileName>
 *   → { code:0, id }           创建任务，后台进程开始下载
 * GET /api/dl.php?action=status&id=<id>
 *   → { code:0, status, percent, downloaded, total, speed, name, path, message }
 * GET /api/dl.php?action=file&id=<id>
 *   → 以附件形式输出文件（「另存为」用）
 * GET /api/dl.php?action=reveal&id=<id>
 *   → 在资源管理器中选中该文件
 * GET /api/dl.php?action=cancel&id=<id>
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$ROOT = dirname(__DIR__);
require_once __DIR__ . '/dl_lib.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';
$id = isset($_GET['id']) ? trim((string)$_GET['id']) : '';

switch ($action) {
    case 'start':
        dl_handle_start($ROOT);
        break;
    case 'status':
        dl_handle_status($ROOT, $id);
        break;
    case 'file':
        dl_handle_file($ROOT, $id);
        break;
    case 'reveal':
        dl_handle_reveal($ROOT, $id);
        break;
    case 'cancel':
        if (!dl_valid_id($id)) dl_fail('任务 id 无效');
        dl_task_update($ROOT, $id, ['cancel' => true]);
        dl_ok(['id' => $id]);
        break;
    case 'cleanup':
        dl_handle_cleanup($ROOT);
        break;
    default:
        dl_fail('未知操作');
}

/* ------------------------------------------------------------------ */

function dl_ok(array $data = [])
{
    echo json_encode(array_merge(['code' => 0], $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function dl_fail($msg, $code = 400)
{
    http_response_code($code);
    echo json_encode(['code' => 1, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function dl_handle_start($ROOT)
{
    $url = isset($_GET['url']) ? trim((string)$_GET['url']) : '';
    $name = isset($_GET['name']) ? (string)$_GET['name'] : '';

    if (!preg_match('#^https?://#i', $url)) dl_fail('下载地址无效');
    if (strlen($url) > 4000) dl_fail('下载地址过长');

    $id = bin2hex(random_bytes(8));
    $safe = dl_safe_name($name, $url);

    dl_task_update($ROOT, $id, [
        'id'      => $id,
        'url'     => $url,
        'name'    => $safe,
        'status'  => 'queued',
        'created' => time(),
    ]);

    $spawned = dl_spawn_worker($ROOT, $id);
    if (!$spawned) {
        // 起后台进程失败：退化为「打开直链」，不让用户卡死
        dl_task_update($ROOT, $id, ['status' => 'error', 'message' => '后台下载进程启动失败']);
        dl_fail('后台下载进程启动失败', 500);
    }

    dl_ok(['id' => $id, 'name' => $safe]);
}

function dl_spawn_worker($ROOT, $id)
{
    $php = defined('PHP_BINARY') ? PHP_BINARY : '';
    if (!$php || !is_file($php)) return false;

    $args = [];
    $ini = php_ini_loaded_file();
    if ($ini && is_file($ini)) {
        $args[] = '-c';
        $args[] = $ini;
        $ext = ini_get('extension_dir');
        if ($ext) {
            $args[] = '-d';
            $args[] = 'extension_dir=' . $ext;
        }
    }
    $args[] = __DIR__ . DIRECTORY_SEPARATOR . 'dl_worker.php';
    $args[] = $id;

    $cmd = escapeshellarg($php);
    foreach ($args as $a) $cmd .= ' ' . escapeshellarg($a);

    if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
        // cmd 的 start 才能脱离父进程
        $line = 'start "ShortParseDL" /B ' . $cmd . ' > NUL 2>&1';
        $h = @popen($line, 'r');
        if (!$h) return false;
        @pclose($h);
        return true;
    }

    $line = $cmd . ' > /dev/null 2>&1 &';
    $h = @popen($line, 'r');
    if (!$h) return false;
    @pclose($h);
    return true;
}

function dl_handle_status($ROOT, $id)
{
    if (!dl_valid_id($id)) dl_fail('任务 id 无效');
    $t = dl_task_read($ROOT, $id);
    if (!$t) dl_fail('任务不存在', 404);

    $downloaded = (int)($t['downloaded'] ?? 0);
    $total = (int)($t['total'] ?? 0);
    $status = (string)($t['status'] ?? 'queued');

    if ($status === 'done' && !empty($t['file'])) {
        $real = is_file($t['file']) ? (int)filesize($t['file']) : 0;
        if ($real > 0) { $downloaded = $real; $total = $real; }
        $total = max($total, $downloaded);
    }

    $percent = 0;
    if ($total > 0) {
        $percent = (int)floor($downloaded * 100 / $total);
        if ($percent > 99 && $status !== 'done') $percent = 99;
        if ($status === 'done') $percent = 100;
    } elseif ($status === 'done') {
        $percent = 100;
    }

    dl_ok([
        'id'         => $id,
        'status'     => $status,
        'percent'    => $percent,
        'downloaded' => $downloaded,
        'total'      => $total,
        'size_text'  => dl_human($downloaded) . ($total > 0 ? ' / ' . dl_human($total) : ''),
        'name'       => (string)($t['name'] ?? ''),
        'path'       => (string)($t['file'] ?? ''),
        'message'    => (string)($t['message'] ?? ''),
    ]);
}

/** 只允许输出下载目录内的文件 */
function dl_guard_path($path)
{
    $path = (string)$path;
    if ($path === '' || !is_file($path)) return false;
    $dirs = [];
    $d = dl_download_dir();
    if ($d) $dirs[] = $d;
    $dirs[] = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'downloads';
    $real = realpath($path);
    if ($real === false) return false;
    foreach ($dirs as $dir) {
        $rd = realpath($dir);
        if ($rd && strpos($real, $rd . DIRECTORY_SEPARATOR) === 0) return $real;
    }
    return false;
}

function dl_handle_file($ROOT, $id)
{
    if (!dl_valid_id($id)) dl_fail('任务 id 无效');
    $t = dl_task_read($ROOT, $id);
    if (!$t || empty($t['file'])) dl_fail('文件不存在', 404);
    $real = dl_guard_path($t['file']);
    if (!$real) dl_fail('文件不存在', 404);

    $name = basename($real);
    $mime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $m = $fi ? finfo_file($fi, $real) : '';
        if ($m) $mime = $m;
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($real));
    header('Cache-Control: no-store');
    header(
        "Content-Disposition: attachment; filename=\"" . preg_replace('/[^\x20-\x7E]/', '_', $name)
        . "\"; filename*=UTF-8''" . rawurlencode($name)
    );
    header('X-Content-Type-Options: nosniff');
    readfile($real);
    exit;
}

function dl_handle_reveal($ROOT, $id)
{
    if (!dl_valid_id($id)) dl_fail('任务 id 无效');
    $t = dl_task_read($ROOT, $id);
    if (!$t) dl_fail('任务不存在', 404);
    $real = dl_guard_path($t['file'] ?? '');
    if (!$real) dl_fail('文件不存在', 404);

    if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
        $line = 'explorer /select,"' . str_replace('/', DIRECTORY_SEPARATOR, $real) . '"';
        @pclose(@popen($line, 'r'));
    }
    dl_ok(['path' => $real]);
}

/** 清掉 3 天前的状态文件，避免 storage/dl 无限堆积 */
function dl_handle_cleanup($ROOT)
{
    $dir = dl_state_dir($ROOT);
    $n = 0;
    foreach ((array)@glob($dir . DIRECTORY_SEPARATOR . '*.json') as $f) {
        if (is_file($f) && time() - filemtime($f) > 3 * 86400) {
            @unlink($f);
            $n++;
        }
    }
    dl_ok(['removed' => $n]);
}
