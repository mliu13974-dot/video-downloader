<?php
/**
 * 皮皮搞笑去水印解析（v1.3.0 重写）
 *
 * 支持链接：
 *   https://h5.pipigx.com/pp/post/815491325984?pid=815491325984&type=post
 *   https://h5.ippzone.com/spacey/post/897800342766?pid=897800342766
 *   （含 pid 参数或 /post/<pid> 形式的分享链接均可）
 *
 * 接口：POST https://h5.pipigx.com/ppapi/share/fetch_content  {pid, mid:0, type:"post"}
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/_svhttp.php';

$url = sv_url();
if ($url === '') {
    sv_json(400, '缺少参数: url');
}

function pgx_extract_pid($u)
{
    $pid = sv_query_param($u, 'pid');
    if ($pid !== '' && ctype_digit($pid)) {
        return $pid;
    }
    if (preg_match('~/(?:post|detail)/(\d{6,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~/pp/(\d{6,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~/(\d{9,})(?:[/?#]|$)~', $u, $m)) {
        return $m[1];
    }
    return '';
}

$pid = pgx_extract_pid($url);
$final = $url;
if ($pid === '') {
    $info = null;
    sv_req($url, 'GET', ['User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'], null, 15, $info);
    if (!empty($info['url'])) {
        $final = $info['url'];
        $pid = pgx_extract_pid($final);
    }
}
if ($pid === '') {
    sv_json(404, '未能从链接中识别皮皮搞笑作品 ID（需要带 pid 的分享链接）');
}

$api = 'https://h5.pipigx.com/ppapi/share/fetch_content';
$info = null;
$resp = sv_req($api, 'POST', [
    'Content-Type: application/json',
    'Accept: application/json, text/plain, */*',
    'Origin: https://h5.pipigx.com',
    'Referer: https://h5.pipigx.com/',
    'User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
], json_encode(['pid' => (int) $pid, 'mid' => 0, 'type' => 'post']), 20, $info);

if ($resp === null || $resp === '') {
    sv_json(500, '皮皮搞笑接口请求失败');
}
$j = json_decode($resp, true);
if (!is_array($j)) {
    sv_json(500, '皮皮搞笑接口返回数据异常');
}
$post = $j['data']['post'] ?? null;
if (!is_array($post) || empty($post)) {
    sv_json(404, '解析失败：' . (string) ($j['message'] ?? ($j['msg'] ?? '未获取到作品数据')));
}

$content = trim((string) ($post['content'] ?? ''));
$videos = is_array($post['videos'] ?? null) ? $post['videos'] : [];
$imgs = is_array($post['imgs'] ?? null) ? $post['imgs'] : [];

// 找主视频：imgs 里 video==1 的那一项对应 videos[id]
$videoId = '';
foreach ($imgs as $im) {
    if (is_array($im) && !empty($im['video']) && (string) $im['video'] === '1') {
        $videoId = (string) ($im['id'] ?? '');
        if ($videoId !== '' && isset($videos[$videoId])) {
            break;
        }
    }
}
if ($videoId === '' || !isset($videos[$videoId])) {
    if (!empty($videos)) {
        $k = array_key_first($videos);
        $videoId = (string) $k;
    }
}

$videoUrl = '';
$backup = [];
$cover = '';
$duration = 0;
if ($videoId !== '' && isset($videos[$videoId]) && is_array($videos[$videoId])) {
    $v = $videos[$videoId];
    $videoUrl = sv_std_uri((string) ($v['url'] ?? ($v['urlsrc'] ?? '')));
    if (isset($v['dur']) && is_numeric($v['dur'])) {
        $duration = (int) round((float) $v['dur']);
    }
    $covers = $v['cover_urls'] ?? [];
    if (is_array($covers) && !empty($covers)) {
        $cover = sv_std_uri(sv_first_url($covers));
    }
    if ($cover === '' && $videoId !== '') {
        $cover = 'https://file.ippzone.com/img/frame/id/' . rawurlencode($videoId);
    }
    foreach ($videos as $vid => $vv) {
        if (!is_array($vv) || (string) $vid === (string) $videoId) {
            continue;
        }
        $u = sv_std_uri((string) ($vv['url'] ?? ''));
        if ($u !== '' && !in_array($u, $backup, true)) {
            $backup[] = $u;
        }
    }
}

// 图集：非视频的 imgs
$images = [];
foreach ($imgs as $im) {
    if (!is_array($im)) {
        continue;
    }
    if (!empty($im['video']) && (string) $im['video'] === '1') {
        continue; // 视频主体本身，不算配图
    }
    $iu = '';
    if (is_array($im['urls'] ?? null)) {
        foreach (['origin', '540', '540_webp', '360', '360_webp', 'mini_program'] as $ck) {
            if (!empty($im['urls'][$ck])) {
                $iu = sv_first_url($im['urls'][$ck]);
                if ($iu !== '') {
                    break;
                }
            }
        }
        if ($iu === '') {
            $iu = sv_first_url($im['urls']);
        }
    }
    if ($iu === '' && !empty($im['id'])) {
        $iu = 'https://file.ippzone.com/img/view/id/' . rawurlencode((string) $im['id']);
    }
    if ($iu !== '') {
        $images[] = sv_std_uri($iu);
    }
}

if ($videoUrl === '' && empty($images)) {
    sv_json(404, '未找到可下载的视频或图片地址');
}
if ($cover === '' && !empty($images)) {
    $cover = $images[0];
}

$user = is_array($j['data']['user'] ?? null) ? $j['data']['user'] : (is_array($post['user'] ?? null) ? $post['user'] : []);
$author = [
    'name'   => (string) ($user['name'] ?? ($user['nickname'] ?? '')),
    'avatar' => sv_first_url($user['avatar'] ?? ($user['avatar_url'] ?? '')),
];

$stats = [];
foreach (['likes' => 'like', 'reviews' => 'comment', 'share' => 'share'] as $src => $dst) {
    if (isset($post[$src]) && is_numeric($post[$src])) {
        $stats[$dst] = (int) $post[$src];
    }
}

$title = $content !== '' ? $content : ($videoUrl !== '' ? '皮皮搞笑视频' : '皮皮搞笑图文');
$type = $videoUrl !== '' ? 'video' : 'image';
$data = sv_data([
    'type'   => $type,
    'title'  => $title,
    'desc'   => $content,
    'author' => $author,
    'cover'  => $cover,
    'url'    => $videoUrl,
    'images' => $videoUrl === '' ? $images : [],
    'stats'  => $stats,
]);
if ($videoUrl !== '') {
    $data['duration'] = $duration;
    $data['video_backup'] = $backup;
}
$data['extra'] = ['platform' => 'pipigx', 'pid' => (string) $pid];

sv_json(200, '解析成功', $data);
