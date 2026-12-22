# ShortParse · 内嵌官网网站

> 不再打包桌面端 / 安卓端应用，直接用**一个纯静态网页**把官网 <https://shortparse.dpdns.org/> 整屏内嵌进来：打开页面就能用官网的全部功能（短视频解析、网盘、小游戏、Steam 蹲好价、二维码、转 MP3、Skill 大全、定价与登录注册）。

## 体验地址

- 本地预览：在 `web/` 目录执行任意静态服务，例如 `python -m http.server 8921`，然后打开 <http://127.0.0.1:8921/>
- 深链直达：
  - `/?p=/parse` → 直达短视频解析
  - `/?p=/steam` → 直达 Steam 蹲好价
  - 也支持 hash 写法：`/#/pricing`、`/#/qrcode`

## 特性

| 能力 | 说明 |
| --- | --- |
| 整屏内嵌 | 全屏 `iframe` 加载官网，不留多余壳导航，自适应桌面 / 手机 / 刘海屏（`100%` 高度 + `viewport-fit=cover`） |
| 启动过渡 | 与官网一致的 `#0e0b0d` 深色 + 紫粉渐变启动页，加载完成自动淡出；3.5 秒后提示网络较慢 |
| 失败兜底 | 15 秒未就绪或探测到官网不可达时，显示「暂时打不开」页，可**重试**或**在新窗口打开官网**；恢复联网会自动重试 |
| 路径深链 | `?p=/parse` 或 `#/parse` 映射为 `https://shortparse.dpdns.org/parse`，仅拼接官网域名下的站内路径，不会跳到外站 |
| 中英自适应 | 根据浏览器语言自动切换启动页 / 失败页文案 |
| 零依赖 | 单个 `index.html` + `favicon.svg`，无需构建、无第三方脚本、可直接丢到任意静态托管 |

## 目录结构

```
web/
├── index.html    # 全部页面、样式与逻辑（单文件）
├── favicon.svg   # 站点图标（渐变方块 + 播放键）
└── README.md     # 本说明
```

## 部署

纯静态站点，把 `web/` 整个目录上传到任意静态托管即可（Nginx、Cloudflare Pages、GitHub Pages、Vercel、对象存储等）。

Nginx 示例：

```nginx
server {
    listen 80;
    server_name shortparse.example.com;
    root /var/www/shortparse-web;
    index index.html;

    location / {
        try_files $uri $uri/ /index.html;
    }
}
```

### 建议同源挂载（可选）

官网目前未设置 `X-Frame-Options` / `frame-ancestors`，任意域名都可以内嵌。但浏览器会把跨域 `iframe` 当作第三方上下文，官网里的登录态 / `localStorage` 在部分浏览器（尤其 Safari、隐私模式）可能不持久。
如果能把本页面部署在 `shortparse.dpdns.org` 同源路径下（例如 `https://shortparse.dpdns.org/app/`），或反向代理成同源，就能完全避免第三方存储限制。

## 自定义

均位于 `index.html` 顶部：

| 想改什么 | 改哪里 |
| --- | --- |
| 内嵌目标 | 脚本里的 `var OFFICIAL = 'https://shortparse.dpdns.org'` |
| 超时时间 | `var TIMEOUT_MS = 15000` |
| 主题色 | CSS 变量 `--bg / --g1 / --g2 / --g3 / --grad` |
| 文案 | `TEXT` 对象里的中英文两套字符串 |
| 启动页内容 | `<div id="splash">` 内的品牌名、副标题、标语 |

## 已知边界

- **内容来源**：页面内容完全来自官网，官网更新后内嵌页面自动生效；官网宕机 / 本机断网时只能看到失败兜底页。
- **外链**：官网内若跳转到禁止被 `iframe` 嵌入的第三方站点，会在内嵌区域打不开，此时点失败页的「在新窗口打开」或直接访问官网。
- **登录态**：同界面内登录 / 注册、解析、下载等在官网内部正常使用；跨站内嵌下的持久化表现取决于浏览器对第三方存储的策略（见上文「建议同源挂载」）。
- **桌面壳**：`short-videos/` 现为 v1.5.1Beta 极简无边框 Electron 壳，启动直接加载本页（无浏览器边框/地址栏/工具栏/标签栏），已移除 PHP、yt-dlp 与旧界面；旧版 PHP 服务端与资源归档在 `_archive/short-videos-legacy-20261221/`。安卓端旧代码仅保留在 `android/`。

## 验证记录（2026-12-21）

用 Edge headless 对本地静态服务实测：

- [x] 桌面 1280×820：整屏加载官网首页，启动遮罩自动淡出
- [x] 深链 `?p=/parse`：内嵌页直接进入官网「短视频解析」页
- [x] 移动端 390×844：全屏铺满，无白边（页面内部横向排版由官网自身决定）
- [x] 启动页：深色渐变背景 + 品牌徽标 + 进度条 + 状态文案正常显示
- [x] 失败兜底：将目标替换为不可达地址后，正确显示「暂时打不开 ShortParse」与「重试 / 在新窗口打开」按钮
- [x] `favicon.svg` 正常返回
