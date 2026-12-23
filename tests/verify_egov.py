#!/usr/bin/env python3
"""一次情報との突き合わせ：ksharyo_seido.php の台数・日数・周期・施行日を、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が ksharyo_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)

php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "ksharyo_seido.php") + "'; echo json_encode(array('laws' => sy_laws(), 'k' => sy_kinds(),"
                      " 'c' => array('cars' => SY_MGR_CARS, 'bus' => SY_MGR_BUS_CAPACITY, 'sub' => SY_SUB_CARS, 'bike' => SY_BIKE_WEIGHT, 'notify' => SY_NOTIFY_DAYS, 'keep' => SY_ALC_KEEP_YEARS, 'vis' => SY_ALC_VISUAL_FROM, 'det' => SY_ALC_DETECTOR_FROM, 'early' => SY_SHAKEN_EARLY_MONTHS)), JSON_UNESCAPED_UNICODE);"],
                     capture_output=True, text=True, check=True)
S = json.loads(php.stdout)
C, K = S["c"], S["k"]
bad, n = [], [0]


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def flat(s):
    return re.sub(r"\s+", "", s)


ROOTS = {}


def law(key):
    if key not in ROOTS:
        d, r = load(EG / f"{S['laws'][key]['id']}.json")
        ROOTS[key] = (d["revision_info"]["law_revision_id"], r)
    return ROOTS[key][1]


def art(key, num, p=None):
    a = article(law(key), num)
    if a is None:
        return ""
    if p is None:
        return flat(txt(a))
    return "".join(flat(txt(x)) for x in a.iter("Paragraph") if x.get("Num") == str(p))


def suppl(key, amend_prefix):
    for sp in law(key).iter("SupplProvision"):
        if (sp.get("AmendLawNum") or "").startswith(amend_prefix):
            return flat(txt(sp))
    return ""


KAN = {1: "一", 2: "二", 3: "三", 5: "五", 6: "六", 11: "十一", 12: "十二", 15: "十五", 20: "二十"}

print("■ 版（ksharyo_seido.php の sy_laws と e-Gov の現行の版）")
for k, l in S["laws"].items():
    law(k)
    check(f"{l['name']}：{ROOTS[k][0]}", ROOTS[k][0] == l["ver"])

print("■ 安全運転管理者（道路交通法 第74条の3・規則 第9条の8〜第9条の11）")
t = art("dokokis", "9_8", 1)
check(f"規則 第9条の8第1項：乗車定員{C['bus']}人以上は1台、その他は{C['cars']}台", f"乗車定員が{KAN[C['bus']]}人以上の自動車にあつては一台、その他の自動車にあつては{KAN[C['cars']]}台" in t)
check(f"規則 第9条の8第2項：副は{C['sub']}台", f"{KAN[C['sub']]}台とする" in art("dokokis", "9_8", 2))
check(f"規則 第9条の8第3項：自動二輪は{C['bike']}台", "〇・五台として計算" in art("dokokis", "9_8", 3) and C["bike"] == 0.5)
t = art("dokokis", "9_11")
check("規則 第9条の11：20台以上40台未満は1人、40台以上は加算", "二十台以上四十台未満" in t and "一人" in t and "四十台以上" in t and "加算" in t)
check(f"道路交通法 第74条の3第5項：選任・解任の届出は{C['notify']}日以内", f"選任した日から{KAN[C['notify']]}日以内" in art("dokoho", "74_3", 5) and "解任したときも、同様とする" in art("dokoho", "74_3", 5))
check("道路交通法 第74条の3第1項：自動車運送事業者を除く", "自動車運送事業者" in art("dokoho", "74_3", 1) and "除く" in art("dokoho", "74_3", 1))
t = art("dokokis", "9_10")
check("規則 第9条の10第6号：運転しようとする・終了した運転者に目視等とアルコール検知器で確認", "運転しようとする運転者及び運転を終了した運転者" in t and "目視等で確認するほか、アルコール検知器" in t)
check(f"規則 第9条の10第7号：記録を{C['keep']}年間保存・検知器を常時有効に保持", f"その記録を{KAN[C['keep']]}年間保存し" in t and "アルコール検知器を常時有効に保持" in t)
check(f"施行日：令和3年内閣府令第68号は令和4年4月1日（{C['vis']}）", "令和四年四月一日から施行" in suppl("dokokis", "令和三年一一月一〇日") and C["vis"] == "2022-04-01")
check(f"施行日：令和5年内閣府令第62号は令和5年12月1日（{C['det']}）", "令和五年十二月一日から施行" in suppl("dokokis", "令和五年八月一五日") and C["det"] == "2023-12-01")

print("■ 車検（道路運送車両法 第61条・規則 第37条・第44条）")
t1, t2 = art("sharyo", "61", 1), art("sharyo", "61", 2)
check("第61条第1項：貨物・省令の自家用は1年、その他は2年", "貨物の運送の用に供する自動車及び国土交通省令で定める自家用自動車であつて、検査対象軽自動車以外のものにあつては一年、その他の自動車にあつては二年" in t1)
check("第61条第2項第1号：車両総重量8トン未満の貨物は初回2年", "車両総重量八トン未満の貨物の運送の用に供する自動車" in t2 and "二年" in t2)
check("第61条第2項第2号：自家用乗用自動車は初回3年", "自家用乗用自動車" in t2 and "三年" in t2)
check("規則 第37条第1項：乗車定員11人以上の自家用は1年の区分", "乗車定員十一人以上の自家用自動車" in art("shakis", "37"))
check(f"規則 第44条：満了の{C['early']}か月前から満了日までの継続検査は満了日の翌日から", "満了する日の二月前から当該期間が満了する日までの間に継続検査" in art("shakis", "44") and "満了する日の翌日" in art("shakis", "44"))
for key, want in (("jouyou", (24, 36)), ("kei_jouyou", (24, 36)), ("kamotsu", (12, 24)), ("kei_kamotsu", (24, 24)), ("heavy", (12, 12)), ("bus", (12, 12))):
    check(f"区分 {K[key]['name']}：車検 {want[0]}か月・初回 {want[1]}か月", (K[key]["shaken"], K[key]["first"]) == want)

print("■ 定期点検（道路運送車両法 第48条・自動車点検基準 第3条）")
t = art("sharyo", "48", 1)
check("第48条第1項：事業用・8トン以上の自家用など3月、省令の自家用6月、その他1年", "車両総重量八トン以上の自家用自動車その他の国土交通省令で定める自家用自動車三月" in t and "六月" in t and "前二号に掲げる自動車以外の自動車一年" in t)
t = art("tenken", "3", 1)
check("点検基準 第3条第1項：8トン以上・乗車定員11人以上の自家用は3月の区分", "車両総重量八トン以上の自家用自動車" in t and "乗車定員十一人以上の自家用自動車" in t)
check("点検基準 第3条第3項第3号：貨物の自家用普通・小型は6月の区分", "貨物の運送の用に供する自家用普通自動車及び小型自動車" in art("tenken", "3", 3))
for key, want in (("jouyou", 12), ("kei_jouyou", 12), ("kamotsu", 6), ("kei_kamotsu", 12), ("heavy", 3), ("bus", 3), ("bike", 12)):
    check(f"区分 {K[key]['name']}：定期点検 {want}か月", K[key]["tenken"] == want)
check("第47条の2第2項：第48条第1項第1号・第2号の車は1日1回運行の前に日常点検", "一日一回、その運行の開始前" in art("sharyo", "47_2", 2))

print("■ 民法")
check("第143条：年・月の期間は暦に従い、起算日に応当する日の前日に満了", "暦に従って計算する" in art("minpo", "143") and "起算日に応当する日の前日に満了する" in art("minpo", "143"))

print()
print(f"NG {len(bad)}/{n[0]}" if bad else f"すべて OK（{n[0]}件）")
sys.exit(1 if bad else 0)
