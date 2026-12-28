"""Offline parser preview for one saved, authorized HTML details page."""
import argparse,json
from pathlib import Path
from scrapy.http import HtmlResponse
from app.deep import extract
def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("html")
    p.add_argument("config")
    p.add_argument("--url",required=True)
    args=p.parse_args()
    response=HtmlResponse(url=args.url,body=Path(args.html).read_bytes(),encoding="utf-8")
    config=json.loads(Path(args.config).read_text())
    print(json.dumps(extract(response,config),ensure_ascii=False,indent=2))
if __name__=="__main__": main()
