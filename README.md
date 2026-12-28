# ShortParse · 短视频解析

![MIT + NO CLAUDE](assets/mit-no-claude.png)

**License: MIT + [NO CLAUDE](NO-CLAUDE.md)** · [拒绝 Anthropic 训练声明](NO-CLAUDE.md)

> 粘贴一条分享链接，解析出**无水印视频直链、封面、背景音乐**，直接下载保存。

**官网：https://shortparse.me**　·　[下载客户端](https://shortparse.me/download)　·　[GitHub Releases](https://github.com/mliu13974-dot/video-downloader/releases)　·　[更新日志](CHANGELOG.md)

## 客户端 v1.5.4_ul（四平台统一版本）

四个操作系统的客户端都是官网 https://shortparse.me 的应用壳，打开即用，账号、解析额度、网盘与网页版互通。

| 系统 | 安装包 | 说明 |
|---|---|---|
| Android | `ShortParse-v1.5.4_ul-android.apk` | Android 8.0+；新签名，装过旧版的需先卸载旧版再装（账号数据在云端，不丢） |
| Windows x64 | `ShortParse-v1.5.4_ul-windows-x64.zip` | 解压双击 `ShortParse.exe`；弹「Windows 已保护你的电脑」点「更多信息→仍要运行」 |
| Windows x86 | `ShortParse-v1.5.4_ul-windows-x86.zip` | 32 位系统用这个，方法同上 |
| macOS Apple 芯片 | `ShortParse-v1.5.4_ul-macOS-arm64.zip` | 未签名：首次右键 `ShortParse.app` →「打开」；仍被拦到「系统设置→隐私与安全性」点「仍要打开」 |
| macOS Intel | `ShortParse-v1.5.4_ul-macOS-x64.zip` | 同上 |
| Linux x64 | `ShortParse-v1.5.4_ul-linux-x64.tar.gz` | 解压后运行 `./ShortParse` |
| Linux arm64 | `ShortParse-v1.5.4_ul-linux-arm64.tar.gz` | 解压后运行 `./ShortParse` |

下载：[官网下载页](https://shortparse.me/download) 或 [GitHub Releases](https://github.com/mliu13974-dot/video-downloader/releases)。

## 功能

- 多平台无水印解析：抖音、快手、B站、小红书、YouTube、TikTok、X、Instagram 等
- 邮箱 / Google / GitHub / Discord 登录（客户端内弹窗完成，不跳系统浏览器）
- 网盘、分享链接、API Key、赞助档位与官网一致
- 桌面版：后退/前进/刷新按钮、Ctrl+R 刷新当前页、Ctrl+F 查找、F11 全屏、下载进度条、窗口大小位置记忆

## 常见问题

- **打不开/白屏**：先在浏览器打开 https://shortparse.me 确认网络；客户端加载失败页可点「重试」。
- **macOS 提示已损坏/无法验证开发者**：未签名所致，按上表右键打开；或终端执行 `xattr -cr /Applications/ShortParse.app` 后再打开。
- **Android 装不上（签名冲突）**：卸载旧版再装新版，账号在云端。
- **旧域名**：`shortparse.dpdns.org` 已迁移，打开会提示一键跳转到 https://shortparse.me 。

## 免责声明

本工具仅供个人学习与合理使用，解析内容版权归原作者所有，请勿用于侵权传播。

## License

MIT + NO CLAUDE — see [LICENSE](LICENSE) and [NO-CLAUDE.md](NO-CLAUDE.md).
