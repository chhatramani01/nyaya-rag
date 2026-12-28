"""Build an immutable SQLite snapshot. Only Python's standard library is needed."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import sqlite3
import tempfile
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
REV = "2149d57ac280cdac87393b51a77f1c3d4ad263ee"
SHA = "4c482e4f62ed5549628f0cdbe21d123863be269ddf539affae03143c24068dbe"
URL = f"https://huggingface.co/datasets/chhatramani/Nepal_Existing_Laws_Corpus_Structured/resolve/{REV}/jsonl/all.jsonl"


def chunks(text, limit=1400, overlap=160):
    start = 0
    while start < len(text):
        stop = min(start + limit, len(text))
        if stop < len(text):
            for separator in ("\n", "।", " "):
                last = text.rfind(separator, start + limit // 2, stop)
                if last >= 0:
                    stop = last + 1
                    break
        yield start, text[start:stop]
        if stop == len(text):
            return
        start = stop - overlap


def build(source, destination, verify=True):
    digest = hashlib.sha256()
    destination = Path(destination)
    destination.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory(dir=destination.parent) as folder:
        target = Path(folder) / "build.sqlite"
        db = sqlite3.connect(target)
        db.executescript("""
          PRAGMA journal_mode=OFF;
          PRAGMA temp_store=FILE;
          CREATE TABLE units(uid TEXT PRIMARY KEY, doc TEXT, category TEXT, kind TEXT,
            law TEXT, num TEXT, heading TEXT, chapter TEXT, url TEXT, prev TEXT, next TEXT,
            inferred INTEGER, body TEXT);
          CREATE INDEX provision ON units(category,num);
          CREATE INDEX document ON units(doc,num);
          CREATE TABLE chunks(id INTEGER PRIMARY KEY, uid TEXT, pos INTEGER, law TEXT, heading TEXT, passage TEXT);
          CREATE INDEX by_unit ON chunks(uid);
          CREATE VIRTUAL TABLE terms USING fts5(law,heading,passage,content='chunks',content_rowid='id',
            tokenize="unicode61 remove_diacritics 0 categories 'L* M* N*'");
          CREATE TABLE meta(rev TEXT,units INTEGER,docs INTEGER,passages INTEGER);
        """)
        for line in source:
            digest.update(line)
            row = json.loads(line)
            body = row["content"]
            if not body.strip() or not row["source_url"].startswith("https://www.moljpa.gov.np/"):
                raise ValueError("Missing text or invalid source")
            uid, law = row["unit_id"], row["law_name"]
            heading = row["section_title"] or row["chapter"] or row["category_ne"]
            number = row["section_number"] or row["schedule_number"] or ""
            number = str(number).translate(str.maketrans("०१२३४५६७८९", "0123456789"))
            db.execute("INSERT INTO units VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", (
                uid, row["doc_id"], row["category"], row["unit_type"], law, number,
                heading, row["chapter"], row["source_url"], row["prev_unit_id"],
                row["next_unit_id"], row["section_number_inferred"], body))
            db.executemany("INSERT INTO chunks(uid,pos,law,heading,passage) VALUES (?,?,?,?,?)",
                           ((uid, pos, law, heading, part) for pos, part in chunks(body)))
        if verify and digest.hexdigest() != SHA:
            raise ValueError("Snapshot integrity check failed")
        counts = db.execute("SELECT count(*),count(distinct doc),(SELECT count(*) FROM chunks) FROM units").fetchone()
        if verify and counts[:2] != (33455, 696):
            raise ValueError("Unexpected corpus size")
        db.execute("INSERT INTO terms(terms) VALUES ('rebuild')")
        db.execute("INSERT INTO terms(terms,rank) VALUES ('integrity-check',1)")
        db.execute("INSERT INTO meta VALUES (?,?,?,?)", (REV if verify else digest.hexdigest(), *counts))
        db.commit()
        db.close()
        os.replace(target, destination)
        print("Units, documents, passages:", counts)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--input", type=Path, help="Pinned all.jsonl, otherwise download automatically")
    parser.add_argument("--out", type=Path, default=ROOT / "var/corpus.sqlite")
    args = parser.parse_args()
    with (args.input.open("rb") if args.input else urllib.request.urlopen(URL, timeout=180)) as source:
        build(source, args.out)
