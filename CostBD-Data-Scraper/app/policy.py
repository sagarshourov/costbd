import ipaddress, socket
from urllib.parse import urlsplit

def check_url(url, domains=None, resolve=False):
    p=urlsplit(url)
    if p.scheme not in ("http","https") or not p.hostname or p.username or p.password or p.port not in (None,80,443):
        raise ValueError("Only public HTTP(S) URLs without credentials are allowed")
    host=p.hostname.lower().rstrip(".")
    if domains is not None and host not in domains:
        raise ValueError("Host is outside the authorized source allowlist")
    if host=="localhost" or "." not in host:
        raise ValueError("Local addresses are not allowed")
    try:
        ips=[ipaddress.ip_address(host)]
    except ValueError:
        ips=[ipaddress.ip_address(x[4][0]) for x in socket.getaddrinfo(host,None)] if resolve else []
    if any(not ip.is_global for ip in ips):
        raise ValueError("Non-public addresses are not allowed")
    return url

def validate_config(config):
    if config.get("kind") not in ("html","json","csv","local"):
        raise ValueError("kind must be html, json, csv or local")
    if config.get("permission_confirmed") is not True or any(not isinstance(config.get(k),str) or not config[k].strip() for k in ("permission_reference","terms_reference")):
        raise ValueError("Document permission and terms review before enabling")
    if config["kind"]=="local":
        return
    domains=config.get("domains",[])
    if not domains or not isinstance(domains,list) or any(not isinstance(d,str) or d!=d.lower() for d in domains):
        raise ValueError("Enter exact lowercase allowed domains")
    urls=config.get("start_urls",[])
    if not isinstance(urls,list) or not urls or len(urls)>100:
        raise ValueError("Enter 1–100 seed URLs")
    for url in urls:
        check_url(url,domains)
    if config["kind"]=="html":
        if config.get("extraction_mode")=="deep":
            if config.get("start_page","listing") not in ("listing","detail"):
                raise ValueError("start_page must be listing or detail")
            if config.get("start_page","listing")=="listing" and not config.get("product_links"):
                raise ValueError("Deep listing mode requires product_links")
            if config.get("offer_selector") and not all(k in config.get("offer_fields",{}) for k in ("store","price","url")):
                raise ValueError("Offer mapping requires store, price and url")
        elif not config.get("product_selector"):
            raise ValueError("HTML sources require product_selector")
    if not 1 <= int(config.get("max_pages",100)) <= 10000:
        raise ValueError("max_pages must be 1–10000")
    if not 2 <= float(config.get("delay",3)) <= 120:
        raise ValueError("delay must be 2–120 seconds")
