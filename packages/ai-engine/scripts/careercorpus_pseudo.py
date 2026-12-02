"""Automated diagnostic evaluation for CareerCorpus (no human labels; see
docs/ai-engine/annotation/CAREERCORPUS.md, "Automated diagnostic track"). Non-interactive.
Every output goes to the private work folder next to the manifest, under pseudo/ and reports/.

    python scripts/careercorpus_pseudo.py all --manifest <W>/sample_manifest.json   # dev: everything up to the dev report
    python scripts/careercorpus_pseudo.py llm-rate  --manifest ... --split dev|test  # independent LLM rater (cached)
    python scripts/careercorpus_pseudo.py build     --manifest ... --split dev|test  # pseudo-labels (lexical + LLM + titles + domain)
    python scripts/careercorpus_pseudo.py verify    --manifest ... --split dev       # independent model checks engine links
    python scripts/careercorpus_pseudo.py diagnose-dev  --manifest ...
    python scripts/careercorpus_pseudo.py diagnose-test --manifest ...               # ONCE, frozen engine only
    python scripts/careercorpus_pseudo.py report    --manifest ...

Pseudo-labels are never human gold: they live in pseudo/, carry a PSEUDO-LABEL status, and the
human-gold commands (validate/evaluate/final-test) never read them.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import sys
import time
import urllib.request
from pathlib import Path

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import careercorpus_annotation as CA  # noqa: E402  (sets sys.path / HF_HOME like the main CLI)
from qoyn_career.annotation import careercorpus as CC  # noqa: E402
from qoyn_career.annotation import pseudo as PS  # noqa: E402

LLM_MODEL = "llama3.2:3b"
VERIFIER = "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"   # not e5: a different model family
TAU = 0.5
TEST_DIAG = "reports/diagnostic_test.json"
DEV_DIAG = "reports/diagnostic_dev.json"


def W(a) -> Path:
    return CA.work_dir(a.manifest)


def texts(a, split):
    m = CA.load_manifest(a.manifest)
    return m, CA.split_texts(a.manifest, m, split)


# ------------------------------------------------------------------ independent LLM rater
def ollama(prompt: str, model: str, host: str, seed: int = 7) -> dict:
    body = json.dumps({"model": model, "prompt": prompt, "stream": False, "format": "json",
                       "options": {"temperature": 0, "seed": seed, "num_predict": 600, "num_ctx": 4096}}).encode()
    req = urllib.request.Request(host + "/api/generate", body, {"Content-Type": "application/json"})
    with urllib.request.urlopen(req, timeout=900) as r:
        return json.loads(r.read())


def cmd_llm_rate(a):
    m, T = texts(a, a.split)
    out = W(a) / "pseudo" / "llm" / a.split
    done = 0
    for d, text in T.items():
        f = out / f"{d}.json"
        if f.exists():
            continue
        t0 = time.time()
        r = ollama(PS.LLM_PROMPT.format(text=text), a.model, a.host)
        CA.write(f, {"model": a.model, "prompt_sha256": hashlib.sha256(PS.LLM_PROMPT.encode()).hexdigest(),
                     "text_sha256": CC.sha256(text), "raw": r.get("response", ""), "seconds": round(time.time() - t0, 1)})
        done += 1
        print(f"{a.split} {d} {time.time() - t0:.0f}s", flush=True)
    print(f"{a.split}: {done} new LLM ratings, {len(list(out.glob('*.json')))}/{len(T)} cached in {out}")
    return 0


# ------------------------------------------------------------------ pseudo-labels
def _store():
    from qoyn_career.kg.esco_store import load_esco_store, load_label_denylist
    store = load_esco_store()
    deny = {(u, lab) for (u, lang, lab) in load_label_denylist() if lang == "en"}
    return store, deny


def cmd_build(a):
    m, T = texts(a, a.split)
    store, deny = _store()
    sidx, oidx = PS.skill_index(store, deny), PS.occupation_index(store)
    isco = lambda u: ((store.occupations.get(u) or {}).get("isco_group") or "")[:4]   # noqa: E731
    pref = lambda u: ((store.occupations.get(u) or {}).get("label") or {}).get("en") or ""   # noqa: E731
    items = {it["doc_id"]: it for it in m["items"]}
    llm_dir = W(a) / "pseudo" / "llm" / a.split
    missing_llm = 0
    docs = {}
    for d, text in T.items():
        f = llm_dir / f"{d}.json"
        if f.exists():
            r = json.loads(f.read_text("utf-8"))
            if r["text_sha256"] != CC.sha256(text):
                raise SystemExit(f"{d}: cached LLM rating is for a different text")
            parsed = PS.parse_llm(r["raw"])
        else:
            missing_llm += 1
            parsed = {"title": None, "occupation": None, "skills": []}
        lm = PS.llm_mentions(text, parsed)
        lex = PS.pseudo_skills(PS.lexical_skills(text, sidx), lm["mentions"])
        titles = PS.title_hits(text, oidx)
        llm_hits = []
        if lm["occupation_text"]:
            hits = oidx.find(lm["occupation_text"])
            whole = [h for h in hits if h["end"] - h["start"] >= len(lm["occupation_text"].strip()) - 1]
            llm_hits = (whole or hits)[:1]
        po = PS.pseudo_occupations(items[d]["domain"], titles, llm_hits, isco, pref)
        docs[d] = {"domain": items[d]["domain"], "annotators_required": items[d]["annotators_required"],
                   "pseudo_skills": lex, "llm_mentions": lm["mentions"], "llm_unverified": lm["unverified"],
                   "llm_title_verified": lm["title_span"] is not None, "llm_occupation_mapped": bool(llm_hits),
                   "title_hits": [{"start": h["start"], "end": h["end"], "uris": h["uris"][:5]} for h in titles[:5]],
                   "pseudo_occ": po}
    p = CA.write(W(a) / "pseudo" / f"pseudo_{a.split}.json",
                 {"_meta": {"status": PS.STATUS, "version": PS.PSEUDO_VERSION, "split": a.split,
                            "sources": {"lexical": "ESCO v1.2.1 en labels, verbatim; engine's reviewed label denylist applied",
                                        "llm": f"{a.model} via Ollama, temperature 0, seed 7; mentions kept only if verbatim in text",
                                        "titles": "ESCO occupation labels found verbatim in the CV",
                                        "domain": "dataset domain label, mapped a priori to ISCO-08 (pseudo.DOMAIN_ISCO)"},
                            "missing_llm_ratings": missing_llm},
                  "docs": docs})
    cov = PS.coverage(docs)
    print(f"{a.split}: {cov['skill_pseudo_labels']} skill pseudo-labels ({cov['per_cv']}/CV), occupation confidence "
          f"{cov['occupation_confidence']}, LLM ratings missing {missing_llm} -> {p}")
    return 0


# ------------------------------------------------------------------ independent semantic check of engine links
def cmd_verify(a, preds_path=None):
    m, T = texts(a, a.split)
    store, _ = _store()
    pf = Path(preds_path or a.predictions)
    P = json.loads(pf.read_text("utf-8"))
    if P["_meta"]["split"] != a.split:
        raise SystemExit(f"predictions are for {P['_meta']['split']}")
    from sentence_transformers import SentenceTransformer
    model = SentenceTransformer(VERIFIER, device="cpu")
    out = {}
    for d, p in P["predictions"].items():
        links = p.get("links", [])
        if not links:
            out[d] = []
            continue
        spans = [T[d][l["start"]:l["end"]] for l in links]
        labs = []
        for l in links:
            ls = [store.label(l["esco_uri"])] + list(store.alt_labels(l["esco_uri"], "en"))[:8]
            labs.append(ls)
        flat = [x for ls in labs for x in ls]
        es = model.encode(spans, normalize_embeddings=True, batch_size=64)
        el = model.encode(flat, normalize_embeddings=True, batch_size=64)
        sims, k = [], 0
        for i, ls in enumerate(labs):
            sims.append(round(float(max((es[i] @ el[k + j]) for j in range(len(ls)))), 3))
            k += len(ls)
        out[d] = sims
    p = CA.write(W(a) / "pseudo" / f"verify_{a.split}{a.tag}.json",
                 {"_meta": {"model": VERIFIER, "predictions": pf.name, "predictions_sha256": hashlib.sha256(pf.read_bytes()).hexdigest(), "measure": "max cosine(span text, ESCO pref/alt label)"},
                  "sims": out})
    print(f"verified {sum(len(v) for v in out.values())} {a.split} links -> {p}")
    return 0


def _diag(a, split, preds_path, verify_path):
    pseudo = json.loads((W(a) / "pseudo" / f"pseudo_{split}.json").read_text("utf-8"))
    P = json.loads(Path(preds_path).read_text("utf-8"))
    V = json.loads(Path(verify_path).read_text("utf-8"))["sims"]
    docs = pseudo["docs"]
    res = {"_meta": {"split": split, "linker": P["_meta"].get("linker"), "predictions": Path(preds_path).name,
                     "evaluation": "AUTOMATED DIAGNOSTIC (no human gold; agreement with pseudo-labels is not accuracy)",
                     "verifier": VERIFIER, "tau": TAU},
           "coverage": PS.coverage(docs),
           "all": PS.diagnose(docs, P["predictions"], V, TAU),
           "sensitivity_tau": {str(t): PS.diagnose(docs, P["predictions"], V, t)["links_semantically_verified"] for t in (0.4, 0.6)},
           "by_domain": {dom: PS.diagnose({d: x for d, x in docs.items() if x["domain"] == dom}, P["predictions"], V, TAU)
                         for dom in sorted({x["domain"] for x in docs.values()})}}
    return res


def cmd_diagnose_dev(a):
    w = W(a)
    pred = Path(a.predictions) if a.predictions else w / "engine" / "predictions_dev_baseline.json"
    tag = "" if pred.name == "predictions_dev_baseline.json" else "_" + pred.stem.replace("predictions_dev_", "")
    vf = w / "pseudo" / f"verify_dev{tag}.json"
    if not vf.exists() or json.loads(vf.read_text("utf-8"))["_meta"].get("predictions_sha256") != hashlib.sha256(pred.read_bytes()).hexdigest():
        cmd_verify(argparse.Namespace(manifest=a.manifest, split="dev", predictions=str(pred), tag=tag))
    res = _diag(a, "dev", pred, vf)
    out = w / "reports" / f"diagnostic_dev{tag}.json"
    CA.write(out, res)
    print(json.dumps({k: v["value"] for k, v in res["all"].items() if isinstance(v, dict) and "value" in v}, indent=1))
    print("->", out)
    return 0


def cmd_diagnose_test(a):
    """The test split, ONCE, with the frozen engine. Refuses a second run."""
    w = W(a)
    if (w / TEST_DIAG).exists():
        raise SystemExit(f"the test split was already run once ({w / TEST_DIAG}); it is never re-run")
    fr = CA.check_freeze(a.manifest)
    pf = w / "engine" / "predictions_test_frozen.json"
    CA.write(w / "reports" / "test_run.lock", json.dumps({"started": time.strftime("%Y-%m-%dT%H:%M:%S"),
                                                          "engine_sha256": fr["engine"]["sha256"]}))
    cmd_build(argparse.Namespace(manifest=a.manifest, split="test", model=LLM_MODEL))   # pseudo-labels: built only now
    CA.cmd_predict(argparse.Namespace(manifest=a.manifest, xlsx=None, out=str(pf), split="test", final_test=True))
    cmd_verify(argparse.Namespace(manifest=a.manifest, split="test", predictions=str(pf), tag=""))
    res = _diag(a, "test", pf, w / "pseudo" / "verify_test.json")
    res["_meta"].update(engine_sha256=fr["engine"]["sha256"], frozen_at=fr["frozen_at"], run_at=time.strftime("%Y-%m-%dT%H:%M:%S"))
    CA.write(w / TEST_DIAG, res)
    print(json.dumps({k: v["value"] for k, v in res["all"].items() if isinstance(v, dict) and "value" in v}, indent=1))
    print("test diagnostics (once) ->", w / TEST_DIAG)
    return 0


# ------------------------------------------------------------------ integrity and report
def integrity(a) -> dict:
    """Frozen data unchanged and nothing private in git."""
    import subprocess
    w = W(a)
    m = CA.load_manifest(a.manifest)                     # validates duplicates / leakage / quotas
    bad = []
    for sp in CC.SPLITS:
        try:
            CA.split_texts(a.manifest, m, sp)
        except SystemExit as e:
            bad.append(str(e))
    repo = CA.ROOT.parents[1]
    tracked = subprocess.run(["git", "ls-files"], cwd=repo, capture_output=True, text=True).stdout.split()
    leaks = [f for f in tracked if any(it["doc_id"] in f for it in m["items"]) or f.endswith((".review.jsonl",))]
    status = subprocess.run(["git", "status", "--porcelain"], cwd=repo, capture_output=True, text=True).stdout.splitlines()
    ids_in_repo = []
    for line in status:
        f = repo / line[3:].strip().strip('"')
        if f.is_file() and f.stat().st_size < 5_000_000:
            t = f.read_text("utf-8", errors="ignore")
            if any(it["doc_id"] in t for it in m["items"]):
                ids_in_repo.append(line[3:])
    return {"manifest_sha256": hashlib.sha256((w / "sample_manifest.json").read_bytes()).hexdigest(),
            "manifest_valid": True, "texts_match_manifest": not bad, "text_errors": bad,
            "human_records_present": (w / "records").exists() and any((w / "records").glob("*.jsonl")),
            "private_files_tracked_in_git": leaks, "changed_repo_files_mentioning_sample_ids": ids_in_repo,
            "n_items": m["n"], "splits": {sp: sum(it["split"] == sp for it in m["items"]) for sp in CC.SPLITS}}


LABELS = [
    ("extraction_lex", "Extraction: verbatim ESCO skill names inside an engine segment (lexical ref)"),
    ("linking_recall_lex", "Linking: verbatim ESCO skill names linked to that same concept"),
    ("extraction_llm", "Extraction: LLM-quoted skill mentions inside an engine segment"),
    ("mention_coverage_llm", "Linking: LLM-quoted skill mentions covered by any engine link"),
    ("links_lexically_confirmed", "Engine links whose concept is named verbatim on that span"),
    ("links_on_a_pseudo_mention", "Engine links on a span some independent rater marked as a skill"),
    ("links_semantically_verified", "Engine links the MiniLM verifier scores >= tau"),
    ("links_supported_by_any_check", "Engine links supported by at least one independent check"),
    ("domain_strict@1", "Occupation top-1 in a dataset-domain ISCO group (strict)"),
    ("domain_strict@3", "Occupation top-3 contains a dataset-domain group (strict)"),
    ("domain_broad@1", "Occupation top-1 in a dataset-domain group (broad)"),
    ("domain_broad@3", "Occupation top-3 contains a dataset-domain group (broad)"),
    ("pseudo_occ_exact@1", "Top-1 = pseudo-label occupation (high/medium confidence CVs)"),
    ("pseudo_occ_exact@3", "Top-3 contains pseudo-label occupation"),
    ("pseudo_occ_family@1", "Top-1 in pseudo-label ISCO-4 family"),
    ("pseudo_occ_family@3", "Top-3 contains pseudo-label ISCO-4 family"),
]


def _f(x):
    if not isinstance(x, dict) or x.get("value") is None:
        return "n/a"
    return f"{x['value']:.1f} [{x['ci95'][0]:.1f}–{x['ci95'][1]:.1f}] ({x['num']:g}/{x['den']:g})"


def cmd_report(a):
    w = W(a)
    rd = lambda rel: json.loads((w / rel).read_text("utf-8")) if (w / rel).exists() else None   # noqa: E731
    base, fixed, test = rd(DEV_DIAG), rd("reports/diagnostic_dev_fixed.json"), rd(TEST_DIAG)
    fr, fixes, integ = rd(CA.FREEZE), rd("reports/fixes.json") or [], integrity(a)
    try:
        store, _ = _store()
        STORE_LABEL.update({u: store.label(u) for u in store.skills})
    except Exception:          # noqa: BLE001 - labels are cosmetic in the report
        pass
    CA.write(w / "reports" / "integrity.json", integ)
    L = ["# CareerCorpus evaluation — final report (automated diagnostic track)", "",
         f"_Generated {time.strftime('%Y-%m-%d %H:%M')}. Private: aggregates only, but keep outside git._", "",
         "> **No human gold labels exist.** The planned supervised accuracy evaluation was replaced by an",
         "> **automated diagnostic evaluation**: the engine is compared with independent machine references",
         "> (PSEUDO-LABELS) and with the dataset's own domain label. Agreement with pseudo-labels is **not",
         "> accuracy**, inter-annotator agreement is **unavailable**, and no number below is a ground-truth",
         "> precision or recall.", "",
         "## 1. Pipeline and test status", "",
         "| Step | Status |", "|---|---|",
         f"| Frozen sample (80 CVs, dev 40 / test 40) | manifest sha256 `{integ['manifest_sha256'][:16]}…`, valid; texts match hashes: {integ['texts_match_manifest']} |",
         f"| Human labels (`records/`) | {'present' if integ['human_records_present'] else 'none (by design of this run)'} |",
         "| Pseudo-labels dev / test | " + ("built" if base else "missing") + " / " + ("built at the single test run" if test else "not built") + " |",
         f"| Dev diagnostics baseline / after fixes | {'done' if base else '-'} / {'done' if fixed else '-'} |",
         f"| Engine frozen | {('yes, ' + fr['frozen_at'] + ', engine sha256 `' + fr['engine']['sha256'][:16] + '…`, basis: ' + fr.get('basis', '?')) if fr else 'no'} |",
         f"| Test split run (once) | {'yes, ' + test['_meta']['run_at'] if test else 'no'} |",
         "| Second annotator / adjudication | not available: agreement not computed |", ""]
    L += ["## 2. Independent references (pseudo-labels)", "",
          "| Source | What it is | Independence from the engine |", "|---|---|---|",
          "| Dataset domain | label assigned by the dataset authors, mapped a priori to ISCO-08 groups (`pseudo.DOMAIN_ISCO`) | fully external; coarse (sector, not occupation) |",
          "| Lexical ESCO | ESCO v1.2.1 English labels found verbatim; one-word labels only if ≥7 chars or tool-like | no model; shares lexical signal with the engine's label matching/BM25 |",
          f"| LLM rater | `{LLM_MODEL}` (local, temp 0) copies skill mentions/title; mentions not found verbatim are discarded | different model family; unknown error rate |",
          "| Title matcher | ESCO occupation labels found verbatim, experience block first | no model |",
          f"| Semantic verifier | `{VERIFIER.split('/')[-1]}` cosine(span, ESCO labels) ≥ {TAU} | different model family than e5 |", ""]
    for name, r in (("Dev", base), ("Test", test)):
        if r:
            c = r["coverage"]
            L += [f"**{name} pseudo-label coverage:** {c['skill_pseudo_labels']} skill pseudo-labels ({c['per_cv']}/CV; "
                  f"{c['with_esco_id']} with an ESCO id, {c['ambiguous']} ambiguous); confidence {c['skill_confidence']}; "
                  f"sources {c['skill_sources']}; LLM mentions verified {c['llm_verified_mentions']}, dropped as unverifiable "
                  f"{c['llm_unverified_mentions_dropped']}; CVs with no skill pseudo-label {c['cvs_without_any_skill_pseudo_label']}; "
                  f"occupation pseudo-label confidence {c['occupation_confidence']}.", ""]
    L += ["## 3. Diagnostics (%, 95% bootstrap CI over CVs, num/den)", "",
          "| Diagnostic | Dev baseline | Dev after fixes | Test (frozen, once) |", "|---|---|---|---|"]
    for k, lab in LABELS:
        L.append(f"| {lab} | {_f((base or {}).get('all', {}).get(k))} | {_f((fixed or {}).get('all', {}).get(k))} | {_f((test or {}).get('all', {}).get(k))} |")
    sens = [(n, r["sensitivity_tau"]) for n, r in (("dev after fixes", fixed), ("test", test)) if r]
    if sens:
        L += ["", "Verifier threshold sensitivity (links verified at τ=0.4 / 0.6): " +
              "; ".join(f"{n}: {_f(s['0.4'])} / {_f(s['0.6'])}" for n, s in sens)]
    for name, r in (("Dev after fixes", fixed), ("Test", test)):
        if r:
            L += ["", f"**{name} by dataset domain** (top-1 strict domain consistency · linking recall vs lexical ref · links supported):", ""]
            for dom, x in r["by_domain"].items():
                L.append(f"- {dom} (n={x['_n_docs']}): {_f(x.get('domain_strict@1'))} · {_f(x.get('linking_recall_lex'))} · {_f(x.get('links_supported_by_any_check'))}")
    L += ["", "## 4. Blind vs assisted", "",
          "Not valid in this run: blind vs assisted compares HUMAN labels made with and without engine",
          "suggestions. No human labels exist, so there is no anchoring effect to measure. (The 12+8",
          "double-annotation CVs stay reserved for a future blind human pass.)", "",
          "## 5. Errors found on dev and fixes", ""]
    if base:
        L += ["Baseline dev: verbatim ESCO skill names the engine did not link (top): " +
              ", ".join(f"{a} ({b})" for a, b in base["all"]["_top_lexical_skills_not_linked"][:12]) + ".", "",
              "Engine links with no independent support (top): " +
              ", ".join(f"{STORE_LABEL.get(a, a)} ({b})" for a, b in base["all"]["_top_unsupported_links"][:12]) + ".", ""]
    for fx in fixes:
        L += [f"- **{fx['title']}** — {fx['evidence']} Change: {fx['change']} Tests: {fx['tests']} Outcome: {fx['outcome']}"]
    L += ["", "## 6. Test results", ""]
    if test:
        t = test["all"]
        L += [f"Run once with the frozen engine (`{test['_meta']['engine_sha256'][:16]}…`, linker `{test['_meta']['linker']}`) "
              f"on {t['_n_docs']} test CVs; see the Test column above. Headline: top-1 occupation strict domain consistency "
              f"{_f(t.get('domain_strict@1'))}; verbatim ESCO skill names linked {_f(t.get('linking_recall_lex'))}; "
              f"engine links with independent support {_f(t.get('links_supported_by_any_check'))}.", ""]
    else:
        L += ["Not run.", ""]
    L += ["## 7. Limitations and what cannot be claimed", "",
          "- **No accuracy claim.** There is no human gold; precision, recall, exact@k against gold and inter-annotator agreement are unavailable. Nothing here may be reported as engine accuracy.",
          "- **Circularity.** The lexical reference and the engine's label matching both look for ESCO names in the text; agreement there is partly by construction, and the dev fix moves the engine toward that reference. Gains on lexical metrics must be read with the LLM, verifier and domain checks, which do not share that construction.",
          "- **Shared blind spots.** Skills no reference finds (implied duties, paraphrases without ESCO wording that the 3B LLM also misses) are invisible: these diagnostics cannot estimate true recall.",
          "- **Reference quality is unmeasured.** The LLM is small (3B) and its unverifiable mentions are dropped, not corrected; the lexical matcher has false hits (product names, acronyms). Confidence tiers are heuristic, not calibrated probabilities.",
          "- **Domain consistency is coarse.** Domains are sectors; the ISCO mapping was fixed by the evaluator a priori and is documented in code; an engine answer outside it is not necessarily wrong (e.g. an Apparel CV of a store manager).",
          "- **Small sample.** 40 CVs per split, English only, 6 domains; CIs are wide and per-domain numbers rest on 5-10 CVs.",
          "- **Verifier threshold** τ=0.5 was set a priori, not tuned; sensitivity is shown.",
          "", "## 8. Integrity", "",
          f"- Manifest valid, sha256 `{integ['manifest_sha256']}`; dev {integ['splits']['dev']} / test {integ['splits']['test']}; every text matches its hash: {integ['texts_match_manifest']}.",
          f"- Private files tracked by git: {integ['private_files_tracked_in_git'] or 'none'}; changed repo files mentioning sample ids: {integ['changed_repo_files_mentioning_sample_ids'] or 'none'}.",
          "- Pseudo-labels are in `pseudo/` with status PSEUDO-LABEL; the human-gold commands never read them; `records/` was not created.",
          "", "## 9. What would turn this into an accuracy result", "",
          "One person labels the 12 blind dev CVs and 8 blind test CVs (double-annotation set) with `serve`, a second person repeats them blind; agreement and gold metrics then follow with the existing commands against this same frozen engine (`final-test`)."]
    p = CA.write(w / "reports" / "FINAL_REPORT.md", "\n".join(L) + "\n")
    print("report ->", p)
    return 0


STORE_LABEL: dict = {}


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description=__doc__.split("\n")[0])
    sub = ap.add_subparsers(dest="cmd", required=True)
    for name in ("llm-rate", "build", "verify", "diagnose-dev", "diagnose-test", "report"):
        p = sub.add_parser(name)
        p.add_argument("--manifest", required=True)
        if name in ("llm-rate", "build", "verify"):
            p.add_argument("--split", default="dev", choices=CC.SPLITS)
        if name in ("llm-rate", "build"):
            p.add_argument("--model", default=LLM_MODEL)
        if name == "llm-rate":
            p.add_argument("--host", default="http://127.0.0.1:11434")
        if name in ("verify", "diagnose-dev"):
            p.add_argument("--predictions", default=None)
        if name == "verify":
            p.add_argument("--tag", default="")
    a = ap.parse_args(argv)
    return {"llm-rate": cmd_llm_rate, "build": cmd_build, "verify": cmd_verify, "diagnose-dev": cmd_diagnose_dev,
            "diagnose-test": cmd_diagnose_test, "report": cmd_report}[a.cmd](a)


if __name__ == "__main__":
    sys.exit(main())
