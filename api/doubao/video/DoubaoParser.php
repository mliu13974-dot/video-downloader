<?php
/**
 * 豆包 AI 视频分享页解析（v1.3.0 适配统一输出结构）
 *
 * 说明：
 *  - 去掉旧版硬编码的第三方 Cookie，直接调用公开的分享信息接口；
 *  - 输出统一 {code,msg,data:{type,title,desc,author,cover,url,...}} 结构。
 */
class DoubaoParser
{
    private $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';
    private $apiUrl = 'https://www.doubao.com/creativity/share/get_video_share_info?version_code=20800&language=zh-CN&device_platform=web&aid=497858&real_aid=497858&pkg_type=release_version&device_id=&pc_version=3.8.3&region=&sys_region=&samantha_web=1&use-olympus-account=1&web_tab_id=4d5d17a6-6729-4c1e-9f55-09f093100f0a';

    public function parse($url)
    {
        if (empty($url)) {
            return $this->output(400, '请输入豆包视频链接');
        }

        $realUrl = $this->getRealUrl($url);
        $params = $this->extractParams($realUrl);
        if (empty($params['share_id']) || empty($params['video_id'])) {
            $params2 = $this->extractParams($url);
            if (empty($params['share_id']) && !empty($params2['share_id'])) {
                $params['share_id'] = $params2['share_id'];
            }
            if (empty($params['video_id']) && !empty($params2['video_id'])) {
                $params['video_id'] = $params2['video_id'];
            }
        }
        if (empty($params['share_id']) || empty($params['video_id'])) {
            return $this->output(400, '无法从链接中提取必要参数（需要 share_id 和 video_id）');
        }

        $result = $this->requestApi($params);
        if (!is_array($result) || !isset($result['code'])) {
            return $this->output(500, '解析失败：接口无响应');
        }
        if ((int) $result['code'] !== 0) {
            $m = $result['msg'] ?? ($result['message'] ?? '');
            return $this->output(500, '解析失败：' . (is_string($m) && $m !== '' ? $m : 'API返回错误'));
        }

        $d = is_array($result['data'] ?? null) ? $result['data'] : [];
        $pi = is_array($d['play_info'] ?? null) ? $d['play_info'] : [];
        $main = $this->https((string) ($pi['main'] ?? ''));
        if ($main === '') {
            return $this->output(404, '解析失败：未获取到视频地址');
        }
        $ui = is_array($d['user_info'] ?? null) ? $d['user_info'] : [];
        $prompt = trim((string) ($d['prompt'] ?? ''));
        if ($prompt === '') {
            $prompt = '豆包 AI 视频';
        }

        $backup = [];
        $bk = $this->https((string) ($pi['backup'] ?? ''));
        if ($bk !== '' && $bk !== $main) {
            $backup[] = $bk;
        }

        $authorName = trim((string) ($ui['nickname'] ?? ($ui['user_name'] ?? '')));
        $data = [
            'type'         => 'video',
            'title'        => $prompt,
            'desc'         => $prompt,
            'author'       => [
                'name'   => $authorName,
                'avatar' => '',
                'id'     => (string) ($ui['user_id'] ?? ''),
            ],
            'cover'        => $this->https((string) ($pi['poster_url'] ?? '')),
            'url'          => $main,
            'images'       => [],
            'music'        => ['title' => '', 'author' => '', 'url' => ''],
            'stats'        => [],
            'quality'      => (string) ($pi['definition'] ?? ''),
            'width'        => (int) ($pi['width'] ?? 0),
            'height'       => (int) ($pi['height'] ?? 0),
            'video_backup' => $backup,
            'extra'        => [
                'platform' => 'doubao',
                'share_id' => (string) $params['share_id'],
                'video_id' => (string) $params['video_id'],
            ],
        ];
        return $this->output(200, '解析成功', $data);
    }

    private function https($u)
    {
        $u = trim((string) $u);
        if (strpos($u, 'http://') === 0) {
            return 'https://' . substr($u, 7);
        }
        return $u;
    }

    private function getRealUrl($url)
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT      => $this->userAgent,
        ]);
        curl_exec($ch);
        $realUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        return $realUrl ?: $url;
    }

    private function extractParams($url)
    {
        $parsed = parse_url((string) $url);
        $params = [];
        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $params);
        }
        return $params;
    }

    private function requestApi($params)
    {
        $postData = [
            'share_id'    => (string) ($params['share_id'] ?? ''),
            'vid'         => (string) ($params['video_id'] ?? ''),
            'creation_id' => '',
        ];

        $headers = [
            'accept: application/json, text/plain, */*',
            'accept-language: zh-CN,zh;q=0.9',
            'agw-js-conv: str',
            'cache-control: no-cache',
            'content-type: application/json',
            'origin: https://www.doubao.com',
            'pragma: no-cache',
            'referer: ' . $this->buildReferer($params),
            'sec-fetch-dest: empty',
            'sec-fetch-mode: cors',
            'sec-fetch-site: same-origin',
            'user-agent: ' . $this->userAgent,
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($postData),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_ENCODING       => '',
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        if ($response === false || $response === '') {
            return null;
        }
        return json_decode($response, true);
    }

    private function buildReferer($params)
    {
        return 'https://www.doubao.com/video-sharing?share_id='
            . ($params['share_id'] ?? '')
            . '&source_type=mobile&video_id=' . ($params['video_id'] ?? '')
            . '&share_scene=video_viewer';
    }

    private function output($code, $msg, $data = [])
    {
        return json_encode([
            'code' => (int) $code,
            'msg'  => $msg,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
