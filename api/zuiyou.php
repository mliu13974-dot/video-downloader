<?php
/**
 * 最右去水印解析（v1.3.0 适配统一输出结构）
 *
 * 支持链接：
 *   https://share.xiaochuankeji.cn/hybrid/share/post?pid=423835942&vid=2542343457
 *   https://share.xiaochuankeji.cn/hybrid/share/post?pid=423835942
 *
 * 输出：{code:200,msg,data:{type,title,desc,author,cover,url,images,music,stats}}
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/_svhttp.php';

$url = sv_url();
if ($url === '') {
    sv_json(400, '缺少参数: url');
}

/** 从 URL 查询串取参数 */
function zy_param($u, $k)
{
    return sv_query_param($u, $k);
}

$pid = zy_param($url, 'pid');
$vid = zy_param($url, 'vid');
$final = $url;

// pid 不在原始链接里（短链/跳转链）时，跟随跳转拿最终地址
if ($pid === '') {
    $info = null;
    $resp = sv_req($url, 'GET', [], null, 15, $info);
    if (!empty($info['url'])) {
        $final = $info['url'];
    }
    $pid = zy_param($final, 'pid');
    if ($vid === '') {
        $vid = zy_param($final, 'vid');
    }
}
if ($pid === '') {
    if (preg_match('~/post/(\d{6,})~', $final, $m)) {
        $pid = $m[1];
    } elseif (preg_match('~(?:pid|post_id)=(\d{6,})~', $url, $m)) {
        $pid = $m[1];
    }
}
if ($pid === '') {
    sv_json(404, '未能从链接中识别最右作品 ID');
}

$api = 'https://share.xiaochuankeji.cn/planck/share/post/detail_h5';
$headers = [
    'Content-Type: application/json',
    'Accept: application/json, text/plain, */*',
    'Origin: https://share.xiaochuankeji.cn',
    'Referer: ' . $final,
    'User-Agent: Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
];
$body = json_encode(['pid' => (int) $pid, 'h_av' => '5.2.13.011']);
$info = null;
$resp = sv_req($api, 'POST', $headers, $body, 20, $info);
if ($resp === null || $resp === '') {
    sv_json(500, '最右接口请求失败');
}
$j = json_decode($resp, true);
if (!is_array($j)) {
    sv_json(500, '最右接口返回数据异常');
}
$post = $j['data']['post'] ?? null;
if (!is_array($post) || empty($post)) {
    $msg = $j['msg'] ?? ($j['message'] ?? '未获取到作品数据');
    sv_json(404, '解析失败：' . (is_string($msg) && $msg !== '' ? $msg : '作品不存在或已删除'));
}

$content = trim((string) ($post['content'] ?? ''));
$member = is_array($post['member'] ?? null) ? $post['member'] : [];
$imgs = is_array($post['imgs'] ?? null) ? $post['imgs'] : [];
$videos = is_array($post['videos'] ?? null) ? $post['videos'] : [];

// 封面：优先 540 / origin
$coverCandidates = ['720_webp', '540_webp', '540', 'original_webp', 'origin_webp', 'origin', '360_webp', '360'];
$firstImg = $imgs[0] ?? [];
$cover = '';
if (is_array($firstImg['urls'] ?? null)) {
    foreach ($coverCandidates as $ck) {
        if (!empty($firstImg['urls'][$ck])) {
            $u = sv_first_url($firstImg['urls'][$ck]);
            if ($u !== '') {
                $cover = $u;
                break;
            }
        }
    }
}
if ($cover === '') {
    $cover = sv_first_url($firstImg['urls'] ?? []);
}

// 视频地址
$videoUrl = '';
$duration = 0;
$backup = [];
if (!empty($videos)) {
    $pick = null;
    if ($vid !== '' && isset($videos[$vid])) {
        $pick = $videos[$vid];
    }
    if ($pick === null && isset($firstImg['id']) && isset($videos[(string) $firstImg['id']])) {
        $pick = $videos[(string) $firstImg['id']];
    }
    if ($pick === null) {
        $firstKey = array_key_first($videos);
        $pick = $videos[$firstKey];
    }
    if (is_array($pick)) {
        $videoUrl = sv_std_uri((string) ($pick['url'] ?? ''));
        if (isset($pick['dur'])) {
            $duration = (int) round((float) $pick['dur']);
            if ($duration > 100000) {
                $duration = (int) round($duration / 1000);
            }
        }
    }
    foreach ($videos as $k => $vitem) {
        if (!is_array($vitem)) {
            continue;
        }
        $u = sv_std_uri((string) ($vitem['url'] ?? ''));
        if ($u !== '' && $u !== $videoUrl) {
            $backup[] = $u;
        }
    }
}

// 图集（无视频时输出全部图片）
$images = [];
if ($videoUrl === '' || empty($videos)) {
    foreach ($imgs as $im) {
        if (!is_array($im)) {
            continue;
        }
        $iu = '';
        if (is_array($im['urls'] ?? null)) {
            foreach (['origin_webp', 'origin', '720_webp', '540_webp', '540', '360_webp', '360'] as $ck) {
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
        if ($iu !== '') {
            $images[] = $iu;
        }
    }
}

if ($videoUrl === '' && empty($images)) {
    sv_json(404, '未找到可下载的视频或图片地址');
}

$authorName = (string) ($member['name'] ?? '');
$authorAvatar = sv_first_url($member['avatar_urls'] ?? ($member['avatar'] ?? ''));

$stats = [];
foreach (['likes' => 'like', 'like_count' => 'like', 'share' => 'share', 'share_count' => 'share', 'reviews' => 'comment', 'comment_count' => 'comment'] as $src => $dst) {
    if (isset($post[$src]) && is_numeric($post[$src]) && !isset($stats[$dst])) {
        $stats[$dst] = (int) $post[$src];
    }
}

$title = $content !== '' ? $content : '最右作品';
$data = sv_data([
    'type'   => $videoUrl !== '' ? 'video' : 'image',
    'title'  => $title,
    'desc'   => $content,
    'author' => ['name' => $authorName, 'avatar' => $authorAvatar],
    'cover'  => $cover !== '' ? $cover : ($images[0] ?? ''),
    'url'    => $videoUrl,
    'images' => $images,
    'stats'  => $stats,
]);

if ($videoUrl !== '') {
    $data['duration'] = $duration;
    $data['video_backup'] = $backup;
}
$data['extra'] = ['platform' => 'zuiyou', 'pid' => (string) $pid];

sv_json(200, '解析成功', $data);
