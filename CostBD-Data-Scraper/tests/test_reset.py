import os,tempfile,unittest,json
from pathlib import Path
from unittest.mock import patch
from fastapi.testclient import TestClient
from app import db
from app.api import app,catalog_write_lock
from app.catalog import ingest

class ResetTests(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.old_db=db.DB
        db.DB=str(Path(self.tmp.name)/"test.sqlite")
        self.env=patch.dict(os.environ,{"ADMIN_USER":"admin","ADMIN_PASSWORD":"reset-test-secret"})
        self.env.start()
        self.client=TestClient(app)
        self.client.__enter__()
        self.client.auth=("admin","reset-test-secret")
        self.client.headers.update({"X-CostBD-Action":"1"})
        self.config=json.dumps({"kind":"html","start_urls":["https://shop.example"]})
        with db.connect() as c:
            self.sid=c.execute("INSERT INTO sources(name,config,enabled,interval_minutes,next_run) VALUES(?,?,1,1440,123)",("Example",self.config)).lastrowid
            c.execute("INSERT INTO jobs(source_id,kind,state) VALUES(?,'crawl','failed')",(self.sid,))
        raw={"name":"Test Phone","brand":"Example","model":"P1","variant":{"storage":"128 GB"},"store":"Shop","url":"https://shop.example/p","price":"100","external_id":"p1"}
        self.assertEqual(ingest(self.sid,raw),"imported")
        self.assertEqual(ingest(self.sid,{"name":"Unresolved","external_id":"r1"}),"review")

    def tearDown(self):
        self.client.__exit__(None,None,None)
        self.env.stop()
        db.DB=self.old_db
        self.tmp.cleanup()

    def reset(self,**extra):
        return self.client.post("/api/reset",json={"confirmation":"RESET",**extra})

    def test_keep_sources(self):
        response=self.reset()
        self.assertEqual(response.status_code,200,response.text)
        result=response.json()
        self.assertEqual(result["deleted"],{"price_history":1,"offers":1,"reviews":1,"products":1,"jobs":1,"sources":0})
        self.assertEqual(result["sources_remaining"],1)
        self.assertEqual(result["schedules_paused"],1)
        s=db.rows("SELECT * FROM sources")[0]
        self.assertEqual(s["config"],self.config)
        self.assertEqual(s["enabled"],1)
        self.assertEqual(s["interval_minutes"],0)
        self.assertEqual(self.client.get("/api/stats").json(),{"products":0,"offers":0,"stores":0,"reviews":0,"sources":1,"failed":0,"partial":0})
        self.assertEqual(self.client.get("/api/catalog").json(),[])
        self.assertEqual(self.client.get("/api/jobs").json(),[])
        self.assertEqual(self.reset().status_code,200)

    def test_full_reset(self):
        self.assertEqual(self.reset(delete_sources=True).json()["sources_remaining"],0)
        for table in ("sources","products","offers","reviews","jobs","price_history"):
            self.assertEqual(db.rows("SELECT COUNT(*) AS n FROM "+table)[0]["n"],0)
        with db.connect() as c:
            self.assertEqual(c.execute("PRAGMA foreign_key_check").fetchall(),[])

    def test_confirmation_and_auth(self):
        self.assertEqual(self.reset(confirmation="reset").status_code,400)
        self.assertEqual(self.client.post("/api/reset",json={"confirmation":"RESET"},auth=("bad","bad")).status_code,401)
        self.assertEqual(self.client.post("/api/reset",json={"confirmation":"RESET"},headers={"X-CostBD-Action":"0"}).status_code,403)
        self.assertEqual(len(db.rows("SELECT * FROM products")),1)

    def test_active_jobs_block_reset(self):
        for state in ("queued","running"):
            with db.connect() as c:
                c.execute("UPDATE jobs SET state=?",(state,))
            self.assertEqual(self.reset(delete_sources=True).status_code,409)
            self.assertEqual(len(db.rows("SELECT * FROM products")),1)
            self.assertEqual(len(db.rows("SELECT * FROM sources")),1)

    def test_local_import_lock(self):
        with catalog_write_lock:
            self.assertEqual(self.reset().status_code,409)
        self.assertEqual(len(db.rows("SELECT * FROM products")),1)

    def test_dashboard_control(self):
        page=self.client.get("/").text
        self.assertIn('id="resetDialog"',page)
        self.assertIn('id="openReset"',page)
