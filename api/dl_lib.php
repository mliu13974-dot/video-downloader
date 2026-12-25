<?php
/**
 * 下载任务公共库：任务状态文件读写、文件名清洗、保存目录。
 * 被 api/dl.php（Web）与 api/dl_worker.php（CLI）共用。
 */

if (!function_exists('dl_valid_id')) {

    /** 任务 id 只允许 16 位十六进制，防止路径穿越 */
    function dl_valid_id($id)
    {
        return is_string($id) && preg_match('/^[a-f0-9]{16}$/', $id) === 1;
    }

    function dl_state_dir($root)
    {
        $dir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'dl';
        if (!is_dir($dir)) @mkdir($dir, 0777, true);
        return $dir;
    }

    function dl_task_path($root, $id)
    {
        return dl_state_dir($root) . DIRECTORY_SEPARATOR . $id . '.json';
    }

    /** 读任务，读不到返回 null */
    function dl_task_read($root, $id)
    {
        if (!dl_valid_id($id)) return null;
        $p = dl_task_path($root, $id);
        if (!is_file($p)) return null;
        $raw = @file_get_contents($p);
        if ($raw === false || $raw === '') return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** 合并写入；先写 .tmp 再 rename，避免读到半个文件 */
    function dl_task_update($root, $id, array $patch)
    {
        if (!dl_valid_id($id)) return false;
        $cur = dl_task_read($root, $id);
        if ($cur === null) $cur = [];
        $data = array_merge($cur, $patch);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) return false;
        $p = dl_task_path($root, $id);
        $tmp = $p . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $json) === false) return false;
        if (!@rename($tmp, $p)) { @unlink($tmp); return false; }
        return true;
    }

    /** 保存目录：优先「下载\ShortParse」，不可写则退回 storage/downloads */
    function dl_download_dir()
    {
        $base = getenv('USERPROFILE');
        if (!$base) $base = getenv('HOME');
        if ($base) {
            $dir = rtrim(str_replace('/', DIRECTORY_SEPARATOR, $base), '\\')
                . DIRECTORY_SEPARATOR . 'Downloads' . DIRECTORY_SEPARATOR . 'ShortParse';
            if (is_dir($dir) || @mkdir($dir, 0777, true)) return $dir;
        }
        return '';
    }

    /** 清洗文件名：去掉 Windows 非法字符，限长，补扩展名 */
    function dl_safe_name($name, $url = '')
    {
        $name = trim((string)$name);
        $name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]/u', '_', $name);
        $name = preg_replace('/\s+/u', ' ', $name);
        $name = trim($name, " ._\t\n\r");
        if ($name === '') $name = 'shortparse';

        if (!pathinfo($name, PATHINFO_EXTENSION)) {
            $ext = '';
            $path = parse_url($url, PHP_URL_PATH);
            if ($path && preg_match('/\.([a-z0-9]{2,5})$/i', $path, $m)) $ext = strtolower($m[1]);
            $name .= '.' . ($ext ?: 'mp4');
        }

        // 保留扩展名，截断主体
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $stem = pathinfo($name, PATHINFO_FILENAME);
        if (function_exists('mb_substr')) {
            if (mb_strlen($stem, 'UTF-8') > 60) $stem = mb_substr($stem, 0, 60, 'UTF-8');
        } elseif (strlen($stem) > 160) {
            $stem = substr($stem, 0, 160);
        }
        return $stem . ($ext ? '.' . $ext : '');
    }

    /** 同名文件自动加 (1)(2)… */
    function dl_unique_path($dir, $name)
    {
        $dir = rtrim($dir, '\\/');
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $cand = $dir . DIRECTORY_SEPARATOR . $name;
        $i = 1;
        while (file_exists($cand) || file_exists($cand . '.part')) {
            $cand = $dir . DIRECTORY_SEPARATOR . $stem . ' (' . $i . ')' . ($ext ? '.' . $ext : '');
            $i++;
            if ($i > 999) break;
        }
        return $cand;
    }

    function dl_ext_from_mime($mime)
    {
        $mime = strtolower(trim(explode(';', (string)$mime)[0]));
        $map = [
            'video/mp4'       => 'mp4',
            'video/quicktime' => 'mov',
            'video/webm'      => 'webm',
            'audio/mpeg'      => 'mp3',
            'audio/mp4'       => 'm4a',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'image/gif'       => 'gif',
        ];
        return $map[$mime] ?? '';
    }

    function dl_human($bytes)
    {
        $bytes = (float)$bytes;
        $u = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        while ($bytes >= 1024 && $i < 3) { $bytes /= 1024; $i++; }
        return ($i === 0 ? (int)$bytes : round($bytes, 1)) . ' ' . $u[$i];
    }
}
