#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと ksharyo が使う法令を全部）"""
import pathlib
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"
LAWS = {
    "335AC0000000105": "道路交通法",
    "335M50000002060": "道路交通法施行規則",
    "326AC0000000185": "道路運送車両法",
    "326M50000800074": "道路運送車両法施行規則",
    "326M50000800070": "自動車点検基準",
    "129AC0000000089": "民法",
}
UA = {"User-Agent": "ksharyo-verify/0.1"}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers=UA)
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=90).read())


if __name__ == "__main__":
    for i in sys.argv[1:] or LAWS:
        fetch(i)
        print(i, LAWS.get(i, ""))
