#!/usr/bin/env python3
"""一次情報との突き合わせ：kjumoku_seido.php の決まりの文を、e-Gov 法令API v2 の条文と版、国土交通省の指針・参考資料・街路樹のガイドラインで確かめる。
  /usr/bin/python3 tests/verify_egov.py          （取り直して outputs/ に置く。pdftotext が要る）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kjumoku_seido.php と違えば NG にする（条文を読み直して、seido と data/NOTICE.md を直す）。"""
import json
import pathlib
import re
import subprocess
import sys
import unicodedata
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch_all  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"; GOV = ROOT / "outputs" / "gov"; GOV.mkdir(parents=True, exist_ok=True)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kjumoku_seido.php") + "'; echo json_encode(array('laws' => jm_laws(), 'src' => jm_sources(), 'rules' => jm_rule_rows(), 'items' => jm_items()), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); bad, n = [], [0]
FILES = {"shishin": S["src"][0][1], "sankou": S["src"][1][1], "r8": S["src"][2][1]}
if "--cache" not in sys.argv:
    fetch_all(LAWS)
    for f, u in FILES.items():
        req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (law verify)"})
        (GOV / f"{f}.pdf").write_bytes(urllib.request.urlopen(req, timeout=90).read())
        subprocess.run(["pdftotext", "-layout", str(GOV / f"{f}.pdf"), str(GOV / f"{f}.txt")], check=True)


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def has(what, text, *words):
    miss = [w for w in words if unicodedata.normalize("NFKC", w) not in text]
    check(what + (f"（無い: {miss}）" if miss else ""), not miss)


def flat(f):
    s = unicodedata.normalize("NFKC", (GOV / f"{f}.txt").read_text(encoding="utf-8", errors="replace"))
    s = re.sub(r"\n\s*-?\s*\d+\s*-?\s*\n", "\n", s.replace("\f", "\n"))   # ページの番号
    return re.sub(r"\s+", "", s)


print("■ 法令の版（e-Gov）")
R = {}
for x in S["laws"]:
    d, r = load(EG / f"{x['id']}.json"); R[x["id"]] = r; i = d["revision_info"]
    check(f"{x['name']} の版が {x['ver']}・いま施行されている", i["law_revision_id"] == x["ver"] and i.get("current_revision_status") == "CurrentEnforced")


def art(law, num):
    a = article(R[law], num); return unicodedata.normalize("NFKC", re.sub(r"\s+", "", txt(a))) if a is not None else ""


print("■ 条文")
MP, TP, GH, GK, KU, JH, AE, AR, AK, NO, NS, DK, KG, KR = (x["id"] for x in S["laws"])
has("民法 第717条 竹木の栽植・支持の瑕疵、占有者と所有者", art(MP, "717"), "竹木の栽植又は支持に瑕疵がある場合について準用する", "占有者は、被害者に対してその損害を賠償する責任を負う", "損害の発生を防止するのに必要な注意をしたときは、所有者がその損害を賠償")
has("民法 第233条 枝と根", art(MP, "233"), "その枝を切除させることができる", "相当の期間内に切除しないとき", "所有者を知ることができず", "急迫の事情があるとき", "その根を切り取ることができる")
has("都市公園法 第2条 公園施設", art(TP, "2"), "公園施設")
has("学校保健安全法 第27条 施設と設備の安全点検", art(GH, "27"), "施設及び設備の安全点検", "計画を策定し")
has("同 施行規則 第28条 毎学期1回以上", art(GK, "28"), "児童生徒等が通常使用する施設及び設備の異常の有無", "毎学期一回以上", "系統的に行わなければならない")
has("区分所有法 第18条 管理は集会の決議・保存行為は各共有者", art(KU, "18"), "集会の決議で決する", "保存行為は、各共有者がすることができる", "規約で別段の定め")
has("区分所有法 第21条 共有の敷地に準用", art(KU, "21"), "敷地", "準用する")
has("樹木保存法 第2条・第5条・第6条", art(JH, "2") + art(JH, "5") + art(JH, "6"), "保存樹", "指定することができる", "保存に努めなければならない", "滅失し、又は枯死したとき", "市町村長に届け出なければならない")
has("安衛法 第59条 特別の教育・第61条 就業制限", art(AE, "59") + art(AE, "61"), "特別の教育を行なわなければならない", "技能講習を修了した者")
has("安衛令 第20条 作業床の高さ10m以上の高所作業車", art(AR, "20"), "作業床の高さが十メートル以上の高所作業車の運転")
has("安衛則 第36条 チェーンソー・10m未満・ロープ高所作業", art(AK, "36"), "チェーンソーを用いて行う立木の伐木", "十メートル未満の高所作業車", "ロープ高所作業")
has("農薬取締法 第25条", art(NO, "25"), "農薬")
has("使用者の基準の省令 第6条・第9条", art(NS, "6") + art(NS, "9"), "住宅", "学校", "公園", "飛散することを防止するために必要な措置を講じるよう努めなければならない", "帳簿に記載するよう努めなければならない")
has("道交法 第77条", art(DK, "77"), "道路において工事若しくは作業をしようとする者", "所轄警察署長")
has("建設業法 第3条・令 第1条の2 500万円", art(KG, "3") + art(KR, "1_2"), "軽微な建設工事のみを請け負うことを営業とする者", "五百万円", "に満たない工事")

print("■ 指針・参考資料・ガイドライン"); g, q, w = flat("shishin"), flat("sankou"), flat("r8")
has("指針の対象は都市公園の樹木", g, "都市公園における樹木の点検・診断の基本的な考え方", "全ての公園施設に適用される")
has("日常点検・定期点検・診断・災害対策点検", g, "日常点検", "定期点検", "診断", "災害対策点検")
has("診断は専門技術者の活用が望ましい", g, "専門技術者", "望ましい")
has("みだりに伐採しない", g, "みだりに伐採")
check("都市公園の指針に、点検の回数の数（年に1回など）は無い", not re.search(r"(年|月|週)に?[0-9一二三]+回(以上|程度)?(の)?(定期)?点検", g))
has("参考資料の点検票の項目", q, "ぶら下がり枝", "揺らぎ", "樹幹の亀裂", "キノコ", "支柱", "根上がり", "踏圧防止板")
has("街路樹のガイドライン：概ね年1回の定期巡回", w, "年1回", "定期巡回")
print("■ 書き出し"); doc = (ROOT / "docs" / "03_sources.md").read_text(encoding="utf-8")
check("docs/03_sources.md が画面の決まり・版・出どころと同じ", all(w in doc for w in [r[1] for r in S["rules"]] + [x["ver"] for x in S["laws"]] + [x[1] for x in S["src"]]))
print(f"\n{'NG ' + str(len(bad)) if bad else 'OK'}（{n[0]} 件）")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
