"""Full-ESCO career engine (all 3,039 occupations, 13,939 skills).

Evidence sources for "person has ESCO skill S":
  * lexical  - reused qoyn-skill-intelligence extractor, mapped via the exact crosswalk
  * semantic - ProfileLinker (hybrid retrieval), rank-calibrated probabilities
  * hierarchy - a demonstrated *narrower* skill is weaker evidence for its broader
               requirement (ESCO ``broader`` links), discounted by HIERARCHY_DISCOUNT

Per requirement: demonstrated (conf >= SHOW) | weak_evidence | not_demonstrated.
Abstains when the profile yields fewer than MIN_LINKED_SKILLS linked skills.
"""
from __future__ import annotations

import dataclasses
import re
from types import SimpleNamespace
from typing import Dict, Iterable, List, Optional

from ..evidence.model import STRENGTH, Evidence, combine, combine_distinct
from ..kg.esco_store import EscoStore
from ..kg.graph import load_esco_graph
from ..sources.registry import load_registry
from ..understanding.extractors import LexicalExtractor

SHOW = 0.5
HIERARCHY_DISCOUNT = 0.7
MIN_LINKED_SKILLS = 3
EXACT_MARGIN = 0.05   # M4: chosen on synthetic validation (precision@1 98.2% clean / 64.9% noisy at >=74% coverage)
REL_W = {"essential": 1.0, "optional": 0.3}
# Fix 3: evidence kinds that state the skill itself (vs semantic/hierarchy inference)
EXPLICIT_KINDS = frozenset({"profile_span", "declared", "label_match"})
# Fix 5: acronym-only ESCO labels, optionally with a disambiguating parenthetical
_ACRONYM = re.compile(r"([A-Z][A-Z0-9+#]{1,5})(?: \([^)]*\))?")
# Fix 6: the link calibrator's domain is stated in every skill listing (CV-domain data pending)
CALIBRATION_DOMAIN = ("Link probabilities calibrated on English job-ad sentences (TechWolf validation). "
                      "Not calibrated on CVs or Arabic text; treat confidences on CVs as optimistic.")
# Fix 7: an exact occupation needs its ISCO-4 family to LEAD (plurality) the top-10 score mass.
# Chosen on synthetic VALIDATION by a criterion fixed beforehand (exact precision >= M4 rule, answer
# coverage >= 90%): a strict majority (0.5) abstained on 55-70% of profiles; plurality (0.0) answered
# 100% with exact precision 98.2% clean / 70.4% noisy. Set > 0 to abstain when the top-10 evidence
# is spread across families.
FAMILY_TOP_N = 10
FAMILY_MAJORITY = 0.0
_ACTION_WORDS = frozenset("use utilise utilize apply perform develop design build implement manage principles of "
                          "the a an and for in with".split())


# Post-fix audit, issue 4: an EXACT occupation additionally needs DISTINGUISHING evidence - the
# top-1's demonstrated essential skills must not all be required (essential or optional) by a
# sibling occupation of the same ISCO-4 family; otherwise the profile fits the sibling equally
# well and the answer is family-level. Grounded in ESCO's occupation skill profiles, not in scores.
EXACT_REQUIRES_DISTINCT = True
EXACT_REQUIRES_FAMILY_LEAD = True   # fix 7 (plurality); kept switchable for validation comparisons
# External-eval finding 1: a short all-caps ALTERNATIVE label ("AR" for augmented reality) that is
# the only link to its concept must agree with its co-listed partner acronym ("AR/VR" ok, "AR/AP" not).
ACRONYM_PAIR_GUARD = True
_SHORT_ACR = r"[A-Z][A-Z0-9]{1,3}"
# External-eval finding 3: text that is strictly MORE GENERAL than a concept label ("Leadership" vs
# "leadership in nursing") cannot by itself demonstrate that concept: its link strength is capped
# just below the demonstration threshold (SHOW), so it needs other, independent evidence.
# DISABLED BY DEFAULT (experimental, pending a separate holdout): a one-time diagnostic showed it is
# broader than intended - besides generic "leadership" it also blocks one-word evidence for many
# multi-word ESCO skills. Independent of ACRONYM_PAIR_GUARD; with False, behaviour is as before.
GENERIC_EVIDENCE_GUARD = False
GENERIC_CAP = SHOW - 0.01   # "below the demonstration threshold" by construction; not fitted
_STOPWORDS = frozenset("a an the and or of for in on with to at by as from".split())
# External-eval finding 4: a quote that names a software VENDOR but none of the words of a vendor's
# PRODUCT label cannot support that product: "MS Office" is not evidence of Microsoft Visio,
# "Adobe Acrobat" is not evidence of Adobe Illustrator, "Adobe CC" names no single product. Vendors
# are the software publishers with two or more product labels in ESCO v1.2.1 (closed list, not
# fitted); SAS is excluded because it is also a language name. "MS" is the usual Microsoft prefix.
VENDOR_PRODUCT_GUARD = True
# CareerCorpus dev diagnostic (automated, no human gold): explicit label matching required the WHOLE
# segment to be an ESCO label, so a label named inside a longer segment ("BBA, Accounting",
# "fluent in English & Spanish", "coursework in photonics") was never explicit and usually not
# linked at all (46% of verbatim, single-concept ESCO skill names on dev were linked). Inner
# matches are explicit only for PREFERRED labels (or an alternative label the semantic linker
# corroborates on that span); one-word inner matches need >= 4 characters (>= 5 if lowercase),
# an ALL-CAPS word only matches a label written that way ("The SALT Group" is not Salt); the ambiguity,
# acronym and vendor guards apply as for any other mention. Longest match first, no overlaps.
INNER_LABEL_MATCH = True
_INNER_TOKEN = re.compile(r"[A-Za-z0-9+#][A-Za-z0-9+#'\-]*|\.[A-Za-z]+")
_INNER_MAX = 6
_VENDORS = frozenset({"adobe", "microsoft", "oracle", "ibm", "sap", "apache"})
_VENDOR_ALIASES = {"ms": "microsoft"}


def _label_core(label: str) -> frozenset:
    """Content words of a label without parentheticals or action verbs ("utilise machine learning" -> {machine, learning})."""
    words = re.findall(r"[a-z0-9+#]+", re.sub(r"\([^)]*\)", " ", label.lower()))
    return frozenset(w for w in words if w not in _ACTION_WORDS)


def _words(text: str) -> frozenset:
    return frozenset(re.findall(r"[a-z0-9+#]+", (text or "").lower()))


class EscoCareerEngine:
    def __init__(self, store: EscoStore, profile_linker=None, lexical: Optional[LexicalExtractor] = None,
                 crosswalk: Optional[Dict[str, List[str]]] = None):
        self.store = store
        self.linker = profile_linker
        self.lexical = lexical or LexicalExtractor()
        g = load_esco_graph()
        self.crosswalk = crosswalk if crosswalk is not None else {c: g.esco_for(c) for c in g._same_as}
        self.registry = load_registry()
        # occupation document frequency of each essential skill (for IDF scoring)
        import math
        df: Dict[str, int] = {}
        for o in store.occupations.values():
            for u in o["essential_skills"]:
                df[u] = df.get(u, 0) + 1
        n_occ = max(1, len(store.occupations))
        self.idf = {u: math.log((n_occ + 1) / (c + 1)) + 1.0 for u, c in df.items()}
        self.avg_ess = (sum(len(o["essential_skills"]) for o in store.occupations.values()) / n_occ) if store.occupations else 1.0
        # child -> parents and parent -> children over skills only
        self.children: Dict[str, List[str]] = {}
        for uri, s in store.skills.items():
            for b in s.get("broader", []):
                if b in store.skills:
                    self.children.setdefault(b, []).append(uri)
        # issue 4: ISCO-4 family members and each occupation's full skill profile
        self.family_members: Dict[str, List[str]] = {}
        self.occ_skillset: Dict[str, frozenset] = {}
        for u, o in store.occupations.items():
            self.family_members.setdefault((o.get("isco_group") or "")[:4], []).append(u)
            self.occ_skillset[u] = frozenset(o["essential_skills"]) | frozenset(o.get("optional_skills") or [])
        self._cores: Dict[str, List[frozenset]] = {}

    def label_cores(self, uri: str) -> List[frozenset]:
        """Content-word cores of the preferred + (non-deny-listed) alternative English labels."""
        if uri not in self._cores:
            labs = [self.store.label(uri)] + self.store.alt_labels(uri, "en")
            self._cores[uri] = [c for c in (_label_core(l) for l in labs) if c]
        return self._cores[uri]

    def supported_by(self, uri: str, quote: str) -> bool:
        """The text names the concept: some label's content words all occur in the quote."""
        w = _words(quote)
        return any(c <= w for c in self.label_cores(uri))

    def _partial_trigger(self, uri: str, quote: str) -> frozenset:
        """Label words the quote shares with a concept it does NOT name (empty if named or no overlap)."""
        if self.supported_by(uri, quote):
            return frozenset()
        w = _words(quote)
        return frozenset().union(*[c & w for c in self.label_cores(uri)]) if self.label_cores(uri) else frozenset()

    # ----------------------------------------------------------- evidence
    def profile_evidence(self, text: str = "", declared: Iterable[str] = ()) -> Dict[str, List[Evidence]]:
        ev: Dict[str, List[Evidence]] = {}
        for item in self.lexical.extract(text, declared):
            for uri in self.crosswalk.get(item.canonical_id, []):
                ev.setdefault(uri, []).extend(item.evidence)
        sem: Dict[str, List[Evidence]] = {}
        if self.linker is not None and text:
            for uri, items in self.linker.link(text).items():
                kept = [e for e in items if self._acronym_ok(uri, e.quote) and self._acronym_pair_ok(uri, e.quote)
                        and self._vendor_product_ok(uri, e.quote)]
                if GENERIC_EVIDENCE_GUARD:
                    kept = [dataclasses.replace(e, strength=min(e.strength, GENERIC_CAP))
                            if self.generic_for(uri, e.quote) else e for e in kept]
                if kept:
                    sem[uri] = kept
        # Fix 3 (CV audit) + post-fix issue 1: a segment that IS an ESCO label is explicit
        # ("label_match") for a preferred label, or for an alternative label that is a lexical
        # variant of the preferred one, or that the independent semantic linker corroborates on the
        # same span. Other alternative-label matches ("data analysis" -> statistics) are kept as
        # INFERRED evidence ("alt_label_match").
        for uri, e in self._label_matches(text or "", sem):
            ev.setdefault(uri, []).append(e)
        for uri, items in sem.items():
            ev.setdefault(uri, []).extend(items)
        return tag_evidence_types(text or "", self._count_correlated_once(ev))

    def _label_matches(self, text: str, sem: Optional[Dict[str, List[Evidence]]] = None):
        from ..evidence.model import _span
        from ..linking.profile_linker import linkable_segments
        from ..understanding.extractors import ambiguous_mention_ok
        sem = sem or {}

        def corroborated(uri, s):
            return any((sp := _span(e)) and sp[0] < s.end and s.start < sp[1] for e in sem.get(uri, []))

        out = []
        for s in linkable_segments(text):
            key = " ".join(s.text.lower().split())
            cands = [u for u in self.store.uris_for_label(key) if u in self.store.skills]
            if not cands and INNER_LABEL_MATCH:
                out += self._inner_label_matches(text, s, corroborated)
                continue
            if not cands or not ambiguous_mention_ok(text, s.start, s.end):
                continue
            pref = [u for u in cands if self.store.label(u).lower() == key]
            confirmed = [u for u in cands if corroborated(u, s)]
            if pref:
                uri, kind = pref[0], "label_match"
            elif confirmed:
                uri, kind = confirmed[0], "label_match"
            elif len(cands) == 1 and _label_core(key) & _label_core(self.store.label(cands[0])):
                uri, kind = cands[0], "label_match"            # lexical variant of the preferred label
            else:
                uri, kind = self.store.uri_for_label(key) or cands[0], "alt_label_match"
            out.append((uri, Evidence(kind, "profile", f"{s.start}-{s.end}", s.text, STRENGTH["profile_span"])))
        return out

    def _inner_label_matches(self, text: str, seg, corroborated) -> list:
        """ESCO labels named INSIDE a longer segment (see INNER_LABEL_MATCH): longest first."""
        from ..understanding.extractors import ambiguous_mention_ok
        toks = [(seg.start + m.start(), seg.start + m.end()) for m in _INNER_TOKEN.finditer(seg.text)]
        out, i = [], 0
        while i < len(toks):
            hit = None
            for n in range(min(_INNER_MAX, len(toks) - i), 0, -1):
                a, b = toks[i][0], toks[i + n - 1][1]
                if (a, b) == (seg.start, seg.end):
                    continue                                   # whole segment: handled by the caller
                q = text[a:b]
                key = " ".join(q.lower().split())
                if n == 1 and (len(key) < 4 or (q.islower() and len(key) < 5)):
                    continue                                   # "SQL"/"plan": too ambiguous inside prose
                cands = [u for u in self.store.uris_for_label(key) if u in self.store.skills]
                pref = [u for u in cands if self.store.label(u).lower() == key]
                conf = [u for u in cands if corroborated(u, SimpleNamespace(start=a, end=b))]
                if q.isupper() and len(q) > 1:                 # "The SALT Group" is not Salt (a tool):
                    cands = [u for u in cands if any(x == q for x in self._label_forms(u))]
                    pref, conf = [u for u in pref if u in cands], [u for u in conf if u in cands]
                uri = (pref or conf or [None])[0]
                if uri and ambiguous_mention_ok(text, a, b) and self._acronym_ok(uri, q) \
                        and self._acronym_pair_ok(uri, q) and self._vendor_product_ok(uri, q):
                    hit = (n, uri, a, b, q)
                    break
            if hit:
                n, uri, a, b, q = hit
                out.append((uri, Evidence("label_match", "profile", f"{a}-{b}", q, STRENGTH["profile_span"])))
                i += n
            else:
                i += 1
        return out

    def _label_forms(self, uri: str) -> list:
        sk = self.store.skills.get(uri) or {}
        return [(sk.get("label") or {}).get("en") or ""] + list((sk.get("alt") or {}).get("en") or [])

    def _count_correlated_once(self, ev: Dict[str, List[Evidence]]) -> Dict[str, List[Evidence]]:
        """Post-fix issue 2: INFERRED evidence for a concept the text never names - semantic links
        that share only some label words ("application development" -> "Rapid application
        development") and uncorroborated alternative-label matches - is correlated across
        mentions: if the match is wrong once it is wrong every time. Such items sharing label words
        count once (the strongest); repeats stay visible with strength 0. Noisy-OR is unchanged for
        independent evidence."""
        import dataclasses
        out: Dict[str, List[Evidence]] = {}
        for uri, items in ev.items():
            groups: List[list] = []          # [trigger_words, best_index]
            res = list(items)
            for i, e in enumerate(items):
                if e.kind == "alt_label_match":
                    trig = _label_core(e.quote)
                elif e.kind == "semantic_link":
                    # partial-label words; or, for a paraphrase, the identical quote itself
                    # (the same words linked again are the same evidence, not a new mention)
                    trig = self._partial_trigger(uri, e.quote) or (
                        frozenset() if self.supported_by(uri, e.quote)
                        else frozenset({"quote:" + " ".join(e.quote.lower().split())}))
                else:
                    continue
                if not trig:
                    continue
                g = next((g for g in groups if g[0] & trig), None)
                if g is None:
                    groups.append([set(trig), i])
                    continue
                g[0] |= trig
                j = g[1]
                weak, g[1] = (j, i) if e.strength > res[j].strength else (i, j)
                res[weak] = dataclasses.replace(res[weak], strength=0.0,
                                                locator=f"{res[weak].locator}|repeat-of:{res[g[1]].locator}")
            out[uri] = res
        return out

    def _acronym_ok(self, uri: str, quote: str) -> bool:
        """Fix 5 (CV audit): semantic links to acronym-only ESCO labels (LAMS, JSSS, ML, ...) need the
        acronym literally in the segment, and must not contradict a lexical alias for that token."""
        core = _ACRONYM.fullmatch(self.store.label(uri))
        if not core:
            return True
        acr = core.group(1)
        tokens = re.findall(r"[A-Za-z0-9+#]+", quote or "")
        if not any(t.upper() == acr.upper() for t in tokens):
            return False                               # "LLMs" is not "LAMS"; "JavaScript" is not "JSSS"
        canon = self.lexical.tax.resolve(acr)
        if canon and self.crosswalk.get(canon) and uri not in self.crosswalk[canon]:
            return False                               # "ML" resolves to machine learning, not the ML language
        return True

    def _acronym_pair_ok(self, uri: str, quote: str) -> bool:
        """External-eval finding 1. If the ONLY link between the text and a concept is a short all-caps
        alternative label (preferred label not an acronym, no preferred-label word in the text), and that
        acronym is co-listed with another acronym ("AR/AP", "AP & AR"), the partner must link to the same
        or a related concept ("AR/VR": VR -> virtual reality, related to augmented reality). Unpaired
        acronyms are unaffected."""
        if not ACRONYM_PAIR_GUARD or not quote or _ACRONYM.fullmatch(self.store.label(uri)):
            return True
        acrs = [a for a in self.store.alt_labels(uri) if re.fullmatch(_SHORT_ACR, a)]
        if not acrs:
            return True
        pref_words = _label_core(self.store.label(uri)) - {a.lower() for a in acrs}
        if pref_words & _words(quote):
            return True                                # the text names the concept itself
        for a in acrs:
            pat = (rf"(?<![A-Za-z0-9])({_SHORT_ACR})\s*[/&]\s*{re.escape(a)}(?![A-Za-z0-9])|"
                   rf"(?<![A-Za-z0-9]){re.escape(a)}\s*[/&]\s*({_SHORT_ACR})(?![A-Za-z0-9])")
            for m in re.finditer(pat, quote):
                if not self._partner_agrees(uri, m.group(1) or m.group(2)):
                    return False
        return True

    def _vendor_product_ok(self, uri: str, quote: str) -> bool:
        """External-eval finding 4. For a concept whose preferred label is "<Vendor> <Product ...>"
        (e.g. "Microsoft Visio"), reject a semantic link whose quote names the vendor but none of the
        product words and none of the concept's labels ("MS Office", "Adobe Acrobat", "Adobe CC").
        Quotes that do not mention the vendor ("Visio"), or that name the product ("Adobe
        Photoshop/Illustrator" -> Adobe Illustrator), and all other concepts are unaffected."""
        if not VENDOR_PRODUCT_GUARD or not quote:
            return True
        label = re.sub(r"\([^)]*\)", " ", self.store.label(uri)).lower().split()
        if len(label) < 2 or label[0] not in _VENDORS:
            return True
        words = {_VENDOR_ALIASES.get(w, w) for w in _words(quote)}
        if label[0] not in words:
            return True                                # the vendor is not named: nothing to contradict
        product = _label_core(" ".join(label[1:]))
        return bool(product & words) or self.supported_by(uri, quote)

    def _partner_agrees(self, uri: str, partner: str) -> bool:
        cache = self.__dict__.setdefault("_partner_cache", {})
        if partner not in cache:
            cands = set(self.store.uris_for_label(partner))
            if self.linker is not None:
                cands |= set(self.linker.link(partner))
            cache[partner] = cands
        return any(v == uri or self._related_concepts(uri, v) for v in cache[partner])

    def _related_concepts(self, a: str, b: str) -> bool:
        sa, sb = self.store.skills.get(a, {}), self.store.skills.get(b, {})
        if a in sb.get("broader", []) or b in sa.get("broader", []) or \
                set(sa.get("broader", [])) & set(sb.get("broader", [])):
            return True
        return bool(_label_core(self.store.label(a)) & _label_core(self.store.label(b)))

    def generic_for(self, uri: str, quote: str) -> bool:
        """External-eval finding 3: the quote's content words are a STRICT subset of a label of the
        concept, and no label is fully named ("Leadership" -> "leadership in nursing"; "SQL" -> "SQL
        Server"). Quotes with any word outside the label ("Led nursing teams ...") are not generic."""
        q = frozenset(w for w in _words(quote) if w not in _STOPWORDS and w not in _ACTION_WORDS)
        if not q or self.supported_by(uri, quote):
            return False
        return any(q < c for c in self.label_cores(uri))

    # ----------------------------------------------------------- Fix 4: near-duplicate concepts
    def skill_groups(self, ev: Dict[str, List[Evidence]]) -> List[List[str]]:
        """Group linked concepts backed by the SAME evidence spans that are equivalent or implied
        (see _mergeable). Each group counts as ONE skill (display and abstention); anything else
        stays a separate, visible entry."""
        from ..evidence.model import _span
        uris = list(ev)
        spans = {u: frozenset(_span(e) for e in ev[u] if _span(e)) for u in uris}
        parent = {u: u for u in uris}

        def find(u):
            while parent[u] != u:
                parent[u] = parent[parent[u]]
                u = parent[u]
            return u

        for i, a in enumerate(uris):
            for b in uris[i + 1:]:
                if spans[a] and spans[a] == spans[b] and self._mergeable(a, b, ev):
                    parent[find(a)] = find(b)
        groups: Dict[str, List[str]] = {}
        for u in uris:
            groups.setdefault(find(u), []).append(u)
        return list(groups.values())

    def _mergeable(self, a: str, b: str, ev: Dict[str, List[Evidence]]) -> bool:
        """Post-fix issue 3: merge only (i) equivalent namings - identical label content words
        (knowledge/skill pairs: "machine learning" / "utilise machine learning") - or (ii) an ESCO
        broader concept into a narrower one that the text itself names ("CSS" -> style sheet
        languages). A concept MORE specific than the text ("C++" -> "Microsoft Visual C++") or
        merely label-overlapping is never hidden inside another entry."""
        ka, kb = _label_core(self.store.label(a)), _label_core(self.store.label(b))
        if ka and ka == kb:
            return True
        for narrow, broad in ((a, b), (b, a)):
            if broad in self.store.skills.get(narrow, {}).get("broader", []) and self._named(narrow, ev):
                return True
        return False

    def _named(self, uri: str, ev: Dict[str, List[Evidence]]) -> bool:
        return any(e.kind in EXPLICIT_KINDS or self.supported_by(uri, e.quote) for e in ev.get(uri, []))

    def distinct_skill_count(self, ev: Dict[str, List[Evidence]]) -> int:
        return len(self.skill_groups(ev))

    def profile_skills(self, text: str = "", declared: Iterable[str] = (), lang: str = "en") -> dict:
        """Explainable skill list: one entry per distinct skill (near-duplicates folded),
        explicit vs inferred, evidence spans, calibration domain (Fix 6)."""
        ev = self.profile_evidence(text, declared)
        out = []
        for g in self.skill_groups(ev):
            items = [e for u in g for e in ev[u]]
            conf = combine_distinct(items)
            explicit = any(e.kind in EXPLICIT_KINDS for e in items)
            rep = sorted(g, key=lambda u: (not any(e.kind in EXPLICIT_KINDS for e in ev[u]),
                                           -combine_distinct(ev[u]), len(self.store.label(u))))[0]
            seen, evid = set(), []
            for e in items:
                if (e.locator, e.kind) not in seen:
                    seen.add((e.locator, e.kind))
                    evid.append(e.to_dict())
            out.append({"esco_uri": rep, "label": self.store.label(rep, lang),
                        "also_matches": [self.store.label(u, lang) for u in g if u != rep],
                        "confidence": round(conf, 4), "demonstrated": conf >= SHOW,
                        "explicit": explicit, "status": "explicit" if explicit else "inferred",
                        "cautions": self._cautions(rep, items, explicit), "evidence": evid})
        out.sort(key=lambda x: (-x["confidence"], x["label"]))
        return {"skills": out, "distinct_skills": len(out), "linked_concepts": len(ev),
                "calibration_domain": CALIBRATION_DOMAIN}

    def _cautions(self, uri: str, items: List[Evidence], explicit: bool) -> List[str]:
        """Post-fix issue 3: keep questionable links visible instead of hiding or silently dropping them."""
        out = []
        if not explicit and any(e.kind == "alt_label_match" for e in items):
            out.append("matched only an ESCO alternative label of this concept; not corroborated by the semantic linker")
        sem = [e for e in items if e.kind == "semantic_link"]
        if not explicit and sem and not any(self.supported_by(uri, e.quote) for e in sem)                 and any(self._partial_trigger(uri, e.quote) for e in sem):
            out.append("the ESCO label has words the text does not contain (may be more specific than the text)")
        if any("|repeat-of:" in (e.locator or "") for e in items):
            out.append("repeated partial matches of the same words counted once")
        if GENERIC_EVIDENCE_GUARD and sem and all(self.generic_for(uri, e.quote) for e in sem) and not explicit:
            out.append("the text is more general than this ESCO skill; it cannot be demonstrated by that text alone")
        return out

    def tax_closure(self, text: str, declared: Iterable[str] = ()) -> List[str]:
        """Canonical (qoyn-skill-intelligence) skills in the profile, incl. implied ones."""
        ids = [it.canonical_id for it in self.lexical.extract(text or "", declared)]
        return sorted(self.lexical.tax.closure(ids))

    def _requirement_conf(self, uri: str, ev: Dict[str, List[Evidence]]):
        direct = ev.get(uri, [])
        via = []
        for child in self.children.get(uri, []):
            for e in ev.get(child, []):
                via.append(Evidence("hierarchy", e.source_id, f"{e.locator}|narrower:{child}", e.quote,
                                    round(e.strength * HIERARCHY_DISCOUNT, 4)))
        allev = direct + via
        return (combine_distinct(allev) if allev else 0.0), allev

    # ----------------------------------------------------------- analysis
    def analyze(self, occupation_uri: str, text: str = "", declared: Iterable[str] = (), lang: str = "en",
                _ev: Optional[Dict[str, List[Evidence]]] = None) -> dict:
        occ = self.store.occupations.get(occupation_uri)
        if occ is None:
            return {"ok": False, "error": "UNKNOWN_OCCUPATION"}
        ev = _ev if _ev is not None else self.profile_evidence(text, declared)
        items, w_tot, w_cov = [], 0.0, 0.0
        for rel, uris in (("essential", occ["essential_skills"]), ("optional", occ["optional_skills"])):
            for uri in uris:
                conf, e = self._requirement_conf(uri, ev)
                w_tot += REL_W[rel]
                w_cov += REL_W[rel] * conf
                status = "demonstrated" if conf >= SHOW else ("weak_evidence" if conf > 0 else "not_demonstrated")
                items.append({"esco_uri": uri, "label": self.store.label(uri, lang), "relation": rel,
                              "status": status, "confidence": round(conf, 4) if conf else None,
                              "evidence": [x.to_dict() for x in e[:3]]})
        abstain = self.distinct_skill_count(ev) < MIN_LINKED_SKILLS     # Fix 4: near-duplicates count once
        esco = self.registry.get("esco")
        return {
            "ok": True,
            "occupation": {"uri": occupation_uri, "label": occ["label"].get(lang) or occ["label"].get("en"),
                           "isco_group": occ.get("isco_group")},
            "verdict": "insufficient_evidence" if abstain else "assessed",
            "expected_coverage": round(w_cov / w_tot, 4) if w_tot else 0.0,
            "counts": {s: sum(1 for i in items if i["status"] == s)
                       for s in ("demonstrated", "weak_evidence", "not_demonstrated")},
            "gaps": [i["label"] for i in items if i["relation"] == "essential" and i["status"] == "not_demonstrated"],
            "requirements": items,
            "linked_skills": len(ev),
            "distinct_skills": self.distinct_skill_count(ev),
            "linker": getattr(self.linker, "system", None) or "lexical-only (degraded)",
            "citations": [{"source_id": esco.id, "attribution": esco.attribution, "url": esco.url}],
            "caveats": (["Too little linked evidence in the profile; no readiness verdict is given."] if abstain else []) + [
                "Confidence = calibrated P(correct link) on the TechWolf validation split (English job ads); "
                "Arabic and CV-domain calibration not yet measured.",
                "'not_demonstrated' means no evidence found, not that the skill is absent."],
        }

    SCORERS = ("coverage", "idf_coverage", "bm25", "bm25+onet")
    ONET_LAMBDA = 0.5   # fixed a priori (M3); NOT tuned on the 5 author-written profiles
    onet = None         # optional OnetTech (kg/onet.py); enables "bm25+onet"

    def attach_onet(self, onet_tech) -> None:
        import math
        self.onet = onet_tech
        df: Dict[str, int] = {}
        for skills in onet_tech.by_esco.values():
            for sid in skills:
                df[sid] = df.get(sid, 0) + 1
        n = max(1, len(onet_tech.by_esco))
        self.onet_idf = {sid: math.log((n + 1) / (c + 1)) + 1.0 for sid, c in df.items()}

    def _onet_scores(self, canon: set) -> Dict[str, float]:
        out = {}
        for uri, tech in self.onet.by_esco.items():
            hit = canon & tech
            if hit:
                out[uri] = sum(self.onet_idf[s] for s in hit) / (len(tech) ** 0.5)
        return out   # bm25 selected: eval/results/occupations.json

    def _score(self, scoring: str, ess: List[str], c: List[float]) -> float:
        if scoring == "coverage":           # expected essential coverage, shrunk for short lists
            return sum(c) / (len(ess) + 2)
        idf = [self.idf.get(u, 1.0) for u in ess]
        if scoring == "idf_coverage":       # specific (rare) skills weigh more
            return sum(x * w for x, w in zip(c, idf)) / (sum(idf) + 2.0)
        if scoring in ("bm25", "bm25+onet"):  # profile-as-query; tf=1, length-normalised
            k1, b = 1.2, 0.75
            norm = (k1 + 1) / (1 + k1 * (1 - b + b * len(ess) / self.avg_ess))
            return sum(x * w for x, w in zip(c, idf)) * norm
        raise ValueError(scoring)

    def recommend(self, text: str = "", declared: Iterable[str] = (), top_k: int = 10,
                  lang: str = "en", scoring: str = "bm25",
                  _ev: Optional[Dict[str, List[Evidence]]] = None) -> List[dict]:
        ev = _ev if _ev is not None else self.profile_evidence(text, declared)
        if self.distinct_skill_count(ev) < MIN_LINKED_SKILLS:     # Fix 4: near-duplicates count once
            return []
        conf_cache: Dict[str, float] = {}

        def conf(u):
            if u not in conf_cache:
                conf_cache[u] = self._requirement_conf(u, ev)[0]
            return conf_cache[u]

        scored = []
        for uri, occ in self.store.occupations.items():
            ess = occ["essential_skills"]
            if not ess:
                continue
            c = [conf(u) for u in ess]
            score = self._score(scoring, ess, c)
            if score > 0:
                scored.append((score, uri, sum(1 for x in c if x >= SHOW)))
        if scoring == "bm25+onet" and self.onet is not None:
            canon = set(self.tax_closure(text, declared))
            on = self._onet_scores(canon)
            m_e = max((x[0] for x in scored), default=1.0) or 1.0
            m_o = max(on.values(), default=1.0) or 1.0
            base = {u: (sc / m_e, n) for sc, u, n in scored}
            for u in on:
                base.setdefault(u, (0.0, 0))
            scored = [(b + self.ONET_LAMBDA * on.get(u, 0.0) / m_o, u, n) for u, (b, n) in base.items()]
        scored.sort(key=lambda x: (-x[0], x[1]))
        use_onet = scoring == "bm25+onet" and self.onet is not None
        canon = set(self.tax_closure(text, declared)) if use_onet else set()
        out = []
        for s, u, n in scored[:top_k]:
            item = {"occupation_uri": u, "label": self.store.occupations[u]["label"].get(lang)
                    or self.store.occupations[u]["label"].get("en"),
                    "isco_group": self.store.occupations[u].get("isco_group"),
                    "score": round(s, 4), "essential_demonstrated": n,
                    "essential_total": len(self.store.occupations[u]["essential_skills"]),
                    "sources": ["esco"]}
            if use_onet and canon & self.onet.skills_for(u):
                item["onet_tech_matched"] = sorted(canon & self.onet.skills_for(u))   # evidence for the boost
                item["sources"].append("onet")
            out.append(item)
        if out:
            top = scored[0][1]
            dem = {u for u in self.store.occupations[top]["essential_skills"] if conf(u) >= SHOW}
            out[0].update(self._answer_level(scored, dem))
        return out

    def _answer_level(self, scored, demonstrated: Optional[set] = None) -> dict:
        """When may the engine name ONE occupation ("exact")? All of:
        - M4 margin rule: top-1 leads the runner-up by EXACT_MARGIN (relative score);
        - Fix 7: the top-1's ISCO-4 family leads (plurality) the top-10 score mass;
        - post-fix issue 4: the evidence DISTINGUISHES the top-1 inside its family - at least one
          demonstrated essential skill, and no sibling occupation (same ISCO-4) whose ESCO skill
          profile (essential + optional) contains all of the top-1's demonstrated essentials.
        Otherwise the answer is the top-1's family (or abstain if FAMILY_MAJORITY > 0 and no family
        holds that share). The reason, and any equally-consistent siblings, are returned."""
        s1 = scored[0][0]
        s2 = scored[1][0] if len(scored) > 1 else 0.0
        margin = (s1 - s2) / s1 if s1 else 0.0
        fam_of = lambda u: (self.store.occupations[u].get("isco_group") or "")[:4]   # noqa: E731
        mass: Dict[str, float] = {}
        for s, u, _ in scored[:FAMILY_TOP_N]:
            mass[fam_of(u)] = mass.get(fam_of(u), 0.0) + max(s, 0.0)
        total = sum(mass.values()) or 1.0
        win_fam, win_mass = max(mass.items(), key=lambda kv: (kv[1], kv[0]))
        share = win_mass / total
        top, top_fam = scored[0][1], fam_of(scored[0][1])
        dem = frozenset(demonstrated or ())
        siblings = sorted(o for o in self.family_members.get(top_fam, []) if o != top and dem <= self.occ_skillset[o])             if dem else []
        distinct = bool(dem) and not siblings
        if share < FAMILY_MAJORITY:
            level, fam, why = "abstain", None, "no ISCO-4 family holds enough of the top-10 evidence"
        elif margin < EXACT_MARGIN:
            level, fam, why = "family", top_fam, "top-1 margin below threshold"
        elif EXACT_REQUIRES_FAMILY_LEAD and top_fam != win_fam:
            level, fam, why = "family", top_fam, "top-1's family does not lead the top-10 evidence"
        elif EXACT_REQUIRES_DISTINCT and not distinct:
            level, fam = "family", top_fam
            why = ("no essential skill of the top-1 is demonstrated" if not dem else
                   f"the demonstrated essential skills fit {len(siblings)} other occupation(s) of the same "
                   "family equally well; the evidence does not single out the top-1")
        else:
            level, fam, why = "exact", top_fam, ("top-1 leads by the margin, its family leads the top-10 evidence, "
                                                 "and its demonstrated skills distinguish it within the family")
        out = {"answer_level": level, "top1_margin": round(margin, 4), "family_isco4": fam,
               "family_share_top10": round(share, 4), "answer_reason": why,
               "top1_demonstrated_essentials": len(dem)}
        if siblings:
            out["equally_consistent_in_family"] = [self.store.occupations[o]["label"].get("en") for o in siblings[:5]]
            out["equally_consistent_count"] = len(siblings)
        return out


# Preference order, each selected + calibrated in docs/ai-engine/STACK.md. The first one whose model
# passes the memory gate is used; otherwise lexical-only. The chosen system is named in output.
SYSTEMS = (  # (name, e5 size, model, M3 rank table, M4 per-link calibrator)
    ("rrf:e5-base", "base", "intfloat/multilingual-e5-base", "calibration_rrf_e5-base.json", "link_calibrator_rrf_e5-base.json"),
    ("rrf-small", "small", "intfloat/multilingual-e5-small", "calibration_rrf-small.json", "link_calibrator_rrf-small.json"),
)
DEFAULT_SYSTEM = SYSTEMS[0][0]


def build_default_engine(semantic: bool = True, systems=SYSTEMS) -> EscoCareerEngine:
    """Full-ESCO engine with memory-gated fallback: e5-base -> e5-small -> lexical-only."""
    from importlib import resources

    from ..kg.esco_store import load_esco_store
    from ..linking import calibration
    import json as _json

    from ..linking.linkers import BM25Linker, e5
    from ..linking.scored import FeatureLinker, LinkCalibrator
    from ..linking.profile_linker import ProfileLinker
    from ..runtime.resources import check_model

    store = load_esco_store()
    pl = None
    if semantic:
        docs = store.documents("labels", langs=("en",))
        for name, size, model, cal_file, link_cal in systems:
            if not check_model(model)["ok"]:
                continue
            try:
                linker = FeatureLinker(BM25Linker(docs), e5(docs, size))
            except ImportError:
                break
            data = resources.files("qoyn_career.data")
            lc = data.joinpath(link_cal)
            thr = _json.loads(lc.read_text("utf-8"))["threshold"]
            pl = ProfileLinker(linker, calibration.load(data.joinpath(cal_file)), system=name,
                               calibrator=LinkCalibrator.load(lc), threshold=thr)
            break
    return EscoCareerEngine(store, pl)


# LLM cascade (linking/cascade.py) stays OFF until docs/ai-engine/STACK.md records a measured gain.
CASCADE_ENABLED = False


def tag_evidence_types(text: str, ev: Dict[str, List[Evidence]]) -> Dict[str, List[Evidence]]:
    """Attach a descriptive evidence_type to every item (M4; does not change strength)."""
    import dataclasses

    from ..evidence.model import _span, evidence_type_for
    from ..linking.profile_linker import segment

    segs = segment(text)
    lines = text.splitlines() or [text]

    def list_like(seg) -> bool:
        line = next((l for l in lines if seg.text in l), seg.text)
        return len(seg.text.split()) <= 4 and (":" in line or line.count(",") + line.count("،") >= 2)

    out: Dict[str, List[Evidence]] = {}
    for uri, items in ev.items():
        tagged = []
        for e in items:
            if e.kind == "declared":
                t = "declared"
            else:
                sp = _span(e)
                seg = next((s for s in segs if sp and s.start < sp[1] and sp[0] < s.end), None)
                t = evidence_type_for(seg.text, list_like(seg)) if seg else "contextual"
            tagged.append(dataclasses.replace(e, evidence_type=t))
        out[uri] = tagged
    return out
