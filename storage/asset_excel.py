"""Local XLSX bridge. The PHP controller supplies the destination and field labels."""
import datetime
import json
import re
import sys
from io import BytesIO
from zipfile import ZipFile, BadZipFile
from openpyxl import Workbook, load_workbook
from openpyxl.styles import Font, PatternFill
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.datavalidation import DataValidation

config = json.load(sys.stdin.buffer)
title = config["title"]
fields = config["fields"]


def template():
    book = Workbook()
    sheet = book.active
    sheet.title = title
    sheet.freeze_panes = "B2"
    sheet.append(list(fields.values()))
    sheet.row_dimensions[1].height = 26
    for n, key in enumerate(fields, 1):
        column = get_column_letter(n)
        cell = sheet.cell(1, n)
        cell.font = Font(name="Calibri", bold=True, color="FFFFFF")
        cell.fill = PatternFill("solid", fgColor="174D87")
        sheet.column_dimensions[column].width = max(22, len(cell.value) + 6)
        sheet.column_dimensions[column].number_format = "@"
        if config["page"] != "enterprise" and key in ("condition", "state", "charger"):
            choices = {"condition":"Baik,Rusak Ringan,Rusak Berat",
                       "state":"Siap Digunakan,Perlu Perbaikan", "charger":"Ada,Tidak Ada"}
            dv = DataValidation(type="list", formula1='"'+choices[key]+'"', allow_blank=True)
            sheet.add_data_validation(dv)
            dv.add(f"{column}2:{column}2001")
    buf = BytesIO()
    book.save(buf)
    sys.stdout.buffer.write(buf.getvalue())


def export_book():
    book = Workbook()
    sheet = book.active
    sheet.title = title
    columns = config["columns"]
    if not columns:
        raise ValueError("Kolom ekspor aset belum tersedia.")
    headers = [column["label"] for column in columns]
    sheet.append(headers)
    for row_number, row in enumerate(config.get("rows", []), 2):
        # Treat inventory values as literal text, including codes and serials.
        for n, column in enumerate(columns, 1):
            cell = sheet.cell(row_number, n)
            cell.value = str(row.get(column["key"], ""))
            cell.data_type = "s"
    sheet.freeze_panes = "A2"
    sheet.auto_filter.ref = sheet.dimensions
    sheet.row_dimensions[1].height = 26
    for n, header in enumerate(headers, 1):
        cell = sheet.cell(1, n)
        cell.font = Font(name="Calibri", bold=True, color="FFFFFF")
        cell.fill = PatternFill("solid", fgColor="174D87")
        sheet.column_dimensions[get_column_letter(n)].width = min(42, max(16, len(str(header)) + 4))
    buf = BytesIO()
    book.save(buf)
    sys.stdout.buffer.write(buf.getvalue())


def norm(value):
    return re.sub(r"[^a-z0-9]", "", str(value).lower())


def read_rows(path):
    with ZipFile(path) as archive:
        files = archive.infolist()
        if len(files) > 500 or sum(f.file_size for f in files) > 24*1024*1024:
            raise ValueError("Isi Excel terlalu besar. Pisahkan file atau hapus gambar.")
        for f in files:
            if f.filename.lower().endswith((".xml", ".rels")):
                xml = archive.read(f)
                if b"<!DOCTYPE" in xml or b"\x00" in xml:
                    raise ValueError("Format XML Excel tidak didukung.")
    names = {norm(label):key for key,label in fields.items()}
    names.update({"pemilik":"owner","namapemilik":"owner","namapemiliklaptop":"owner",
                  "serialnumber":"serial","nomorseriserialnumber":"serial","nomorseri":"serial"})
    if config["page"] != "enterprise":
        names.update({"namainventaris":"name","sncharger":"chargerId","namalaptop":"name",
                      "noinventaris":"name","kodeaset":"code"})
    with open(path, "rb") as handle:
        book = load_workbook(handle, read_only=True, keep_links=False)
        sheets = [s for s in book.worksheets if norm(s.title)==norm(title)]
        if not sheets and len(book.worksheets)!=1:
            raise ValueError(f'Sheet "{title}" tidak ditemukan.')
        sheet = sheets[0] if sheets else book.worksheets[0]
        if not sheets and norm(sheet.title) in map(norm,config["pages"]):
            raise ValueError(f'Gunakan halaman yang sesuai dengan sheet "{sheet.title}".')
        sheet.reset_dimensions()
        mapping = {}
        rows = []
        total = 0
        for number, cells in enumerate(sheet.iter_rows(max_col=64),1):
            if number > 2050:
                raise ValueError("Terlalu banyak baris. Maksimal 2.000 aset per impor.")
            if not mapping:
                headers = [norm(cell.value or "") for cell in cells]
                # In the original EIT Pakai sheet No. Inventaris is the code.
                if "namainventaris" in headers:
                    names["noinventaris"] = "code"
                candidate = {i:names[h] for i,h in enumerate(headers) if h in names}
                if "name" in candidate.values() and ("code" in candidate.values() or
                        (config["page"]=="enterprise" and "serial" in candidate.values())):
                    if len(set(candidate.values())) != len(candidate):
                        raise ValueError(f"Baris {number}: judul kolom ganda.")
                    mapping = candidate
                elif number >= 15:
                    break
                continue
            values = {}
            for col,key in mapping.items():
                cell = cells[col]
                v = cell.value
                if v is None:
                    continue
                if cell.data_type in ("f","e"):
                    raise ValueError(f"Sel {cell.coordinate}: ganti rumus atau error dengan nilai.")
                if isinstance(v, datetime.date):
                    v = v.strftime("%Y-%m-%d")
                elif isinstance(v, (int,float)):
                    if isinstance(v,float) and v.is_integer():
                        v = int(v)
                    if re.fullmatch("0{2,50}",cell.number_format):
                        v = str(v).zfill(len(cell.number_format))
                values[key] = str(v).strip()
            if not any(values.values()):
                continue
            total += sum(len(v) for v in values.values())
            if total > 1500000 or len(rows)>=2000:
                raise ValueError("Isi terlalu besar. Pisahkan menjadi beberapa file.")
            rows.append([number,values])
        book.close()
    if not mapping:
        raise ValueError("Judul kolom tidak dikenali. Gunakan template sesuai halaman.")
    if not rows:
        raise ValueError("Tidak ada data aset di bawah judul kolom.")
    return rows


if len(sys.argv)==1:
    if config.get("operation") == "export":
        export_book()
    else:
        template()
else:
    try:
        print(json.dumps({"rows":read_rows(sys.argv[1])}))
    except ValueError as exc:
        print(json.dumps({"error":str(exc)[:220]}))
    except (BadZipFile, KeyError, OSError):
        print(json.dumps({"error":"File tidak dapat dibaca. Gunakan .xlsx tanpa kata sandi."}))
