import json, subprocess, sys, time
from app.db import connect,init
from app.sync import sync

def claim():
    now=int(time.time())
    with connect() as c:
        c.execute("BEGIN IMMEDIATE")
        # A single worker is expected; stale jobs are visible as failed.
        c.execute("UPDATE jobs SET state='failed',result='Worker interrupted or job timed out',finished_at=CURRENT_TIMESTAMP WHERE state='running' AND heartbeat<?",(now-3900,))
        for s in c.execute("SELECT id,interval_minutes FROM sources WHERE enabled=1 AND interval_minutes>0 AND next_run<=?",(now,)).fetchall():
            c.execute("INSERT OR IGNORE INTO jobs(source_id,kind) VALUES(?,'crawl')",(s["id"],))
            c.execute("UPDATE sources SET next_run=? WHERE id=?",(now+s["interval_minutes"]*60,s["id"]))
        j=c.execute("SELECT * FROM jobs WHERE state='queued' ORDER BY id LIMIT 1").fetchone()
        if j:
            c.execute("UPDATE jobs SET state='running',started_at=CURRENT_TIMESTAMP,heartbeat=? WHERE id=?",(now,j["id"]))
            return dict(j)
def crawl_outcome(returncode, summary):
    """Differentiate recoverable page skips from a failed or incomplete crawl."""
    if returncode or not isinstance(summary,dict) or not summary:
        return "failed","Crawler process failed or did not return a summary; inspect logs."
    imported=summary.get("imported",0)
    review=summary.get("review",0)
    skipped=summary.get("skipped",0)
    errors=summary.get("errors",0)
    blocked=summary.get("blocked",0)
    reason=summary.get("reason","unknown")
    counts=f"Imported: {imported} | Review: {review} | Skipped: {skipped} | Request errors: {errors} | Restricted: {blocked} | Stop reason: {reason}"
    if not (imported or review):
        return "failed","No records imported or queued for review. "+counts
    if skipped or errors or blocked or reason not in ("finished","closespider_pagecount"):
        return "partial","Crawl saved available records; some pages were skipped, restricted, failed, or the run stopped early. "+counts
    if reason=="closespider_pagecount":
        return "done","Configured page limit reached; more pages may remain. "+counts
    return "done","Crawl completed. "+counts

def execute(job):
    state="done"
    try:
        if job["kind"]=="sync":
            result=json.dumps(sync())
        else:
            p=subprocess.run([sys.executable,"-m","app.crawler",str(job["source_id"])],capture_output=True,text=True,timeout=3700)
            marker=[x for x in p.stdout.splitlines() if x.startswith("CRAWL_RESULT ")]
            summary=json.loads(marker[-1][13:]) if marker else {}
            state,message=crawl_outcome(p.returncode,summary)
            # Keep the summary visible even for long crawls; retain the latest logs.
            result=message+"\nCRAWL_RESULT "+json.dumps(summary)+"\n"+(p.stdout+"\n"+p.stderr)[-12000:]
    except Exception as e:
        state="failed";result=f"{type(e).__name__}: {e}"
    with connect() as c:
        c.execute("UPDATE jobs SET state=?,result=?,finished_at=CURRENT_TIMESTAMP WHERE id=?",(state,result,job["id"]))
def main():
    init()
    while True:
        job=claim()
        if job: execute(job)
        else: time.sleep(3)
if __name__=="__main__":main()
