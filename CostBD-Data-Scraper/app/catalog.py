import re,json,hashlib
from decimal import Decimal, InvalidOperation
from urllib.parse import urlsplit
from app.db import connect
from app.policy import check_url

def norm(s):
    return " ".join(re.findall(r"\w+",str(s or "").casefold(),flags=re.UNICODE))
def normalize(raw):
    d={k:str(raw.get(k) or "").strip() for k in ("name","brand","model","gtin","category","store","url","image_url","availability","external_id")}
    if not d["name"] or not d["store"] or not d["url"]:
        raise ValueError("name, store and URL are required")
    check_url(d["url"])
    if d["image_url"]: check_url(d["image_url"])
    d["external_id"]=d["external_id"] or d["url"]
    limits={"external_id":1000,"name":500,"brand":255,"model":255,"category":255,"store":255,"url":2048,"image_url":2048,"availability":100}
    if any(len(d[k])>v for k,v in limits.items()): raise ValueError("Field exceeds receiver length limit")
    try:
        p=Decimal(str(raw.get("price","")).replace(",","").replace("৳","").strip())
        if not p.is_finite() or p<0 or p>Decimal("999999999"): raise ValueError("Invalid price")
        d["price"]=str(p.quantize(Decimal("0.0001")))
    except InvalidOperation as e:
        raise ValueError("Invalid price") from e
    d["currency"]=str(raw.get("currency") or "BDT").upper()
    if not re.fullmatch(r"[A-Z]{3}",d["currency"]): raise ValueError("Invalid currency")
    variant=raw.get("variant") or {}
    if isinstance(variant,str):
        variant=json.loads(variant) if variant.startswith("{") else {"label":variant}
    if not isinstance(variant,dict): raise ValueError("variant must be an object")
    d["variant"]=json.dumps({norm(k):norm(v) for k,v in variant.items() if norm(k) and norm(v)},sort_keys=True,ensure_ascii=False)
    specs=raw.get("specifications") or {}
    if isinstance(specs,str): specs=json.loads(specs)
    if not isinstance(specs,dict): raise ValueError("specifications must be an object")
    d["specifications"]=json.dumps(specs,ensure_ascii=False,sort_keys=True)
    d["gtin"]=re.sub(r"\D","",d["gtin"])
    if d["gtin"]:
        g=d["gtin"]
        if len(g) not in (8,12,13,14) or (sum(int(x)*(3 if i%2==0 else 1) for i,x in enumerate(reversed(g[:-1])))+int(g[-1]))%10:
            raise ValueError("Invalid GTIN checksum")
        d["gtin"]=g.zfill(14)
    return d

def key(d,source_id):
    if d["gtin"]: base=["gtin",d["gtin"],d["variant"]]
    elif d["brand"] and d["model"]: base=["model",norm(d["brand"]),norm(d["model"]),d["variant"]]
    else: base=["source",source_id,d["external_id"]]
    return hashlib.sha256(json.dumps(base,ensure_ascii=False).encode()).hexdigest()

def ingest(source_id,raw,selected=None,force_new=False):
    try: d=normalize(raw)
    except (ValueError,TypeError,AttributeError) as e:
        return review(source_id,raw,str(e))
    with connect() as c:
        c.execute("BEGIN IMMEDIATE")
        old=c.execute("SELECT * FROM offers WHERE source_id=? AND external_id=?",(source_id,d["external_id"])).fetchone()
        identity=key(d,source_id)
        observed_identity=identity
        if force_new: identity=hashlib.sha256(f"manual:{source_id}:{d['external_id']}".encode()).hexdigest()
        product=c.execute("SELECT * FROM products WHERE identity=?",(identity,)).fetchone()
        # Uncertain records must not auto-merge by product title alone.
        if selected is not None:
            product=c.execute("SELECT * FROM products WHERE id=?",(selected,)).fetchone()
            if not product: raise ValueError("Selected product not found")
        elif old and not force_new:
            current=c.execute("SELECT * FROM products WHERE id=?",(old["product_id"],)).fetchone()
            if old["observed_identity"]!=observed_identity:
                return _review(c,source_id,raw,"Identity changed; confirm target product")
            product=current
        elif not force_new and not d["gtin"] and not (d["brand"] and d["model"] and d["variant"]!="{}"):
            return _review(c,source_id,raw,"Missing GTIN or explicit brand/model/variant; select a product or create one")
        if not product:
            pid=c.execute("INSERT INTO products(identity,name,brand,model,gtin,variant,category,specifications) VALUES(?,?,?,?,?,?,?,?)",
                (identity,*[d[k] for k in ("name","brand","model","gtin","variant","category","specifications")])).lastrowid
        else:
            pid=product["id"]
            if d["specifications"]!="{}":
                c.execute("UPDATE products SET specifications=? WHERE id=?",(d["specifications"],pid))
        c.execute("""INSERT INTO offers(product_id,source_id,external_id,observed_identity,store,url,price,currency,availability,image_url)
        VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(source_id,external_id) DO UPDATE SET product_id=excluded.product_id,
        observed_identity=excluded.observed_identity,store=excluded.store,url=excluded.url,price=excluded.price,currency=excluded.currency,
        availability=excluded.availability,image_url=excluded.image_url,updated_at=CURRENT_TIMESTAMP""",
        (pid,source_id,d["external_id"],observed_identity,*[d[k] for k in ("store","url","price","currency","availability","image_url")]))
        offer=c.execute("SELECT id FROM offers WHERE source_id=? AND external_id=?",(source_id,d["external_id"])).fetchone()
        if not old or old["price"]!=d["price"] or old["currency"]!=d["currency"]:
            c.execute("INSERT INTO price_history(offer_id,price,currency) VALUES(?,?,?)",(offer["id"],d["price"],d["currency"]))
        c.execute("UPDATE reviews SET state='resolved' WHERE source_id=? AND external_id=?",(source_id,d["external_id"]))
        return "imported"
def _review(c,source_id,raw,reason):
    ext=str(raw.get("external_id") or raw.get("url") or hashlib.sha256(json.dumps(raw,sort_keys=True).encode()).hexdigest())
    c.execute("""INSERT INTO reviews(source_id,external_id,raw,reason) VALUES(?,?,?,?)
    ON CONFLICT(source_id,external_id) DO UPDATE SET raw=excluded.raw,reason=excluded.reason,state='pending'""",
    (source_id,ext,json.dumps(raw,ensure_ascii=False),reason))
    return "review"
def review(source_id,raw,reason):
    with connect() as c: return _review(c,source_id,raw,reason)
