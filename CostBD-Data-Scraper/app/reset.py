"""Reset only this scraper's local SQLite catalog."""
from app.db import connect

class ActiveJobsError(Exception):
    pass

def reset_data(*, delete_sources=False):
    with connect() as c:
        # Serialize with the worker's claim transaction: no queued or running
        # job can be missed between the check and deletion.
        c.execute("BEGIN IMMEDIATE")
        if c.execute("SELECT 1 FROM jobs WHERE state IN ('queued','running') LIMIT 1").fetchone():
            raise ActiveJobsError("Wait for queued/running crawl or sync jobs to finish before resetting.")
        deleted={}
        for table in ("price_history","offers","reviews","products","jobs"):
            deleted[table]=c.execute("DELETE FROM "+table).rowcount
        if delete_sources:
            deleted["sources"]=c.execute("DELETE FROM sources").rowcount
            paused=0
        else:
            # Keep authorization, source URLs, mappings and enabled state.
            # Switch schedules to manual to prevent immediate repopulation.
            paused=c.execute("UPDATE sources SET interval_minutes=0,next_run=0 WHERE interval_minutes>0").rowcount
            deleted["sources"]=0
        remaining=c.execute("SELECT COUNT(*) FROM sources").fetchone()[0]
        return {"deleted":deleted,"sources_remaining":remaining,"schedules_paused":paused}
