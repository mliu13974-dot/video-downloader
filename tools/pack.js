/**
 * 打包脚本：node tools/pack.js
 * 用 API 形式传入 ignore，避免 CLI 参数被误解析。
 */
const path = require('path');
const fs = require('fs');
const pkMod = require('@electron/packager');
const packager = pkMod.packager || pkMod.default || pkMod;

const ROOT = path.resolve(__dirname, '..');

/** 自动定位本机 electron 缓存目录，避免在脚本里写死某台机器的路径 */
function findElectronZipDir() {
  if (process.env.ELECTRON_ZIP_DIR) return process.env.ELECTRON_ZIP_DIR;
  const base = path.join(process.env.LOCALAPPDATA || '', 'electron', 'Cache');
  try {
    for (const d of fs.readdirSync(base)) {
      const p = path.join(base, d);
      const files = fs.readdirSync(p);
      if (files.some((f) => /^electron-v33\.4\.11-win32-x64\.zip$/.test(f))) return p;
    }
  } catch (_) { /* 找不到就让 packager 自行下载 */ }
  return undefined;
}

const ignore = [
  /^\/_trash/,
  /^\/\.git/,
  /^\/dist/,
  /^\/logs/,
  /^\/storage/,
  /^\/data/,
  /^\/tools/,
  /^\/build/,
  /^\/node_modules/,
  /^\/img/,           // 项目文档配图（含作者收款码），安装包不需要
  /^\/README/i,       // 面向开发者的说明，不进安装包
  /^\/installer/,     // 安装包构建脚本，不进应用
  /^\/desktop\/make-icon\.js$/,
  /^\/package-lock\.json$/
];

(async () => {
  const out = path.join(ROOT, 'dist');
  const target = path.join(out, 'ShortParse-win32-x64');
  if (fs.existsSync(target)) {
    const trash = path.join(ROOT, '_trash', 'ShortParse-' + Date.now());
    fs.mkdirSync(path.join(ROOT, '_trash'), { recursive: true });
    fs.renameSync(target, trash);
    console.log('moved previous build to', trash);
  }

  const paths = await packager({
    dir: ROOT,
    name: 'ShortParse',
    platform: 'win32',
    arch: 'x64',
    out: out,
    overwrite: true,
    asar: false,
    icon: path.join(ROOT, 'build', 'icon.ico'),
    appVersion: '1.0.0',
    appCopyright: 'ShortParse',
    prune: false,
    electronVersion: '33.4.11',
    electronZipDir: findElectronZipDir(),
    ignore,
    quiet: false
  });
  console.log('done:', paths.join(', '));
})().catch((e) => {
  console.error('PACK FAILED:', e);
  process.exit(1);
});
