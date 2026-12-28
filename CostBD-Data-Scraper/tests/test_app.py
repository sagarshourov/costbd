import os,tempfile,unittest,json
from pathlib import Path
from unittest.mock import patch
os.environ["ADMIN_PASSWORD"]="test-password-only"
from app import db
from app.api import app
from app.catalog import ingest
from app.policy import validate_config,check_url
from app.worker import claim
from app.crawler import AuthorizedSpider,StrictRobotsMiddleware
from app.sync import sync
from scrapy.exceptions import IgnoreRequest
from scrapy.http import Request
from scrapy.robotstxt import ProtegoRobotParser
from types import SimpleNamespace
from scrapy.http import HtmlResponse
from fastapi.testclient import TestClient

DEMO=json.loads((Path(__file__).parents[1]/"examples/products.json").read_text())
SOURCE=json.loads((Path(__file__).parents[1]/"examples/local-source.json").read_text())
class Tests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        db.DB=str(Path(self.tmp.name)/"test.db")
        self.client=TestClient(app)
        self.client.__enter__()
        self.client.auth=("admin","test-password-only")
        self.client.headers.update({"X-CostBD-Action":"1"})
        self.sid=self.client.post("/api/sources",json=SOURCE).json()["id"]
    def tearDown(self):
        self.client.__exit__(None,None,None);self.tmp.cleanup()
    def test_dedup_and_history(self):
        a=self.client.post(f"/api/sources/{self.sid}/import",json={"records":DEMO})
        self.assertEqual(a.json(),{"imported":3,"review":1})
        self.assertEqual(self.client.get("/api/stats").json()["products"],2)
        self.assertEqual(self.client.get("/api/stats").json()["offers"],3)
        ingest(self.sid,DEMO[0])
        self.assertEqual(len(db.rows("SELECT * FROM price_history")),3)
        ingest(self.sid,{**DEMO[0],"price":"16999"})
        self.assertEqual(len(db.rows("SELECT * FROM price_history")),4)
        self.assertEqual(len(self.client.get("/api/export/json").json()),3)
        self.assertIn("Demo Phone",self.client.get("/api/export/csv").text)
    def test_review_and_manual_mapping(self):
        self.assertEqual(ingest(self.sid,DEMO[3]),"review")
        r=self.client.get("/api/reviews").json()[0]
        self.assertEqual(self.client.post(f"/api/reviews/{r['id']}",json={"create_new":True}).status_code,200)
        self.assertEqual(ingest(self.sid,{**DEMO[3],"price":"14000"}),"imported")
        self.assertEqual(self.client.get("/api/stats").json()["reviews"],0)
    def test_access_and_permission(self):
        self.assertEqual(self.client.get("/api/stats",auth=("bad","bad")).status_code,401)
        self.assertEqual(self.client.post("/api/sources",json=SOURCE,headers={"X-CostBD-Action":"0"}).status_code,403)
        s={**SOURCE,"name":"unapproved","config":{**SOURCE["config"],"permission_confirmed":False}}
        self.assertEqual(self.client.post("/api/sources",json=s).status_code,400)
        with self.assertRaises(ValueError):check_url("http://127.0.0.1")
        with self.assertRaises(ValueError):check_url("https://other.example",["retailer.example"])
    def test_jobs(self):
        source={"name":"Feed","enabled":True,"interval_minutes":60,"config":{"kind":"json","permission_confirmed":True,"terms_reference":"test","permission_reference":"test","domains":["feed.example"],"start_urls":["https://feed.example/data"]}}
        sid=self.client.post("/api/sources",json=source).json()["id"]
        self.assertTrue(self.client.post(f"/api/sources/{sid}/run").json()["queued"])
        self.assertFalse(self.client.post(f"/api/sources/{sid}/run").json()["queued"])
        j=claim()
        self.assertEqual(j["source_id"],sid)
        self.assertEqual(db.rows("SELECT state FROM jobs")[0]["state"],"running")
    def test_html_extraction(self):
        cfg={"kind":"html","start_urls":["https://shop.example"],"domains":["shop.example"],"product_selector":".product","fields":{"name":".name::text","brand":".brand::text","model":".model::text","price":".price::text","url":"a::attr(href)"},"variant_fields":{"size":".size::text"},"defaults":{"store":"Example Store"}}
        spider=AuthorizedSpider(self.sid,cfg)
        html=b'<div class="product"><b class="name">Test Phone</b><b class="brand">Test</b><b class="model">M1</b><b class="price">1200</b><b class="size">128GB</b><a href="/p">Buy</a></div>'
        list(spider.parse(HtmlResponse(url="https://shop.example/list",body=html,encoding="utf-8")))
        self.assertEqual(spider.counts["imported"],1)
        self.assertEqual(db.rows("SELECT url FROM offers")[0]["url"],"https://shop.example/p")
    def test_csv_extraction(self):
        cfg={"kind":"csv","start_urls":["https://shop.example"],"domains":["shop.example"],"defaults":{"store":"Test"}}
        spider=AuthorizedSpider(self.sid,cfg)
        body=b'name,brand,model,variant,url,price,store\nPhone,Demo,X,128GB,https://shop.example/p,1234,Test'
        list(spider.parse(HtmlResponse(url="https://shop.example/feed",body=body,encoding="utf-8")))
        self.assertEqual(spider.counts["imported"],1)
    def test_robots_fail_closed(self):
        m=object.__new__(StrictRobotsMiddleware)
        m._robotstxt_useragent="CostBDAuthorizedCrawler"
        m.crawler=SimpleNamespace(settings={"DOWNLOAD_DELAY":3})
        with self.assertRaises(IgnoreRequest): m.process_request_2(None,Request("https://shop.example/p"))
        rp=ProtegoRobotParser(b"User-agent: *\nCrawl-delay: 10",None)
        with self.assertRaises(IgnoreRequest): m.process_request_2(rp,Request("https://shop.example/p"))
    def test_sync_contract(self):
        ingest(self.sid,DEMO[0])
        with patch.dict(os.environ,{"LARAVEL_URL":"https://costbd.example/api/scraper/products/bulk","LARAVEL_TOKEN":"test-secret"}):
            with patch("app.sync.httpx.Client") as client:
                post=client.return_value.__enter__.return_value.post
                post.return_value.json.return_value={"accepted":1}
                self.assertEqual(sync(),{"accepted":1})
                self.assertEqual(post.call_args.kwargs["headers"]["Authorization"],"Bearer test-secret")
                self.assertEqual(post.call_args.kwargs["json"]["records"][0]["price"],"17999.0000")
    def test_json_extraction(self):
        cfg={"kind":"json","start_urls":["https://shop.example"],"domains":["shop.example"],"records_path":"products"}
        spider=AuthorizedSpider(self.sid,cfg)
        list(spider.parse(HtmlResponse(url="https://shop.example/feed",body=json.dumps({"products":DEMO[:2]}).encode(),encoding="utf-8")))
        self.assertEqual(spider.counts["imported"],2)
        self.assertEqual(len(db.rows("SELECT * FROM products")),1)
if __name__=="__main__":unittest.main()
