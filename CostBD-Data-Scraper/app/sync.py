import os,json
import httpx
from app.db import rows

EXPORT_SQL="""SELECT p.id AS product_id,p.name,p.brand,p.model,p.gtin,p.variant,p.category,p.specifications,
 o.id AS offer_id,o.source_id,o.external_id,o.store,o.url,o.price,o.currency,o.availability,o.image_url,o.updated_at
 FROM offers o JOIN products p ON p.id=o.product_id"""
def records(after=0,limit=100):
    data=rows(EXPORT_SQL+" WHERE o.id>? ORDER BY o.id LIMIT ?",(after,limit))
    for d in data:
        d["variant"]=json.loads(d["variant"])
        d["specifications"]=json.loads(d["specifications"])
    return data
def sync():
    url=os.getenv("LARAVEL_URL","").strip()
    token=os.getenv("LARAVEL_TOKEN","").strip()
    if not url.startswith("https://") or not token: raise ValueError("Set HTTPS LARAVEL_URL and LARAVEL_TOKEN")
    count=0; after=0
    with httpx.Client(timeout=30,follow_redirects=False) as client:
        while batch:=records(after):
            resp=client.post(url,json={"records":batch},headers={"Authorization":"Bearer "+token,"Accept":"application/json"})
            resp.raise_for_status()
            if resp.json().get("accepted")!=len(batch): raise RuntimeError("Receiver did not acknowledge entire batch")
            count+=len(batch);after=batch[-1]["offer_id"]
    return {"accepted":count}
