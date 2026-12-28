"""One subprocess per crawl. No proxy rotation, login bypass or CAPTCHA handling."""
import csv,io,json,os,sys
from urllib.parse import urljoin
import scrapy
from scrapy.crawler import CrawlerProcess
from scrapy.exceptions import IgnoreRequest, CloseSpider
from scrapy.downloadermiddlewares.robotstxt import RobotsTxtMiddleware
from app.db import rows
from app.policy import validate_config,check_url
from app.catalog import ingest
from app.deep import extract

class StrictRobotsMiddleware(RobotsTxtMiddleware):
    def process_request_2(self,rp,request):
        if rp is None:
            raise IgnoreRequest("robots.txt unavailable; crawl paused")
        agent=self._robotstxt_useragent or self._default_useragent
        delay=rp.crawl_delay(agent)
        if delay is not None and delay>float(self.crawler.settings.get("DOWNLOAD_DELAY")):
            raise IgnoreRequest(f"robots.txt requires crawl-delay {delay}s; increase source delay")
        return super().process_request_2(rp,request)
    async def _parse_robots(self,response,netloc,request):
        if response.status not in (200,404,410):
            response=response.replace(body=b"User-agent: *\nDisallow: /\n")
        return await super()._parse_robots(response,netloc,request)

class AuthorizationMiddleware:
    def process_request(self,request,spider):
        try: check_url(request.url,spider.config["domains"],resolve=True)
        except (ValueError,OSError) as e: raise IgnoreRequest(str(e))

class AuthorizedSpider(scrapy.Spider):
    name="authorized"
    def __init__(self,source_id,config,**kw):
        super().__init__(**kw)
        self.source_id=source_id
        self.config=config
        self.start_urls=config["start_urls"]
        self.allowed_domains=config["domains"]
        self.counts={"imported":0,"review":0,"skipped":0,"errors":0,"blocked":0}
    async def start(self):
        for url in self.start_urls:
            yield scrapy.Request(url,callback=self.parse_detail if self.config.get("extraction_mode")=="deep" and self.config.get("start_page")=="detail" else self.parse,errback=self.failed)
    def failed(self,failure):
        response=getattr(failure.value,"response",None)
        status=getattr(response,"status",None)
        request=getattr(failure,"request",None)
        url=getattr(response,"url",None) or getattr(request,"url","")
        if status in (404,410):
            self.counts["skipped"]+=1
            self.logger.warning("Skipped missing page (HTTP %s): %s",status,url)
            return
        if status in (401,403,429) or failure.check(IgnoreRequest):
            self.counts["blocked"]+=1
            self.logger.warning("Restricted page (HTTP %s): %s — %s",status,url,failure.getErrorMessage())
            if status==429:
                # Stop this run rather than repeatedly requesting a rate-limited site.
                raise CloseSpider("rate_limited")
            return
        self.counts["errors"]+=1
        self.logger.warning("Request failed after retry policy: %s — %s",url,failure.getErrorMessage())
    def save_record(self,raw,response):
        try:
            self.save(raw,response)
        except (ValueError,TypeError,AttributeError) as e:
            self.counts["skipped"]+=1
            self.logger.warning("Skipped invalid record at %s: %s",response.url,e)
    def save(self,raw,response):
        raw=dict(raw)
        if raw.get("url"): raw["url"]=urljoin(response.url,str(raw["url"]))
        if raw.get("image_url"): raw["image_url"]=urljoin(response.url,str(raw["image_url"]))
        for k,v in self.config.get("defaults",{}).items():
            if not raw.get(k): raw[k]=v
        self.counts[ingest(self.source_id,raw)]+=1
    def parse(self,response):
        cfg=self.config
        kind=cfg["kind"]
        if kind=="html":
            if cfg.get("extraction_mode")=="deep":
                links=set()
                for selector in cfg.get("product_links",[]):
                    for link in response.css(selector).getall():
                        links.add(response.urljoin(link))
                self.logger.info("Listing %s: %s distinct product links",response.url,len(links))
                for link in sorted(links):
                    yield response.follow(link,callback=self.parse_detail,errback=self.failed,priority=10)
                for selector in cfg.get("pagination_links",[]):
                    for link in response.css(selector).getall():
                        yield response.follow(link,callback=self.parse,errback=self.failed)
                return
            for node in response.css(cfg["product_selector"]):
                raw={field:node.css(selector).get(default="").strip() for field,selector in cfg.get("fields",{}).items()}
                variant={field:node.css(selector).get(default="").strip() for field,selector in cfg.get("variant_fields",{}).items()}
                if variant: raw["variant"]=variant
                if not raw.get("url") and cfg.get("detail_page"): raw["url"]=response.url
                self.save_record(raw,response)
            for selector in cfg.get("follow_selectors",[]):
                for link in response.css(selector).getall():
                    yield response.follow(link,callback=self.parse,errback=self.failed)
        else:
            if kind=="csv":
                records=csv.DictReader(io.StringIO(response.text.lstrip("\ufeff")))
            else:
                records=json.loads(response.text)
                for k in cfg.get("records_path","").split("."):
                    if k: records=records[k]
                if not isinstance(records,list): raise ValueError("JSON records path must resolve to a list")
            for record in records:
                if not isinstance(record,dict):
                    self.counts["skipped"]+=1
                    self.logger.warning("Skipped non-object feed record at %s",response.url)
                    continue
                raw={field:record.get(key,"") for field,key in cfg.get("fields",{}).items()} if cfg.get("fields") else record
                if cfg.get("variant_fields"): raw["variant"]={f:record.get(k,"") for f,k in cfg["variant_fields"].items()}
                self.save_record(raw,response)
    def parse_detail(self,response):
        try:
            records=extract(response,self.config)
        except (ValueError,TypeError,AttributeError) as e:
            self.counts["skipped"]+=1
            self.logger.warning("Skipped detail page %s: %s",response.url,e)
            return
        if not records:
            self.counts["skipped"]+=1
            self.logger.warning("Skipped detail page without offers: %s",response.url)
            return
        self.logger.info("Detail %s: %s retailer offers",response.url,len(records))
        for record in records:
            self.save_record(record,response)
    def closed(self,reason):
        print("CRAWL_RESULT "+json.dumps({**self.counts,"reason":reason}),flush=True)

def main():
    import argparse
    p=argparse.ArgumentParser()
    p.add_argument("source_id",type=int)
    a=p.parse_args()
    source=rows("SELECT * FROM sources WHERE id=?",(a.source_id,))[0]
    config=json.loads(source["config"])
    validate_config(config)
    if not source["enabled"] or config["kind"]=="local": raise SystemExit("Source is not enabled for crawling")
    process=CrawlerProcess(settings={
        "ROBOTSTXT_OBEY":True,"USER_AGENT":os.getenv("SCRAPER_USER_AGENT","CostBDAuthorizedCrawler/1.0"),
        "ROBOTSTXT_USER_AGENT":os.getenv("SCRAPER_USER_AGENT","CostBDAuthorizedCrawler/1.0"),
        "DOWNLOAD_DELAY_JITTER":0,"DOWNLOAD_DELAY":float(config.get("delay",3)),"CONCURRENT_REQUESTS":1,
        "CONCURRENT_REQUESTS_PER_DOMAIN":1,"AUTOTHROTTLE_ENABLED":True,
        "AUTOTHROTTLE_START_DELAY":float(config.get("delay",3)), "AUTOTHROTTLE_MAX_DELAY":120,
        "CLOSESPIDER_PAGECOUNT":int(config.get("max_pages",100)), "CLOSESPIDER_TIMEOUT":3600,
        "DOWNLOAD_TIMEOUT":30,"DOWNLOAD_MAXSIZE":10*1024*1024,"RETRY_TIMES":1,
        "RETRY_HTTP_CODES":[500,502,503,504,522,524,408],
        "COOKIES_ENABLED":False,"TELNETCONSOLE_ENABLED":False,"REDIRECT_ENABLED":False,
        "DOWNLOADER_MIDDLEWARES":{"app.crawler.AuthorizationMiddleware":50,"scrapy.downloadermiddlewares.robotstxt.RobotsTxtMiddleware":None,"app.crawler.StrictRobotsMiddleware":100},
        "LOG_LEVEL":"INFO"})
    crawler=process.create_crawler(AuthorizedSpider)
    process.crawl(crawler,source_id=a.source_id,config=config)
    process.start()
    stats=crawler.stats.get_stats()
    if stats.get("spider_exceptions/count") or any(k.startswith("spider_exceptions/") for k in stats) or not stats.get("response_received_count"):
        sys.exit(1)
if __name__=="__main__": main()
