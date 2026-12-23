<?php
// デモのトップ：Kurage 社用車台帳 の説明。台帳の画面は ksharyo.php
$base = is_file(__DIR__ . '/ksharyo_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/ksharyo_seido.php';
$url = 'https://proto.exbridge.jp/ksharyo/';
$kapp = 'ad788d4ece251e08';
$title = '社用車管理とアルコールチェック記録簿のシステム｜車検・点検の期限と安全運転管理者を取引先ごとに（Kurage 社用車台帳）';
$desc = '自動車整備工場が取引先の社用車をまとめて預かるための台帳システムのデモです。取引先の会社ごとに車検の満了日・定期点検・任意保険・リース、運転者の免許の有効期限、安全運転管理者の選任と届出、アルコール検知器、酒気帯びの確認の記録（アルコールチェック）を管理し、期限の一覧・月次の報告・記録簿の印刷・CSV を出します。取引先はスマホで記録できます。';
$share = '【Kurage 社用車台帳】整備工場が取引先の社用車の車検・点検・アルコールチェックをまとめて管理。台数と日数は e-Gov で確かめた条文の値だけ。';
$K = sy_kinds();
$faq = array(
    array('白ナンバーの会社もアルコールチェックが要りますか？', '乗車定員11人以上の自動車を1台以上、またはその他の自動車を5台以上（自動二輪車は1台を0.5台）使う「使用の本拠」ごとに、安全運転管理者を選ぶことになっています（道路交通法 第74条の3・道路交通法施行規則 第9条の8）。安全運転管理者は、運転しようとする運転者と運転を終えた運転者の酒気帯びの有無を、目視等とアルコール検知器で確かめ、記録を1年間保存します（規則 第9条の10第6号・第7号）。検知器による確認は令和5年12月1日から始まりました（警察庁の公表）。台帳は本拠ごとに台数を数え、選ぶ目安を出します。'),
    array('アルコールチェックの記録には何を書きますか？', '様式は決まっていませんが、警察庁の通達では、確認者名、運転者、自動車登録番号又は識別記号、確認の日時、確認の方法（アルコール検知器の使用の有無・対面でない場合は具体的方法）、酒気帯びの有無、指示事項、その他必要な事項を記録するとされています（神奈川県警察などが公表）。台帳の記録の画面と記録簿の印刷は、この項目を見出しにしています。'),
    array('副安全運転管理者は何人要りますか？', '20台以上の本拠は副安全運転管理者も選びます。20台以上40台未満は1人、40台以上は20台ごとに1人を足します（規則 第9条の8第2項・第9条の11）。選任と解任は、その日から15日以内に本拠を管轄する公安委員会に届け出ます（道路交通法 第74条の3第5項）。台帳は要る人数の目安と、届出がまだのものを一覧にします。'),
    array('車検と法定点検の周期は？', '自家用乗用車は車検が2年（新車の初回は3年）・定期点検が1年ごと、車両総重量8トン未満の自家用の貨物車は車検が1年（初回2年）・定期点検が6か月ごと、8トン以上の自家用の貨物車や乗車定員11人以上の自家用車は車検が1年・定期点検が3か月ごとです（道路運送車両法 第61条・第48条・自動車点検基準 第3条など）。台帳は車検証の満了日を正とし、区分の年数は次の満了日の目安にだけ使います。'),
    array('取引先の担当者は何を見られますか？', '取引先ごとに合言葉を決めると、その会社の安全運転管理者はスマホで入って、アルコールチェックを記録する画面と、その会社のこの月の記録だけを見られます。車両の台帳や他の取引先の情報は見えず、記録を直したり消したりもできません（直すのは整備工場の画面から）。'),
    array('整備工場にとって、どんな仕事になりますか？', '車検・点検の時期を取引先より先に知って案内でき、任意保険やリースの満了、免許の期限、安全運転管理者の届出まで一緒に見る「社用車の管理の代行」をサービスにできます。月次の報告は取引先ごとに印刷して渡せます。料金や契約の決め方は各工場で決めてください。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 社用車台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'ksharyo-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 社用車台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>ksharyo-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>ksharyo-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#1d5fa8;--bd:#164a84;--ink:#16202b;--mut:#5a6676;--line:#dbe3ec;--paper:#f4f7fb}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e4edf8;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d4d2}
.pshare .btn.xb{background:#17201f;color:#fff;border-color:#17201f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(23,32,31,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3634}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e4edf8;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#eaf1f8}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3634}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 社用車台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">自動車整備工場の方へ</span>
    <h1>取引先の社用車の車検・点検・アルコールチェックを、会社ごとに1つの台帳で預かる。</h1>
    <p class="lead">取引先の会社ごとに、車両の車検の満了日・定期点検・任意保険・リース、運転者の免許の有効期限、安全運転管理者の選任と届出、アルコール検知器を記録します。取引先の安全運転管理者はスマホで酒気帯びの確認を記録し、整備工場は期限の近いものと記録の漏れを一覧で見て、毎月の報告を印刷して渡せます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-ksharyo'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-ksharyo') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="ksharyo.php">デモを開く</a><a class="btn ghost" href="ksharyo.php?p=rec&amp;co=1">スマホの記録の画面</a></div>
    <p class="hint">デモには、架空の整備工場と取引先3社の見本（車両30台あまり・車検や点検の期限が過ぎた例・安全運転管理者が足りない営業所・届出がまだの副安全運転管理者・直近のアルコールチェックの記録と漏れの例）が入っています。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">車両台帳</span><h3>車検・点検・保険・リース</h3><p>登録番号・区分・車検証の満了日・前回の定期点検・任意保険の満期・リースの満了を取引先ごとに記録。車検や点検をしたら記録を足すと、満了日と次の点検の目安が直ります。</p></div>
  <div class="card"><span class="tag">安全運転管理者</span><h3>台数と選任・届出</h3><p>使用の本拠ごとに台数（自動二輪は0.5台）を数え、安全運転管理者・副安全運転管理者が要る目安と、選任・解任の届出（15日以内）がまだのものを出します。</p></div>
  <div class="card"><span class="tag">アルコールチェック</span><h3>スマホで記録・1年保存</h3><p>運転の前と後に、運転者・車両・確認した人・方法・検知器の使用・酒気帯びの有無・指示事項を記録。運転のあとの記録が無い日や、検知器を使っていない記録を拾います。</p></div>
  <div class="card"><span class="tag">運転者・検知器</span><h3>免許の期限と検知器の交換</h3><p>運転者の免許証の有効期限と、アルコール検知器の交換・校正の目安の日を記録し、近いものを一覧にします。</p></div>
  <div class="card"><span class="tag">月次の報告</span><h3>取引先に渡す1枚</h3><p>翌月末までの期限、この月の車検・点検・整備、免許の期限、安全運転管理者の状況、アルコールチェックの件数と漏れを、取引先ごとに印刷できます。記録簿の印刷も。</p></div>
  <div class="card"><span class="tag">CSV・AI</span><h3>書き出しと読むだけの窓口</h3><p>車両・運転者・記録・期限を CSV で書き出し。Claude などから読む MCP の窓口は読むだけで、期限のお知らせのメールの下書きを作れます（送るのは人）。</p></div>
</div></section>

<section><h2>車検と定期点検の周期（条文で確かめた値）</h2>
<div class="scroll-x"><table><tr><th>区分</th><th>車検</th><th>初めての車検証</th><th>定期点検</th></tr>
<?php foreach ($K as $k): if (!$k['shaken'] && !$k['tenken']) continue; ?><tr><td><?= e($k['name']) ?></td><td><?= $k['shaken'] ? e($k['shaken'] / 12) . '年' : '車検証のとおり' ?></td><td><?= $k['first'] ? e($k['first'] / 12) . '年' : '—' ?></td><td><?= $k['tenken'] ? e($k['tenken']) . 'か月ごと' : '—' ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">道路運送車両法 第61条・第48条、道路運送車両法施行規則 第37条、自動車点検基準 第3条を e-Gov 法令API で取り、試験で突き合わせています。幼児の送迎・レンタカー・特種用途などは区分が違うので、車検証と点検整備記録簿のとおりに入れます。</p>
</section>

<section><h2>安全運転管理者とアルコールチェックの決まり</h2>
<div class="scroll-x"><table><tr><th>こと</th><th>決まり</th><th>根拠</th></tr>
<tr><td>選ぶ本拠</td><td>乗車定員11人以上の自動車1台以上、またはその他の自動車<?= (int)SY_MGR_CARS ?>台以上（自動二輪は0.5台）</td><td>道路交通法 第74条の3・規則 第9条の8</td></tr>
<tr><td>副安全運転管理者</td><td>20台以上40台未満で1人、以後20台ごとに1人</td><td>規則 第9条の8第2項・第9条の11</td></tr>
<tr><td>届出</td><td>選任・解任の日から<?= (int)SY_NOTIFY_DAYS ?>日以内に公安委員会へ</td><td>道路交通法 第74条の3第5項</td></tr>
<tr><td>酒気帯びの確認</td><td>運転しようとする運転者と運転を終えた運転者に、目視等とアルコール検知器で</td><td>規則 第9条の10第6号</td></tr>
<tr><td>記録と保存</td><td>確認の内容を記録し<?= (int)SY_ALC_KEEP_YEARS ?>年間保存。検知器を常に有効に保つ</td><td>規則 第9条の10第7号</td></tr>
<tr><td>始まった日</td><td>目視等と記録は令和4年4月1日、検知器は令和5年12月1日から</td><td>改正府令の附則・警察庁の公表</td></tr>
</table></div>
<p class="hint">台帳の表示は目安です。安全運転管理者を選ぶ義務とアルコールチェックの義務を負うのは車の使用者（取引先の会社）で、最終判断も使用者が行います。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>取引先と車を入れる</h3><p>取引先・使用の本拠・車両・運転者・安全運転管理者・検知器を入れ、取引先ごとに記録の合言葉を決めます。</p></div>
  <div class="card"><h3>取引先が毎日記録する</h3><p>取引先の安全運転管理者は、スマホで運転の前と後のアルコールチェックを記録します。</p></div>
  <div class="card"><h3>整備工場が期限を追う</h3><p>期限の一覧で車検・点検・保険・免許・届出を追って案内し、月末に月次の報告を印刷して渡します。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>判断と届出はしません</h3><p>安全運転管理者を誰にするか、運転させてよいかを決めるのは使用者です。公安委員会への届出や車検の申請もしません。台帳は記録と期限をそろえます。</p></div>
  <div class="card rule"><h3>検知器や車検証とはつながりません</h3><p>検知器の測定値や電子車検証の読み取りの機器とはつながりません。数値と日付は人が入れます。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の工場で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの顧客の車両の一覧（Excel など）の取り込みや、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=ksharyo-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=ksharyo-demo&amp;subject=<?= rawurlencode('「Kurage 社用車台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの整備工場・取引先・人・登録番号は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
