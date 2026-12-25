<?php
/**
 * 今日头条视频去水印解析（v1.3.0 重写）
 *
 * 旧版直接 GET 页面，无 Cookie 会被字节 JS 挑战拦截（页面里没有 RENDER_DATA）。
 * 新版先向 ttwid 接口注册拿 ttwid Cookie，再带 Cookie 抓 www.toutiao.com/video/<id>/，
 * 从 <script id="RENDER_DATA"> 里取 initialVideo 的视频直链（实测可用）。
 *
 * 支持：https://www.toutiao.com/video/<id>、https://m.toutiao.com/video/<id>、
 *       https://m.toutiao.com/is/<短码>/（跟随跳转）等
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/_svhttp.php';

define('TT_UA', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');

$url = sv_url();
if ($url === '') {
    sv_json(400, '缺少参数: url');
}

function tt_extract_id($u)
{
    if (preg_match('~/(?:video|item|group|article|w)/(\d{10,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~[?&](?:video_id|item_id|group_id|id)=(\d{10,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~/(\d{15,25})(?:[/?#]|$)~', $u, $m)) {
        return $m[1];
    }
    return '';
}

function tt_fetch_ttwid()
{
    $info = null;
    $body = json_encode(['aid' => 24, 'needFid' => false, 'region' => 'cn', 'service' => 'www.toutiao.com', 'union' => true]);
    sv_req('https://ttwid.bytedance.com/ttwid/union/register/', 'POST', [
        'User-Agent: ' . TT_UA,
        'Content-Type: application/json',
        'Accept: application/json, text/plain, */*',
        'Referer: https://www.toutiao.com/',
    ], $body, 15, $info);
    $ttwid = '';
    if (!empty($info['headers'])) {
        foreach ($info['headers'] as $h) {
            if (preg_match('/^set-cookie:\s*ttwid=([^;]+)/i', $h, $m)) {
                $ttwid = trim($m[1]);
                break;
            }
        }
    }
    return $ttwid;
}

$id = tt_extract_id($url);
if ($id === '') {
    // 短链 / 分享链接：跟随跳转后再提 ID
    $info = null;
    sv_req($url, 'GET', ['User-Agent: ' . TT_UA], null, 15, $info);
    $final = !empty($info['url']) ? $info['url'] : '';
    if ($final !== '') {
        $id = tt_extract_id($final);
    }
    if ($id === '' && $final !== '') {
        // 跳转后的页面里可能直接带作品 id
        if (preg_match('~"(?:itemId|group_id|item_id)"\s*:\s*"?(\d{15,25})~', $final, $m)) {
            $id = $m[1];
        }
    }
}
if ($id === '') {
    sv_json(404, '未能从链接中识别今日头条视频 ID');
}

$ttwid = tt_fetch_ttwid();

$headers = [
    'User-Agent: ' . TT_UA,
    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
    'Accept-Language: zh-CN,zh;q=0.9',
    'Referer: https://www.toutiao.com/',
    'Upgrade-Insecure-Requests: 1',
];
if ($ttwid !== '') {
    $headers[] = 'Cookie: ttwid=' . $ttwid;
}

$info = null;
$html = sv_req('https://www.toutiao.com/video/' . rawurlencode($id) . '/', 'GET', $headers, null, 20, $info);

$data = null;
if (is_string($html) && strpos($html, 'RENDER_DATA') !== false) {
    if (preg_match('~<script[^>]*id=["\']RENDER_DATA["\'][^>]*>(.*?)</script>~is', $html, $m)) {
        $blob = trim($m[1]);
        $j = json_decode(urldecode($blob), true);
        if (!is_array($j)) {
            $j = json_decode($blob, true);
        }
        if (is_array($j)) {
            $iv = $j['data']['initialVideo'] ?? null;
            if (is_array($iv)) {
                $data = $iv;
            }
        }
    }
}

if (!$data) {
    sv_json(404, '解析失败：未能获取头条视频数据（作品可能已删除，或触发了人机校验）');
}

// 清晰度挑选：解析 video_meta 按分辨率面积排序
$vlist = $data['videoPlayInfo']['video_list'] ?? [];
$picked = null;
$pickedScore = -1;
$all = [];
foreach ($vlist as $v) {
    if (!is_array($v) || empty($v['main_url'])) {
        continue;
    }
    $meta = [];
    if (isset($v['video_meta'])) {
        $meta = is_array($v['video_meta']) ? $v['video_meta'] : json_decode((string) $v['video_meta'], true);
    }
    if (!is_array($meta)) {
        $meta = [];
    }
    $score = (int) ($meta['vwidth'] ?? 0) * (int) ($meta['vheight'] ?? 0);
    if ($score <= 0) {
        $score = (int) ($meta['bitrate'] ?? 0);
    }
    $item = [
        'url'   => sv_std_uri((string) $v['main_url']),
        'size'  => $score,
        'label' => (string) ($meta['definition'] ?? ''),
    ];
    $all[] = $item;
    if ($score > $pickedScore) {
        $pickedScore = $score;
        $picked = $item;
    }
}
if (!$picked || empty($picked['url'])) {
    sv_json(404, '解析失败：头条视频没有可直接播放的地址');
}

$backup = [];
foreach ($all as $it) {
    if ($it['url'] !== $picked['url'] && !in_array($it['url'], $backup, true)) {
        $backup[] = $it['url'];
    }
}
foreach ($vlist as $v) {
    if (is_array($v) && !empty($v['backup_url'])) {
        $bu = sv_std_uri((string) $v['backup_url']);
        if ($bu !== '' && $bu !== $picked['url'] && !in_array($bu, $backup, true)) {
            $backup[] = $bu;
        }
    }
}

$title = trim((string) ($data['title'] ?? ''));
if ($title === '') {
    $title = '今日头条视频';
}
$ui = is_array($data['userInfo'] ?? null) ? $data['userInfo'] : [];
$stats = [];
foreach (['diggCount' => 'like', 'commentCount' => 'comment', 'repinCount' => 'share', 'playCount' => 'play'] as $k => $dst) {
    if (isset($data[$k]) && is_numeric($data[$k])) {
        $stats[$dst] = (int) $data[$k];
    }
}

$out = sv_data([
    'type'         => 'video',
    'title'        => $title,
    'desc'         => $title,
    'author'       => [
        'name'   => (string) ($ui['name'] ?? ''),
        'avatar' => sv_std_uri((string) ($ui['avatarUrl'] ?? '')),
        'id'     => (string) ($ui['userId'] ?? ''),
    ],
    'cover'        => sv_std_uri((string) ($data['coverUrl'] ?? ($data['poster'] ?? ''))),
    'url'          => $picked['url'],
    'images'       => [],
    'stats'        => $stats,
    'quality'      => $picked['label'],
    'duration'     => isset($data['duration']) ? (int) $data['duration'] : 0,
    'video_backup' => array_slice($backup, 0, 5),
]);
$out['extra'] = ['platform' => 'toutiao', 'item_id' => (string) $id, 'video_id' => (string) ($data['videoId'] ?? ''), 'definition' => $picked['label']];

sv_json(200, '解析成功', $out);
