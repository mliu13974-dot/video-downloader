<?php
/**
 * 豆包 AI 视频分享页解析入口（v1.3.0）
 *
 * 用法：
 *   GET  /api/doubao/video/api.php?url=https://www.doubao.com/video-sharing?share_id=...&video_id=...
 *   POST /api/doubao/video/api.php   (body: url=... 或 {"url":"..."})
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');

require_once __DIR__ . '/../../_svhttp.php';
require_once __DIR__ . '/DoubaoParser.php';

$url = sv_url();
if ($url === '') {
    echo json_encode(['code' => 400, 'msg' => '请提供url参数', 'data' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$parser = new DoubaoParser();
echo $parser->parse($url);
