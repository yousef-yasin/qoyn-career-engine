"""Regression tests for the 7 fixes from the private single-CV audit (M4+).

Snippets are minimal and anonymised (no CV text, names, employers or institutions).
Concept names mirror ESCO; URIs are toy URIs.
"""
import pytest

from qoyn_career.analysis import esco_engine as EE
from qoyn_career.analysis.esco_engine import EscoCareerEngine
from qoyn_career.evidence.model import Evidence, evidence_type_for
from qoyn_career.kg.esco_store import EscoStore, load_label_denylist
from qoyn_career.linking import calibration
from qoyn_career.linking.linkers import BM25Linker
from qoyn_career.linking.profile_linker import ProfileLinker, is_date_only, is_header, linkable_segments

S = "s:"
SKILLS = [
    {"uri": S + "ml", "label": {"en": "machine learning"}, "alt": {}, "broader": []},
    {"uri": S + "uml", "label": {"en": "utilise machine learning"}, "alt": {}, "broader": []},
    {"uri": S + "mlprog", "label": {"en": "ML (computer programming)"}, "alt": {}, "broader": []},
    {"uri": S + "lams", "label": {"en": "LAMS"}, "alt": {}, "broader": []},
    {"uri": S + "jsss", "label": {"en": "JSSS"}, "alt": {}, "broader": []},
    {"uri": S + "js", "label": {"en": "JavaScript"}, "alt": {}, "broader": []},
    {"uri": S + "php", "label": {"en": "PHP"}, "alt": {}, "broader": []},
    {"uri": S + "ssl", "label": {"en": "style sheet languages"}, "alt": {}, "broader": []},
    {"uri": S + "css", "label": {"en": "CSS"}, "alt": {}, "broader": [S + "ssl"]},
    {"uri": S + "rob", "label": {"en": "robotics"}, "alt": {}, "broader": []},
    {"uri": S + "prl", "label": {"en": "place record labels"}, "alt": {}, "broader": []},
    {"uri": S + "emt", "label": {"en": "emergent technologies"}, "alt": {}, "broader": []},
    {"uri": S + "dbt", "label": {"en": "database development tools"}, "alt": {"en": ["Microcontrollers"]}, "broader": []},
    # post-fix audit toy concepts (ESCO-like labels, toy URIs)
    {"uri": S + "stat", "label": {"en": "statistics"}, "alt": {"en": ["data analysis", "stats"]}, "broader": []},
    {"uri": S + "pda", "label": {"en": "perform data analysis"}, "alt": {}, "broader": []},
    {"uri": S + "ddp", "label": {"en": "digital data processing"}, "alt": {"en": ["data processing"]}, "broader": []},
    {"uri": S + "rad", "label": {"en": "Rapid application development"}, "alt": {}, "broader": []},
    {"uri": S + "cpp", "label": {"en": "C++"}, "alt": {}, "broader": []},
    {"uri": S + "msvc", "label": {"en": "Microsoft Visual C++"}, "alt": {"en": ["Visual C++", "MSVC"]}, "broader": [S + "cpp"]},
    {"uri": S + "scm", "label": {"en": "tools for software configuration management"}, "alt": {"en": ["Git"]}, "broader": []},
    {"uri": S + "salt", "label": {"en": "Salt (tools for software configuration management)"}, "alt": {}, "broader": [S + "scm"]},
    {"uri": S + "x1", "label": {"en": "quality modelling"}, "alt": {"en": ["shared alias"]}, "broader": []},
    {"uri": S + "x2", "label": {"en": "risk scoring"}, "alt": {"en": ["shared alias"]}, "broader": []},
]
DENY = frozenset({(S + "dbt", "en", "microcontrollers")})
XWALK = {"machine_learning": [S + "ml"], "php": [S + "php"], "javascript": [S + "js"], "css": [S + "css"]}


class StubLinker:
    """Returns fixed semantic links per segment text (isolates engine guards from embeddings).
    Table values are URIs (p=0.8) or (URI, p) pairs."""
    system = "stub"

    def __init__(self, table):
        self.table = table

    def link(self, text):
        out = {}
        for seg in linkable_segments(text):
            for x in self.table.get(seg.text, []):
                uri, p = x if isinstance(x, tuple) else (x, 0.8)
                out.setdefault(uri, []).append(Evidence("semantic_link", "profile", f"{seg.start}-{seg.end}", seg.text, p))
        return out


def engine(table=None, occupations=()):
    store = EscoStore(SKILLS, list(occupations), denylist=DENY)
    return EscoCareerEngine(store, StubLinker(table or {}), crosswalk=XWALK)


# ------------------------------------------------------------------ Fix 1: weak-claim cue
def test_fix1_topic_word_learning_is_not_a_weak_claim():
    assert evidence_type_for("Topics: Deep Learning, Reinforcement Learning, Robotics", True) == "explicit_list"
    assert evidence_type_for("Used reinforcement learning methods on sensor data", False) != "weak_claim"
    assert evidence_type_for("Currently learning Rust", False) == "weak_claim"
    assert evidence_type_for("Familiar with Docker", False) == "weak_claim"
    assert evidence_type_for("لدي إلمام بلغة SQL", False) == "weak_claim"


# ------------------------------------------------------------------ Fix 2: headings, dates, labels, placements
def test_fix2_headings_and_dates_are_not_linkable():
    for h in ("PROFESSIONAL SUMMARY", "EXPERIENCE", "Skills", "CERTIFICATIONS & COURSES", "المهارات", "الخبرة العملية"):
        assert is_header(h), h
    for d in ("May 2026", "Feb 2025 – Apr 2025", "Expected 2027", "2019 - Present", "يناير 2024 - حتى الآن"):
        assert is_date_only(d), d
    assert not is_header("NLP") and not is_header("SQL") and not is_date_only("Python 3")


def test_fix2_list_labels_and_placements_are_stripped_with_exact_offsets():
    text = "PROJECTS\nTechnologies: Python, Docker, Git\n1st Place – Regional Robotics Challenge\nMar 2024 – Jun 2024"
    segs = linkable_segments(text)
    assert [s.text for s in segs] == ["Python", "Docker", "Git", "Regional Robotics Challenge"]
    for s in segs:
        assert text[s.start:s.end] == s.text


def test_fix2_placement_and_section_label_do_not_create_skills():
    store = EscoStore(SKILLS, [], denylist=DENY)
    pl = ProfileLinker(BM25Linker(store.documents(langs=("en",))), {1: 0.9, 2: 0.9, 3: 0.9}, top_k=3, min_p=0.1)
    found = pl.link("ACHIEVEMENTS\n2nd Place – Robotics Challenge\nTechnologies: Robotics\nApr 2025")
    assert S + "prl" not in found          # "Place" is not "place record labels"
    assert S + "emt" not in found          # "Technologies:" label / date are not "emergent technologies"
    assert S + "rob" in found


# ------------------------------------------------------------------ Fix 3: explicit vs inferred
def test_fix3_listed_skill_is_explicit_even_without_crosswalk():
    eng = engine({"Autonomous robot project": [S + "rob"]})
    res = eng.profile_skills("Tools: Git, Docker, Robotics\nAutonomous robot project")
    rob = next(s for s in res["skills"] if s["esco_uri"] == S + "rob")
    assert rob["explicit"] and rob["status"] == "explicit"
    assert any(e["kind"] == "label_match" and e["quote"] == "Robotics" for e in rob["evidence"])


def test_fix3_semantic_only_skill_stays_inferred():
    eng = engine({"Built small autonomous machines": [S + "rob"]})
    rob = next(s for s in eng.profile_skills("Built small autonomous machines")["skills"] if s["esco_uri"] == S + "rob")
    assert not rob["explicit"] and rob["status"] == "inferred"


# ------------------------------------------------------------------ Fix 4: near-duplicates count once
def test_fix4_hierarchy_duplicates_fold_into_one_skill():
    eng = engine({"CSS": [S + "css", S + "ssl"]})
    res = eng.profile_skills("Skills: CSS, HTML, Git")
    css = [s for s in res["skills"] if s["esco_uri"] in (S + "css", S + "ssl")]
    assert len(css) == 1 and css[0]["also_matches"] in (["style sheet languages"], ["CSS"])
    assert res["linked_concepts"] > res["distinct_skills"]


def test_fix4_knowledge_skill_pair_folds_and_counts_once_for_abstention():
    eng = engine({"Machine learning": [S + "ml", S + "uml"]})
    ev = eng.profile_evidence("Machine learning")
    assert len(ev) == 2 and eng.distinct_skill_count(ev) == 1
    occ = [{"uri": "o:1", "label": {"en": "o"}, "isco_group": "2511", "essential_skills": [S + "ml", S + "uml"],
            "optional_skills": []}]
    eng2 = engine({"Machine learning": [S + "ml", S + "uml"]}, occ)
    assert eng2.recommend("Machine learning") == []                     # 1 distinct skill < MIN_LINKED_SKILLS
    assert eng2.analyze("o:1", "Machine learning")["verdict"] == "insufficient_evidence"


def test_fix4_unrelated_concepts_on_same_span_are_not_merged():
    eng = engine({"Robotics": [S + "rob", S + "emt"]})
    ev = eng.profile_evidence("Robotics")
    assert eng.distinct_skill_count(ev) == 2


# ------------------------------------------------------------------ Fix 5: label deny-list + acronym guard
def test_fix5_denylisted_alt_label_is_removed_from_docs_and_lookup():
    store = EscoStore(SKILLS, [], denylist=DENY)
    assert store.uri_for_label("Microcontrollers") is None
    doc = {d.id: d.text for d in store.documents(langs=("en",))}[S + "dbt"]
    assert "Microcontrollers" not in doc and "database development tools" in doc


def test_fix5_shipped_denylist_entries_are_reviewed_and_well_formed():
    deny = load_label_denylist()
    assert len(deny) >= 2
    assert all(u.startswith("http://data.europa.eu/esco/skill/") and lang == "en" and lab for u, lang, lab in deny)


@pytest.mark.parametrize("segment,bad_uri", [
    ("LLMs", S + "lams"),            # LLMs must not become LAMS
    ("JavaScript", S + "jsss"),      # JavaScript must not become JSSS
    ("AI/ML Engineer", S + "mlprog"),  # "ML" (machine learning alias) must not become the ML language
])
def test_fix5_acronym_guard_drops_wrong_acronym_concepts(segment, bad_uri):
    eng = engine({segment: [bad_uri]})
    assert bad_uri not in eng.profile_evidence(segment)


def test_fix5_acronym_guard_keeps_correct_acronym_concepts():
    eng = engine({"Built REST services in PHP": [S + "php"]})
    assert S + "php" in eng.profile_evidence("Built REST services in PHP")


# ------------------------------------------------------------------ Fix 6: calibration domain is explicit
def test_fix6_profile_skills_states_calibration_domain():
    res = engine().profile_skills("Skills: Robotics, CSS, Git")
    assert "job-ad" in res["calibration_domain"] and "Not calibrated on CVs" in res["calibration_domain"]


# ------------------------------------------------------------------ Fix 7: exact answer needs family consensus
def _scored(rows):
    occ = [{"uri": u, "label": {"en": u}, "isco_group": fam, "essential_skills": [S + "rob", S + "only_" + u],
            "optional_skills": []} for _, u, fam in rows]
    eng = engine(occupations=occ)
    return eng, [(s, u, 0) for s, u, _ in rows]


def test_fix7_exact_requires_margin_and_majority_family():
    eng, sc = _scored([(10.0, "a", "2511"), (5.0, "b", "2511"), (2.0, "c", "2512")])
    r = eng._answer_level(sc, {S + "only_a"})
    assert r["answer_level"] == "exact" and r["family_isco4"] == "2511"


def test_fix7_top1_outside_leading_family_is_family_level_not_exact():
    # top-1 leads by margin, but the top-10 evidence points to another family -> no exact claim
    eng, sc = _scored([(10.0, "a", "2529"), (8.0, "b", "2511"), (7.0, "c", "2511"), (6.0, "d", "2511")])
    r = eng._answer_level(sc, {S + "only_a"})
    assert r["answer_level"] == "family" and r["family_isco4"] == "2529"     # top-1's own family
    assert "does not lead" in r["answer_reason"]


def test_fix7_default_is_plurality_and_never_abstains_on_dispersion():
    assert EE.FAMILY_MAJORITY == 0.0
    eng, sc = _scored([(10.0, "a", "2529"), (9.0, "b", "2166"), (8.0, "c", "2511"), (7.0, "d", "2512")])
    assert eng._answer_level(sc, {S + "only_a"})["answer_level"] in ("exact", "family")


def test_fix7_optional_majority_threshold_abstains(monkeypatch):
    monkeypatch.setattr(EE, "FAMILY_MAJORITY", 0.5)
    eng, sc = _scored([(10.0, "a", "2529"), (9.0, "b", "2166"), (8.0, "c", "2511"), (7.0, "d", "2512")])
    r = eng._answer_level(sc, {S + "only_a"})
    assert r["answer_level"] == "abstain" and r["family_isco4"] is None


def test_fix7_small_margin_gives_family_level():
    eng, sc = _scored([(10.0, "a", "2511"), (9.9, "b", "2511")])
    assert eng._answer_level(sc, {S + "only_a"})["answer_level"] == "family"
