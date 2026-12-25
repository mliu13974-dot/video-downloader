<?php
/**
 * 通用 yt-dlp 解析接口（v1.4.0 新增）
 * 支持：TikTok / X (Twitter) / Instagram
 *
 * 说明：
 *   - X：先尝试 fxtwitter / vxtwitter 公开接口（快、无需登录），失败再回退 yt-dlp
 *   - TikTok / Instagram：调用本机 yt-dlp（自动探测可用代理，复用 storage/yt/cookies.txt）
 *   - Instagram 图文：yt-dlp 失败时再尝试 embed 页面兜底
 *
 * 用法：GET /api/ytdlp.php?url=https://...
 */

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/_svhttp.php';

$SV_UA_PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

/** 定位 yt-dlp 可执行文件 */
function ytdlp_bin()
{
    $env = getenv('YT_DLP');
    if ($env && @is_file($env)) {
        return $env;
    }
    $home = getenv('USERPROFILE');
    $local = getenv('LOCALAPPDATA');
    $root = dirname(__DIR__);
    $known = [
        $root . '/runtime/yt-dlp.exe',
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

/** 小 curl 封装（支持代理） */
function yt_curl($url, $opts = [])
{
    global $SV_UA_PC;
    $ch = curl_init($url);
    $o = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 8,
        CURLOPT_TIMEOUT        => isset($opts['timeout']) ? (int) $opts['timeout'] : 12,
        CURLOPT_CONNECTTIMEOUT => isset($opts['connect_timeout']) ? (int) $opts['connect_timeout'] : 6,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_ENCODING       => '',
        CURLOPT_NOSIGNAL       => 1,
        CURLOPT_USERAGENT      => isset($opts['ua']) ? $opts['ua'] : $SV_UA_PC,
    ];
    if (!empty($opts['proxy'])) {
        $o[CURLOPT_PROXY] = $opts['proxy'];
    }
    if (!empty($opts['headers'])) {
        $o[CURLOPT_HTTPHEADER] = $opts['headers'];
    }
    if (isset($opts['body'])) {
        $o[CURLOPT_POST] = true;
        $o[CURLOPT_POSTFIELDS] = $opts['body'];
    }
    curl_setopt_array($ch, $o);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [
        'ok'     => $body !== false && $code >= 200 && $code < 400,
        'status' => $code,
        'body'   => $body === false ? '' : (string) $body,
        'err'    => $err,
    ];
}

/** 端口探活 */
function yt_proxy_alive($hostport)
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

/** 用 curl 走一次代理请求目标站点，确认代理真的可用 */
function yt_proxy_works($proxyUrl, $probeUrl)
{
    $r = yt_curl($probeUrl, ['proxy' => $proxyUrl, 'timeout' => 6, 'connect_timeout' => 4]);
    return $r['ok'] || in_array($r['status'], [204, 301, 302, 404], true);
}

/** 探测可用代理：环境变量 / Windows 系统代理 / 常见客户端端口 */
function yt_find_proxy($probeUrl)
{
    $root = dirname(__DIR__);
    $cache = $root . '/storage/yt/.proxy';
    if (@is_file($cache)) {
        $raw = trim((string) @file_get_contents($cache));
        $parts = explode('|', $raw);
        if (count($parts) === 2 && $parts[0] !== '' && (time() - (int) $parts[1]) < 600) {
            $hp = preg_replace('#^https?://#', '', $parts[0]);
            if (yt_proxy_alive($hp)) {
                return $parts[0];
            }
        }
    }
    $deadline = microtime(true) + 5;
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
            break;
        }
        $c = rtrim($c, '/');
        if (isset($seen[$c])) {
            continue;
        }
        $seen[$c] = 1;
        $hp = preg_replace('#^[a-z0-9]+://#i', '', $c);
        if (!yt_proxy_alive($hp)) {
            continue;
        }
        if (yt_proxy_works($c, $probeUrl)) {
            @mkdir(dirname($cache), 0777, true);
            @file_put_contents($cache, $c . '|' . time());
            return $c;
        }
    }
    return null;
}

/** 从 yt-dlp 输出里取一条像样的错误信息 */
function ytdlp_err($out)
{
    $pick = '';
    foreach (array_reverse(preg_split('/\r?\n/', (string) $out)) as $l) {
        $l = trim($l);
        if ($l === '' || stripos($l, 'WARNING') === 0) {
            continue;
        }
        if (in_array(strtolower($l), ['null', 'none', 'nan'], true)) {
            continue;
        }
        $pick = $l;
        break;
    }
    $pick = preg_replace('/^ERROR:\s*\[[^\]]+\]\s*[^:]*:\s*/i', '', $pick);
    return $pick !== '' ? $pick : 'yt-dlp 未返回数据';
}

/** 调用 yt-dlp -J，返回解析后的数组或 null */
function ytdlp_json($url, $proxy, &$err)
{
    $bin = ytdlp_bin();
    if (!$bin) {
        $err = '未找到 yt-dlp';
        return null;
    }
    $root = dirname(__DIR__);
    $cookieArg = '';
    foreach ([$root . '/storage/yt/cookies.txt', $root . '/cookies.txt'] as $c) {
        if (@is_file($c)) {
            $cookieArg = ' --cookies ' . escapeshellarg($c);
            break;
        }
    }
    $cmd = 'chcp 65001 >nul & set PYTHONIOENCODING=utf-8 & ' . escapeshellarg($bin)
        . ' -J --no-warnings --no-playlist --no-check-certificate --no-progress'
        . ' --socket-timeout 20 --retries 1'
        . ($proxy ? ' --proxy ' . escapeshellarg($proxy) : '')
        . $cookieArg
        . ' ' . escapeshellarg($url) . ' 2>&1';
    $lines = [];
    $rc = 1;
    @exec($cmd, $lines, $rc);
    $out = implode("\n", $lines);
    if ($out !== '' && !mb_check_encoding($out, 'UTF-8')) {
        $out = mb_convert_encoding($out, 'UTF-8', 'GB18030');
    }
    $p = strpos($out, '{');
    if ($p === false) {
        $err = ytdlp_err($out);
        return null;
    }
    $j = json_decode(substr($out, $p), true);
    if (!is_array($j)) {
        $err = 'yt-dlp 输出解析失败：' . ytdlp_err($out);
        return null;
    }
    return $j;
}

/** 短边高度（竖屏 1080x1920 视为 1080p） */
function yt_eff_h($f)
{
    $h = (int) ($f['height'] ?? 0);
    $w = (int) ($f['width'] ?? 0);
    if ($h <= 0) return 0;
    return ($w > 0 && $h > $w) ? $w : $h;
}

/**
 * 从候选格式里挑选目标画质：不超过 $maxH 的最高档；都不满足时取最低档；$maxH=0 取最高档
 */
function yt_pick_format($list, $maxH)
{
    if (!$list) return null;
    $under = [];
    if ($maxH > 0) {
        foreach ($list as $f) {
            $eh = yt_eff_h($f);
            if ($eh > 0 && $eh <= $maxH) $under[] = $f;
        }
    }
    $pool = $under ?: $list;
    usort($pool, function ($a, $b) {
        $ha = yt_eff_h($a);
        $hb = yt_eff_h($b);
        if ($ha !== $hb) return $hb <=> $ha;
        return (int) ($b['tbr'] ?? 0) <=> (int) ($a['tbr'] ?? 0);
    });
    if ($maxH > 0 && !$under) {
        return $pool[count($pool) - 1];
    }
    return $pool[0];
}

/** 将 yt-dlp -J 结果转为统一 data 结构；$maxH 为期望的短边高度上限（0=自动最高） */
function ytdlp_build($j, $platform, $maxH = 0)
{
    if (isset($j['entries']) && is_array($j['entries']) && !empty($j['entries'])) {
        $first = $j['entries'][0];
        if (is_array($first)) {
            $j = $first;
        }
    }
    $formats = isset($j['formats']) && is_array($j['formats']) ? $j['formats'] : [];
    $muxed = [];
    $videoList = [];
    $audioOnly = null;
    foreach ($formats as $f) {
        if (!is_array($f) || empty($f['url']) || !is_string($f['url'])) {
            continue;
        }
        $proto = strtolower((string) ($f['protocol'] ?? ''));
        if (strpos($proto, 'm3u8') !== false || strpos($proto, 'dash') !== false) {
            continue;
        }
        $vc = (string) ($f['vcodec'] ?? 'none');
        $ac = (string) ($f['acodec'] ?? 'none');
        if ($vc !== 'none' && $ac !== 'none') {
            $muxed[] = $f;
        } elseif ($vc !== 'none' && $ac === 'none') {
            $videoList[] = $f;
        } elseif ($vc === 'none' && $ac !== 'none') {
            if ($audioOnly === null || (int) ($f['abr'] ?? 0) > (int) ($audioOnly['abr'] ?? 0)) {
                $audioOnly = $f;
            }
        }
    }
    $best = yt_pick_format($muxed, $maxH);
    $videoOnly = yt_pick_format($videoList, $maxH);

    $notice = '';
    $videoUrl = '';
    $used = null;
    if ($best !== null) {
        $videoUrl = (string) $best['url'];
        $used = $best;
    } elseif ($videoOnly !== null) {
        $videoUrl = (string) $videoOnly['url'];
        $used = $videoOnly;
        if ($audioOnly !== null) {
            $notice = '（音视频分离：当前仅返回画面直链，音频见配乐）';
        }
    }
    if ($videoUrl === '') {
        return null;
    }

    $title = trim((string) ($j['title'] ?? ''));
    if ($title === '') {
        $title = trim((string) ($j['description'] ?? ''));
    }
    if ($title === '') {
        $title = '视频';
    }
    if (mb_strlen($title) > 120) {
        $title = mb_substr($title, 0, 120) . '…';
    }
    $desc = trim((string) ($j['description'] ?? $title));
    $uploader = (string) ($j['uploader'] ?? ($j['channel'] ?? ($j['creator'] ?? '')));
    $uploaderId = (string) ($j['uploader_id'] ?? ($j['channel_id'] ?? ''));
    $avatar = (string) ($j['uploader_avatar'] ?? '');
    $thumb = sv_std_uri((string) ($j['thumbnail'] ?? ''));
    $duration = isset($j['duration']) && is_numeric($j['duration']) ? (int) round((float) $j['duration']) : 0;

    $quality = '';
    if ($used !== null) {
        $qp = yt_eff_h($used);
        if ($qp > 0) {
            $quality = $qp . 'p';
        }
    }

    $music = ['title' => '', 'author' => '', 'url' => ''];
    if ($best === null && $audioOnly !== null && !empty($audioOnly['url'])) {
        $music['url'] = (string) $audioOnly['url'];
        $music['author'] = $uploader;
    }

    $stats = [];
    foreach ([
        'like_count'    => 'liked_count',
        'comment_count' => 'comment_count',
        'repost_count'  => 'share_count',
        'view_count'    => 'play_count',
    ] as $src => $dst) {
        if (isset($j[$src]) && is_numeric($j[$src])) {
            $stats[$dst] = (int) $j[$src];
        }
    }

    $data = sv_data([
        'type'         => 'video',
        'title'        => $title,
        'desc'         => $desc,
        'author'       => ['name' => $uploader, 'avatar' => $avatar, 'id' => $uploaderId],
        'cover'        => $thumb,
        'url'          => $videoUrl,
        'images'       => [],
        'music'        => $music,
        'stats'        => $stats,
        'video_backup' => [],
        'quality'      => $quality,
        'duration'     => $duration,
    ]);
    $data['extra'] = [
        'platform'  => $platform,
        'extractor' => (string) ($j['extractor_key'] ?? ($j['extractor'] ?? '')),
        'id'        => (string) ($j['id'] ?? ''),
    ];
    return ['data' => $data, 'notice' => $notice];
}

/** 解析 X 链接里的用户名与推文 ID */
function x_status_parts($url)
{
    if (preg_match('~/([A-Za-z0-9_]{1,20})/status(?:es)?/(\d{5,})~', $url, $m)) {
        return [$m[1], $m[2]];
    }
    if (preg_match('~/status(?:es)?/(\d{5,})~', $url, $m)) {
        return ['i', $m[1]];
    }
    return null;
}

/** X：fxtwitter / vxtwitter 公开接口（秒返回，无需登录） */
function x_try_fx($url)
{
    global $SV_UA_PC;
    $parts = x_status_parts($url);
    if (!$parts) {
        return null;
    }
    list($user, $id) = $parts;
    $eps = [
        'https://api.fxtwitter.com/' . rawurlencode($user) . '/status/' . $id,
        'https://api.vxtwitter.com/' . rawurlencode($user) . '/status/' . $id,
    ];
    foreach ($eps as $ep) {
        $r = yt_curl($ep, [
            'timeout' => 6,
            'connect_timeout' => 3,
            'headers' => ['Accept: application/json'],
            'ua' => $SV_UA_PC,
        ]);
        if (!$r['ok']) {
            continue;
        }
        $j = json_decode($r['body'], true);
        if (!is_array($j)) {
            continue;
        }
        $data = x_map_fx($j);
        if ($data !== null) {
            return $data;
        }
    }
    return null;
}

/** 把 fxtwitter / vxtwitter 响应映射为统一 data */
function x_map_fx($j)
{
    $name = '';
    $screen = '';
    $avatar = '';
    $text = '';
    $media = [];
    $likes = null;
    $replies = null;
    $retweets = null;
    $views = null;

    if (isset($j['tweet']) && is_array($j['tweet'])) {
        $tw = $j['tweet'];
        $author = isset($tw['author']) && is_array($tw['author']) ? $tw['author'] : [];
        $name = (string) ($author['name'] ?? '');
        $screen = (string) ($author['screen_name'] ?? '');
        $avatar = (string) ($author['avatar_url'] ?? '');
        $text = (string) ($tw['text'] ?? '');
        if (isset($tw['media']) && is_array($tw['media'])) {
            if (!empty($tw['media']['all']) && is_array($tw['media']['all'])) {
                $media = $tw['media']['all'];
            } else {
                foreach (['videos', 'photos'] as $mk) {
                    if (!empty($tw['media'][$mk]) && is_array($tw['media'][$mk])) {
                        $media = array_merge($media, $tw['media'][$mk]);
                    }
                }
            }
        }
        $likes = $tw['likes'] ?? null;
        $replies = $tw['replies'] ?? null;
        $retweets = $tw['retweets'] ?? null;
        $views = $tw['views'] ?? null;
    } elseif (isset($j['text']) || isset($j['media_extended']) || isset($j['user_name'])) {
        // vxtwitter
        $name = (string) ($j['user_name'] ?? '');
        $screen = (string) ($j['user_screen_name'] ?? '');
        $avatar = (string) ($j['user_profile_image_url'] ?? '');
        $text = (string) ($j['text'] ?? '');
        $media = isset($j['media_extended']) && is_array($j['media_extended']) ? $j['media_extended'] : [];
        $likes = $j['likes'] ?? null;
        $replies = $j['replies'] ?? null;
        $retweets = $j['retweets'] ?? null;
        $views = $j['views'] ?? null;
    } else {
        return null;
    }

    $videoUrl = '';
    $cover = '';
    $images = [];
    foreach ($media as $m) {
        if (!is_array($m)) {
            continue;
        }
        $t = strtolower((string) ($m['type'] ?? ''));
        $u = (string) ($m['url'] ?? '');
        if ($u === '') {
            continue;
        }
        if ($t === 'video' || $t === 'gif') {
            if ($videoUrl === '') {
                $videoUrl = $u;
                $cover = (string) ($m['thumbnail_url'] ?? '');
            }
        } elseif ($t === 'photo' || $t === 'image' || $t === '') {
            $images[] = $u;
        }
    }
    if ($videoUrl === '' && empty($images)) {
        return null;
    }

    $title = trim($text);
    if ($title === '') {
        $title = $videoUrl !== '' ? 'X 视频' : 'X 图片';
    }
    if (mb_strlen($title) > 120) {
        $title = mb_substr($title, 0, 120) . '…';
    }

    $stats = [];
    if (is_numeric($likes)) {
        $stats['liked_count'] = (int) $likes;
    }
    if (is_numeric($replies)) {
        $stats['comment_count'] = (int) $replies;
    }
    if (is_numeric($retweets)) {
        $stats['share_count'] = (int) $retweets;
    }
    if (is_numeric($views)) {
        $stats['play_count'] = (int) $views;
    }

    $data = sv_data([
        'type'         => $videoUrl !== '' ? 'video' : 'image',
        'title'        => $title,
        'desc'         => $text,
        'author'       => ['name' => $name ?: $screen, 'avatar' => $avatar, 'id' => $screen],
        'cover'        => $videoUrl !== '' ? $cover : ($images[0] ?? ''),
        'url'          => $videoUrl,
        'images'       => $videoUrl !== '' ? [] : $images,
        'stats'        => $stats,
        'video_backup' => [],
    ]);
    $data['extra'] = ['platform' => 'x', 'screen_name' => $screen];
    return $data;
}

/** 取 haystack 中形如 "key":{...} 的 JSON 对象 */
function extract_json_object_after($haystack, $needle)
{
    $i = strpos($haystack, $needle);
    if ($i === false) {
        return null;
    }
    $start = strpos($haystack, '{', $i + strlen($needle));
    if ($start === false) {
        return null;
    }
    $depth = 0;
    $inStr = false;
    $esc = false;
    $len = strlen($haystack);
    for ($k = $start; $k < $len; $k++) {
        $c = $haystack[$k];
        if ($inStr) {
            if ($esc) {
                $esc = false;
            } elseif ($c === '\\') {
                $esc = true;
            } elseif ($c === '"') {
                $inStr = false;
            }
            continue;
        }
        if ($c === '"') {
            $inStr = true;
            continue;
        }
        if ($c === '{') {
            $depth++;
        } elseif ($c === '}') {
            $depth--;
            if ($depth === 0) {
                $chunk = substr($haystack, $start, $k - $start + 1);
                $j = json_decode($chunk, true);
                return is_array($j) ? $j : null;
            }
        }
    }
    return null;
}

/** Instagram 图文/视频兜底：解析 embed 页面里的 shortcode_media */
function ig_try_embed($url, $proxy)
{
    if (!preg_match('~/(?:p|reel|reels|tv)/([A-Za-z0-9_-]+)~', $url, $m)) {
        return null;
    }
    $code = $m[1];
    $r = yt_curl('https://www.instagram.com/p/' . $code . '/embed/captioned/', [
        'timeout' => 15,
        'headers' => ['Accept-Language: zh-CN,zh;q=0.9,en;q=0.8'],
        'proxy' => $proxy,
    ]);
    if (!$r['ok'] || $r['body'] === '') {
        return null;
    }
    $sm = extract_json_object_after($r['body'], '"shortcode_media":');
    if ($sm === null) {
        $sm = extract_json_object_after($r['body'], '"shortcode_media"');
    }
    if (!is_array($sm)) {
        return null;
    }

    $videoUrl = (string) ($sm['video_url'] ?? '');
    $cover = (string) ($sm['display_url'] ?? '');
    $images = [];
    if ($videoUrl === '') {
        if (isset($sm['edge_sidecar_to_children']['edges']) && is_array($sm['edge_sidecar_to_children']['edges'])) {
            foreach ($sm['edge_sidecar_to_children']['edges'] as $edge) {
                $n = isset($edge['node']) && is_array($edge['node']) ? $edge['node'] : [];
                if (!empty($n['video_url'])) {
                    $videoUrl = (string) $n['video_url'];
                } elseif (!empty($n['display_url'])) {
                    $images[] = (string) $n['display_url'];
                }
            }
        }
        if ($videoUrl === '' && $cover !== '') {
            $images[] = $cover;
        }
    }
    if ($videoUrl === '' && empty($images)) {
        return null;
    }

    $owner = isset($sm['owner']) && is_array($sm['owner']) ? $sm['owner'] : [];
    $cap = '';
    if (isset($sm['edge_media_to_caption']['edges'][0]['node']['text'])) {
        $cap = (string) $sm['edge_media_to_caption']['edges'][0]['node']['text'];
    }
    $title = trim($cap);
    if ($title === '') {
        $title = $videoUrl !== '' ? 'Instagram 视频' : 'Instagram 图片';
    }
    if (mb_strlen($title) > 120) {
        $title = mb_substr($title, 0, 120) . '…';
    }

    $stats = [];
    $likeCount = $sm['edge_liked_by']['count'] ?? ($sm['edge_media_preview_like']['count'] ?? null);
    if (is_numeric($likeCount)) {
        $stats['liked_count'] = (int) $likeCount;
    }
    $commentCount = $sm['edge_media_to_comment']['count'] ?? ($sm['edge_media_to_parent_comment']['count'] ?? null);
    if (is_numeric($commentCount)) {
        $stats['comment_count'] = (int) $commentCount;
    }
    $viewCount = $sm['video_view_count'] ?? ($sm['video_play_count'] ?? null);
    if (is_numeric($viewCount)) {
        $stats['play_count'] = (int) $viewCount;
    }

    $duration = 0;
    if (isset($sm['video_duration']) && is_numeric($sm['video_duration'])) {
        $duration = (int) round((float) $sm['video_duration']);
    }

    $data = sv_data([
        'type'         => $videoUrl !== '' ? 'video' : 'image',
        'title'        => $title,
        'desc'         => $cap,
        'author'       => [
            'name'   => (string) ($owner['username'] ?? ''),
            'avatar' => (string) ($owner['profile_pic_url'] ?? ''),
            'id'     => (string) ($owner['username'] ?? ''),
        ],
        'cover'        => $cover,
        'url'          => $videoUrl,
        'images'       => $videoUrl !== '' ? [] : $images,
        'stats'        => $stats,
        'video_backup' => [],
        'duration'     => $duration,
    ]);
    $data['extra'] = ['platform' => 'instagram', 'shortcode' => $code];
    return $data;
}

// ------------------------------------------------------------ 主流程
$url = sv_url();
if ($url === '') {
    sv_json(400, '缺少 url 参数');
}

$lower = strtolower($url);
$platform = '';
$probe = '';
if (preg_match('~tiktok\.com|tiktokv\.com|tikwm\.com~i', $lower)) {
    $platform = 'tiktok';
    $probe = 'https://www.tiktok.com/';
} elseif (preg_match('~instagram\.com|instagr\.am|ddinstagram\.com~i', $lower)) {
    $platform = 'instagram';
    $probe = 'https://www.instagram.com/';
} elseif (preg_match('~(^|//|\\.)x\.com/|twitter\.com|t\.co/~i', $lower)) {
    $platform = 'x';
    $probe = 'https://x.com/';
} else {
    sv_json(400, '该链接不属于 TikTok / X / Instagram');
}

// X：先用 fxtwitter（快、无需代理/登录）
if ($platform === 'x') {
    $fx = x_try_fx($url);
    if ($fx !== null) {
        sv_json(200, '解析成功', $fx);
    }
}

// 期望画质（短边高度上限，0=自动）
$qTarget = (int) preg_replace('/\D/', '', (string) ($_GET['q'] ?? ''));
if ($qTarget > 0 && $qTarget < 240) $qTarget = 0;

$proxy = yt_find_proxy($probe);
$err = '';
$built = null;
for ($attempt = 0; $attempt < 2; $attempt++) {
    $err = '';
    $j = ytdlp_json($url, $proxy, $err);
    if ($j !== null) {
        $built = ytdlp_build($j, $platform, $qTarget);
        break;
    }
    // 网络抖动类错误（SSL EOF、连接超时等）重试一次；内容不存在/需登录等直接返回
    if (!preg_match('/SSL|EOF|Unable to download|timed out|Timeout|Connection|HTTP Error 5\d\d/i', $err)) {
        break;
    }
}
if ($built !== null) {
    sv_json(200, '解析成功！' . $built['notice'], $built['data']);
}

// Instagram 图文兜底
if ($platform === 'instagram') {
    $ig = ig_try_embed($url, $proxy);
    if ($ig !== null) {
        sv_json(200, '解析成功', $ig);
    }
}

if ($platform === 'x') {
    sv_json(502, 'X 解析失败：' . ($err !== '' ? $err : '推文可能已删除或需要登录'));
} elseif ($platform === 'instagram') {
    sv_json(502, 'Instagram 解析失败：' . ($err !== '' ? $err : '可能需要登录或该内容不可见'));
}
sv_json(502, 'TikTok 解析失败：' . ($err !== '' ? $err : '视频可能已删除或需要代理'));
