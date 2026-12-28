import csv,io,json,os,secrets,sqlite3,tempfile,threading,re
from contextlib import asynccontextmanager
from pathlib import Path
from fastapi import FastAPI,Depends,HTTPException,Request
from fastapi.responses import FileResponse
from fastapi.security import HTTPBasic,HTTPBasicCredentials
from fastapi.staticfiles import StaticFiles
from pydantic import BaseModel,Field
from app.db import init,connect,rows
from app.policy import validate_config
from app.catalog import ingest
from app.sync import records,EXPORT_SQL
from app.mysql_export import write_snapshot
from app.reset import reset_data,ActiveJobsError
from starlette.background import BackgroundTask
ROOT=Path(__file__).parent
@asynccontextmanager
async def lifespan(app):
    if not os.getenv("ADMIN_PASSWORD") or os.getenv("ADMIN_PASSWORD")=="replace-with-long-random-password":
        raise RuntimeError("Set a unique ADMIN_PASSWORD")
    init()
    yield
security=HTTPBasic()
def auth(credentials:HTTPBasicCredentials=Depends(security)):
    username=os.getenv("ADMIN_USER","admin");password=os.getenv("ADMIN_PASSWORD","")
    if not password or not (secrets.compare_digest(credentials.username.encode(),username.encode()) and secrets.compare_digest(credentials.password.encode(),password.encode())):
        raise HTTPException(401,"Authentication required",headers={"WWW-Authenticate":"Basic"})
def guard(request:Request):
    # Custom header prevents cross-origin form submissions; no CORS enabled.
    if request.headers.get("x-costbd-action")!="1": raise HTTPException(403,"Missing X-CostBD-Action header")
# The supplied deployment uses one web process. Serialize synchronous local
# import/review writes with reset; the worker uses a separate SQLite lock.
catalog_write_lock=threading.Lock()
def catalog_write_guard():
    if not catalog_write_lock.acquire(blocking=False):
        raise HTTPException(409,"A local import, review or reset is in progress. Try again when it finishes.")
    try:
        yield
    finally:
        catalog_write_lock.release()

app=FastAPI(title="CostBD Data Scraper",lifespan=lifespan,docs_url=None,redoc_url=None,openapi_url=None,dependencies=[Depends(auth)])
app.mount("/static",StaticFiles(directory=ROOT/"static"),name="static")
@app.get("/")
def home(): return FileResponse(ROOT/"static/index.html")
class Source(BaseModel):
    name:str=Field(min_length=1,max_length=150)
    config:dict
    enabled:bool=False
    interval_minutes:int=Field(default=0,ge=0,le=43200)
def source_check(s):
    if 0<s.interval_minutes<60: raise HTTPException(400,"Minimum schedule is 60 minutes")
    if s.enabled or s.config.get("kind")=="local":
        try: validate_config(s.config)
        except (ValueError,TypeError) as e: raise HTTPException(400,str(e))
    if s.config.get("kind")=="local" and s.interval_minutes: raise HTTPException(400,"Local sources cannot be scheduled")
@app.get("/api/sources")
def sources():
    data=rows("SELECT * FROM sources ORDER BY id DESC")
    for s in data:s["config"]=json.loads(s["config"])
    return data
@app.post("/api/sources",dependencies=[Depends(guard)])
def add(s:Source):
    source_check(s)
    try:
        with connect() as c:
            return {"id":c.execute("INSERT INTO sources(name,config,enabled,interval_minutes) VALUES(?,?,?,?)",(s.name,json.dumps(s.config),s.enabled,s.interval_minutes)).lastrowid}
    except sqlite3.IntegrityError: raise HTTPException(409,"Source name already exists")
@app.put("/api/sources/{id}",dependencies=[Depends(guard)])
def edit(id:int,s:Source):
    source_check(s)
    try:
        with connect() as c:
            if not c.execute("UPDATE sources SET name=?,config=?,enabled=?,interval_minutes=?,next_run=0 WHERE id=?",(s.name,json.dumps(s.config),s.enabled,s.interval_minutes,id)).rowcount: raise HTTPException(404,"Source not found")
    except sqlite3.IntegrityError: raise HTTPException(409,"Source name already exists")
@app.post("/api/sources/{id}/run",dependencies=[Depends(guard)])
def run(id:int):
    with connect() as c:
        c.execute("BEGIN IMMEDIATE")
        source=c.execute("SELECT * FROM sources WHERE id=?",(id,)).fetchone()
        if not source or not source["enabled"] or json.loads(source["config"]).get("kind")=="local":raise HTTPException(400,"Enable an authorized web or feed source first")
        cur=c.execute("INSERT OR IGNORE INTO jobs(source_id,kind) VALUES(?,'crawl')",(id,))
        return {"queued":bool(cur.rowcount)}
class Import(BaseModel):
    records:list[dict]=Field(min_length=1,max_length=1000)
@app.post("/api/sources/{id}/import",dependencies=[Depends(guard),Depends(catalog_write_guard)])
def import_local(id:int,body:Import):
    s=rows("SELECT * FROM sources WHERE id=? AND enabled=1",(id,))
    if not s or json.loads(s[0]["config"]).get("kind")!="local":raise HTTPException(400,"Enable an authorized local source")
    counts={"imported":0,"review":0}
    for record in body.records: counts[ingest(id,record)]+=1
    return counts
class ResetRequest(BaseModel):
    confirmation:str
    delete_sources:bool=False

@app.post("/api/reset",dependencies=[Depends(guard),Depends(catalog_write_guard)])
def reset_catalog(body:ResetRequest):
    if body.confirmation!="RESET":
        raise HTTPException(400,"Type RESET exactly to confirm permanent deletion.")
    try:
        return reset_data(delete_sources=body.delete_sources)
    except ActiveJobsError as e:
        raise HTTPException(409,str(e)) from e

@app.get("/api/stats")
def stats():
    with connect() as c:
        return {k:c.execute(q).fetchone()[0] for k,q in {"products":"SELECT COUNT(*) FROM products","offers":"SELECT COUNT(*) FROM offers","stores":"SELECT COUNT(DISTINCT store) FROM offers","reviews":"SELECT COUNT(*) FROM reviews WHERE state='pending'","sources":"SELECT COUNT(*) FROM sources","failed":"SELECT COUNT(*) FROM jobs WHERE state='failed'","partial":"SELECT COUNT(*) FROM jobs WHERE state='partial'"}.items()}
@app.get("/api/jobs")
def jobs():return rows("SELECT j.*,s.name AS source FROM jobs j LEFT JOIN sources s ON s.id=j.source_id ORDER BY j.id DESC LIMIT 100")
@app.get("/api/catalog")
def catalog(after:int=0,limit:int=100):return records(after,max(1,min(limit,1000)))
@app.get("/api/products")
def products(q:str="",limit:int=100):return rows("SELECT * FROM products WHERE name LIKE ? OR model LIKE ? ORDER BY id DESC LIMIT ?",("%"+q+"%","%"+q+"%",max(1,min(limit,1000))))
@app.get("/api/reviews")
def reviews():return rows("SELECT * FROM reviews WHERE state='pending' ORDER BY id DESC LIMIT 100")
class Resolve(BaseModel):
    product_id:int|None=None
    create_new:bool=False
    discard:bool=False
    corrected:dict|None=None
@app.post("/api/reviews/{id}",dependencies=[Depends(guard),Depends(catalog_write_guard)])
def resolve(id:int,b:Resolve):
    r=rows("SELECT * FROM reviews WHERE id=? AND state='pending'",(id,))
    if not r:raise HTTPException(404,"Review not found")
    r=r[0]
    if b.discard:
        with connect() as c:c.execute("UPDATE reviews SET state='discarded' WHERE id=?",(id,))
        return {"state":"discarded"}
    if (b.product_id is None)==(not b.create_new):raise HTTPException(400,"Choose exactly one existing product or create_new")
    try: result=ingest(r["source_id"],b.corrected if b.corrected is not None else json.loads(r["raw"]),selected=b.product_id,force_new=b.create_new)
    except ValueError as e:raise HTTPException(400,str(e))
    if result!="imported":raise HTTPException(400,"Record still invalid; correct its fields first")
    with connect() as c:c.execute("UPDATE reviews SET state='resolved' WHERE id=?",(id,))
    return {"state":"resolved"}
@app.post("/api/sync",dependencies=[Depends(guard)])
def queue_sync():
    if not os.getenv("LARAVEL_URL") or not os.getenv("LARAVEL_TOKEN"):raise HTTPException(400,"Configure Laravel endpoint and token")
    with connect() as c:return {"queued":bool(c.execute("INSERT OR IGNORE INTO jobs(kind) VALUES('sync')").rowcount)}
def export_rows(source_id=None):
    # One SQLite read transaction yields a consistent export while crawls continue.
    with connect() as c:
        c.execute("BEGIN")
        query=EXPORT_SQL
        params=()
        if source_id is not None:
            query+=" WHERE o.source_id=?"
            params=(source_id,)
        for row in c.execute(query+" ORDER BY o.id",params):
            item=dict(row)
            item["variant"]=json.loads(item["variant"])
            item["specifications"]=json.loads(item["specifications"])
            yield item

@app.get("/api/export/{fmt}")
def export(fmt:str):
    return export_file(fmt)

@app.get("/api/sources/{source_id}/export/{fmt}")
def source_export(source_id:int,fmt:str):
    source=rows("SELECT id,name FROM sources WHERE id=?",(source_id,))
    if not source:raise HTTPException(404,"Source not found")
    slug=re.sub(r"[^a-zA-Z0-9_-]+","-",source[0]["name"]).strip("-")[:80] or "source"
    return export_file(fmt,source_id,f"costbd-{slug}-{source_id}")

def export_file(fmt,source_id=None,prefix="costbd-catalog"):
    if fmt in ("sql","mysql"):
        fd,path=tempfile.mkstemp(prefix="costbd-mysql-",suffix=".sql")
        os.close(fd)
        try:
            write_snapshot(path,source_id)
        except Exception:
            Path(path).unlink(missing_ok=True)
            raise
        return FileResponse(path,media_type="application/sql",filename=("costbd-mysql.sql" if source_id is None else prefix+".sql"),
                            background=BackgroundTask(Path(path).unlink,missing_ok=True))
    if fmt=="json":
        def stream():
            yield "["
            first=True
            for r in export_rows(source_id):
                if not first:yield ","
                first=False;yield json.dumps(r,ensure_ascii=False)
            yield "]"
        mime="application/json"
    elif fmt=="csv":
        def stream():
            fields="product_id name brand model gtin variant category specifications offer_id source_id external_id store url price currency availability image_url updated_at".split()
            buf=io.StringIO();writer=csv.DictWriter(buf,fieldnames=fields);writer.writeheader();yield buf.getvalue()
            for r in export_rows(source_id):
                buf.seek(0);buf.truncate()
                r["variant"]=json.dumps(r["variant"],ensure_ascii=False)
                r["specifications"]=json.dumps(r["specifications"],ensure_ascii=False)
                # Prevent spreadsheet formula injection.
                r={k:("'"+v if isinstance(v,str) and v.lstrip().startswith(("=","+","-","@")) else v) for k,v in r.items()}
                writer.writerow(r);yield buf.getvalue()
        mime="text/csv"
    else:raise HTTPException(404,"Format not supported")
    # Materialize the consistent read in this request thread, then stream the
    # temporary file; SQLite cursors must not cross Starlette worker threads.
    fd,path=tempfile.mkstemp(prefix="costbd-export-",suffix="."+fmt)
    try:
        with os.fdopen(fd,"w",encoding="utf-8",newline="") as output:
            for chunk in stream():
                output.write(chunk)
    except Exception:
        Path(path).unlink(missing_ok=True)
        raise
    return FileResponse(path,media_type=mime,filename=f"{prefix}.{fmt}",
                        background=BackgroundTask(Path(path).unlink,missing_ok=True))
@app.get("/api/history/{offer_id}")
def history(offer_id:int):return rows("SELECT * FROM price_history WHERE offer_id=? ORDER BY id DESC LIMIT 1000",(offer_id,))
