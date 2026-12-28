import os, sqlite3
from contextlib import contextmanager
from pathlib import Path

DB = os.getenv("DATABASE_PATH", "data/scraper.sqlite3")
SCHEMA = """
CREATE TABLE IF NOT EXISTS sources (
 id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, config TEXT NOT NULL,
 enabled INTEGER NOT NULL DEFAULT 0, interval_minutes INTEGER NOT NULL DEFAULT 0,
 next_run INTEGER NOT NULL DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS jobs (
 id INTEGER PRIMARY KEY, source_id INTEGER REFERENCES sources(id),
 kind TEXT NOT NULL, state TEXT DEFAULT 'queued', created_at TEXT DEFAULT CURRENT_TIMESTAMP,
 started_at TEXT, finished_at TEXT, result TEXT DEFAULT '', heartbeat INTEGER DEFAULT 0
);
CREATE UNIQUE INDEX IF NOT EXISTS one_active_job ON jobs(COALESCE(source_id,0),kind)
 WHERE state IN ('queued','running');
CREATE TABLE IF NOT EXISTS products (
 id INTEGER PRIMARY KEY, identity TEXT UNIQUE NOT NULL, name TEXT NOT NULL,
 brand TEXT NOT NULL, model TEXT NOT NULL, gtin TEXT NOT NULL, variant TEXT NOT NULL, category TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS offers (
 id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id),
 source_id INTEGER NOT NULL REFERENCES sources(id), external_id TEXT NOT NULL,
 observed_identity TEXT NOT NULL, store TEXT NOT NULL, url TEXT NOT NULL, price TEXT NOT NULL, currency TEXT NOT NULL,
 availability TEXT NOT NULL, image_url TEXT NOT NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(source_id,external_id)
);
CREATE TABLE IF NOT EXISTS price_history (
 id INTEGER PRIMARY KEY, offer_id INTEGER REFERENCES offers(id), price TEXT NOT NULL,
 currency TEXT NOT NULL, observed_at TEXT DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS reviews (
 id INTEGER PRIMARY KEY, source_id INTEGER NOT NULL REFERENCES sources(id),
 external_id TEXT NOT NULL, raw TEXT NOT NULL, reason TEXT NOT NULL, state TEXT DEFAULT 'pending',
 UNIQUE(source_id,external_id)
);
CREATE INDEX IF NOT EXISTS products_brand_model ON products(brand,model);
CREATE INDEX IF NOT EXISTS offers_product ON offers(product_id);
"""
@contextmanager
def connect():
    Path(DB).parent.mkdir(parents=True, exist_ok=True)
    c=sqlite3.connect(DB, timeout=30)
    c.row_factory=sqlite3.Row
    c.execute("PRAGMA foreign_keys=ON")
    c.execute("PRAGMA busy_timeout=30000")
    try:
        yield c
        c.commit()
    except Exception:
        c.rollback()
        raise
    finally:
        c.close()
def init():
    with connect() as c:
        c.execute("PRAGMA journal_mode=WAL")
        c.executescript(SCHEMA)
        c.execute("BEGIN IMMEDIATE")
        if "specifications" not in {r["name"] for r in c.execute("PRAGMA table_info(products)")}:
            c.execute("ALTER TABLE products ADD COLUMN specifications TEXT NOT NULL DEFAULT '{}'")
def rows(sql, args=()):
    with connect() as c:
        return [dict(r) for r in c.execute(sql,args)]
