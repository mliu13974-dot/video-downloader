<?php
/**
 * 后台下载进程（CLI）
 *
 * 由 api/dl.php 用 start /B 拉起，不占用 PHP 内置服务器的 worker。
 * 用 curl 把文件流式写入磁盘，并把进度写进 storage/dl/<id>.json，
 * 前端轮询 status 就能拿到「已下载 / 总大小 / 速度」。
 *
 * 用法：php dl_worker.php <taskId>
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('cli only');
}

$ROOT = dirname(__DIR__);
require_once __DIR__ . '/dl_lib.php';

$id = isset($argv[1]) ? trim($argv[1]) : '';
if (!dl_valid_id($id)) {
    fwrite(STDERR, "bad id\n");
    exit(2);
}

$task = dl_task_read($ROOT, $id);
if (!$task) {
    fwrite(STDERR, "task not found\n");
    exit(3);
}

$url = (string)($task['url'] ?? '');
if (!preg_match('#^https?://#i', $url)) {
    dl_task_update($ROOT, $id, [
        'status'  => 'error',
        'message' => '下载地址无效',
        'ended'   => time(),
    ]);
    exit(4);
}

$dir = dl_download_dir();
if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
    $dir = $ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'downloads';
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
}

$name = dl_safe_name((string)($task['name'] ?? ''), $url);
$final = dl_unique_path($dir, $name);
$part = $final . '.part';

dl_task_update($ROOT, $id, [
    'status'  => 'running',
    'file'    => $final,
    'name'    => basename($final),
    'part'    => $part,
    'started' => time(),
]);

$fp = @fopen($part, 'wb');
if (!$fp) {
    dl_task_update($ROOT, $id, [
        'status'  => 'error',
        'message' => '无法写入目标目录：' . $dir,
        'ended'   => time(),
    ]);
    exit(5);
}

/* 进度回调：每 300ms 落一次盘（先写 .tmp 再 rename，避免前端读到半个 JSON） */
$state = [
    'downloaded' => 0,
    'total'      => 0,
    'written'    => 0.0,
    'cancel'     => false,
];

$flush = function (array $extra = []) use ($ROOT, $id, $part, &$state) {
    $payload = array_merge([
        'status'     => 'running',
        'downloaded' => (int)$state['downloaded'],
        'total'      => (int)$state['total'],
        'part'       => $part,
        'updated'    => microtime(true),
    ], $extra);
    dl_task_update($ROOT, $id, $payload);
};

$ch = curl_init($url);
/* 各站 CDN 防盗链校验的 Referer 不同，按域名给对应的站点首页 */
$dlHost = strtolower((string)parse_url($url, PHP_URL_HOST));
$dlReferer = 'https://www.douyin.com/';
if (strpos($dlHost, 'bilibili') !== false || strpos($dlHost, 'bilivideo') !== false || strpos($dlHost, 'hdslb') !== false) {
    $dlReferer = 'https://www.bilibili.com/';
} elseif (strpos($dlHost, 'xiaohongshu') !== false || strpos($dlHost, 'xhscdn') !== false) {
    $dlReferer = 'https://www.xiaohongshu.com/';
} elseif (strpos($dlHost, 'kuaishou') !== false || strpos($dlHost, 'kwaicdn') !== false) {
    $dlReferer = 'https://www.kuaishou.com/';
} elseif (strpos($dlHost, 'weibo') !== false || strpos($dlHost, 'sinaimg') !== false) {
    $dlReferer = 'https://weibo.com/';
} elseif (strpos($dlHost, 'youtube') !== false || strpos($dlHost, 'googlevideo') !== false) {
    $dlReferer = 'https://www.youtube.com/';
}
curl_setopt_array($ch, [
    CURLOPT_FILE            => $fp,
    CURLOPT_FOLLOWLOCATION  => true,
    CURLOPT_MAXREDIRS       => 8,
    CURLOPT_CONNECTTIMEOUT  => 20,
    CURLOPT_TIMEOUT         => 0,
    CURLOPT_SSL_VERIFYPEER  => false,
    CURLOPT_SSL_VERIFYHOST  => 0,
    CURLOPT_USERAGENT       => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Mobile Safari/537.36',
    CURLOPT_REFERER         => $dlReferer,
    CURLOPT_HTTPHEADER      => ['Accept: */*'],
    CURLOPT_NOPROGRESS      => false,
    CURLOPT_LOW_SPEED_LIMIT => 1024 * 8,
    CURLOPT_LOW_SPEED_TIME  => 30,
    CURLOPT_XFERINFOFUNCTION => function ($ch, $dltotal, $dlnow, $ultotal, $ulnow) use (&$state, $flush, $ROOT, $id) {
        $state['downloaded'] = (int)$dlnow;
        $tot = (int)$dltotal;
        if ($tot > 0) $state['total'] = $tot;

        $now = microtime(true);
        // 取消标记：前端点「取消」写 cancel=true
        if ($now - ($state['checked'] ?? 0) > 1.0) {
            $state['checked'] = $now;
            $cur = dl_task_read($ROOT, $id);
            if ($cur && !empty($cur['cancel'])) {
                $state['cancel'] = true;
                $flush(['message' => '已取消']);
                return 1; // 中止传输
            }
        }

        if ($now - $state['written'] > 0.3) {
            $state['written'] = $now;
            $flush();
        }
        return 0;
    },
]);

$ok = curl_exec($ch);
$errno = curl_errno($ch);
$errmsg = curl_error($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$size = (int)fread_safe_size($part);
curl_close($ch);
@fclose($fp);

/* 取消：清掉半截文件 */
if (!empty($state['cancel'])) {
    @unlink($part);
    dl_task_update($ROOT, $id, [
        'status'  => 'canceled',
        'message' => '已取消',
        'ended'   => time(),
    ]);
    exit(0);
}

$badCode = ($http !== 0 && ($http < 200 || $http >= 400));
if (!$ok || $errno || $badCode || $size < 1024) {
    @unlink($part);
    $msg = $errno ? ('传输失败：' . $errmsg) : ($badCode ? ('服务器返回 HTTP ' . $http) : '下载内容为空或过小');
    dl_task_update($ROOT, $id, [
        'status'     => 'error',
        'message'    => $msg,
        'http'       => $http,
        'file'       => '',
        'downloaded' => 0,
        'total'      => 0,
        'ended'      => time(),
    ]);
    exit(6);
}

/* 没拿到扩展名时按 Content-Type 补一个 */
if (!pathinfo($final, PATHINFO_EXTENSION)) {
    $ext = dl_ext_from_mime($ctype);
    if ($ext) {
        $newFinal = $final . '.' . $ext;
        if (@rename($part, $newFinal)) {
            $part = $newFinal . '.part';
            $final = $newFinal;
        }
    }
}

if (!@rename($part, $final)) {
    dl_task_update($ROOT, $id, [
        'status'  => 'error',
        'message' => '文件落盘失败（可能被占用）',
        'ended'   => time(),
    ]);
    exit(7);
}

dl_task_update($ROOT, $id, [
    'status'     => 'done',
    'downloaded' => $size,
    'total'      => $size,
    'size'       => $size,
    'file'       => $final,
    'name'       => basename($final),
    'mime'       => $ctype,
    'ended'      => time(),
]);
exit(0);

/* ------------------------------------------------------------------ */

function fread_safe_size($p)
{
    clearstatcache(true, $p);
    return is_file($p) ? (int)filesize($p) : 0;
}
