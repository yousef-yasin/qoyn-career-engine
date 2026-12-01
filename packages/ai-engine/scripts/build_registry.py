"""Builds src/qoyn_career/data/sources.json - the single source-and-stack registry.

Edit the table below, then run:  python scripts/build_registry.py
Fields: id, kind, name, publisher, version, url, license, license_verified
(date or "no"), status (selected|candidate|deferred|rejected), arabic, access,
limitations, integration, attribution, license_conditions.
"""
import json
from pathlib import Path

V = "2026-11-29"
R = []


def add(**k):
    k.setdefault("license_conditions", [])
    k.setdefault("attribution", "")
    R.append(k)


# ------------------------------------------------------------------ taxonomies / data
add(id="esco", kind="dataset", name="ESCO skills & occupations (full: 13,939 skills, 3,039 occupations)",
    publisher="European Commission", version="v1.2.1",
    url="https://esco.ec.europa.eu/en/use-esco/download",
    license="Commission Decision 2011/833/EU - free reuse incl. commercial", license_verified=V,
    license_conditions=["acknowledge source", "do not distort meaning", "no Commission liability"],
    attribution="Contains data from ESCO (v1.2.1), European Commission, reused under Commission Decision 2011/833/EU.",
    status="selected", arabic="preferred labels for all skills/occupations; Arabic alternative labels sparse",
    access="public REST API (no key; 'offset' is a page index) + bulk CSV/RDF download",
    limitations="EU-centric occupation profiles; skill links are binary (essential/optional), no importance levels",
    integration="integrated: full dump via scripts/fetch_esco_full.py (pinned, sha256 manifest)")
add(id="esco_onet_crosswalk", kind="dataset", name="ESCO-O*NET occupation crosswalk (v1, Sep-22)",
    publisher="ESCO Secretariat with USDOL/ETA", version="v1 (O*NET-SOC 2019 <-> ESCO v1.1.0)",
    url="https://esco.ec.europa.eu/en/use-esco/other-crosswalks",
    license="ESCO reuse policy (Decision 2011/833/EU)", license_verified="2026-11-30",
    attribution="ESCO-O*NET crosswalk, ESCO Secretariat in collaboration with USDOL/ETA.",
    status="selected", arabic="n/a", access="CSV download (sha256 manifest)",
    limitations="4,253 rows; only exactMatch (498) + closeMatch (1,432) used; 2,607/2,609 ESCO URIs resolve in v1.2.1",
    integration="integrated M3: kg/onet.py (O*NET tech skills -> 1,219 ESCO occupations)")
add(id="onet", kind="dataset", name="O*NET Database", publisher="USDOL/ETA", version="31.0",
    url="https://www.onetcenter.org/database.html", license="CC BY 4.0 (downloadable files only)",
    license_verified="2026-11-30",
    license_conditions=["cite version", "say 'includes information from the O*NET 31.0 Database'",
                        "Web Services / Career Exploration Tools licensed separately", "third-party exceptions"],
    attribution="This product includes information from the O*NET 31.0 Database by the U.S. Department of Labor, Employment and Training Administration (USDOL/ETA). Used under the CC BY 4.0 license.",
    status="selected", arabic="no", access="CSV download (occupation_data, software_skills, sample_of_reported_titles; sha256 manifests)",
    limitations="US labour market; English only; tech lists broad (weak separation among IT occupations)",
    integration="integrated M3: optional bm25+onet occupation scorer (not default)")
add(id="world_bank_wdi", kind="dataset", name="World Bank Indicators API (WDI)", publisher="World Bank",
    version="rolling", url="https://datacatalog.worldbank.org/public-licenses",
    license="CC BY 4.0 + no implied endorsement / no logo use (per-indicator licence may differ)",
    license_verified=V, status="selected", arabic="no",
    attribution="Source: World Bank, World Development Indicators.",
    access="free REST API", limitations="country-level aggregates only; UIS-sourced indicators may carry other licences",
    integration="planned M5: Jordan macro/labour context")
add(id="unesco_uis", kind="dataset", name="UNESCO UIS education statistics", publisher="UNESCO Institute for Statistics",
    version="rolling", url="https://databrowser.uis.unesco.org/terms-and-conditions",
    license="CC BY-SA 4.0 (share-alike)", license_verified=V, status="candidate", arabic="no",
    access="data browser + API", limitations="share-alike: use as cited facts only, never merged into proprietary datasets",
    integration="not integrated")
add(id="ilostat", kind="dataset", name="ILOSTAT (Jordan country profile, SDMX API)", publisher="ILO",
    version="rolling", url="https://ilostat.ilo.org/resources/sdmx-tools/",
    license="UNVERIFIED for data API (ILO rights page covers publications)", license_verified="no",
    status="candidate", arabic="no", access="SDMX REST https://sdmx.ilo.org/rest (300k-record cap)",
    limitations="ISCO 1-2 digit granularity", integration="not integrated")
add(id="jo_dos", kind="dataset", name="Jordan DoS Employment & Unemployment Survey (quarterly); JLMPS 2025",
    publisher="Department of Statistics, Jordan", version="Q4 2025 (unemployment 16.1% reported)",
    url="https://dosweb.dos.gov.jo/", license="UNVERIFIED; JLMPS microdata via ERF registration",
    license_verified="no", status="candidate", arabic="yes", access="PDF/press releases; microdata on request",
    limitations="no machine-readable API found", integration="not integrated")
add(id="jo_mol_lmis", kind="dataset", name="Jordan MoL Labour Market Indicators + LMIS pilot (.Stat Suite)",
    publisher="Ministry of Labour, Jordan", version="2019-2023 report; LMIS pilot Dec 2025",
    url="https://mol.gov.jo/", license="UNVERIFIED", license_verified="no", status="candidate", arabic="yes",
    access="PDF; future SDMX API", limitations="pilot", integration="watch: preferred Jordan feed once public")
add(id="jo_opendata", kind="dataset", name="Jordan Open Government Data (incl. legacy NCHRD/Al-Manar)",
    publisher="Government of Jordan", version="legacy", url="https://opendata.gov.jo/",
    license="Jordanian Open Data License (per dataset)", license_verified="no", status="candidate", arabic="yes",
    access="portal downloads", limitations="Al-Manar series stale; no current API", integration="not integrated")
add(id="etf_jordan", kind="dataset", name="ETF Jordan skills & labour-market reports",
    publisher="European Training Foundation", version="various", url="https://www.etf.europa.eu/en/node/332",
    license="EU reuse policy (verify per publication)", license_verified="no", status="candidate", arabic="no",
    access="PDF", limitations="qualitative", integration="planned RAG corpus")
add(id="lightcast_open_skills", kind="dataset", name="Lightcast Open Skills", publisher="Lightcast", version="-",
    url="https://lightcast.io/open-skills", license="proprietary API terms (not re-verified)", license_verified="no",
    status="deferred", arabic="no", access="API key", limitations="commercial terms", integration="not integrated")
add(id="sfia", kind="dataset", name="SFIA 9", publisher="SFIA Foundation", version="9", url="https://sfia-online.org/",
    license="product use requires licence (not re-verified)", license_verified="no", status="deferred",
    arabic="partial", access="download", limitations="licence", integration="not integrated")
add(id="profile", kind="user_data", name="User-supplied profile", publisher="the user", version="per request",
    url="", license="user data under QOYN privacy policy; never stored in this repo", license_verified=V,
    attribution="Your profile", status="selected", arabic="yes", access="request payload",
    limitations="self-reported", integration="integrated")

# ------------------------------------------------------------------ benchmarks
for n, rows in (("tech", "~1.2k rows"), ("house", "~0.9k rows"), ("techwolf", "~0.6k rows")):
    add(id=f"bench_techwolf_{n}", kind="benchmark", name=f"TechWolf skill-extraction-{n} (sentence -> ESCO)",
        publisher="TechWolf / Decorte et al.", version="ESCO v1.1.0 labels",
        url=f"https://huggingface.co/datasets/TechWolf/skill-extraction-{n}", license="CC BY 4.0",
        license_verified=V, status="selected", arabic="no", access=f"HF CSV, {rows}",
        limitations="English job ads; ESCO v1.1.0 labels (resolved to v1.2.1, unresolved counted)",
        integration="integrated: scripts/bench_linking.py")
add(id="bench_skillspan", kind="benchmark", name="SkillSpan (span-level skills, EN job posts)",
    publisher="Zhang et al., NAACL 2022", version="2022", url="https://aclanthology.org/2022.naacl-main.366",
    license="UNVERIFIED", license_verified="no", status="candidate", arabic="no", access="GitHub",
    limitations="spans only (no ESCO ids)", integration="not integrated")
add(id="bench_arabicmteb", kind="benchmark", name="ArabicMTEB (94 datasets)", publisher="Bhatia et al. (Swan)",
    version="2024", url="https://arxiv.org/abs/2411.01192", license="UNVERIFIED", license_verified="no",
    status="candidate", arabic="yes", access="per paper", limitations="general Arabic retrieval, not skills",
    integration="reference for model shortlist")

# ------------------------------------------------------------------ models
M = [
    ("intfloat/multilingual-e5-small", "mit", "118M bi-encoder, 100 langs incl. ar", "selected-candidate"),
    ("intfloat/multilingual-e5-base", "mit", "278M bi-encoder", "candidate"),
    ("intfloat/multilingual-e5-large", "mit", "560M bi-encoder", "candidate"),
    ("BAAI/bge-m3", "mit", "568M dense+sparse+multivector, 8k ctx", "candidate"),
    ("BAAI/bge-reranker-v2-m3", "apache-2.0", "568M multilingual cross-encoder", "candidate"),
    ("Alibaba-NLP/gte-multilingual-base", "apache-2.0", "305M bi-encoder", "candidate"),
    ("Snowflake/snowflake-arctic-embed-l-v2.0", "apache-2.0", "568M bi-encoder", "candidate"),
    ("Qwen/Qwen3-Embedding-0.6B", "apache-2.0", "0.6B LLM-based embedder", "candidate"),
    ("sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2", "apache-2.0", "118M baseline", "candidate"),
    ("TechWolf/JobBERT-v2", "mit", "English job-title encoder", "candidate"),
    ("jinaai/jina-embeddings-v3", "cc-by-nc-4.0", "non-commercial", "rejected"),
    ("jinaai/jina-reranker-v2-base-multilingual", "cc-by-nc-4.0", "non-commercial", "rejected"),
]
BENCH = {  # outcome of scripts/bench_linking.py (eval/results/linking_*.json)
    "intfloat/multilingual-e5-small": ("selected", "fallback linker (rrf-small) when e5-base fails the memory gate"),
    "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2":
        ("candidate", "benchmarked: ties e5-small RRF on tech/house/ar, worse on techwolf (-4.7 MRR)"),
    "intfloat/multilingual-e5-base": ("selected", "M3 default linker rrf:e5-base: test ar-xling +25.2 MRR vs rrf-small; English non-inferior; peak RSS 2.31 GiB"),
    "BAAI/bge-m3": ("candidate", "UNMEASURED: memory gate refused (needs 5.23 GiB; host had 2.3-3.8 GiB free, page file capped by full C:)"),
    "BAAI/bge-reranker-v2-m3": ("candidate", "UNMEASURED: memory gate refused (needs 5.23 GiB)"),
}
for mid, lic, note, st in M:
    st2, integ = BENCH.get(mid, (st.replace("selected-candidate", "candidate"), "not benchmarked"))
    add(id="model_" + mid.split("/")[-1].lower(), kind="model", name=mid, publisher=mid.split("/")[0],
        version="HF main", url=f"https://huggingface.co/{mid}", license=lic, license_verified=V,
        status=st2, arabic="see card", access="self-host (HF)", limitations=note, integration=integ)
add(id="llm_claude", kind="llm_api", name="Anthropic Claude (Opus/Sonnet/Haiku 5.5)", publisher="Anthropic",
    version="claude-*-5-5", url="https://docs.anthropic.com/", license="commercial API terms",
    license_verified="no", status="candidate", arabic="yes (strong multilingual)", access="paid API",
    limitations="cost/latency per call; data-processing terms must be reviewed for user CVs",
    integration="planned M4: LLMExtractor adapter (span-verified)")
add(id="llm_arabic_open", kind="llm", name="Open Arabic LLMs (Falcon-H1-Arabic, Jais 2, ALLaM)",
    publisher="TII / G42-MBZUAI / SDAIA", version="2025-2026",
    url="https://huggingface.co/blog/tiiuae/falcon-h1-arabic", license="UNVERIFIED (custom licences)",
    license_verified="no", status="candidate", arabic="native", access="self-host",
    limitations="licences unverified; HELM Arabic (2026) ranks Arabic-specific open models below general open models",
    integration="evaluate only if API cost/data-residency requires self-hosting")
add(id="api_cohere_rerank", kind="api", name="Cohere Rerank", publisher="Cohere", version="v4/v5",
    url="https://cohere.com/rerank", license="commercial API", license_verified="no", status="deferred",
    arabic="multilingual", access="paid API (pricing unverified)",
    limitations="external data transfer of user text", integration="only if self-hosted reranker underperforms")

out = Path(__file__).resolve().parents[1] / "src" / "qoyn_career" / "data" / "sources.json"
out.write_text(json.dumps({"audited_on": V, "sources": R}, indent=1, ensure_ascii=False) + "\n", "utf-8")
print(len(R), "entries ->", out)

# ------------------------------------------------------------------ human-readable table
md = ["# Source & stack registry", "",
      f"Generated from `src/qoyn_career/data/sources.json` by `scripts/build_registry.py` (audited {V}). Do not edit by hand.",
      "Only `selected` entries whose licence was verified (dated) can back user-facing claims.", "",
      "| id | kind | name | version | licence | verified | status | Arabic | limitations | integration |",
      "|---|---|---|---|---|---|---|---|---|---|"]
for r in R:
    cell = lambda x: str(x).replace("|", "/")  # noqa: E731
    md.append("| " + " | ".join(cell(r[k]) for k in ("id", "kind")) + f" | [{cell(r['name'])}]({r['url']}) | "
              + " | ".join(cell(r[k]) for k in ("version", "license", "license_verified", "status", "arabic",
                                                 "limitations", "integration")) + " |")
(Path(__file__).resolve().parents[3] / "docs" / "ai-engine" / "SOURCE_REGISTRY.md").write_text("\n".join(md) + "\n", "utf-8")
