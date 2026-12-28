import csv,io,os,tempfile,unittest,json
from pathlib import Path
from unittest.mock import patch
from app import db
from app.api import app
from app.catalog import ingest
from app.mysql_export import table_rows
from fastapi.testclient import TestClient

class SourceExportTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.old_db=db.DB
        db.DB=str(Path(self.tmp.name)/"test.sqlite")
        self.env=patch.dict(os.environ,{"ADMIN_USER":"admin","ADMIN_PASSWORD":"source-export-secret"})
        self.env.start()
        self.client=TestClient(app)
        self.client.__enter__()
        self.client.auth=("admin","source-export-secret")
        with db.connect() as c:
            self.a=c.execute("INSERT INTO sources(name,config) VALUES(?,?)",("PriceBD",json.dumps({"secret":"NOT_PUBLIC"}))).lastrowid
            self.b=c.execute("INSERT INTO sources(name,config) VALUES(?,?)",("Other Retailer","{}")).lastrowid
            self.empty=c.execute("INSERT INTO sources(name,config) VALUES('Empty','{}')").lastrowid
        common={"name":"Shared phone","brand":"Demo","model":"M1","variant":{"size":"128GB"},"store":"Alpha Shop","url":"https://alpha.example/one","category":"Phones","price":"100","external_id":"a1","specifications":{"screen":"OLED"}}
        self.assertEqual(ingest(self.a,common),"imported")
        self.assertEqual(ingest(self.b,{**common,"store":"Beta Shop","url":"https://beta.example/one","external_id":"b1","price":"200"}),"imported")
        self.assertEqual(ingest(self.b,{**common,"name":"Exclusive TV","brand":"Other Brand","model":"T2","category":"Televisions","store":"Beta Shop","url":"https://beta.example/tv","external_id":"b2"}),"imported")
        self.assertEqual(ingest(self.a,{**common,"price":"90"}),"imported")

    def tearDown(self):
        self.client.__exit__(None,None,None)
        self.env.stop()
        db.DB=self.old_db
        self.tmp.cleanup()

    def download(self,sid,fmt):
        return self.client.get(f"/api/sources/{sid}/export/{fmt}")

    def test_json_filter(self):
        r=self.download(self.a,"json")
        self.assertEqual(r.status_code,200)
        self.assertEqual([x["source_id"] for x in r.json()],[self.a])
        self.assertEqual(r.json()[0]["price"],"90.0000")
        self.assertIn("costbd-PriceBD-",r.headers["content-disposition"])
        self.assertEqual(len(self.client.get("/api/export/json").json()),3)

    def test_csv_filter(self):
        r=self.download(self.b,"csv")
        data=list(csv.DictReader(io.StringIO(r.text)))
        self.assertEqual(len(data),2)
        self.assertEqual({int(x["source_id"]) for x in data},{self.b})
        self.assertNotIn("Alpha Shop",r.text)

    def test_sql_relations_and_filter(self):
        with db.connect() as c:
            tables={t:list(r) for t,r in table_rows(c,self.a)}
        self.assertEqual(len(tables["scraper_sources"]),1)
        self.assertEqual(tables["scraper_sources"][0][0],self.a)
        self.assertEqual(len(tables["scraper_products"]),1)
        self.assertEqual(len(tables["scraper_stores"]),1)
        self.assertEqual(len(tables["scraper_offers"]),1)
        self.assertEqual(len(tables["scraper_price_history"]),2)
        self.assertEqual(len(tables["scraper_product_variants"]),1)
        self.assertEqual(len(tables["scraper_product_specifications"]),1)
        self.assertEqual({x[1] for x in tables["scraper_price_history"]},{tables["scraper_offers"][0][0]})
        r=self.download(self.a,"sql")
        self.assertEqual(r.status_code,200)
        self.assertEqual(r.text.count("CREATE TABLE"),10)
        for marker in ("Beta Shop","Exclusive TV","Other Brand","Televisions","Other Retailer","NOT_PUBLIC","CONVERT(X"):
            self.assertNotIn(marker,r.text)
        self.assertIn("'Shared phone'",r.text)
        self.assertIn("'Alpha Shop'",r.text)

    def test_empty_and_invalid(self):
        self.assertEqual(self.download(self.empty,"json").json(),[])
        self.assertEqual(len(list(csv.DictReader(io.StringIO(self.download(self.empty,"csv").text)))),0)
        sql=self.download(self.empty,"sql").text
        self.assertNotIn("INSERT INTO `scraper_offers`",sql)
        self.assertEqual(self.download(9999,"json").status_code,404)
        self.assertEqual(self.download(self.a,"xml").status_code,404)
        self.assertEqual(self.client.get(f"/api/sources/{self.a}/export/json",auth=("wrong","wrong")).status_code,401)

    def test_dashboard(self):
        self.assertIn('id="sourceExportDialog"',self.client.get("/").text)
        self.assertIn("data-export=",self.client.get("/static/app.js").text)
