import json
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch
from app import db
from app.worker import crawl_outcome, execute

class JobOutcomeTests(unittest.TestCase):
    def test_partial_crawl(self):
        state,message=crawl_outcome(0,{"imported":12,"review":2,"skipped":3,"errors":1,"blocked":1,"reason":"finished"})
        self.assertEqual(state,"partial")
        self.assertIn("Imported: 12",message)
        self.assertIn("Skipped: 3",message)

    def test_no_records(self):
        self.assertEqual(crawl_outcome(0,{"skipped":10,"reason":"finished"})[0],"failed")
        self.assertEqual(crawl_outcome(1,{"imported":10,"reason":"finished"})[0],"failed")
        self.assertEqual(crawl_outcome(0,{})[0],"failed")

    def test_clean_completion_and_page_limit(self):
        self.assertEqual(crawl_outcome(0,{"imported":5,"reason":"finished"})[0],"done")
        state,message=crawl_outcome(0,{"review":5,"reason":"closespider_pagecount"})
        self.assertEqual(state,"done")
        self.assertIn("page limit",message)

    def test_rate_limited_partial(self):
        self.assertEqual(crawl_outcome(0,{"imported":5,"blocked":1,"reason":"rate_limited"})[0],"partial")

    def test_worker_persists_partial_and_summary_even_with_long_logs(self):
        original=db.DB
        try:
            with tempfile.TemporaryDirectory() as tmp:
                db.DB=str(Path(tmp)/"jobs.sqlite")
                db.init()
                with db.connect() as c:
                    sid=c.execute("INSERT INTO sources(name,config) VALUES('test','{}')").lastrowid
                    jid=c.execute("INSERT INTO jobs(source_id,kind,state) VALUES(?,'crawl','running')",(sid,)).lastrowid
                summary={"imported":10,"skipped":2,"errors":1,"reason":"finished"}
                fake=SimpleNamespace(returncode=0,stdout="CRAWL_RESULT "+json.dumps(summary),stderr="x"*20000)
                with patch("app.worker.subprocess.run",return_value=fake):
                    execute({"id":jid,"source_id":sid,"kind":"crawl"})
                result=db.rows("SELECT state,result FROM jobs WHERE id=?",(jid,))[0]
                self.assertEqual(result["state"],"partial")
                self.assertIn("Imported: 10",result["result"])
                self.assertIn("CRAWL_RESULT "+json.dumps(summary),result["result"])
        finally:
            db.DB=original

try:
    import scrapy
except ImportError:
    scrapy=None

@unittest.skipUnless(scrapy,"Scrapy dependency is not installed")
class CrawlerResilienceTests(unittest.TestCase):
    def setUp(self):
        from app.crawler import AuthorizedSpider
        self.spider=AuthorizedSpider(1,{"kind":"html","start_urls":["https://shop.example/list"],"domains":["shop.example"]})

    def html(self,url):
        return scrapy.http.HtmlResponse(url=url,body=b"<html></html>",encoding="utf-8")

    def http_failure(self,status):
        from scrapy.spidermiddlewares.httperror import HttpError
        from twisted.python.failure import Failure
        req=scrapy.Request("https://shop.example/missing")
        resp=scrapy.http.Response(req.url,status=status,request=req)
        failure=Failure(HttpError(resp))
        failure.request=req
        return failure

    def test_404_then_valid_detail(self):
        self.spider.failed(self.http_failure(404))
        self.spider.parse_detail(self.html("https://shop.example/no-product"))
        with patch("app.crawler.extract",return_value=[{"name":"Valid"}]), patch("app.crawler.ingest",return_value="imported"):
            self.spider.parse_detail(self.html("https://shop.example/valid"))
        self.assertEqual(self.spider.counts["skipped"],2)
        self.assertEqual(self.spider.counts["imported"],1)

    def test_bad_record_does_not_stop_next_offer(self):
        with patch("app.crawler.extract",return_value=[{"name":"Bad"},{"name":"Good"}]), patch("app.crawler.ingest",side_effect=[ValueError("Invalid"),"imported"]):
            self.spider.parse_detail(self.html("https://shop.example/valid"))
        self.assertEqual(self.spider.counts["skipped"],1)
        self.assertEqual(self.spider.counts["imported"],1)

    def test_denied_and_rate_limited(self):
        from scrapy.exceptions import CloseSpider
        self.spider.failed(self.http_failure(403))
        with self.assertRaises(CloseSpider):
            self.spider.failed(self.http_failure(429))
        self.assertEqual(self.spider.counts["blocked"],2)
