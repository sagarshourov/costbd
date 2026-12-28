import os,tempfile,unittest,json,re
from pathlib import Path
from decimal import Decimal
from app import db
from app.catalog import ingest
from app.mysql_export import table_rows,write_snapshot,literal,SCHEMA
from app.api import app
from fastapi.testclient import TestClient

class TestMySQLExport(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        db.DB=str(Path(self.tmp.name)/"test.sqlite")
        os.environ["ADMIN_PASSWORD"]="mysql-test-secret"
        db.init()
        with db.connect() as c:
            self.sid=c.execute("INSERT INTO sources(name,config) VALUES(?,?)",("Synthetic",json.dumps({"private_token":"NEVER_EXPORT_THIS"}))).lastrowid
        self.base={"name":"Demo Cooker পণ্য O'Brien","brand":"Demo","model":"K1","category":"Kitchen > Cookers","variant":{"size":"2 L"},"specifications":{"Power":"700 W","note":"A quote ' and backslash \\ and Unicode বাংলা"},"store":"Store A","url":"https://retailer.example/cooker","external_id":"a-1","price":"1000","currency":"BDT","availability":"in_stock","image_url":"https://retailer.example/p.jpg"}
        self.assertEqual(ingest(self.sid,self.base),"imported")
        self.assertEqual(ingest(self.sid,{**self.base,"store":"Store B","url":"https://other.example/cooker","external_id":"b-1","price":"1200"}),"imported")
        self.assertEqual(ingest(self.sid,{**self.base,"price":"990.25"}),"imported")
        self.assertEqual(ingest(self.sid,{"name":"unresolved product","external_id":"new","url":"https://retailer.example/unknown","price":100}),"review")
    def tearDown(self): self.tmp.cleanup()
    def test_relations(self):
        with db.connect() as c: 
            c.execute("BEGIN")
            tables={table:list(rows) for table,rows in table_rows(c)}
        self.assertEqual(len(tables["scraper_products"]),1)
        self.assertEqual(len(tables["scraper_categories"]),2)
        self.assertEqual(tables["scraper_categories"][1][1],tables["scraper_categories"][0][0])
        self.assertEqual(len(tables["scraper_stores"]),2)
        self.assertEqual(len(tables["scraper_product_variants"]),1)
        self.assertEqual(len(tables["scraper_variant_attributes"]),1)
        self.assertEqual(len(tables["scraper_product_specifications"]),2)
        self.assertEqual(len(tables["scraper_offers"]),2)
        self.assertEqual(len(tables["scraper_price_history"]),3)
        self.assertEqual(tables["scraper_offers"][0][8],Decimal("990.2500"))
        for offer in tables["scraper_offers"]:
            self.assertEqual(offer[1],tables["scraper_products"][0][0])
            self.assertEqual(offer[2],tables["scraper_product_variants"][0][0])
            self.assertIn(offer[4],{r[0] for r in tables["scraper_stores"]})
        for hist in tables["scraper_price_history"]:
            self.assertIn(hist[1],{r[0] for r in tables["scraper_offers"]})
    def test_file(self):
        out=Path(self.tmp.name)/"export.sql"
        write_snapshot(out)
        data=out.read_text()
        self.assertEqual(data.count("CREATE TABLE"),10)
        self.assertTrue(data.endswith("COMMIT;\nSET SESSION sql_mode = @costbd_saved_sql_mode;\n"))
        self.assertIn("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';",data)
        self.assertNotIn("CONVERT(X",data)
        self.assertNotRegex(data,r"(?m)^(DROP|TRUNCATE|DELETE|USE|CREATE DATABASE)\b")
        self.assertNotIn("NEVER_EXPORT_THIS",data)
        self.assertNotIn("NEVER_EXPORT_THIS".encode().hex(),data)
        self.assertNotIn("unresolved product",data)
        self.assertIn("Demo Cooker পণ্য O''Brien",data)
        self.assertIn("990.2500",data)
        self.assertLess(data.index("INSERT INTO `scraper_products`"),data.index("INSERT INTO `scraper_offers`"))
    def test_text_encoding(self):
        attack="x'); DROP TABLE products; -- \\ বাংলা"
        lit=literal(attack)
        self.assertEqual(lit, r"'x''); DROP TABLE products; -- \\ বাংলা'")
        self.assertEqual(literal("Walton"), "'Walton'")
        self.assertEqual(literal(""), "''")
        self.assertEqual(literal("\0\b\t\n\r\x1a"), r"'\0\b\t\n\r\Z'")
        self.assertEqual(literal(Decimal("1.2300")),"1.2300")
        self.assertEqual(literal(None),"NULL")
    def test_dashboard_download(self):
        with TestClient(app) as client:
            client.auth=("admin","mysql-test-secret")
            r=client.get("/api/export/sql")
            self.assertEqual(r.status_code,200)
            self.assertIn("costbd-mysql.sql",r.headers["content-disposition"])
            self.assertIn("CREATE TABLE `scraper_offers`",r.text)
            self.assertIn("/api/export/sql",client.get("/").text)
            self.assertEqual(client.get("/api/export/sql",auth=("wrong","wrong")).status_code,401)
    def test_empty_database(self):
        db.DB=str(Path(self.tmp.name)/"empty.sqlite")
        db.init()
        out=Path(self.tmp.name)/"empty.sql"
        write_snapshot(out)
        self.assertNotIn("INSERT INTO",out.read_text())
        self.assertEqual(out.read_text().count("CREATE TABLE"),10)
if __name__=="__main__":unittest.main()
