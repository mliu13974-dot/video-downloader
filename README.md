# ShortParse · 短视频解析

> 双击打开，直接进入官网 <https://shortparse.dpdns.org/> 的**无边框桌面窗口**：没有浏览器边框、地址栏、工具栏、标签栏和菜单栏，网页内容铺满整个窗口。
>
> 当前版本：**v1.5.1Beta** ｜ 适用系统：Windows 10 / 11（64 位） ｜ 安装包约 70.9 MB

支持平台（官网页面内使用）：抖音 · 哔哩哔哩 · 快手 · 微博 · 小红书 · YouTube · TikTok · X（Twitter） · Instagram · 今日头条 · 最右 · 即梦AI · 豆包AI · 皮皮虾 · 皮皮搞笑

**[⬇️ 安装包与校验](#十附录安装包与校验)**　·　[📋 v1.5.1Beta 更新说明](更新说明-v1.5.1Beta.md)

---

## 目录

- [一、这个版本是什么](#一这个版本是什么)
- [二、Windows 桌面版：安装与启动](#二windows-桌面版安装与启动)
- [三、界面与操作](#三界面与操作)
- [四、常见问题](#四常见问题)
- [五、网页版：浏览器直接使用](#五网页版浏览器直接使用)
- [六、目录结构](#六目录结构)
- [七、开发者：运行、打包与发版](#七开发者运行打包与发版)
- [八、从旧版本迁移](#八从旧版本迁移)
- [九、免责声明](#九免责声明)
- [十、附录：安装包与校验](#十附录安装包与校验)

---

## 一、这个版本是什么

**ShortParse v1.5.1Beta** 是一个极简的**无边框网页外壳**：

- 启动后加载随包携带的 `web/index.html`，页面里用整屏 `iframe` 显示官网 <https://shortparse.dpdns.org/>。
- 没有浏览器边框、地址栏、工具栏、标签栏和菜单栏，打开就是网页本身。
- 不再内置 PHP 解析服务、yt-dlp、本地数据库和旧版界面，只保留加载网页所需的资源；安装包从旧版的 106.7 MB 减到 **70.9 MB**。

| | 桌面版（exe） | 网页版（浏览器） |
|---|---|---|
| 打开方式 | 双击桌面 / 开始菜单的 **ShortParse** 图标 | 浏览器打开部署地址，或双击 `web/index.html` |
| 界面形态 | 独立无边框窗口，没有地址栏、标签栏 | 浏览器正常标签页 |
| 窗口控制 | 右上角悬停显示「最小化 / 最大化 / 关闭」，顶部可拖动 | 浏览器自带 |
| 安装 | 需要安装（用户级，不需要管理员） | 无需安装 |
| 网络 | 需要联网加载官网 | 需要联网 |

> 两个版本显示的是同一个官网页面；桌面版的区别只在于用独立无边框窗口承载它。

---

## 二、Windows 桌面版：安装与启动

### 2.1 安装

1. 双击 `ShortParse-Setup-1.5.1Beta.exe`（下载位置见[文末](#十附录安装包与校验)）
2. 若弹出「Windows 已保护你的电脑」→ 点 **更多信息** → **仍要运行**（本程序没有购买代码签名证书，属于正常提示）
3. 一路「下一步」。安装位置默认是：

   ```
   %LOCALAPPDATA%\Programs\ShortParse
   ```

   想装到别的盘（比如 `D:\ShortParse`）在这一步改掉即可。
4. 安装是**用户级**的，不需要管理员权限，也不会写系统目录。
5. 装完桌面和开始菜单都会出现 **ShortParse** 图标；安装向导最后一页可直接运行。

> 想卸载：`设置 → 应用 → 已安装的应用 → ShortParse → 卸载`，或开始菜单里的「卸载 ShortParse」。
> 卸载会删除安装目录；`%APPDATA%\ShortParse`（窗口状态、日志、内嵌网页缓存与登录态）会保留，需要彻底清理时手动删除即可。

### 2.2 启动过程

1. 双击图标，出现深色启动页「正在打开 ShortParse…」。
2. 程序加载内嵌官网，页面就绪后淡入并铺满整个窗口。
3. 如果 3.5 秒后还没加载完，提示会变为「网络较慢时可能需要更久，请稍候」。
4. 如果 15 秒后仍未就绪，或网络 / 官网不可达，会显示「暂时打不开 ShortParse」兜底页：
   - **重试**：重新加载内嵌页面
   - **在新窗口打开**：用系统默认浏览器打开官网
5. 启动后不需要任何本地服务；若官网页面要求登录，直接在页面内登录即可，登录态由内嵌浏览器保存在本机。

### 2.3 环境与权限

- 需要能访问 <https://shortparse.dpdns.org/> 的网络；无法直连时请先配置系统代理。
- 站外链接统一交给系统浏览器打开，不会把主窗口导航走。
- 下载文件时弹出另存为对话框，默认定位到 `下载\ShortParse`，可自行选择保存位置。
- 页面无法访问 Node.js（已开启 `contextIsolation`、关闭 `nodeIntegration`、启用 `sandbox`）。

---

## 三、界面与操作

### 3.1 窗口操作

| 操作 | 方式 |
|---|---|
| 拖动窗口 | 按住顶部左侧的拖动条（窗口宽度 46% × 高 22px）拖动 |
| 最大化 / 还原 | 双击顶部拖动条，或悬停右上角点「最大化 / 还原」按钮 |
| 最小化 / 关闭 | 鼠标移到右上角热区（约 38×36px），浮出「最小化 / 最大化 / 关闭」按钮 |
| 全屏 | `F11` 切换全屏 |
| 刷新 | `F5` 或 `Ctrl+R` |
| 关闭窗口 | 右上角「关闭」按钮，或 `Alt+F4` |

- 窗口位置、尺寸、是否最大化会自动记忆，下次打开恢复原样；若保存的位置已不在当前屏幕范围内，会自动回到默认位置。
- 程序为单实例：已经打开时再次双击图标，会激活已有窗口而不是开第二个。
- 最小窗口尺寸为 420 × 520；默认窗口为 1280 × 840。

### 3.2 页面内容

- 页面本身即官网 <https://shortparse.dpdns.org/>：解析、下载、账号等能力全部由官网提供，会随官网更新自动同步。
- 启动页与失败兜底页的文案会跟随系统语言自动切换中英文。
- 内置了中英文 Nunito 字体与官网同款深色配色（`#0e0b0d`）。

### 3.3 状态与日志位置

| 文件 | 说明 |
|---|---|
| `%APPDATA%\ShortParse\shortparse.log` | 启动、退出、页面加载失败、渲染进程崩溃等日志 |
| `%APPDATA%\ShortParse\window-state.json` | 窗口位置、尺寸、最大化状态 |
| `%APPDATA%\ShortParse\gpu-crash.flag` | 渲染崩溃后触发的软件渲染标记（有效期 365 天） |

---

## 四、常见问题

**Q1：打开后一直停在启动页，或提示「暂时打不开 ShortParse」**
说明内嵌官网加载失败或网络不可达。按顺序检查：
- 用系统浏览器打开 <https://shortparse.dpdns.org/> 看是否能正常访问；
- 需要代理的网络环境，请确认代理已开启；
- 回到程序点 **重试**；也可以点 **在新窗口打开** 用浏览器访问。

启动页 3.5 秒后会提示网络较慢，15 秒超时才会显示失败页，属正常等待时间。

**Q2：窗口没有边框，找不到关闭按钮**
这是无边框设计的默认状态：把鼠标移到**窗口右上角**，会浮出「最小化 / 最大化 / 关闭」三个按钮；也可以直接按 `Alt+F4` 关闭。

**Q3：窗口拖不动 / 位置不能移动**
只有顶部左侧的拖动条区域（宽 46% × 高 22px）可以拖动窗口；网页内容和右上角按钮区域不可拖动。双击拖动条可最大化或还原。

**Q4：双击桌面图标没反应，或没有出现新窗口**
程序是单实例的：如果已经有一个 ShortParse 在运行（包括最小化到任务栏），会直接激活它。任务管理器里结束残留的 `ShortParse.exe` 后重试；日志在 `%APPDATA%\ShortParse\shortparse.log`。

**Q5：启动闪退、白屏或渲染崩溃**
本程序已内置 GPU 兼容兜底：检测到 GPU 异常时会自动切换软件渲染并重启一次（会写入 `gpu-crash.flag`）。如果仍然异常：
1. 查看 `%APPDATA%\ShortParse\shortparse.log` 中的报错；
2. 关闭程序，删除 `%APPDATA%\ShortParse` 目录后重新打开（会同时重置窗口状态、缓存与网页登录态）；
3. 仍无法启动时检查杀毒软件是否拦截。

**Q6：杀毒软件报毒 / SmartScreen 拦截**
没有代码签名的自编译程序常被误报。安装时点「更多信息 → 仍要运行」，或把 `ShortParse.exe` 加入信任列表。程序本身不会收集或上传本地文件，页面请求只会发往官网。

**Q7：下载的文件保存在哪？**
在页面内触发下载时会弹出系统另存为对话框，默认目录是 `下载\ShortParse`，也可以改到其他目录。若没有弹出对话框，多半是页面使用了内嵌播放 / 站内保存逻辑，请以页面提示为准。

**Q8：为什么安装包里没有 PHP、yt-dlp、本地解析服务？**
v1.5.1Beta 起解析与下载能力全部由内嵌官网提供，桌面端只保留网页加载所需资源，因此不再内置本地 PHP 运行时、yt-dlp 与数据库。旧版相关文件已归档在 `../_archive/short-videos-legacy-20261221/`，没有永久删除。

**Q9：卸载后还有残留吗？**
卸载程序会删除安装目录与桌面 / 开始菜单快捷方式；`%APPDATA%\ShortParse` 会保留（体积很小），需要清除日志、窗口状态、网页缓存和登录态时手动删除该目录即可。

**Q10：可以离线使用吗？**
不可以。页面内容来自官网，需要联网加载；启动外壳本身可以离线打开，但内嵌页会显示失败兜底页。

---

## 五、网页版：浏览器直接使用

不安装桌面版，也可以直接把 `web/` 当纯静态站点使用：

```bash
cd web
python -m http.server 8921
# 浏览器打开 http://127.0.0.1:8921/
```

也可以直接双击 `web/index.html`，或把 `web/` 整个目录上传到任意静态托管（Nginx / Cloudflare Pages / GitHub Pages / Vercel 等）。

### 深链

| 地址 | 直达页面 |
|---|---|
| `/?p=/parse` | 短视频解析 |
| `/?p=/steam` | Steam 蹲好价 |
| `/?p=/drive` | 网盘 |
| `/#/pricing` | 定价（也支持 `?p=` 写法） |

### 页面特性

- 全屏 `iframe` 内嵌官网，`#0e0b0d` 深色启动页在加载完成后自动淡出
- 3.5 秒提示网络较慢，15 秒未就绪或不可达显示失败页，可**重试**或**在新窗口打开官网**
- 移动端全屏适配（`viewport-fit=cover`），启动文案随浏览器语言切换中英文
- 零依赖、零构建、无第三方脚本

部署细节、可调参数与已知边界见 [`web/README.md`](web/README.md)。

---

## 六、目录结构

```
short-videos/
├─ desktop/
│  ├─ main.js              # Electron 主进程：无边框窗口、窗控 IPC、外链/下载/权限、崩溃兜底
│  └─ preload.js           # 预加载：只向页面暴露最小化的窗口控制接口 spDesktop
├─ web/
│  ├─ index.html           # 内嵌官网页面：启动遮罩 + iframe + 失败兜底 + 壳内窗控
│  ├─ favicon.svg
│  └─ README.md            # 网页版部署与参数说明
├─ build/icon.ico          # 应用与安装包图标
├─ installer/ShortParse.nsi # NSIS 安装脚本
├─ tools/pack.js           # 打包脚本（白名单收文件 + 裁剪 Electron 运行时）
├─ package.json
├─ package-lock.json
├─ dist/                   # 打包输出（ShortParse-win32-x64 / ShortParse-Setup-1.5.1Beta.exe）
├─ README.md               # 本文件
├─ 更新说明-v1.5.1Beta.md   # 当前版本更新说明
└─ LICENSE
```

安装后的软件目录形态：

```
<安装目录>\
├─ ShortParse.exe               主程序
├─ Uninstall.exe                卸载程序
├─ locales\（仅保留 zh-CN.pak、en-US.pak）
└─ resources\
   └─ app\                       ← 网页壳源码
      ├─ desktop\（main.js / preload.js）
      ├─ web\（index.html / favicon.svg）
      ├─ build\icon.ico
      ├─ package.json
      └─ LICENSE
```

---

## 七、开发者：运行、打包与发版

### 7.1 环境要求

- Node.js 18+ 与 npm
- NSIS 3（默认路径 `C:\Program Files (x86)\NSIS\makensis.exe`）
- 首次打包需要 Electron 33.4.11 的 win32-x64 缓存（`tools/pack.js` 会自动定位本机 `%LOCALAPPDATA%\electron\Cache`）

### 7.2 本地运行

```bash
npm install
npm start
```

### 7.3 打包

```bash
# 生成 dist\ShortParse-win32-x64\
node tools/pack.js

# 生成 dist\ShortParse-Setup-1.5.1Beta.exe
"C:\Program Files (x86)\NSIS\makensis.exe" -DROOT="<绝对路径>\short-videos" installer\ShortParse.nsi
```

打包只收进运行必需的 7 个文件（`desktop/main.js`、`desktop/preload.js`、`web/index.html`、`web/favicon.svg`、`package.json`、`build/icon.ico`、`LICENSE`），并裁剪 Electron 运行时：语言包只保留 `zh-CN.pak` / `en-US.pak`，同时移除 `resources/default_app.asar`（合计约省 39.3 MB）。

### 7.4 版本号在哪里改

| 位置 | 说明 |
|---|---|
| `package.json` 的 `version` | 主程序运行时读取（写入启动日志），同时传给打包器作为产品版本 |
| `installer/ShortParse.nsi` 的 `APP_VERSION` | 安装包文件名、品牌栏、注册表 `DisplayVersion` |
| `installer/ShortParse.nsi` 的 `VIProductVersion` / `FileVersion` | Windows 文件版本资源（`VIProductVersion` 需四段数字，如 `1.5.1.0`） |
| `package-lock.json` 顶层版本 | 依赖锁文件版本信息 |
| 本 README、`更新说明-v<版本>.md`、`web/README.md` | 文档版本与安装包名 / 大小 / SHA-256 |

### 7.5 发版检查

1. 按 7.3 打包，确认安装包大小与 SHA-256（`certutil -hashfile "ShortParse-Setup-1.5.1Beta.exe" SHA256`）。
2. 核对版本资源：`ProductVersion` / `FileVersion` 均为 `1.5.1Beta`。
3. 实际启动一次：页面正常进入内嵌官网，右上角窗控可显示并最大化 / 还原。
4. 同步安装包到工作区根目录与 `Desktop\short-videos\release\`，并同步更新说明文档。
5. 更新 `更新说明-v<版本>.md` 中的变更内容、安装包大小、SHA-256 与验证记录。

---

## 八、从旧版本迁移

- 旧版桌面版（v1.5.0 及更早，内置 PHP 与 yt-dlp）与 v1.5.1Beta 使用同一个安装目录和卸载注册表项：
  - **建议先在「设置 → 应用」中卸载旧版，再安装 `ShortParse-Setup-1.5.1Beta.exe`**，避免旧版残留的 `api/`、`runtime/`、`storage/` 等文件继续占用磁盘。
  - 直接覆盖安装也可用，但安装后建议手动检查安装目录，删除不再使用的旧文件。
- 旧版里保存的 Cookie / `cookies.txt` / 本地配置不再被使用，页面能力与账号体系由内嵌官网提供。
- 旧版 PHP 服务端、yt-dlp、旧界面与相关资源已完整归档在工作区 `_archive\short-videos-legacy-20261221\`，未永久删除。
- 安卓端旧代码保存在 `android/`，自本版本起不再作为主要交付形态。

---

## 九、免责声明

- 本项目仅用于**个人学习**和**备份自己有权访问的内容**。
- 请遵守各平台用户协议与《著作权法》，**不要**用于商业用途、二次分发他人作品或任何侵权场景。
- 解析结果来自官网及平台公开接口，版权归原作者所有。
- 使用本工具产生的一切后果由使用者自行承担。

---

## 十、附录：安装包与校验

### ⬇️ 安装包

| 文件 | 适用 | 大小 |
|---|---|---|
| **ShortParse-Setup-1.5.1Beta.exe** | Windows 10 / 11（64 位） | 74,346,838 B（约 70.9 MB） |

安装包同时保存在：

- `short-videos\dist\ShortParse-Setup-1.5.1Beta.exe`
- 工作区根目录 `ShortParse-Setup-1.5.1Beta.exe`
- `Desktop\short-videos\release\ShortParse-Setup-1.5.1Beta.exe`
- 历史安装包（v1.5.0、v1.6.0 等）在 `_archive\old-installers-20261221\`

### 文件校验（可选，确认没被篡改）

| 文件 | SHA-256 |
|---|---|
| `ShortParse-Setup-1.5.1Beta.exe` | `accf3fbb38e52f03544a44c5cf8307ec9bc74a6a4f7bd2a96f0eff9761589709` |

Windows 命令行：

```bat
certutil -hashfile "ShortParse-Setup-1.5.1Beta.exe" SHA256
```

输出应该和上表中的那一长串**完全一致**。

### 版本信息

| | 版本 | 说明 |
|---|---|---|
| 桌面版 | **v1.5.1Beta**（2026-12-22） | 极简无边框桌面壳：启动直接内嵌官网，无浏览器边框 / 地址栏 / 工具栏 / 标签栏；移除 PHP 后端与 yt-dlp，安装包约 70.9 MB |
| 桌面版 | v1.5.0（2026-12-20） | 界面对齐官网、内嵌官网账号登录、强制登录门禁；内置 PHP + yt-dlp（旧版，已归档） |
| 桌面版 | v1.4.1（2026-12-19） | 新增画质选择与中英文界面（旧版，已归档） |

### 相关文档

- [更新说明-v1.5.1Beta.md](更新说明-v1.5.1Beta.md)
- [网页版说明 web/README.md](web/README.md)
