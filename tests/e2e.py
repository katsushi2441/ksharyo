#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ 取引先 → 車両 → 車検を記録（満了日が直る）→ 運転者 → アルコールチェック（漏れ・あり）
  → スマホで記録（スマホ幅）→ 期限の一覧 → 月次の報告 → 印刷（報告・記録簿・期限・車両。PNG と PDF）→ CSV → 決まりと出どころ
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → 取引先と記録の合言葉 → 取引先の合言葉で入る（記録の画面だけ・他社は選べない）
  → 合言葉を変えると入り直し → AI の窓口（?api=mcp）を合言葉あり・なしで
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18406/ksharyo.php --plain http://127.0.0.1:18408/ksharyo.php
公開したデモは  /usr/bin/python3 tests/e2e.py https://proto.exbridge.jp/ksharyo/ksharyo.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
import pathlib
import re
import sys
import urllib.error
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18406/ksharyo.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def has(page, text):
    return text in page.inner_text("body")


def errs(page):
    t = page.content()
    return bool(re.search(r"Fatal error|Warning:|Notice:|Deprecated:|Uncaught", t))


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", user_agent="Mozilla/5.0 (X11; Linux x86_64) e2e-browser")
    page = ctx.new_page()
    print("■ デモ")
    page.goto(LP); page.wait_for_load_state("networkidle")
    check("説明のページの題名", "社用車管理とアルコールチェック記録簿" in page.title(), True)
    check("説明のページは noindex でない", page.locator('meta[name=robots]').get_attribute("content"), "index,follow,max-image-preview:large")
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)
    page.goto(URL)
    check("ホーム：取引先3社", all(has(page, x) for x in ("見本商事株式会社（架空）", "くらげ設備工業株式会社（架空）", "見本ケアサービス合同会社（架空）")), True)
    check("ホーム：デモの案内", has(page, "これはデモです"), True)
    check("ホーム：エラーなし", errs(page), False)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)
    page.click("text=見本商事株式会社（架空）")
    check("取引先：港営業所は安全運転管理者が足りない", has(page, "安全運転管理者が選ばれていない（乗車定員11人以上の車がある）"), True)
    page.screenshot(path=str(SHOTS / "e2e_03_company.png"), full_page=True)
    page.goto(URL + "?p=vehicles")
    check("車両：一覧が出る", has(page, "見本 300 あ 10-01"), True)
    page.screenshot(path=str(SHOTS / "e2e_04_vehicles.png"), full_page=True)
    page.click("text=見本 300 あ 10-01")
    check("車両：車検の満了を過ぎた", has(page, "日過ぎた"), True)
    page.click("text=＋ 車検・点検・整備を記録")
    hint = page.inner_text(".info")
    check("車検の記録：次の満了日の目安が出る", "今日受けたときの目安は" in hint, True)
    page.select_option("#f_kind", "shaken")
    page.fill("#f_new_shaken_until", "2028-12-24"); page.fill("#f_note", "継続検査（e2e）")
    page.screenshot(path=str(SHOTS / "e2e_05_work_form.png"), full_page=True)
    page.click("button:has-text('保存')")
    check("車検の記録：車両の満了日が直る", has(page, "2028-12-24"), True)
    check("車検の記録：記録に出る", has(page, "継続検査（e2e）"), True)
    page.goto(URL + "?p=drivers")
    check("運転者：免許の期限を過ぎた人", has(page, "海月 二番"), True)
    page.screenshot(path=str(SHOTS / "e2e_06_drivers.png"), full_page=True)
    page.goto(URL + "?p=checks&co=1")
    check("記録：運転のあとが無い日の注意", has(page, "同じ日の運転のあとの記録が無い"), True)
    check("記録：酒気帯びありの注意", has(page, "酒気帯び「あり」の記録が 1件"), True)
    check("記録：検知器を使っていない注意", has(page, "アルコール検知器を使った印が無い記録"), True)
    page.screenshot(path=str(SHOTS / "e2e_07_checks.png"), full_page=True)
    # スマホで記録
    m = b.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, is_mobile=True, has_touch=True, locale="ja-JP", user_agent="Mozilla/5.0 (iPhone) e2e-browser")
    m.add_cookies(ctx.cookies())
    mp = m.new_page(); mp.goto(URL + "?p=rec&co=1")
    check("スマホ：横にはみ出さない", mp.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_rec.png"), full_page=True)
    mp.click(".choice label:has-text('運転の前')"); mp.select_option("#f_driver_id", label="見本 運転太郎"); mp.select_option("#f_vehicle_id", index=1)
    mp.click(".choice label:has-text('なし')"); mp.fill("input[name=checker]", "見本 管理一郎"); mp.fill("input[name=value]", "0.00 mg/L")
    mp.click("button:has-text('記録する')")
    check("スマホ：記録しました", has(mp, "記録しました。"), True)
    check("スマホ：今日の記録が1件", "今日の記録（1件）" in mp.inner_text("body"), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_rec_done.png"), full_page=True)
    mp.click("button:has-text('記録する')")
    check("スマホ：前か後かを選ばないと送れない（required）", mp.evaluate("document.querySelector('input[name=timing]').validity.valid"), False)
    for name, path in (("home", ""), ("due", "?p=due"), ("report", "?p=report&co=1"), ("company", "?p=company&id=2")):
        mp.goto(URL + path); mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
        check(f"スマホ：{name} 横にはみ出さない", mp.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"), True)
    m.close()
    page.goto(URL + "?p=due")
    check("期限の一覧：届出がまだ", has(page, "海月 補佐"), True)
    page.screenshot(path=str(SHOTS / "e2e_08_due.png"), full_page=True)
    page.goto(URL + "?p=report&co=1")
    check("月次の報告：5つの見出し", all(has(page, x) for x in ("1. 期限", "2. この月の車検", "3. 運転者の免許", "4. 安全運転管理者", "5. アルコールチェック")), True)
    page.screenshot(path=str(SHOTS / "e2e_09_report.png"), full_page=True)
    for f, q, size in (("report", "&co=1", "A4"), ("checks", "&co=1", "A4 landscape"), ("due", "", "A4"), ("vehicles", "&co=2", "A4 landscape")):
        page.goto(URL + "?p=print&f=" + f + q)
        check(f"印刷 {f}：エラーなし", errs(page), False)
        page.screenshot(path=str(PRINT / f"{f}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{f}.pdf"), format="A4", landscape="landscape" in size, print_background=True)
        if f == "checks":
            check("記録簿：記録事項の見出し", all(has(page, x) for x in ("確認者名", "自動車登録番号", "確認の方法", "検知器の使用", "酒気帯びの有無", "指示事項")), True)
    for t in ("vehicles", "drivers", "checks", "due"):
        r = ctx.request.get(URL + "?p=csv&t=" + t + "&co=1")
        body = r.body()
        check(f"CSV {t}：BOM つき", body[:3] == b"\xef\xbb\xbf" and r.status == 200, True)
    page.goto(URL + "?p=rules")
    check("決まり：e-Gov の版", has(page, "335M50000002060_20260901_506M60000002067"), True)
    page.screenshot(path=str(SHOTS / "e2e_10_rules.png"), full_page=True)
    r = ctx.request.post(URL + "?api=mcp", data="{}", headers={"X-KSHARYO-Token": "x"})
    check("デモでは AI の窓口は閉じている", r.status, 404)
    ctx.close()

    if PLAIN:
        print("■ 普通の置き場")
        c = b.new_context(locale="ja-JP"); pg = c.new_page()
        pg.goto(PLAIN)
        check("ログイン前はログインの画面", has(pg, "合言葉"), True)
        check("noindex", pg.locator('meta[name=robots]').get_attribute("content"), "noindex")
        pg.fill("input[name=pass]", "localtest"); pg.click("button:has-text('入る')")
        check("整備工場の合言葉で入れた", has(pg, "取引先の社用車の台帳"), True)
        pg.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)
        def new_company(name, pw):
            pg.goto(PLAIN + "?p=company_edit"); pg.fill("#f_name", name); pg.fill("input[name=rec_pass]", pw); pg.click("button:has-text('保存')")
            return int(re.search(r"id=(\d+)", pg.url).group(1))
        a = new_company("試験A運輸（e2e）", "a-kaisha-pass"); bb = new_company("試験B商事（e2e）", "b-kaisha-pass")
        for cid, nm in ((a, "試験A 運転"), (bb, "試験B 運転")):
            pg.goto(PLAIN + f"?p=driver_edit&co={cid}"); pg.fill("#f_name", nm); pg.click("button:has-text('保存')")
            pg.goto(PLAIN + f"?p=vehicle_edit&co={cid}"); pg.fill("#f_plate", nm + " 号車"); pg.select_option("#f_kind", "jouyou"); pg.click("button:has-text('保存')")
        pg.goto(PLAIN + f"?p=company_edit&id={a}"); pg.fill("input[name=rec_pass]", "a-kaisha-pass"); pg.click("button:has-text('保存')")
        pg.goto(PLAIN + f"?p=company_edit&id={bb}"); pg.fill("input[name=rec_pass]", "a-kaisha-pass"); pg.click("button:has-text('保存')")
        check("ほかの取引先と同じ合言葉は使えない", has(pg, "ほかの取引先と同じ合言葉は使えません"), True)
        co = b.new_context(locale="ja-JP"); cp = co.new_page(); cp.goto(PLAIN)
        cp.fill("input[name=pass]", "a-kaisha-pass"); cp.click("button:has-text('入る')")
        check("取引先の合言葉で記録の画面に入る", has(cp, "試験A運輸（e2e）") and has(cp, "アルコールチェックを記録"), True)
        cp.goto(PLAIN + "?p=vehicles")
        check("取引先は車両の台帳を開けない（記録の画面になる）", has(cp, "アルコールチェックを記録") and not has(cp, "使っていない車も"), True)
        opts = cp.locator("#f_driver_id option").all_inner_texts()
        check("取引先の選ぶ欄は自分の会社の運転者だけ", ("試験A 運転" in opts, "試験B 運転" in opts), (True, False))
        bd = cp.evaluate("""async () => { const f = document.querySelector('form[method=post]'); const d = new FormData(f);
            d.set('timing','before'); d.set('result','none'); d.set('checker','試験'); d.set('co','%d');
            const sel = document.querySelector('#f_vehicle_id'); d.set('vehicle_id', sel.options[1].value);
            const r = await fetch(f.action, {method:'POST', body:d}); return await r.text(); }""" % bb)
        cp.goto(PLAIN + "?p=rec")
        check("会社を書き換えて送っても、自分の会社に入る", has(cp, "今日の記録（0件）"), True)
        check("運転者を選ばないと止まる", "運転者を選んでください" in bd, True)
        cp.select_option("#f_driver_id", label="試験A 運転"); cp.select_option("#f_vehicle_id", index=1); cp.click(".choice label:has-text('運転の前')"); cp.click(".choice label:has-text('なし')"); cp.fill("input[name=checker]", "試験 管理"); cp.click("button:has-text('記録する')")
        check("取引先が記録できた", has(cp, "今日の記録（1件）"), True)
        check("取引先の画面には直すリンクが無い", cp.locator("a[href*=check_edit]").count(), 0)
        pg.goto(PLAIN + f"?p=checks&co={bb}")
        check("B社には記録が入っていない", has(pg, "この月の記録はありません"), True)
        pg.goto(PLAIN + f"?p=company_edit&id={a}"); pg.fill("input[name=rec_pass]", "a-kaisha-pass-2"); pg.click("button:has-text('保存')")
        cp.goto(PLAIN + "?p=rec")
        check("合言葉を変えると取引先は入り直し", has(cp, "ログイン"), True)
        def mcp(tok, body):
            rq = urllib.request.Request(PLAIN + "?api=mcp", data=json.dumps(body).encode(), headers={"X-KSHARYO-Token": tok, "Content-Type": "application/json"})
            try:
                with urllib.request.urlopen(rq) as r:
                    return r.status, json.loads(r.read())
            except urllib.error.HTTPError as e:
                return e.code, json.loads(e.read())
        check("AI の窓口：合言葉なしは 401", mcp("bad", {"cmd": "summary"})[0], 401)
        st, js = mcp("testtoken123", {"cmd": "checks", "args": {"company_id": a}})
        check("AI の窓口：記録を読める", (st, len(js["result"]["records"])), (200, 1))
        st, js = mcp("testtoken123", {"cmd": "draft_notice", "args": {"company_id": a}})
        check("AI の窓口：下書きは送らない", (st, js["result"]["draft"]), (200, True))
        co.close(); c.close()
    b.close()

print()
print(f"NG {len(errors)}/{n[0]}: {errors}" if errors else f"すべて OK（{n[0]}件）")
sys.exit(1 if errors else 0)
