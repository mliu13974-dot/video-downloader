# -*- coding: utf-8 -*-
"""生成 Windows 快捷方式(.lnk)，免 COM 依赖。
用法: python tools/make_lnk.py <目标exe> <输出lnk> [图标文件]
"""
import struct
import sys

CLSID = bytes([0x01, 0x14, 0x02, 0x00, 0x00, 0x00, 0x00, 0x00,
               0xC0, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x46])


def build_lnk(target, icon=None, workdir=None, desc=None):
    target_b = target.encode('mbcs') + b'\0'
    suffix = b'\0'

    volume_id = struct.pack('<III', 17, 3, 0) + struct.pack('<I', 0x10) + b'\0'

    header_size = 0x1C
    vol_off = header_size
    base_off = vol_off + len(volume_id)
    suffix_off = base_off + len(target_b)
    link_info_size = suffix_off + len(suffix)

    link_info = struct.pack('<IIIIIII', link_info_size, header_size, 0x1,
                            vol_off, base_off, 0, suffix_off)
    link_info += volume_id + target_b + suffix

    flags = 0x00000002  # HasLinkInfo

    string_data = b''
    extra = b''

    def add_str(s, flag):
        nonlocal string_data, flags
        raw = s.encode('utf-16-le') + b'\0\0'
        count = len(raw) // 2
        string_data += struct.pack('<H', count) + raw
        flags |= flag

    order = []
    if desc:
        order.append((desc, 0x00000004))          # HasName
    if workdir:
        order.append((workdir, 0x00000010))       # HasWorkingDir
    if icon:
        order.append((icon, 0x00000040))          # HasIconLocation

    for s, flag in order:
        add_str(s, flag)
    if string_data:
        flags |= 0x00000080  # IsUnicode

    header = struct.pack('<I', 0x4C) + CLSID
    header += struct.pack('<I', flags)
    header += struct.pack('<I', 0x20)                 # FileAttributes
    header += b'\0' * 24                              # Creation/Access/Write time
    header += struct.pack('<I', 0)                    # FileSize
    header += struct.pack('<i', 0)                    # IconIndex
    header += struct.pack('<I', 1)                    # ShowCommand normal
    header += struct.pack('<H', 0)                    # HotKey
    header += b'\0' * 10                              # reserved

    extra += struct.pack('<I', 0)  # terminal block

    return header + link_info + string_data + extra


def main():
    target = sys.argv[1]
    out = sys.argv[2]
    icon = sys.argv[3] if len(sys.argv) > 3 else target
    workdir = target.rsplit('\\', 1)[0]
    data = build_lnk(target, icon=icon, workdir=workdir, desc='ShortParse 短视频解析')
    open(out, 'wb').write(data)
    print('written %s (%d bytes)' % (out, len(data)))


if __name__ == '__main__':
    main()
