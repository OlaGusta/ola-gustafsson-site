#!/usr/bin/env python3
"""Gör om bildversionerna (web, hero, thumbs, xl) från originalen med Lanczos och lätt skärpning.

Samma värden som api/upload-image.php. Körs lokalt med ImageMagick (magick).

  python3 scripts/images/regenerate-variants.py <mapp-med-original> <utmapp>

Originalen ligger platt i <mapp-med-original> (som images/ på servern). Resultatet
skrivs i <utmapp>/images/web och <utmapp>/images/thumbs, redo att laddas upp.
För JPG/PNG skapas även .webp-sidofiler (servern skickar dem till webbläsare som kan WebP).
"""
import os, subprocess, sys

SHARPEN = '0x0.6+0.6+0.02'
VARIANTS = [  # (mapp, suffix, max kant, kvalitet)
    ('web', '', 1800, 76),
    ('web', '-hero', 1280, 68),
    ('thumbs', '', 900, 64),
]
XL = ('web', '-xl', 2880, 70)  # bara när originalet är större än 2 200 px


def size_of(path):
    out = subprocess.run(['magick', 'identify', '-format', '%w %h', path + '[0]'], capture_output=True, text=True, check=True).stdout
    w, h = out.split()
    return int(w), int(h)


def render(src, dst, edge, quality):
    os.makedirs(os.path.dirname(dst), exist_ok=True)
    w, h = size_of(src)
    cmd = ['magick', src + '[0]', '-auto-orient', '-colorspace', 'sRGB']
    if max(w, h) > edge:
        cmd += ['-filter', 'Lanczos', '-resize', f'{edge}x{edge}>', '-unsharp', SHARPEN]
    cmd += ['-strip', '-quality', str(quality)]
    if dst.endswith('.webp'):
        cmd += ['-define', 'webp:method=6']
    cmd += [dst]
    subprocess.run(cmd, check=True)


def main():
    src_dir, out_dir = sys.argv[1], sys.argv[2]
    for name in sorted(os.listdir(src_dir)):
        base, ext = os.path.splitext(name)
        if ext.lower() not in ('.jpg', '.jpeg', '.png', '.webp'):
            continue
        src = os.path.join(src_dir, name)
        variants = list(VARIANTS)
        if max(size_of(src)) > 2200:
            variants.append(XL)
        for folder, suffix, edge, quality in variants:
            dst = os.path.join(out_dir, 'images', folder, f'{base}{suffix}{ext}')
            render(src, dst, edge, quality if ext.lower() == '.webp' else quality + 6)
            if ext.lower() != '.webp':
                render(src, dst + '.webp', edge, quality)
        print(name, 'xl' if XL in variants else '')


if __name__ == '__main__':
    main()
