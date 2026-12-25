<?php
/**
 * 皮皮虾去水印解析（v1.3.0 重写）
 *
 * 旧版依赖「评论接口」且要求 URL 里带 ?，对无评论作品 / 新版短链经常失败。
 * 新版优先抓 H5 分享页内嵌的 RENDER_DATA（ppxItemDetail.item，含完整作品数据），
 * 失败时再用评论接口兜底。
 *
 * 支持：https://h5.pipix.com/item/<id>、https://h5.pipix.com/ppx/item/<id>、
 *       https://h5.pipix.com/s/<短码>/ 等
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/_svhttp.php';

$url = sv_url();
if ($url === '') {
    sv_json(400, '缺少参数: url');
}

define('PPX_UA_M', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');

/** 提取作品数字 ID */
function ppx_extract_id($u)
{
    if (preg_match('~/(?:item|ppx/item)/(\d{6,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~[?&](?:cell_id|item_id|group_id)=(\d{6,})~', $u, $m)) {
        return $m[1];
    }
    if (preg_match('~/(\d{12,})(?:[/?#]|$)~', $u, $m)) {
        return $m[1];
    }
    return '';
}

/** 递归收集节点下的所有 http(s) 链接 */
function ppx_collect_urls($v, &$out)
{
    if (is_string($v)) {
        if (preg_match('~^https?://~i', $v)) {
            $out[] = $v;
        }
        return;
    }
    if (!is_array($v)) {
        return;
    }
    if (isset($v['url_list']) && is_array($v['url_list'])) {
        ppx_collect_urls($v['url_list'], $out);
    }
    foreach ($v as $k => $val) {
        if ($k === 'url_list') {
            continue;
        }
        if (is_array($val)) {
            ppx_collect_urls($val, $out);
        } elseif (is_string($val) && preg_match('~^https?://~i', $val)) {
            $out[] = $val;
        }
    }
}

/** 把 ppxItemDetail.item 映射为统一结构 */
function ppx_map_item($item)
{
    if (!is_array($item)) {
        return null;
    }
    $video = is_array($item['video'] ?? null) ? $item['video'] : [];
    $urls = [];
    foreach (['video_download', 'video_high', 'video_mid', 'video_low', 'video_fallback'] as $k) {
        if (!empty($video[$k])) {
            $tmp = [];
            ppx_collect_urls($video[$k], $tmp);
            foreach ($tmp as $u) {
                $u = sv_std_uri($u);
                if ($u !== '' && !in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
            }
        }
    }
    $videoUrl = $urls[0] ?? '';
    $backup = array_slice($urls, 1, 4);

    // 图集
    $images = [];
    $note = is_array($item['note'] ?? null) ? $item['note'] : [];
    $multi = $note['multi_image'] ?? ($note['images'] ?? ($note['image_list'] ?? []));
    if (is_array($multi)) {
        foreach ($multi as $im) {
            $tmp = [];
            ppx_collect_urls($im, $tmp);
            if (!empty($tmp)) {
                $u = sv_std_uri($tmp[0]);
                if ($u !== '' && !in_array($u, $images, true)) {
                    $images[] = $u;
                }
            }
        }
    }

    $cover = sv_std_uri(sv_first_url($item['cover'] ?? []));
    if ($cover === '' && !empty($video['cover_image'])) {
        $cover = sv_std_uri(sv_first_url($video['cover_image']));
    }
    if ($cover === '' && !empty($images)) {
        $cover = $images[0];
    }

    $content = trim((string) ($item['content'] ?? ''));
    if ($content === '') {
        $content = trim((string) ($video['title'] ?? ($video['text'] ?? '')));
    }
    if ($content === '' && !empty($item['share']['title'])) {
        $content = trim((string) $item['share']['title']);
    }
    if ($content === '') {
        $content = $videoUrl !== '' ? '皮皮虾视频' : '皮皮虾图文';
    }

    $author = is_array($item['author'] ?? null) ? $item['author'] : [];
    $avatar = sv_std_uri(sv_first_url($author['avatar'] ?? []));
    if ($avatar === '' && !empty($author['avatar_url'])) {
        $avatar = sv_std_uri((string) $author['avatar_url']);
    }

    $st = is_array($item['stats'] ?? null) ? $item['stats'] : [];
    $stats = [];
    $map = [
        'like_count'    => 'like',
        'digg_count'    => 'like',
        'comment_count' => 'comment',
        'share_count'   => 'share',
        'play_count'    => 'play',
        'view_count'    => 'play',
    ];
    foreach ($map as $src => $dst) {
        if (isset($st[$src]) && is_numeric($st[$src]) && !isset($stats[$dst])) {
            $stats[$dst] = (int) $st[$src];
        }
    }

    // 无视频时：图文帖兜底把封面当唯一图片
    if ($videoUrl === '' && empty($images) && $cover !== '') {
        $images = [$cover];
    }
    if ($videoUrl === '' && empty($images)) {
        return null;
    }

    $duration = 0;
    if (isset($item['duration']) && is_numeric($item['duration'])) {
        $duration = (int) round((float) $item['duration']);
    } elseif (isset($video['duration']) && is_numeric($video['duration'])) {
        $duration = (int) round((float) $video['duration']);
    }

    $data = sv_data([
        'type'   => $videoUrl !== '' ? 'video' : 'image',
        'title'  => $content,
        'desc'   => $content,
        'author' => [
            'name'   => (string) ($author['name'] ?? ''),
            'avatar' => $avatar,
        ],
        'cover'  => $cover,
        'url'    => $videoUrl,
        'images' => $videoUrl === '' ? $images : [],
        'stats'  => $stats,
    ]);
    if ($videoUrl !== '') {
        $data['duration'] = $duration;
        $data['video_backup'] = $backup;
    }
    $data['extra'] = [
        'platform' => 'ppxia',
        'item_id'  => (string) ($item['item_id_str'] ?? ($item['item_id'] ?? '')),
    ];
    return $data;
}

/** 解析 H5 页面里的 RENDER_DATA */
function ppx_from_html($html)
{
    if (!is_string($html) || $html === '') {
        return null;
    }
    if (!preg_match('~<script[^>]*id=["\']RENDER_DATA["\'][^>]*>(.*?)</script>~is', $html, $m)) {
        return null;
    }
    $blob = trim($m[1]);
    if ($blob === '') {
        return null;
    }
    $json = rawurldecode($blob);
    $j = json_decode($json, true);
    if (!is_array($j)) {
        $j = json_decode(urldecode($blob), true);
    }
    if (!is_array($j)) {
        return null;
    }
    $item = $j['ppxItemDetail']['item'] ?? null;
    if (!is_array($item)) {
        return null;
    }
    return ppx_map_item($item);
}

// 1) 先从原始链接提 ID；短链则跟随跳转
$id = ppx_extract_id($url);
$final = $url;
if ($id === '') {
    $info = null;
    $r = sv_req($url, 'GET', ['User-Agent: ' . PPX_UA_M, 'Accept: text/html,application/xhtml+xml,*/*;q=0.8'], null, 15, $info);
    if (!empty($info['url'])) {
        $final = $info['url'];
    }
    $id = ppx_extract_id($final);
    // 跳转页里也可能直接带 RENDER_DATA
    if ($id === '' && is_string($r)) {
        $fromHtml = ppx_from_html($r);
        if ($fromHtml) {
            sv_json(200, '解析成功', $fromHtml);
        }
    }
}
if ($id === '') {
    sv_json(404, '未能从链接中识别皮皮虾作品 ID');
}

// 2) 抓 H5 分享页（内嵌完整作品数据，不依赖评论）
$pageUrl = 'https://h5.pipix.com/ppx/item/' . $id;
$info = null;
$html = sv_req($pageUrl, 'GET', [
    'User-Agent: ' . PPX_UA_M,
    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
    'Accept-Language: zh-CN,zh;q=0.9',
    'Referer: https://h5.pipix.com/',
], null, 20, $info);
$data = ppx_from_html($html);

// 3) 兜底：评论接口
if (!$data) {
    $api = 'https://h5.pipix.com/bds/cell/cell_h5_comment/?count=5&aid=1319&app_name=super&cell_id=' . rawurlencode($id);
    $resp = sv_req($api, 'GET', [
        'User-Agent: ' . PPX_UA_M,
        'Accept: application/json',
        'Referer: https://h5.pipix.com/',
    ], null, 15, $info);
    $j = json_decode((string) $resp, true);
    $list = $j['data']['cell_comments'] ?? [];
    if (is_array($list)) {
        // 优先找 item_id 匹配的条目
        $picked = null;
        foreach ($list as $c) {
            $it = $c['comment_info']['item'] ?? null;
            if (!is_array($it)) {
                continue;
            }
            if ((string) ($it['item_id_str'] ?? $it['item_id'] ?? '') === (string) $id) {
                $picked = $it;
                break;
            }
            if ($picked === null) {
                $picked = $it;
            }
        }
        if ($picked) {
            $data = ppx_map_item($picked);
        }
    }
}

if (!$data) {
    sv_json(404, '解析失败：皮皮虾页面未返回作品数据（作品可能已删除或仅自己可见）');
}

sv_json(200, '解析成功', $data);
