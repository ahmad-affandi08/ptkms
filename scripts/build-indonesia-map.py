#!/usr/bin/env python3
"""
Membuat resources/data/indonesia-provinces.json (peta SVG ringan) dari GeoJSON provinsi Indonesia
(github.com/superpikar/indonesia-geojson, berkas indonesia-province.json, 15 MB).

    python3 scripts/build-indonesia-map.py /path/ke/indonesia-province.json

Bentuk diproyeksikan Mercator lalu disederhanakan (Douglas-Peucker). Data sumber lama (BAKOSURTANAL) belum punya
Kepulauan Riau, Kalimantan Utara, Sulawesi Barat dan provinsi Papua baru; provinsi tanpa bentuk tetap tampil di daftar.
"""
import json, math, sys

# nama di GeoJSON -> kode provinsi BPS saat ini
CODES = {
    'DI. ACEH': '11', 'SUMATERA UTARA': '12', 'SUMATERA BARAT': '13', 'RIAU': '14', 'JAMBI': '15', 'SUMATERA SELATAN': '16',
    'BENGKULU': '17', 'LAMPUNG': '18', 'BANGKA BELITUNG': '19', 'DKI JAKARTA': '31', 'JAWA BARAT': '32', 'JAWA TENGAH': '33',
    'DAERAH ISTIMEWA YOGYAKARTA': '34', 'JAWA TIMUR': '35', 'PROBANTEN': '36', 'BALI': '51', 'NUSATENGGARA BARAT': '52',
    'NUSA TENGGARA TIMUR': '53', 'KALIMANTAN BARAT': '61', 'KALIMANTAN TENGAH': '62', 'KALIMANTAN SELATAN': '63',
    'KALIMANTAN TIMUR': '64', 'SULAWESI UTARA': '71', 'SULAWESI TENGAH': '72', 'SULAWESI SELATAN': '73',
    'SULAWESI TENGGARA': '74', 'GORONTALO': '75', 'MALUKU': '81', 'MALUKU UTARA': '82',
    'IRIAN JAYA TIMUR': '91', 'IRIAN JAYA BARAT': '92', 'IRIAN JAYA TENGAH': '94',
}
WIDTH = 1000.0
TOLERANCE = 0.55        # piksel (pada lebar 1000)
MIN_AREA = 6.0          # buang pulau yang lebih kecil dari ini (piksel persegi)

def merc(lon, lat):
    return (math.radians(lon), math.log(math.tan(math.pi / 4 + math.radians(lat) / 2)))

def dp(points, tol):
    if len(points) < 3:
        return points
    keep = [False] * len(points)
    keep[0] = keep[-1] = True
    stack = [(0, len(points) - 1)]
    while stack:
        a, b = stack.pop()
        (ax, ay), (bx, by) = points[a], points[b]
        dx, dy = bx - ax, by - ay
        norm = math.hypot(dx, dy) or 1e-12
        far, idx = 0.0, -1
        for i in range(a + 1, b):
            px, py = points[i]
            d = abs(dy * (px - ax) - dx * (py - ay)) / norm
            if d > far:
                far, idx = d, i
        if far > tol and idx != -1:
            keep[idx] = True
            stack += [(a, idx), (idx, b)]
    return [p for p, k in zip(points, keep) if k]

def simplify_ring(ring, tol):
    # Cincin tertutup (titik awal = akhir) membuat jarak ke garis awal-akhir selalu nol; pecah di titik terjauh dulu.
    if ring[0] == ring[-1]:
        ring = ring[:-1]
    far = max(range(len(ring)), key=lambda i: (ring[i][0] - ring[0][0]) ** 2 + (ring[i][1] - ring[0][1]) ** 2)
    first, second = ring[:far + 1], ring[far:] + [ring[0]]
    return dp(first, tol)[:-1] + dp(second, tol)[:-1]

def area(ring):
    return abs(sum(ring[i][0] * ring[(i + 1) % len(ring)][1] - ring[(i + 1) % len(ring)][0] * ring[i][1] for i in range(len(ring)))) / 2

def main(src):
    features = json.load(open(src))['features']
    rings_by = []
    allx, ally = [], []
    for f in features:
        g = f['geometry']
        polys = g['coordinates'] if g['type'] == 'MultiPolygon' else [g['coordinates']]
        rings = [[merc(lon, lat) for lon, lat in poly[0]] for poly in polys]
        rings_by.append((f['properties']['Propinsi'].strip(), rings))
        for r in rings:
            allx += [p[0] for p in r]; ally += [p[1] for p in r]
    minx, maxx, miny, maxy = min(allx), max(allx), min(ally), max(ally)
    scale = WIDTH / (maxx - minx)
    height = (maxy - miny) * scale
    out = []
    for name, rings in rings_by:
        if name not in CODES:
            print('dilewati (tidak dikenal):', name); continue
        parts = []
        for r in rings:
            pts = [((x - minx) * scale, (maxy - y) * scale) for x, y in r]
            if area(pts) < MIN_AREA:
                continue
            pts = simplify_ring(pts, TOLERANCE)
            if len(pts) < 3:
                continue
            parts.append('M' + 'L'.join(f'{x:.1f} {y:.1f}' for x, y in pts) + 'Z')
        out.append({'code': CODES[name], 'path': ''.join(parts)})
    out.sort(key=lambda p: p['code'])
    json.dump({'width': WIDTH, 'height': round(height, 1), 'provinces': out}, open('resources/data/indonesia-provinces.json', 'w'), separators=(',', ':'))
    print(f'{len(out)} provinsi, tinggi {height:.0f}')

main(sys.argv[1])
