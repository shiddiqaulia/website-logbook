"""Extract dated activities from PDF logbooks."""
import datetime
import json
import re
import sys
from pypdf import PdfReader


def extract(path):
    reader = PdfReader(path)
    if reader.is_encrypted or len(reader.pages)>100:
        raise ValueError('Gunakan PDF tanpa kata sandi, maksimal 100 halaman.')
    text = '\n'.join(page.extract_text() or '' for page in reader.pages)
    text = re.sub(r'(?m)^.*PT ANGKASA PURA AVIASI.*$|^Date Activity Details Lampiran\s*$|^\d{2}\s*$', '', text)
    year = re.search(r'\b20\d{2}\b',text)
    if not year:
        raise ValueError('Tahun laporan tidak ditemukan.')
    months = 'January February March April May June July August September October November December'.split()
    names = '|'.join(months)
    dates = re.compile(r'(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s*(?:(\d{1,2})\s+('+names+r')|('+names+r')\s+(\d{1,2})),?\s*(20\d{2})?',re.I)
    english = re.compile(r'\b(?:Inspecting|Troubleshooting|Developing|Preparation and|Preparing|Activating|Attending|Monitoring the|Configuring|Performing|Processing|Conducting|Managing|Installing|Testing|Organized|Updating|Connecting|Receiving|Following up|Revising|Resetting|Coordinating|Coordination with|Continue|Completed|Performed|Implementing|Fixing|Creating|Configuration of|An internet|The IT team|Internet connectivity)\b')
    matches = list(dates.finditer(text))
    rows, seen = [], set()
    for i, match in enumerate(matches):
        month = next(j+1 for j,name in enumerate(months) if name.lower()==(match[2] or match[3]).lower())
        date = datetime.date(int(match[5] or year[0]),month,int(match[1] or match[4])).isoformat()
        block = text[match.end():matches[i+1].start() if i+1<len(matches) else len(text)]
        for entry in re.split(r'(?m)^\s*\d{1,2}[.)](?!\d)\s*',block):
            entry = entry.strip()
            if not entry or not re.search(r'[A-Za-z]{3}',entry):
                continue
            split = english.search(entry)
            source = re.sub(r'\s+',' ',entry[:split.start()] if split else entry).strip()
            target = re.sub(r'\s+',' ',entry[split.start():] if split else '').strip()
            if not source:
                raise ValueError('Teks kegiatan perlu diperiksa pada tanggal '+date)
            key = (date,source)
            if key in seen:
                continue
            seen.add(key)
            rows.append({'date':date,'title':source[:150],'details':source,'english':target})
    if not rows or len(rows)>2000:
        raise ValueError('Gunakan PDF logbook berbasis teks dengan tanggal dan maksimal 2.000 kegiatan.')
    return rows


try:
    print(json.dumps({'activities':extract(sys.argv[1])}))
except Exception as exc:
    print(json.dumps({'error':str(exc) if isinstance(exc,ValueError) else 'PDF gagal dibaca.'}))
