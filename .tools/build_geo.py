# Builds app/geo/ipv4.bin and ipv6.bin from the DB-IP country lite CSVs (npm @ip-location-db/dbip-country).
# Record = range start (4 bytes v4 / first 8 bytes v6, big-endian) + 2-byte country; "--" marks gaps.
import csv, sys, struct, ipaddress
src, out = sys.argv[1], sys.argv[2]

def build(path, width, dest):
    rows = []
    with open(path) as f:
        for a, b, cc in csv.reader(f):
            rows.append((int(a), int(b), cc))
    rows.sort()
    recs, nxt = [], 0
    for a, b, cc in rows:
        if b < nxt:
            continue  # wholly inside a range already written (happens after /64 truncation)
        if a > nxt:
            recs.append((nxt, '--'))
        a = max(a, nxt)
        if not recs or recs[-1][1] != cc:
            recs.append((a, cc))
        nxt = b + 1
    recs.append((nxt, '--')) if nxt < (1 << (width * 8)) else None
    with open(dest, 'wb') as f:
        for start, cc in recs:
            f.write(start.to_bytes(width, 'big') + cc.encode('ascii')[:2].ljust(2, b'-'))
    print(dest, len(recs), 'records')

build(f'{src}/dbip-country-ipv4-num.csv', 4, f'{out}/ipv4.bin')
# v6: keep only the /64 prefix of each range; finer ranges are merged into their /64.
tmp = f'{out}/.v6tmp.csv'
with open(f'{src}/dbip-country-ipv6-num.csv') as f, open(tmp, 'w') as g:
    for a, b, cc in csv.reader(f):
        g.write(f'{int(a) >> 64},{int(b) >> 64},{cc}\n')
build(tmp, 8, f'{out}/ipv6.bin')
import os; os.remove(tmp)
