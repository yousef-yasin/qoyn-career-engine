"""Regression tests for the post-fix audit (issues 1-5) on top of the 7 CV-audit fixes.

Snippets are synthetic and anonymised (no CV text, names, employers or institutions).
Concept names mirror ESCO; URIs are toy URIs. Reuses the toy store from test_cv_audit_fixes.
"""
import pytest

from qoyn_career.linking.profile_linker import linkable_segments

from test_cv_audit_fixes import S, StubLinker, engine


def _entry(res, label):
    return next((s for s in res["skills"] if s["label"] == label or label in s["also_matches"]), None)


# ------------------------------------------------------------------ issue 1: unsupported explicit skills
def test_issue1_uncorroborated_alt_label_is_inferred_not_explicit():
    # "data analysis" is an ESCO-style alternative label of "statistics", but the phrase is broader;
    # the semantic linker points elsewhere ("perform data analysis") -> statistics must not be explicit
    eng = engine({"Data analysis": [(S + "pda", 0.45)]})
    st = _entry(eng.profile_skills("Tools: Python, Data analysis, Git"), "statistics")
    assert st is not None and not st["explicit"] and st["status"] == "inferred"
    assert any(e["kind"] == "alt_label_match" for e in st["evidence"])
    assert any("alternative label" in c for c in st["cautions"])


def test_issue1_alt_label_corroborated_by_linker_stays_explicit():
    eng = engine({"Data analysis": [(S + "stat", 0.4)]})
    st = _entry(eng.profile_skills("Tools: Python, Data analysis, Git"), "statistics")
    assert st["explicit"] and not any("alternative label" in c for c in st["cautions"])


def test_issue1_lexical_variant_alt_label_and_preferred_label_stay_explicit():
    res = engine().profile_skills("Tools: Data processing, Robotics, Git")
    assert _entry(res, "digital data processing")["explicit"]     # alt label shares words with the preferred label
    assert _entry(res, "robotics")["explicit"]                    # preferred label


def test_issue1_alt_label_shared_by_two_concepts_is_not_explicit():
    ev = engine().profile_evidence("Tools: Shared alias, Robotics, Git")
    kinds = {e.kind for u in (S + "x1", S + "x2") for e in ev.get(u, [])}
    assert kinds == {"alt_label_match"}


# ------------------------------------------------------------------ issue 2: partial-label false positives
RAD_TEXT = ("Did mobile application development.\nOwned application development for internal tools."
            "\nApplication development projects")


def test_issue2_repeated_partial_label_matches_count_once():
    segs = [s.text for s in linkable_segments(RAD_TEXT)]
    eng = engine({segs[0]: [(S + "rad", 0.39)], segs[1]: [(S + "rad", 0.31)], segs[2]: [(S + "rad", 0.38)]})
    rad = _entry(eng.profile_skills(RAD_TEXT), "Rapid application development")
    assert rad["confidence"] == pytest.approx(0.39) and not rad["demonstrated"]   # was 0.74 (noisy-OR of 3)
    assert sum(1 for e in rad["evidence"] if e["strength"] == 0.0) == 2           # repeats stay visible
    assert any("more specific than the text" in c for c in rad["cautions"])


def test_issue2_concept_named_in_several_sentences_still_reinforces(monkeypatch):
    text = "Built robotics demos.\nTaught robotics to students.\nResearch in robotics"
    eng = engine({s.text: [(S + "rob", 0.4)] for s in linkable_segments(text)})
    # since the CareerCorpus inner-label fix each sentence also NAMES robotics (explicit, 0.6 each)
    rob = _entry(eng.profile_skills(text), "robotics")
    assert rob["explicit"] and rob["confidence"] == pytest.approx(1 - 0.4 ** 3, abs=1e-3)
    from qoyn_career.analysis import esco_engine as EE
    monkeypatch.setattr(EE, "INNER_LABEL_MATCH", False)          # the semantic links alone, as before:
    rob = _entry(eng.profile_skills(text), "robotics")
    assert rob["confidence"] == pytest.approx(1 - 0.6 ** 3, abs=1e-3)            # independent mentions: noisy-OR


def test_issue2_paraphrase_without_label_overlap_is_unchanged():
    text = "Built autonomous machines.\nProgrammed mobile robots"
    eng = engine({s.text: [(S + "rob", 0.4)] for s in linkable_segments(text)})
    assert _entry(eng.profile_skills(text), "robotics")["confidence"] == pytest.approx(0.64, abs=1e-3)


def test_issue2_identical_paraphrase_quotes_count_once():
    # the same short item repeated in several lists, weakly linked by paraphrase, is one piece of evidence
    text = "Tools: Widgets, Git\nStack: Widgets, Docker\nUsed: Widgets, Python"
    eng = engine({"Widgets": [(S + "rob", 0.23)]})
    rob = _entry(eng.profile_skills(text), "robotics")
    assert rob["confidence"] == pytest.approx(0.23) and not rob["demonstrated"]   # was 0.54 (noisy-OR of 3)


def test_issue2_distinct_paraphrase_quotes_still_combine_while_repeats_count_once():
    # two DIFFERENT weak quotes are independent evidence (noisy-OR); repeats of each count once
    text = "Tools: Widgets, Git\nStack: Gadgets, Docker\nUsed: Widgets, Python\nAlso: Gadgets, Rust"
    eng = engine({"Widgets": [(S + "rob", 0.17)], "Gadgets": [(S + "rob", 0.18)]})
    rob = _entry(eng.profile_skills(text), "robotics")
    assert rob["confidence"] == pytest.approx(1 - 0.83 * 0.82, abs=1e-3)
    assert sum(1 for e in rob["evidence"] if e["strength"] == 0.0) == 2


# ------------------------------------------------------------------ issue 3: grouping safety
def test_issue3_more_specific_concept_is_not_hidden_under_named_one():
    eng = engine({"C++": [(S + "cpp", 0.79), (S + "msvc", 0.17)]})
    res = eng.profile_skills("Tools: C++, Python, Git")
    cpp, ms = _entry(res, "C++"), _entry(res, "Microsoft Visual C++")
    assert ms is not None and ms is not cpp and "Microsoft Visual C++" not in cpp["also_matches"]
    assert not ms["explicit"] and any("more specific" in c for c in ms["cautions"])


def test_issue3_sibling_tool_is_not_hidden_under_category():
    eng = engine({"Git": [(S + "scm", 0.24), (S + "salt", 0.14)]})
    res = eng.profile_skills("Tools: Git, Python, Docker")
    salt = _entry(res, "Salt (tools for software configuration management)")
    assert salt is not None and salt["also_matches"] == [] and not salt["explicit"]


def test_issue3_equivalent_and_implied_concepts_still_fold():
    eng = engine({"CSS": [S + "css", S + "ssl"], "Machine learning": [S + "ml", S + "uml"]})
    res = eng.profile_skills("Skills: CSS, HTML, Git\nMachine learning")
    assert _entry(res, "CSS")["also_matches"] == ["style sheet languages"]                  # broader -> named narrower
    assert _entry(res, "machine learning")["also_matches"] == ["utilise machine learning"]  # knowledge/skill pair


# ------------------------------------------------------------------ issue 4: exact needs distinguishing evidence
def _family_engine(top_skills, sibling_skills):
    occ = [{"uri": "o:top", "label": {"en": "top"}, "isco_group": "2511", "essential_skills": top_skills,
            "optional_skills": []},
           {"uri": "o:sib", "label": {"en": "sibling"}, "isco_group": "2511", "essential_skills": sibling_skills[:1],
            "optional_skills": sibling_skills[1:]},
           {"uri": "o:far", "label": {"en": "far"}, "isco_group": "7233", "essential_skills": [S + "rob"],
            "optional_skills": []}]
    return engine(occupations=occ)


TOP = [S + "ml", S + "stat", S + "rob"]
SIB = [S + "pda", S + "ml", S + "stat"]


def test_issue4_shared_evidence_with_family_sibling_gives_family_level():
    eng = _family_engine(TOP, SIB)
    r = eng._answer_level([(10.0, "o:top", 2), (4.0, "o:sib", 2), (1.0, "o:far", 0)], {S + "ml", S + "stat"})
    assert r["answer_level"] == "family" and r["family_isco4"] == "2511"
    assert r["equally_consistent_in_family"] == ["sibling"] and "equally well" in r["answer_reason"]


def test_issue4_distinguishing_evidence_allows_exact():
    eng = _family_engine(TOP, SIB)
    r = eng._answer_level([(10.0, "o:top", 3), (4.0, "o:sib", 2), (1.0, "o:far", 0)], set(TOP))
    assert r["answer_level"] == "exact" and "equally_consistent_in_family" not in r


def test_issue4_no_demonstrated_essential_is_not_exact():
    eng = _family_engine(TOP, [S + "pda"])
    r = eng._answer_level([(10.0, "o:top", 0), (4.0, "o:sib", 0)], set())
    assert r["answer_level"] == "family" and "no essential skill" in r["answer_reason"]


def test_issue4_recommend_end_to_end_reports_why():
    eng = _family_engine(TOP, SIB)
    eng.linker = StubLinker({})
    top = eng.recommend("Skills: Machine learning, Statistics, Git")[0]
    assert top["occupation_uri"] == "o:top" and top["answer_level"] == "family"
    assert top["top1_demonstrated_essentials"] == 2


# ------------------------------------------------------------------ issue 5: two-item lists
def _texts(t):
    return [s.text for s in linkable_segments(t)]


@pytest.mark.parametrize("text,want", [
    ("Tools: Git, Docker", ["Git", "Docker"]),
    ("Python, Docker", ["Python", "Docker"]),
    ("Frameworks: Ruby on Rails, Spring Boot", ["Ruby on Rails", "Spring Boot"]),
])
def test_issue5_two_item_lists_split_with_exact_offsets(text, want):
    segs = linkable_segments(text)
    assert [s.text for s in segs] == want
    assert all(text[s.start:s.end] == s.text for s in segs)


@pytest.mark.parametrize("text", [
    "However, it works",                 # discourse marker + clause
    "In 2020, we shipped a product",     # prose
    "Revenue reached 1,000 units",       # digit grouping
    "Built APIs, mostly in Go",          # prose continuation
    "I used Python, Docker",             # sentence, not a list
    "Amman, Jordan, 2024",               # 3+ items handled by the existing rule, not here
])
def test_issue5_prose_and_numbers_are_not_split_as_pairs(text):
    segs = _texts(text)
    if text.count(",") == 1:
        assert segs == [text]


def test_issue5_longer_lists_keep_existing_rule():
    assert _texts("Skills: Git, Docker, Python") == ["Git", "Docker", "Python"]


def test_issue5_two_item_list_skill_is_now_label_matched():
    assert _entry(engine().profile_skills("Tools: Robotics, Git"), "robotics")["explicit"]
