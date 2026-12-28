"""Extract one master product and its retailer offers from authorized HTML.
This module is pure extraction: it never downloads a URL or imports data.
"""
import hashlib,json
from urllib.parse import urljoin
from app.catalog import norm

def entities(value):
    if isinstance(value,list):
        for item in value: yield from entities(item)
    elif isinstance(value,dict):
        yield value
        if "@graph" in value: yield from entities(value["@graph"])

def types(obj):
    t=obj.get("@type",[])
    return t if isinstance(t,list) else [t]

def product_node(response):
    for raw in response.css('script[type="application/ld+json"]::text').getall():
        try: parsed=json.loads(raw)
        except (ValueError,TypeError): continue
        for node in entities(parsed):
            if any(str(t).rsplit("/",1)[-1]=="Product" for t in types(node)):
                return node
    raise ValueError("Detail page does not contain a JSON-LD Product")

def scalar(v):
    if isinstance(v,dict): return str(v.get("name") or v.get("url") or v.get("@id") or "")
    if isinstance(v,list): return scalar(v[0]) if v else ""
    return str(v if v is not None else "")

def availability(v):
    clean=scalar(v).rsplit("/",1)[-1].strip()
    return {"instock":"in_stock","outofstock":"out_of_stock","soldout":"out_of_stock","preorder":"preorder","backorder":"backorder","limitedavailability":"limited","unknown":"unknown","in stock":"in_stock","out of stock":"out_of_stock"}.get(clean.casefold(),"unknown")

def css_fields(node,selectors):
    return {key:" ".join(node.css(selector).getall()).strip() for key,selector in selectors.items()}

def flatten_offers(value, currency=""):
    for obj in (value if isinstance(value,list) else [value]):
        if not isinstance(obj,dict): continue
        if obj.get("offers"):
            yield from flatten_offers(obj["offers"],obj.get("priceCurrency") or currency)
        elif "Offer" in types(obj) and obj.get("price") is not None:
            yield {"store":scalar(obj.get("seller")),"price":obj["price"],
                   "currency":obj.get("priceCurrency") or currency,
                   "url":scalar(obj.get("url")),"availability":availability(obj.get("availability"))}

def extract(response,config):
    p=product_node(response)
    canonical=urljoin(response.url,scalar(p.get("url")) or response.url)
    sku=scalar(p.get("sku"))
    specs={}
    for item in p.get("additionalProperty") or []:
        if isinstance(item,dict) and item.get("name") and item.get("value") is not None:
            specs[str(item["name"])]=scalar(item["value"])+(" "+scalar(item["unitText"]) if item.get("unitText") else "")
    master={"name":scalar(p.get("name")),"brand":scalar(p.get("brand")),
            "model":scalar(p.get("model") or p.get("mpn")),
            "gtin":scalar(p.get("gtin") or p.get("gtin14") or p.get("gtin13") or p.get("gtin12") or p.get("gtin8")),
            "category":scalar(p.get("category")),"image_url":scalar(p.get("image")),
            "variant":{"sku":sku} if sku else {}, "specifications":specs}
    # Only the configured visible offer table is used when provided, not the
    # aggregated price. This also avoids conflicting JSON-LD stock metadata.
    if config.get("offer_selector"):
        offers=[css_fields(node,config.get("offer_fields",{})) for node in response.css(config["offer_selector"])]
    else:
        offers=list(flatten_offers(p.get("offers")))
    result=[]
    for offer in offers:
        record={**master,**offer}
        record["availability"]=availability(record.get("availability")) if record.get("availability") not in ("in_stock","out_of_stock","preorder","backorder","limited") else record["availability"]
        # Do not create a retailer offer out of the comparison page URL.
        if record.get("url"): record["url"]=urljoin(response.url,record["url"])
        record["external_id"]=hashlib.sha256(json.dumps([canonical,norm(record.get("store")),record.get("url")],ensure_ascii=False).encode()).hexdigest()
        result.append(record)
    if not result: raise ValueError("No individual retailer offers found on detail page")
    return result
