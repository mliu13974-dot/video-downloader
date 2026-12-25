<?php
/**
 * 公共小工具（v1.3.0 新增/重写的解析接口共用）
 *  - sv_req()   : curl 请求（支持 GET/POST、自定义头、跟随跳转、收集响应头）
 *  - sv_json()  : 统一 JSON 输出 {code,msg,data}
 *  - sv_data()  : 统一 data 结构（type/title/desc/author/cover/url/images/music/stats）
 *  - sv_url()   : 取请求里的 url 参数
 *  - sv_first_url() : 从任意嵌套数组里取第一个 http(s) 链接
 *  - sv_std_uri()   : 统一把 http:// 升级为 https://
 */
if (!function_exists('sv_req')) {
    function sv_req($url, $method = 'GET', $headers = [], $body = null, $timeout = 20, &$info = null)
    {
        $ch = curl_init($url);
        $hdrs = [];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 8,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_ENCODING       => '',
            CURLOPT_NOSIGNAL       => 1,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$hdrs) {
                $len = strlen($line);
                $trim = trim($line);
                if ($trim !== '') {
                    $hdrs[] = $trim;
                }
                return $len;
            },
        ];
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = is_array($body) || is_object($body)
                ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : (string) $body;
        }
        curl_setopt_array($ch, $opts);
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $resp = curl_exec($ch);
        $info = [
            'status'  => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'url'     => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
            'err'     => curl_error($ch),
            'headers' => $hdrs,
        ];
        curl_close($ch);
        return $resp === false ? null : $resp;
    }
}

if (!function_exists('sv_json')) {
    function sv_json($code, $msg, $data = [])
    {
        if (!headers_sent()) {
            header('Access-Control-Allow-Origin: *');
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'code' => (int) $code,
            'msg'  => $msg,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('sv_data')) {
    function sv_data($arr)
    {
        $base = [
            'type'   => 'video',
            'title'  => '',
            'desc'   => '',
            'author' => ['name' => '', 'avatar' => ''],
            'cover'  => '',
            'url'    => '',
            'images' => [],
            'music'  => ['title' => '', 'author' => '', 'url' => ''],
            'stats'  => [],
        ];
        $out = array_merge($base, $arr);
        if (!is_array($out['author'])) {
            $out['author'] = ['name' => '', 'avatar' => ''];
        }
        $out['author'] = array_merge(['name' => '', 'avatar' => ''], $out['author']);
        if (!is_array($out['stats'])) {
            $out['stats'] = [];
        }
        if (!is_array($out['images'])) {
            $out['images'] = [];
        }
        if (!is_array($out['music'])) {
            $out['music'] = ['title' => '', 'author' => '', 'url' => ''];
        }
        $out['music'] = array_merge(['title' => '', 'author' => '', 'url' => ''], $out['music']);
        return $out;
    }
}

if (!function_exists('sv_url')) {
    function sv_url()
    {
        $u = '';
        if (isset($_GET['url']) && is_string($_GET['url'])) {
            $u = $_GET['url'];
        } elseif (isset($_POST['url']) && is_string($_POST['url'])) {
            $u = $_POST['url'];
        } else {
            $raw = file_get_contents('php://input');
            if (is_string($raw) && $raw !== '') {
                $j = json_decode($raw, true);
                if (is_array($j) && isset($j['url']) && is_string($j['url'])) {
                    $u = $j['url'];
                } elseif (preg_match('~https?://~i', $raw)) {
                    $u = trim($raw);
                }
            }
        }
        // 兼容「分享文案 + 链接」混在一起的情况
        $u = trim($u);
        if ($u !== '' && !preg_match('~^https?://~i', $u)) {
            if (preg_match('~https?://[^\s<>"\']+~i', $u, $m)) {
                $u = $m[0];
            }
        }
        return $u;
    }
}

if (!function_exists('sv_first_url')) {
    function sv_first_url($v)
    {
        if (is_string($v)) {
            return preg_match('~^https?://~i', $v) ? $v : '';
        }
        if (!is_array($v)) {
            return '';
        }
        if (isset($v['url_list']) && is_array($v['url_list'])) {
            $u = sv_first_url($v['url_list']);
            if ($u !== '') {
                return $u;
            }
        }
        foreach ($v as $val) {
            if (is_string($val)) {
                if (preg_match('~^https?://~i', $val)) {
                    return $val;
                }
            } elseif (is_array($val)) {
                $u = sv_first_url($val);
                if ($u !== '') {
                    return $u;
                }
            }
        }
        return '';
    }
}

if (!function_exists('sv_std_uri')) {
    function sv_std_uri($u)
    {
        $u = trim((string) $u);
        if ($u === '') {
            return '';
        }
        if (stripos($u, 'http://') === 0) {
            return 'https://' . substr($u, 7);
        }
        if (stripos($u, '//') === 0) {
            return 'https:' . $u;
        }
        return $u;
    }
}

if (!function_exists('sv_query_param')) {
    function sv_query_param($url, $name)
    {
        $q = parse_url($url, PHP_URL_QUERY);
        if (!$q) {
            return '';
        }
        parse_str($q, $arr);
        return isset($arr[$name]) && is_scalar($arr[$name]) ? (string) $arr[$name] : '';
    }
}
