"""A standalone MySQL 8 / MariaDB-compatible catalog snapshot exporter.
No network connection, credentials, database creation or destructive SQL.
Import each snapshot into an empty staging database.
"""
import json
from decimal import Decimal
from pathlib import Path
from app.db import connect

# Fixed identifiers. Foreign keys are created and populated in dependency order.
SCHEMA = [
("scraper_sources", """
 id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 created_at DATETIME NOT NULL
"""),
("scraper_brands", """
 id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(255) NOT NULL
"""),
("scraper_categories", """
 id BIGINT UNSIGNED PRIMARY KEY,
 parent_id BIGINT UNSIGNED NULL,
 name VARCHAR(255) NOT NULL,
 full_path VARCHAR(1024) NOT NULL,
 FOREIGN KEY (parent_id) REFERENCES scraper_categories(id)
"""),
("scraper_stores", """
 id BIGINT UNSIGNED PRIMARY KEY,
 name VARCHAR(255) NOT NULL
"""),
("scraper_products", """
 id BIGINT UNSIGNED PRIMARY KEY,
 identity CHAR(64) NOT NULL UNIQUE,
 brand_id BIGINT UNSIGNED NULL,
 category_id BIGINT UNSIGNED NULL,
 name VARCHAR(500) NOT NULL,
 model VARCHAR(255) NOT NULL,
 gtin VARCHAR(14) NOT NULL,
 FOREIGN KEY (brand_id) REFERENCES scraper_brands(id),
 FOREIGN KEY (category_id) REFERENCES scraper_categories(id)
"""),
("scraper_product_variants", """
 id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 attributes JSON NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id),
 UNIQUE KEY variant_product (id,product_id)
"""),
("scraper_variant_attributes", """
 id BIGINT UNSIGNED PRIMARY KEY,
 variant_id BIGINT UNSIGNED NOT NULL,
 attribute_key TEXT NOT NULL,
 attribute_value LONGTEXT NOT NULL,
 FOREIGN KEY (variant_id) REFERENCES scraper_product_variants(id)
"""),
("scraper_product_specifications", """
 id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 spec_name TEXT NOT NULL,
 spec_value LONGTEXT NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id)
"""),
("scraper_offers", """
 id BIGINT UNSIGNED PRIMARY KEY,
 product_id BIGINT UNSIGNED NOT NULL,
 variant_id BIGINT UNSIGNED NULL,
 source_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 external_id VARCHAR(1000) NOT NULL,
 retailer_url TEXT NOT NULL,
 image_url TEXT NOT NULL,
 price DECIMAL(14,4) NOT NULL,
 currency CHAR(3) NOT NULL,
 availability VARCHAR(100) NOT NULL,
 updated_at DATETIME NOT NULL,
 FOREIGN KEY (product_id) REFERENCES scraper_products(id),
 FOREIGN KEY (variant_id,product_id) REFERENCES scraper_product_variants(id,product_id),
 FOREIGN KEY (source_id) REFERENCES scraper_sources(id),
 FOREIGN KEY (store_id) REFERENCES scraper_stores(id),
 INDEX product_store (product_id,store_id),
 INDEX source_id_idx (source_id)
"""),
("scraper_price_history", """
 id BIGINT UNSIGNED PRIMARY KEY,
 offer_id BIGINT UNSIGNED NOT NULL,
 price DECIMAL(14,4) NOT NULL,
 currency CHAR(3) NOT NULL,
 observed_at DATETIME NOT NULL,
 FOREIGN KEY (offer_id) REFERENCES scraper_offers(id),
 INDEX offer_time (offer_id,observed_at)
"""),
]
COLUMNS = {
    "scraper_sources": ("id","name","created_at"),
    "scraper_brands": ("id","name"),
    "scraper_categories": ("id","parent_id","name","full_path"),
    "scraper_stores": ("id","name"),
    "scraper_products": ("id","identity","brand_id","category_id","name","model","gtin"),
    "scraper_product_variants": ("id","product_id","attributes"),
    "scraper_variant_attributes": ("id","variant_id","attribute_key","attribute_value"),
    "scraper_product_specifications": ("id","product_id","spec_name","spec_value"),
    "scraper_offers": ("id","product_id","variant_id","source_id","store_id","external_id","retailer_url","image_url","price","currency","availability","updated_at"),
    "scraper_price_history": ("id","offer_id","price","currency","observed_at"),
}

def clean_name(s):
    return " ".join(str(s or "").split())

def identity(s):
    return clean_name(s).casefold()

def dimension(values):
    """Stable within one snapshot, deduplicating case/whitespace only."""
    names={}
    for v in sorted((clean_name(x) for x in values), key=lambda v:(v.casefold(),v)):
        if v: names.setdefault(identity(v),v)
    lookup={k:i for i,k in enumerate(names,1)}
    return lookup, [(lookup[k],v) for k,v in names.items()]

def category_path(raw):
    return tuple(clean_name(p) for p in str(raw or "").split(">") if clean_name(p))

def categories(values):
    paths={}
    for raw in sorted(values,key=lambda s:(str(s).casefold(),str(s))):
        parts=category_path(raw)
        for length in range(1,len(parts)+1):
            p=parts[:length]
            paths.setdefault(tuple(identity(i) for i in p),p)
    ids={}
    rows=[]
    for key,p in sorted(paths.items(),key=lambda x:(len(x[0]),x[0])):
        cat_id=len(ids)+1
        ids[key]=cat_id
        rows.append((cat_id,ids.get(key[:-1]),p[-1]," > ".join(p)))
    return ids,rows

def text_value(value):
    if isinstance(value,str):return value
    return json.dumps(value,ensure_ascii=False,sort_keys=True)

def object_value(value):
    data=json.loads(value or "{}")
    if not isinstance(data,dict):
        raise ValueError("Malformed catalog object; cannot export safely")
    return data

def table_rows(c,source_id=None):
    """Yield tables in foreign-key order from a single SQLite read snapshot."""
    params=() if source_id is None else (source_id,)
    product_where="" if source_id is None else " WHERE EXISTS (SELECT 1 FROM offers o WHERE o.product_id=products.id AND o.source_id=?)"
    offer_where="" if source_id is None else " WHERE source_id=?"
    source_where="" if source_id is None else " WHERE id=?"
    history_where=" WHERE offer_id IS NOT NULL" if source_id is None else " WHERE offer_id IN (SELECT id FROM offers WHERE source_id=?)"
    products=[dict(r) for r in c.execute("SELECT * FROM products"+product_where+" ORDER BY id",params)]
    brands,brand_rows=dimension(p["brand"] for p in products)
    category_ids,category_rows=categories([p["category"] for p in products])
    stores,store_rows=dimension(r[0] for r in c.execute("SELECT DISTINCT store FROM offers"+offer_where,params))
    variants={}
    for p in products:
        v=object_value(p["variant"])
        if v: variants[p["id"]]=v

    yield "scraper_sources", (tuple(r) for r in c.execute("SELECT id,name,created_at FROM sources"+source_where+" ORDER BY id",params))
    yield "scraper_brands",brand_rows
    yield "scraper_categories",category_rows
    yield "scraper_stores",store_rows
    yield "scraper_products",((p["id"],p["identity"],brands.get(identity(p["brand"])),
        category_ids.get(tuple(identity(n) for n in category_path(p["category"]))),
        p["name"],p["model"],p["gtin"]) for p in products)
    yield "scraper_product_variants",((pid,pid,json.dumps(v,ensure_ascii=False,sort_keys=True)) for pid,v in variants.items())
    yield "scraper_variant_attributes",((i,*r) for i,r in enumerate(
        ((pid,k,text_value(v)) for pid,attrs in variants.items() for k,v in sorted(attrs.items())),1))
    yield "scraper_product_specifications",((i,*r) for i,r in enumerate(
        ((p["id"],str(k),text_value(v)) for p in products for k,v in sorted(object_value(p["specifications"]).items())),1))
    yield "scraper_offers",((r["id"],r["product_id"],r["product_id"] if r["product_id"] in variants else None,
        r["source_id"],stores[identity(r["store"])],r["external_id"],r["url"],r["image_url"],Decimal(r["price"]),
        r["currency"],r["availability"],r["updated_at"]) for r in c.execute("SELECT * FROM offers"+offer_where+" ORDER BY id",params))
    yield "scraper_price_history",((r["id"],r["offer_id"],Decimal(r["price"]),r["currency"],r["observed_at"])
        for r in c.execute("SELECT * FROM price_history"+history_where+" ORDER BY id",params))

def literal(value):
    """Render readable UTF-8 strings using the SQL mode set by write_snapshot."""
    if value is None:return "NULL"
    if isinstance(value,int):return str(value)
    if isinstance(value,Decimal):
        if not value.is_finite() or value<0 or value>Decimal("999999999"):
            raise ValueError("Invalid stored price")
        return format(value,"f")
    if not isinstance(value,str):raise TypeError(f"Unsupported export value: {type(value).__name__}")
    escaped=value.translate({
        ord("\\"): r"\\",
        ord("'"): "''",
        0: r"\0",
        8: r"\b",
        9: r"\t",
        10: r"\n",
        13: r"\r",
        26: r"\Z",
    })
    return "'"+escaped+"'"

def inserts(table, rows, batch_size=100):
    columns=", ".join("`"+name+"`" for name in COLUMNS[table])
    buffer=[]
    for row in rows:
        if len(row)!=len(COLUMNS[table]):raise ValueError("Column count mismatch")
        # Large text payloads are limited to about 512 KiB per statement
        # except where a single row itself exceeds that threshold.
        item="("+", ".join(literal(v) for v in row)+")"
        buffer.append(item)
        if len(buffer)>=batch_size or sum(len(r) for r in buffer)>512*1024:
            yield f"INSERT INTO `{table}` ({columns}) VALUES\n"+",\n".join(buffer)+";\n"
            buffer=[]
    if buffer: yield f"INSERT INTO `{table}` ({columns}) VALUES\n"+",\n".join(buffer)+";\n"

def write_snapshot(path,source_id=None):
    """Write an atomic view of the local catalog; no review data, secrets or logs."""
    with connect() as c, Path(path).open("w",encoding="utf-8") as f:
        c.execute("BEGIN")
        f.write("-- CostBD scraper catalog snapshot\n-- Import into an EMPTY staging database. Do not use --force.\n-- Contains no DROP, TRUNCATE, database selection or server credentials.\nSET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET @costbd_saved_sql_mode = @@SESSION.sql_mode;\nSET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';\n\n")
        for table,fields in SCHEMA:
            f.write(f"CREATE TABLE `{table}` ({fields.strip()}) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n")
        f.write("START TRANSACTION;\n")
        for table,rows in table_rows(c,source_id):
            for statement in inserts(table,rows):
                f.write(statement)
        f.write("COMMIT;\nSET SESSION sql_mode = @costbd_saved_sql_mode;\n")

if __name__=="__main__":
    import argparse
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("path",help="New output SQL file")
    p.add_argument("--source-id",type=int,help="Export only the selected source ID")
    a=p.parse_args()
    if Path(a.path).exists():p.error("Output file already exists; choose a fresh path")
    if a.source_id is not None:
        with connect() as c:
            if not c.execute("SELECT 1 FROM sources WHERE id=?",(a.source_id,)).fetchone():p.error("Source not found")
    write_snapshot(a.path,a.source_id)
