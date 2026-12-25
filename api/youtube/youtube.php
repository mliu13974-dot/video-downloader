<?php
/**
 * YouTube 解析接口（本地部署补充）
 *
 * 说明：
 *   项目原版不支持 YouTube，链接会被转发到作者的线上聚合接口，
 *   由对方返回 501「YouTube 需签名流或受限」。
 *   YouTube 的视频流需要 nsig 签名解密 + PO Token，普通网页抓取无法获得直链，
 *   因此这里改为调用本机 yt-dlp（已安装）解析，输出与原项目一致的 JSON 结构。
 *
 * 依赖：yt-dlp（PATH 中可用或通过 YT_DLP 环境变量指定）
 *      需能访问 youtube.com（本机若受限需开启代理 / WARP）
 *
 * 用法：GET /api/youtube/youtube.php?url=https://youtube.com/shorts/xxxx
 */

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

/** 统一输出 */
function outputJson($code, $msg, $data = [])
{
    echo json_encode([
        'code' => $code,
        'msg'  => $msg,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 定位 yt-dlp 可执行文件（优先绝对路径，避免受服务进程 PATH 影响） */
function findYtDlp()
{
    $env = getenv('YT_DLP');
    if ($env && @is_file($env)) {
        return $env;
    }
    $home = getenv('USERPROFILE');
    $local = getenv('LOCALAPPDATA');
    // 安装包内置的 yt-dlp 优先（免依赖，换机也能用）
    $builtin = dirname(__DIR__, 2) . '/runtime/yt-dlp.exe';
    $known = [
        $builtin,
        $home . '\\bin\\yt-dlp.exe',
        $home . '\\bin\\yt-dlp',
        $local . '\\Programs\\yt-dlp\\yt-dlp.exe',
        $home . '\\scoop\\shims\\yt-dlp.exe',
        'C:\\ProgramData\\chocolatey\\bin\\yt-dlp.exe',
        '/usr/local/bin/yt-dlp',
        '/usr/bin/yt-dlp',
    ];
    foreach ($known as $p) {
        if ($p && @is_file($p)) {
            return $p;
        }
    }
    // 最后再尝试 PATH
    foreach (['yt-dlp.exe', 'yt-dlp'] as $name) {
        $out = [];
        $rc = 1;
        @exec('where ' . $name . ' 2>NUL', $out, $rc);
        if ($rc === 0 && !empty($out[0]) && @is_file(trim($out[0]))) {
            return trim($out[0]);
        }
    }
    return null;
}

/** 缓存目录（合并后的成品放在项目内 storage/yt） */
function cacheDir()
{
    $dir = dirname(__DIR__, 2) . '/storage/yt';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

/** 清理超过 24h 的缓存，避免磁盘堆积（不碰 cookies.txt / .cookie 这类配置） */
function cleanupCache($dir)
{
    foreach ((array)@glob($dir . '/*') as $f) {
        $base = basename($f);
        if ($base === 'cookies.txt' || $base === '.cookie') {
            continue;
        }
        if (!preg_match('/\.(mp4|json)$/i', $base)) {
            continue;
        }
        if (@is_file($f) && (time() - @filemtime($f)) > 86400) {
            @unlink($f);
        }
    }
}

/**
 * 用 yt-dlp + ffmpeg 下载并合并音视频，输出单个 mp4
 * @return string|null 成功返回本地文件路径
 */
function mergeToLocal($ytdlp, $ffmpeg, $url, $dir, $vid, $cookieArgs, &$err, $maxH = 720)
{
    if (!$ffmpeg) {
        $err = '未找到 ffmpeg，无法合并音视频';
        return null;
    }
    $maxH = (int) $maxH;
    if ($maxH < 144 || $maxH > 2160) {
        $maxH = 720;
    }
    $out = $dir . '/' . $vid . '.mp4';
    $proxy = findProxy();
    // 按用户选择的画质上限合成单文件 mp4（默认 720p：1080p 源动辄 100MB+，慢网下会拖到请求超时）
    $format = 'bv*[height<=' . $maxH . '][ext=mp4]+ba[ext=m4a]/bv*[height<=' . $maxH . ']+ba/b[height<=' . $maxH . ']'
        . '/bv*[width<=' . $maxH . ']+ba/b[width<=' . $maxH . ']/b';
    $cmd = 'chcp 65001 >nul & set PYTHONIOENCODING=utf-8 & ' . escapeshellarg($ytdlp)
        . ' --no-warnings --no-playlist --no-check-certificate --no-progress'
        . ' --socket-timeout 20 --retries 2'
        . ($cookieArgs !== '' ? ' ' . $cookieArgs : '')
        . ' --ffmpeg-location ' . escapeshellarg($ffmpeg)
        . ($proxy ? ' --proxy ' . escapeshellarg($proxy) : '')
        . ' -f ' . escapeshellarg($format)
        . ' --merge-output-format mp4 --remux-video mp4 --no-part --max-filesize 200M'
        . ' -o ' . escapeshellarg($out)
        . ' ' . escapeshellarg($url) . ' 2>&1';

    $lines = [];
    $rc = 0;
    exec($cmd, $lines, $rc);

    clearstatcache(true, $out);
    if ($rc === 0 && @is_file($out) && @filesize($out) > 20480) {
        return $out;
    }
    // 失败时清掉半成品，避免下次被当成有效缓存
    if (@is_file($out)) {
        @unlink($out);
    }
    $msg = implode("\n", $lines);
    if ($msg !== '' && !mb_check_encoding($msg, 'UTF-8')) {
        $msg = mb_convert_encoding($msg, 'UTF-8', 'GB18030');
    }
    $pick = '';
    foreach (array_reverse(preg_split('/\r?\n/', $msg)) as $l) {
        $l = trim($l);
        if ($l !== '' && strcasecmp($l, 'null') !== 0) {
            $pick = $l;
            break;
        }
    }
    $err = preg_replace('/^ERROR:\s*\[[^\]]+\]\s*[^:]*:\s*/i', '', $pick) ?: '合并失败';
    return null;
}

/** 定位 ffmpeg（仅用于可选合并，找不到不影响合流格式解析） */
function findFfmpeg()
{
    $home = getenv('USERPROFILE');
    // 安装包内置的 ffmpeg 优先
    $builtin = dirname(__DIR__, 2) . '/runtime/ffmpeg.exe';
    $known = [
        $builtin,
        $home . '\\bin\\ffmpeg.exe',
        'C:\\ffmpeg\\bin\\ffmpeg.exe',
        'C:\\ProgramData\\chocolatey\\bin\\ffmpeg.exe',
    ];
    foreach ($known as $p) {
        if ($p && @is_file($p)) {
            return $p;
        }
    }
    $out = [];
    $rc = 1;
    @exec('where ffmpeg 2>NUL', $out, $rc);
    if ($rc === 0 && !empty($out[0]) && @is_file(trim($out[0]))) {
        return trim($out[0]);
    }
    return null;
}

/** 端口探活（0.35 秒超时，不阻塞主流程） */
function proxyAlive($hostport)
{
    $parts = explode(':', trim($hostport));
    if (count($parts) !== 2) {
        return false;
    }
    $fp = @fsockopen($parts[0], (int) $parts[1], $errno, $errstr, 0.35);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

/** 通过代理 CONNECT 到目标站点，真正验证该代理能否翻墙（避免选中失效代理） */
function proxyCanConnect($proxyUrl, $host = 'www.youtube.com', $port = 443)
{
    $u = @parse_url($proxyUrl);
    if (!$u || empty($u['host']) || empty($u['port'])) {
        return false;
    }
    $scheme = strtolower(isset($u['scheme']) ? $u['scheme'] : 'http');
    if (strpos($scheme, 'socks') === 0) {
        // SOCKS 不支持 HTTP CONNECT 探测，只做端口探活
        return proxyAlive($u['host'] . ':' . $u['port']);
    }
    $fp = @fsockopen($u['host'], (int) $u['port'], $errno, $errstr, 0.8);
    if (!$fp) {
        return false;
    }
    stream_set_timeout($fp, 2);
    $req = "CONNECT {$host}:{$port} HTTP/1.1\r\nHost: {$host}:{$port}\r\nProxy-Connection: keep-alive\r\n";
    if (!empty($u['user'])) {
        $req .= 'Proxy-Authorization: Basic '
            . base64_encode($u['user'] . ':' . (isset($u['pass']) ? $u['pass'] : '')) . "\r\n";
    }
    $req .= "\r\n";
    @fwrite($fp, $req);
    $line = @fgets($fp, 256);
    @fclose($fp);
    return (bool) preg_match('#^HTTP/1\.[01] 200#', trim((string) $line));
}

/** 用 curl 实际取一次 YouTube 页面，确认这个代理真的能翻墙（部分代理只回 200 但不转发） */
function proxyWorks($proxyUrl)
{
    $cmd = 'curl.exe -x ' . escapeshellarg($proxyUrl)
        . ' -s -o NUL -w "%{http_code}" -m 5 --insecure'
        . ' https://www.youtube.com/generate_204 2>NUL';
    $out = [];
    $rc = 1;
    @exec($cmd, $out, $rc);
    $code = trim(implode('', $out));
    return $rc === 0 && ($code === '204' || $code === '200' || $code === '301');
}

/** 探测真正可用的代理：环境变量 / Windows 系统代理 / 常见客户端端口，逐个实测 */
function findProxy()
{
    // 10 分钟内复用上次探测结果，避免每次解析都重复测试
    $cache = dirname(__DIR__, 2) . '/storage/yt/.proxy';
    if (@is_file($cache)) {
        $raw = trim((string) @file_get_contents($cache));
        $parts = explode('|', $raw);
        if (count($parts) === 2 && $parts[0] !== '' && (time() - (int) $parts[1]) < 600) {
            $hp = preg_replace('#^https?://#', '', $parts[0]);
            if (proxyAlive($hp)) {
                return $parts[0];
            }
        }
    }
    $deadline = microtime(true) + 6;   // 探测总预算，最多 6 秒
    $cands = [];
    foreach (['HTTPS_PROXY', 'https_proxy', 'HTTP_PROXY', 'http_proxy', 'ALL_PROXY', 'all_proxy'] as $k) {
        $v = getenv($k);
        if ($v && preg_match('#^(https?|socks5h?|socks4)://#i', $v)) {
            $cands[] = $v;
        }
    }
    foreach ([
        '127.0.0.1:65532', '127.0.0.1:7890', '127.0.0.1:7897', '127.0.0.1:7891',
        '127.0.0.1:10809', '127.0.0.1:10808', '127.0.0.1:1080', '127.0.0.1:8080',
        '127.0.0.1:8889',
    ] as $hp) {
        $cands[] = 'http://' . $hp;
    }

    if (PHP_OS_FAMILY === 'Windows') {
        $out = [];
        @exec('reg query "HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Internet Settings" /v ProxyEnable 2>NUL', $out);
        $enabled = false;
        foreach ($out as $ln) {
            if (preg_match('/ProxyEnable\s+REG_DWORD\s+0x1/i', $ln)) {
                $enabled = true;
            }
        }
        if ($enabled) {
            $o2 = [];
            @exec('reg query "HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Internet Settings" /v ProxyServer 2>NUL', $o2);
            foreach ($o2 as $ln) {
                if (preg_match('/ProxyServer\s+REG_SZ\s+(\S+)/i', $ln, $m)) {
                    $srv = trim($m[1]);
                    if (strpos($srv, '=') !== false) {
                        $picked = '';
                        foreach (explode(';', $srv) as $part) {
                            $kv = explode('=', $part, 2);
                            if (count($kv) === 2 && stripos(trim($kv[0]), 'https') === 0) {
                                $picked = trim($kv[1]);
                                break;
                            }
                        }
                        if ($picked === '') {
                            foreach (explode(';', $srv) as $part) {
                                $kv = explode('=', $part, 2);
                                if (count($kv) === 2 && stripos(trim($kv[0]), 'http') === 0) {
                                    $picked = trim($kv[1]);
                                    break;
                                }
                            }
                        }
                        $srv = $picked;
                    }
                    if ($srv !== '') {
                        $cands[] = (stripos($srv, '://') === false) ? 'http://' . $srv : $srv;
                    }
                }
            }
        }
    }

    $seen = [];
    foreach ($cands as $c) {
        if (microtime(true) > $deadline) {
            break;      // 超出预算就别再测，避免拖慢整个解析
        }
        $c = rtrim($c, '/');
        if (isset($seen[$c])) {
            continue;
        }
        $seen[$c] = 1;
        if (!proxyCanConnect($c)) {
            continue;   // 隧道都建不起来，直接跳过
        }
        if (proxyWorks($c)) {
            @file_put_contents($cache, $c . '|' . time());
            return $c;  // 真能取到 YouTube 内容才算可用
        }
    }
    return null;
}



/**
 * 生成 Cookie 参数候选（按优先级）
 * YouTube 现在对机房/新 IP 普遍启用人机校验（Sign in to confirm you're not a bot），
 * 只有带上「已登录账号」的 Cookie 才能稳定解析。
 * 支持三种来源：cookies.txt 文件、从浏览器读取、无 Cookie。
 */
function cookieCandidates($root)
{
    $list = [];
    $seen = [];
    $add = function ($label, $args) use (&$list, &$seen) {
        // 按参数去重：.cookie 里存的往往就是本地 cookies.txt，之前按 label 去重会重复跑一遍
        $key = trim($args);
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $list[] = ['label' => $label, 'args' => $args];
    };

    // 上次成功的方式优先，省掉重复试探的时间
    $memo = $root . '/storage/yt/.cookie';
    if (@is_file($memo)) {
        $saved = trim((string)@file_get_contents($memo));
        if ($saved !== '') {
            $add('saved', $saved);
        }
    }

    // 1) 环境变量指定的 cookies.txt
    $env = getenv('YT_COOKIES');
    if ($env && @is_file($env)) {
        $add('env-file', '--cookies ' . escapeshellarg($env));
    }
    // 2) 项目内固定位置：storage/yt/cookies.txt（推荐手动导出后放这里）
    $local = $root . '/storage/yt/cookies.txt';
    if (@is_file($local)) {
        $add('local-file', '--cookies ' . escapeshellarg($local));
    }
    // 3) 环境变量指定浏览器
    $browser = trim((string)getenv('YT_COOKIES_FROM_BROWSER'));
    if ($browser !== '') {
        $add('browser:' . $browser, '--cookies-from-browser ' . escapeshellarg($browser));
    }
    // 4) 自动探测本机已安装的浏览器
    $profiles = [
        'edge'    => getenv('LOCALAPPDATA') . '\\Microsoft\\Edge\\User Data',
        'chrome'  => getenv('LOCALAPPDATA') . '\\Google\\Chrome\\User Data',
        'brave'   => getenv('LOCALAPPDATA') . '\\BraveSoftware\\Brave-Browser\\User Data',
        'firefox' => getenv('APPDATA') . '\\Mozilla\\Firefox\\Profiles',
    ];
    foreach ($profiles as $name => $dir) {
        if ($dir && @is_dir($dir)) {
            $add('browser:' . $name, '--cookies-from-browser ' . escapeshellarg($name));
        }
    }
    // 5) 无 Cookie 时换播放客户端（部分视频用嵌入式 / TV 客户端可绕过人机校验）
    $add('client:web_embedded', '--extractor-args ' . escapeshellarg('youtube:player_client=web_embedded'));
    $add('client:tv', '--extractor-args ' . escapeshellarg('youtube:player_client=tv'));
    // 6) 最后再试无任何附加参数（部分视频不触发校验）
    $add('none', '');

    return $list;
}

/**
 * 检查一份 cookies.txt 是否真的带有 YouTube 登录态。
 *
 * 背景：Chrome / Edge 127+ 启用了 App-Bound 加密，yt-dlp 的命令行导出解密不了
 * 那批 HttpOnly 登录 Cookie，导出的文件常常只剩匿名 Cookie（PREF、VISITOR_INFO1_LIVE、
 * DEVICE_INFO…）。这种文件 yt-dlp 会当「未登录」访问，YouTube 就回
 * "Sign in to confirm you're not a bot"。
 *
 * 判定：出现 SID / __Secure-1PSID / SAPISID / LOGIN_INFO 之一且值非空，才算带登录态。
 */
function cookieFileState($path)
{
    $st = ['exists' => false, 'count' => 0, 'login' => false];
    if (!$path || !@is_file($path)) {
        return $st;
    }
    $st['exists'] = true;
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return $st;
    }
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }
    $auth = ['sid' => 1, '__secure-1psid' => 1, 'sapisid' => 1, 'login_info' => 1];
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
        $name = strtolower(trim($p[5]));
        $val = trim($p[6]);
        if ($val === '') {
            continue;
        }
        $st['count']++;
        if (isset($auth[$name]) && strlen($val) > 20) {
            $st['login'] = true;
        }
    }
    return $st;
}

$url = trim($_GET['url'] ?? $_POST['url'] ?? '');
// 期望画质（短边高度上限，0=自动）
$qTarget = (int) preg_replace('/\D/', '', (string) ($_GET['q'] ?? $_POST['q'] ?? ''));
if ($qTarget > 0 && ($qTarget < 240 || $qTarget > 2160)) {
    $qTarget = 0;
}
if ($url === '') {
    outputJson(400, '缺少参数: url (YouTube 视频链接)');
}
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    outputJson(400, '请提供有效的 URL');
}
if (stripos($url, 'youtube.com') === false && stripos($url, 'youtu.be') === false) {
    outputJson(400, '该接口仅支持 YouTube 链接');
}

$ytdlp = findYtDlp();
if (!$ytdlp) {
    outputJson(500, '未找到 yt-dlp，请先安装：winget install yt-dlp.yt-dlp');
}

// 说明：不向 yt-dlp 传 -f，格式在下方 PHP 中自行挑选（见 $muxed / $videoOnly）
$root = dirname(__DIR__, 2);
// 用户实际要放的 cookies.txt 路径（安装版在 resources\app\storage\yt 下），提示里直接给真实路径
$cookieFile = $root . '/storage/yt/cookies.txt';
$cookiePathHint = str_replace('/', '\\', $cookieFile);
$cookieState = cookieFileState($cookieFile);
$baseCmd = 'chcp 65001 >nul & set PYTHONIOENCODING=utf-8 & ' . escapeshellarg($ytdlp)
    . ' --dump-single-json --no-warnings --no-playlist --no-check-certificate'
    . ' --socket-timeout 20 --retries 2';

$ffmpeg = findFfmpeg();
if ($ffmpeg) {
    $baseCmd .= ' --ffmpeg-location ' . escapeshellarg($ffmpeg);
}

// YouTube 在国内需经代理访问：自动探测本机代理并传给 yt-dlp
$proxy = findProxy();
if ($proxy) {
    $baseCmd .= ' --proxy ' . escapeshellarg($proxy);
}

// 逐个 Cookie 方案尝试，直到拿到格式清单为止
$start = microtime(true);
$json = null;
$raw = '';
$cookieArgs = '';
$lastErrRaw = '';
$cookieErrNote = '';
$browserLocked = false;

foreach (cookieCandidates($root) as $cand) {
    // 浏览器 Cookie 库被锁时，其它浏览器方案必然同样失败，直接跳过省时间
    if ($browserLocked && (strpos($cand['label'], 'browser:') === 0
        || strpos($cand['args'], '--cookies-from-browser') !== false)) {
        continue;
    }

    $output = [];
    $rc = 0;
    $cmd = $baseCmd . ($cand['args'] !== '' ? ' ' . $cand['args'] : '')
        . ' ' . escapeshellarg($url) . ' 2>&1';
    exec($cmd, $output, $rc);

    $raw = implode("\n", $output);
    // yt-dlp 的错误输出可能是 GBK（跟随控制台代码页），统一转成 UTF-8
    if ($raw !== '' && !mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'GB18030');
    }
    $parsed = json_decode($raw, true);
    if ($rc === 0 && is_array($parsed)) {
        $json = $parsed;
        $cookieArgs = $cand['args'];
        // 记住这次生效的方式，下次直接用它
        if (!is_dir($root . '/storage/yt')) {
            @mkdir($root . '/storage/yt', 0777, true);
        }
        @file_put_contents($root . '/storage/yt/.cookie', $cand['args']);
        break;
    }

    // 记录「浏览器 Cookie 读不出来」的原因，最后提示用户
    if ($cookieErrNote === '') {
        if (preg_match('/Could not copy Chrome cookie database/i', $raw)) {
            $browserLocked = true;
            $cookieErrNote = '无法读取浏览器 Cookie：Edge/Chrome 正在运行会锁住数据库。请完全退出浏览器后重试，'
                . '或用扩展导出 cookies.txt 放到 ' . $cookiePathHint;
        } elseif (preg_match('/Failed to decrypt|DPAPI|Unable to decrypt/i', $raw)) {
            $cookieErrNote = '浏览器 Cookie 无法解密（Chrome/Edge 127+ 的 App-Bound 加密），'
                . '请改用浏览器扩展导出 cookies.txt 放到 ' . $cookiePathHint;
        }
    }
    // Cookie 相关的失败（读不到、解密失败）可以换下一个方案；
    // 网络不通 / 视频不存在这类问题换 Cookie 也没用，直接结束
    if (!preg_match('/cookie|decrypt|DPAPI|database is locked|Permission denied/i', $raw)) {
        if (preg_match('/SSL|WinError|Connection|timed out|RemoteDisconnected|handshake|Tunnel|Video unavailable|Private video|removed/i', $raw)) {
            break;
        }
    }
    if (preg_match('/Sign in to confirm|not a bot|login required/i', $raw) && $lastErrRaw === '') {
        $lastErrRaw = $raw; // 优先展示「人机校验」这条，信息量最大
    }
}

$elapsed = round(microtime(true) - $start, 2);

if (!is_array($json)) {
    $raw = $lastErrRaw !== '' ? $lastErrRaw : $raw;
    // yt-dlp 在失败时会在 stdout 末尾打印一个 null，需要跳过
    $lines = array_values(array_filter(array_map('trim', $output), function ($l) {
        return $l !== '' && strcasecmp($l, 'null') !== 0;
    }));
    $err = $lines ? end($lines) : 'yt-dlp 执行失败';
    // 去掉 "ERROR: [youtube] xxxx: " 前缀，便于直接展示
    $err = preg_replace('/^ERROR:\s*\[[^\]]+\]\s*[^:]*:\s*/i', '', $err);
    $hint = '';
    $isBotCheck = (bool)preg_match('/Sign in to confirm|not a bot|login required/i', $raw . "\n" . $err);
    if ($isBotCheck) {
        // 原始英文报错一长串且截断后没重点，换成中文短句，原因放到下面的诊断里
        $err = 'YouTube 要求账号验证（Sign in to confirm you\'re not a bot）';
    }
    if ($isBotCheck && $cookieState['exists'] && !$cookieState['login']) {
        // cookies.txt 在，但只有匿名 Cookie —— 这才是绝大多数「人机校验」的真正原因
        $hint = '（诊断：cookies.txt 里没有登录态——缺 SID / __Secure-1PSID / SAPISID 等关键 Cookie，'
            . 'yt-dlp 被 YouTube 当成未登录。Chrome/Edge 127+ 的 Cookie 是 App-Bound 加密，命令行导不出来；'
            . '请用浏览器扩展「Get cookies.txt LOCALLY」在已登录 YouTube 的页面导出，覆盖 '
            . $cookiePathHint . ' 后重试）';
    } elseif ($cookieErrNote !== '') {
        $hint = '（' . $cookieErrNote . '）';
    } elseif ($isBotCheck) {
        $hint = '（YouTube 要求账号校验：cookies.txt 已有登录 Cookie 但可能已过期/被风控，请重新导出覆盖 '
            . $cookiePathHint . '，或完全关闭浏览器后运行安装目录里的 export-cookies.bat）';
    } elseif (preg_match('/SSL|EOF|Connection|WinError|远程主机|timed out|RemoteDisconnected|handshake|Tunnel/i', $raw)) {
        $hint = '（YouTube 网络不可达：本机与该站点的连接被重置，请开启代理 / Cloudflare WARP 后重试）';
    } elseif (preg_match('/Video unavailable|Private video|removed/i', $raw)) {
        $hint = '（视频不存在或不可公开访问）';
    }
    outputJson(501, 'YouTube 解析失败：' . mb_substr($err, 0, 180) . $hint);
}

// ---- 从格式清单里挑选可用直链 ----
// 优先级：音视频合一的 mp4 > 音视频合一的其它容器 > 纯视频（另附音频直链）
$muxed = [];
$videoOnly = [];
$audioOnly = [];

foreach (($json['formats'] ?? []) as $f) {
    if (empty($f['url'])) {
        continue;
    }
    $proto = $f['protocol'] ?? '';
    // 只保留可直接访问的 http(s) 直链，跳过 m3u8 / dash 清单
    if (stripos($proto, 'm3u8') !== false || stripos($proto, 'dash') !== false) {
        continue;
    }
    if (stripos($f['url'], 'manifest.googlevideo.com') !== false) {
        continue;
    }
    $hasV = isset($f['vcodec']) && $f['vcodec'] !== 'none';
    $hasA = isset($f['acodec']) && $f['acodec'] !== 'none';
    $fh = (int)($f['height'] ?? 0);
    $fw = (int)($f['width'] ?? 0);
    // 竖屏（1080x1920）以短边标注：确保 1080p 档位不被当成 1920 踢出
    if ($fh > 0 && $fw > 0 && $fh > $fw) {
        $fh = $fw;
    }
    $entry = [
        'url'    => $f['url'],
        'ext'    => $f['ext'] ?? '',
        'height' => $fh,
        'tbr'    => (float)($f['tbr'] ?? 0),
        'vcodec' => $f['vcodec'] ?? '',
    ];
    if ($hasV && $hasA) {
        $muxed[] = $entry;
    } elseif ($hasV) {
        $videoOnly[] = $entry;
    } elseif ($hasA) {
        $audioOnly[] = $entry;
    }
}

// 排序：先按分辨率，再按码率
$sorter = function ($a, $b) {
    if ($a['height'] !== $b['height']) {
        return $b['height'] <=> $a['height'];
    }
    return $b['tbr'] <=> $a['tbr'];
};
usort($muxed, $sorter);
usort($videoOnly, $sorter);
usort($audioOnly, function ($a, $b) {
    return $b['tbr'] <=> $a['tbr'];
});

$videoUrl = null;
$backup = [];
$audioUrl = '';
$notice = '';

// 本地合并成品（音画合一）的访问基地址
$publicBase = rtrim(getenv('SV_PUBLIC_BASE') ?: ('http://127.0.0.1:' . (getenv('SV_PUBLIC_PORT') ?: '8090')), '/');
$baseUrl = $publicBase . '/api/youtube/file.php';

$vid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($json['id'] ?? ''));
if ($vid === '') {
    $vid = substr(md5($url), 0, 12);
}

// 按用户选择的画质筛选候选（保留 <= 上限的最高档；都超限时保留最低档）
$filterByHeight = function ($list, $maxH) {
    if (empty($list)) return [];
    $under = [];
    foreach ($list as $item) {
        if ((int)$item['height'] <= 0 || (int)$item['height'] <= $maxH) {
            $under[] = $item;
        }
    }
    if (!empty($under)) return $under;
    return [$list[count($list) - 1]];
};
if ($qTarget > 0) {
    $mergeH = min($qTarget, 2160);
    $muxed = $filterByHeight($muxed, $mergeH);
    $videoOnly = $filterByHeight($videoOnly, $mergeH);
} else {
    $mergeH = 720; // 自动模式：默认合并上限沿用 720p
}

$bestMuxedH = !empty($muxed) ? (int)$muxed[0]['height'] : 0;
$bestVideoH = !empty($videoOnly) ? (int)$videoOnly[0]['height'] : 0;
$quality = '';
$pickH = max($bestMuxedH, $bestVideoH);
if ($pickH > 0) {
    $quality = min($pickH, 4320) . 'p';
}

// 合流格式已经自带音轨，且画质不低于分离流时，直接给直链即可
$useMuxedDirect = !empty($muxed) && (empty($videoOnly) || $bestMuxedH >= $bestVideoH);

if ($useMuxedDirect) {
    $videoUrl = $muxed[0]['url'];
    foreach (array_slice($muxed, 1, 3) as $m) {
        $backup[] = $m['url'];
    }
} else {
    // 只有分离流（或合流画质更低）：在本机下载并用 ffmpeg 合成单个 mp4，做到音画合一
    $dir = cacheDir();
    cleanupCache($dir);
    $cacheId = $mergeH === 720 ? $vid : $vid . '-q' . $mergeH;
    $cached = $dir . '/' . $cacheId . '.mp4';

    $ok = null;
    if (@is_file($cached) && @filesize($cached) > 20480) {
        $ok = $cached; // 已有缓存，直接复用
    } else {
        $mergeErr = '';
        @set_time_limit(600);
        $ok = mergeToLocal($ytdlp, $ffmpeg, $url, $dir, $cacheId, $cookieArgs, $mergeErr, $mergeH);
    }

    if ($ok) {
        @file_put_contents(
            $dir . '/' . $cacheId . '.json',
            json_encode([
                'id'    => $cacheId,
                'title' => $json['title'] ?? $vid,
                'ts'    => time(),
            ], JSON_UNESCAPED_UNICODE)
        );
        $videoUrl = $baseUrl . '?f=' . rawurlencode($cacheId) . '&dl=1';
        $notice = '（已在本机自动合并音视频，输出为单个 mp4，可直接播放/下载）';
        $audioUrl = '';
    } elseif (!empty($muxed)) {
        // 合并失败但存在合流格式：退回合流直链
        $videoUrl = $muxed[0]['url'];
        $notice = '（音视频合并失败，已跳过，改用较低画质的合流直链：' . ($mergeErr ?? '') . '）';
    } elseif (!empty($videoOnly)) {
        // 彻底无法合并：退回分离流（画面 + 音频）
        $videoUrl = $videoOnly[0]['url'];
        foreach (array_slice($videoOnly, 1, 3) as $v) {
            $backup[] = $v['url'];
        }
        if (!empty($audioOnly)) {
            $audioUrl = $audioOnly[0]['url'];
        }
        $notice = '（音视频合并失败：' . ($mergeErr ?? '未知原因') . '；画面直链已返回，音频见 music.url）';
    }
}

if (!$videoUrl) {
    outputJson(501, '未找到可直接播放的直链（yt-dlp 返回的格式均为清单流或受限）');
}

// 组装与原项目一致的数据结构
$duration = isset($json['duration']) ? (int) round($json['duration'] * 1000) : null;

$data = [
    'type'         => 'video',
    'title'        => $json['title'] ?? '',
    'desc'         => $json['description'] ?? ($json['title'] ?? ''),
    'author'       => [
        'name'   => $json['uploader'] ?? '',
        'id'     => $json['uploader_id'] ?? ($json['channel_id'] ?? ''),
        'avatar' => $json['thumbnail'] ?? '',
    ],
    'cover'        => $json['thumbnail'] ?? '',
    'url'          => $videoUrl,
    'duration'     => $duration,
    'video_backup' => $backup,
    'images'       => [],
    'live_photo'   => [],
    'music'        => [
        'title'  => $json['track'] ?? ($json['title'] ?? ''),
        'author' => $json['artist'] ?? ($json['uploader'] ?? ''),
        'url'    => $audioUrl,
        'cover'  => $json['thumbnail'] ?? '',
    ],
    'video_id'     => $json['id'] ?? '',
    'quality'      => $quality,
];

outputJson(200, '解析成功！' . $notice, $data);
