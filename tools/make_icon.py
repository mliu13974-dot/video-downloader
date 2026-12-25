# -*- coding: utf-8 -*-
"""从 build/icon-src.png 生成 build/icon.ico 与 build/icon.png（纯标准库，无 GPU 依赖）"""
import os
import struct
import zlib

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC = os.path.join(ROOT, 'build', 'icon-src.png')
OUT_DIR = os.path.join(ROOT, 'build')
BG = (0x0f, 0x11, 0x15)
PAD_RATIO = 0.94


def read_png(path):
    data = open(path, 'rb').read()
    assert data[:8] == b'\x89PNG\r\n\x1a\n', 'not png'
    pos = 8
    w = h = depth = ctype = interlace = None
    idat = b''
    while pos < len(data):
        (ln,) = struct.unpack('>I', data[pos:pos + 4])
        typ = data[pos + 4:pos + 8]
        chunk = data[pos + 8:pos + 8 + ln]
        pos += 12 + ln
        if typ == b'IHDR':
            w, h, depth, ctype, comp, filt, interlace = struct.unpack('>IIBBBBB', chunk)
        elif typ == b'IDAT':
            idat += chunk
        elif typ == b'IEND':
            break
    assert depth == 8, 'only 8-bit png supported'
    assert interlace == 0, 'interlaced png not supported'
    channels = {0: 1, 2: 3, 3: 1, 4: 2, 6: 4}[ctype]
    raw = zlib.decompress(idat)
    stride = w * channels
    out = bytearray(w * h * 4)
    prev = bytearray(stride)
    pos = 0
    for y in range(h):
        ft = raw[pos]
        pos += 1
        line = bytearray(raw[pos:pos + stride])
        pos += stride
        if ft == 1:
            for i in range(channels, stride):
                line[i] = (line[i] + line[i - channels]) & 0xFF
        elif ft == 2:
            for i in range(stride):
                line[i] = (line[i] + prev[i]) & 0xFF
        elif ft == 3:
            for i in range(stride):
                a = line[i - channels] if i >= channels else 0
                line[i] = (line[i] + ((a + prev[i]) >> 1)) & 0xFF
        elif ft == 4:
            for i in range(stride):
                a = line[i - channels] if i >= channels else 0
                b = prev[i]
                c = prev[i - channels] if i >= channels else 0
                p = a + b - c
                pa, pb, pc = abs(p - a), abs(p - b), abs(p - c)
                pr = a if (pa <= pb and pa <= pc) else (b if pb <= pc else c)
                line[i] = (line[i] + pr) & 0xFF
        prev = line
        for x in range(w):
            o = (y * w + x) * 4
            src_i = x * channels
            if ctype == 6:
                out[o] = line[src_i]
                out[o + 1] = line[src_i + 1]
                out[o + 2] = line[src_i + 2]
                out[o + 3] = line[src_i + 3]
            elif ctype == 2:
                out[o] = line[src_i]
                out[o + 1] = line[src_i + 1]
                out[o + 2] = line[src_i + 2]
                out[o + 3] = 255
            elif ctype == 0:
                v = line[src_i]
                out[o] = out[o + 1] = out[o + 2] = v
                out[o + 3] = 255
            else:
                raise AssertionError('unsupported color type %d' % ctype)
    return w, h, out


def sample_bilinear(px, w, h, x, y):
    if x < 0 or y < 0 or x > w - 1 or y > h - 1:
        return None
    x0 = int(x)
    y0 = int(y)
    x1 = min(x0 + 1, w - 1)
    y1 = min(y0 + 1, h - 1)
    fx = x - x0
    fy = y - y0
    res = [0.0, 0.0, 0.0, 0.0]
    for (xx, yy, wt) in ((x0, y0, (1 - fx) * (1 - fy)), (x1, y0, fx * (1 - fy)),
                         (x0, y1, (1 - fx) * fy), (x1, y1, fx * fy)):
        o = (yy * w + xx) * 4
        for k in range(4):
            res[k] += px[o + k] * wt
    return res


def sample_box(px, w, h, x0, y0, x1, y1):
    """区域平均，越界部分视为背景"""
    res = [0.0, 0.0, 0.0, 0.0]
    total = 0.0
    ix0 = max(0, int(x0))
    iy0 = max(0, int(y0))
    ix1 = min(w, int(x1 + 0.9999))
    iy1 = min(h, int(y1 + 0.9999))
    if ix1 <= ix0 or iy1 <= iy0:
        return None
    for yy in range(iy0, iy1):
        o = yy * w
        for xx in range(ix0, ix1):
            p = (o + xx) * 4
            wt = 1.0
            for k in range(4):
                res[k] += px[p + k] * wt
            total += wt
    if total <= 0:
        return None
    return [res[k] / total for k in range(4)]


def render(px, w, h, size):
    """源图等比居中放到 size×size 画布，背景 BG，返回 RGBA bytes"""
    scale = min(size / w, size / h) * PAD_RATIO
    dw, dh = w * scale, h * scale
    ox, oy = (size - dw) / 2.0, (size - dh) / 2.0
    out = bytearray(size * size * 4)
    down = scale < 1.0
    for ty in range(size):
        for tx in range(size):
            cx = tx + 0.5
            cy = ty + 0.5
            sx = (cx - ox) / scale
            sy = (cy - oy) / scale
            if down:
                x0 = (cx - ox - 0.5) / scale
                x1 = (cx - ox + 0.5) / scale
                y0 = (cy - oy - 0.5) / scale
                y1 = (cy - oy + 0.5) / scale
                s = sample_box(px, w, h, x0, y0, x1, y1)
            else:
                s = sample_bilinear(px, w, h, sx - 0.5, sy - 0.5) if (0 <= sx - 0.5 <= w - 1 and 0 <= sy - 0.5 <= h - 1) else None
            o = (ty * size + tx) * 4
            if s is None:
                out[o] = BG[0]
                out[o + 1] = BG[1]
                out[o + 2] = BG[2]
                out[o + 3] = 255
            else:
                a = max(0.0, min(1.0, s[3] / 255.0))
                for k in range(3):
                    out[o + k] = int(round(s[k] * a + BG[k] * (1 - a)))
                out[o + 3] = 255
    return bytes(out)


def write_png(path, size, rgba):
    raw = bytearray()
    for y in range(size):
        raw.append(0)
        raw += rgba[y * size * 4:(y + 1) * size * 4]

    def chunk(typ, data):
        return (struct.pack('>I', len(data)) + typ + data
                + struct.pack('>I', zlib.crc32(typ + data) & 0xFFFFFFFF))

    png = b'\x89PNG\r\n\x1a\n'
    png += chunk(b'IHDR', struct.pack('>IIBBBBB', size, size, 8, 6, 0, 0, 0))
    png += chunk(b'IDAT', zlib.compress(bytes(raw), 9))
    png += chunk(b'IEND', b'')
    open(path, 'wb').write(png)
    return png


def main():
    w, h, px = read_png(SRC)
    print('source %dx%d' % (w, h))
    sizes = [16, 24, 32, 48, 64, 128, 256]
    entries = []
    blobs = []
    for s in sizes:
        rgba = render(px, w, h, s)
        blob = write_png(os.path.join(OUT_DIR, '_ico_%d.png' % s), s, rgba)
        blobs.append((s, blob))

    count = len(blobs)
    header = struct.pack('<HHH', 0, 1, count)
    table = b''
    offset = 6 + count * 16
    body = b''
    for s, blob in blobs:
        table += struct.pack('<BBBBHHII', 0 if s >= 256 else s, 0 if s >= 256 else s,
                             0, 0, 1, 32, len(blob), offset)
        offset += len(blob)
        body += blob
    ico = header + table + body
    open(os.path.join(OUT_DIR, 'icon.ico'), 'wb').write(ico)

    # 256 主图
    rgba256 = render(px, w, h, 256)
    write_png(os.path.join(OUT_DIR, 'icon.png'), 256, rgba256)
    for s, _ in blobs:
        try:
            os.remove(os.path.join(OUT_DIR, '_ico_%d.png' % s))
        except OSError:
            pass
    print('icon.ico %d bytes, icon.png written' % len(ico))


if __name__ == '__main__':
    main()
