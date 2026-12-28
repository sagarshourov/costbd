import json,os,tempfile,unittest
from pathlib import Path
from app import db
from app.catalog import ingest
from app.deep import extract
from app.sync import records
from app.policy import validate_config

# Use Scrapy when installed (normal Docker environment). The offline fallback
# tests the same fixture selectors using equivalent XPath on lxml. 
try:
    from scrapy.http import HtmlResponse
except ImportError:
    from lxml import html
    class Values(list):
        def getall(self): return list(self)
    class HtmlResponse:
        def __init__(self,url,body,encoding): self.url=url;self.node=html.fromstring(body.decode(encoding))
        def css(self,selector):
            mapping={'script[type="application/ld+json"]::text':'//script[@type="application/ld+json"]/text()','table tbody tr':'//table/tbody/tr'}
            result=self.node.xpath(mapping[selector])
            return Values([Row(x) if not isinstance(x,str) else str(x) for x in result])
    class Row:
        def __init__(self,node):self.node=node
        def css(self,selector):
            mapping={'td:nth-child(1) span.font-medium::text':'./td[1]//span[contains(concat(" ",normalize-space(@class)," ")," font-medium ")]/text()',
                     'td:nth-child(2)::text':'./td[2]/text()','td:nth-child(3)::text':'./td[3]/text()',
                     'td:nth-child(6) a::attr(href)':'./td[6]//a/@href'}
            return Values([str(x) for x in self.node.xpath(mapping[selector])])

CONFIG=json.loads((Path(__file__).parents[1]/"examples/pricebd-deep-source.json").read_text())
class TestDeep(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        db.DB=str(Path(self.tmp.name)/"test.db"); db.init()
        with db.connect() as c: self.sid=c.execute("INSERT INTO sources(name,config) VALUES('Synthetic','{}')").lastrowid
    def tearDown(self):self.tmp.cleanup()
    def test_product_and_offers(self):
        p={"@type":"Product","name":"Synthetic blue kettle","brand":{"name":"Demo"},"sku":"DEMO-001","model":"K-1","url":"https://example.com/product/demo","additionalProperty":[{"name":"Capacity","value":2,"unitText":"L"}],"offers":{"@type":"AggregateOffer","lowPrice":999}}
        rows_html=''.join(f'<tr><td><span class="font-medium">{store}</span></td><td>৳{price}</td><td>{status}</td><td>-</td><td>-</td><td><a href="https://{domain}.example/demo">Visit</a></td></tr>' for store,price,status,domain in [('Store A',1000,'In stock','a'),('Store B',1100,'Unknown','b')])
        response=HtmlResponse(url=p["url"],body=('<html><head><script type="application/ld+json">'+json.dumps(p)+'</script></head><body><table><tbody>'+rows_html+'</tbody></table></body></html>').encode(),encoding="utf-8")
        offers=extract(response,CONFIG)
        self.assertEqual(len(offers),2)
        self.assertEqual(offers[1]["availability"],"unknown")
        self.assertEqual(offers[0]["specifications"],{"Capacity":"2 L"})
        self.assertEqual(len({x["external_id"] for x in offers}),2)
        for x in offers*2: self.assertEqual(ingest(self.sid,x),"imported")
        self.assertEqual(len(db.rows("SELECT * FROM products")),1)
        self.assertEqual(len(records()),2)
        self.assertEqual(records()[0]["specifications"],{"Capacity":"2 L"})
        self.assertEqual(len(db.rows("SELECT * FROM price_history")),2)
    def test_auth_stays_required(self):
        with self.assertRaises(ValueError):validate_config(CONFIG)
    def test_upgrade_existing_db(self):
        with db.connect() as c:
            c.execute("ALTER TABLE products DROP COLUMN specifications")
        db.init();db.init()
        with db.connect() as c:
            self.assertIn("specifications",{r["name"] for r in c.execute("PRAGMA table_info(products)")})
if __name__=="__main__": unittest.main()
