#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと kjumoku が使う法令を全部）"""
import concurrent.futures as cf
import pathlib
import sys
import urllib.request

OUT = pathlib.Path(__file__).resolve().parent.parent / "outputs" / "egov"
LAWS = {
    "129AC0000000089": "民法",
    "331AC0000000079": "都市公園法",
    "333AC0000000056": "学校保健安全法",
    "333M50000080018": "学校保健安全法施行規則",
    "337AC0000000069": "建物の区分所有等に関する法律",
    "337AC1000000142": "都市の美観風致を維持するための樹木の保存に関する法律",
    "347AC0000000057": "労働安全衛生法",
    "347CO0000000318": "労働安全衛生法施行令",
    "347M50002000032": "労働安全衛生規則",
    "323AC0000000082": "農薬取締法",
    "415M60001200005": "農薬を使用する者が遵守すべき基準を定める省令",
    "335AC0000000105": "道路交通法",
    "324AC0000000100": "建設業法",
    "331CO0000000273": "建設業法施行令",
}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "law-verify/0.1"})
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


def fetch_all(ids):
    with cf.ThreadPoolExecutor(3) as ex:
        list(ex.map(fetch, ids))


if __name__ == "__main__":
    fetch_all(sys.argv[1:] or LAWS); print("ok")
