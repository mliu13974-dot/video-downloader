/**
 * 通过 DevTools 协议截图并检查页面：node tools/shot.js
 */
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');

async function main() {
  const list = await (await fetch('http://127.0.0.1:9222/json')).json();
  const page = list.find((t) => t.type === 'page');
  if (!page) throw new Error('no page target');

  const ws = new WebSocket(page.webSocketDebuggerUrl);
  let id = 0;
  const pending = new Map();

  const send = (method, params) => new Promise((resolve, reject) => {
    const mid = ++id;
    pending.set(mid, { resolve, reject });
    ws.send(JSON.stringify({ id: mid, method, params: params || {} }));
  });

  ws.addEventListener('message', (ev) => {
    const msg = JSON.parse(ev.data);
    if (msg.id && pending.has(msg.id)) {
      const p = pending.get(msg.id);
      pending.delete(msg.id);
      if (msg.error) p.reject(new Error(JSON.stringify(msg.error)));
      else p.resolve(msg.result);
    }
  });

  await new Promise((res, rej) => {
    ws.addEventListener('open', res, { once: true });
    ws.addEventListener('error', rej, { once: true });
  });

  await send('Page.enable');
  await send('Runtime.enable');

  const info = await send('Runtime.evaluate', {
    expression: `JSON.stringify({
      title: document.title,
      h1: (document.querySelector('h1')||{}).textContent,
      hasInput: !!document.getElementById('videoUrl'),
      hasFeed: !!document.getElementById('feedScroll'),
      hasCard: !!document.getElementById('douyinCard'),
      cards: document.querySelectorAll('.card').length,
      bodyH: document.body.scrollHeight,
      winH: window.innerHeight,
      navLinks: !!document.getElementById('navLinks'),
      err: window.__err || null
    })`,
    returnByValue: true
  });
  console.log('PAGE:', info.result.value);

  const shot = await send('Page.captureScreenshot', { format: 'png' });
  const out = path.join(ROOT, 'logs', 'ui.png');
  fs.writeFileSync(out, Buffer.from(shot.data, 'base64'));
  console.log('screenshot:', out);

  ws.close();
}

main().catch((e) => { console.error('ERR', e.message); process.exit(1); });
