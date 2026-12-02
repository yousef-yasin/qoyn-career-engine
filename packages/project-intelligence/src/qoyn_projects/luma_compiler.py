"""Faithful port of the original utbn-backend/lib/luma_blueprint_compiler.php.

`compile_blueprint()` reproduces qoyneP3_luma_compile_blueprint() field for field: requirement
renumbering (FR-01/NFR-01) and key remapping, milestones (duplicate keys, M0 Unplanned), tasks
(code de-duplication, role forcing, skill weights 1..5, requirement links), dependency repair and
cycle breaking for tasks and milestones, team roles, project skills + skill matrix, risks (severity
from probability x impact when missing), database entities (duplicates, dangling foreign keys), API
endpoints (requirement / entity links with the >=2-shared-significant-word fallback), the
security-coverage rule, Mermaid diagrams, sections A-Y, Definition of Done, traceability and the
validation summary. `render_markdown()` reproduces qoyneP3_luma_render_markdown().

Never an AI call. Parity-tested against the original PHP (tests/test_blueprint_parity.py).
The database reads of the original (brief, source file names, project title, company name) are
passed in as `ctx`.

PHP semantics kept on purpose: trim() character set, mb_substr() lengths, (int) casts, truthiness
("0" is false), `??` defaults, array_unique() order. One deliberate difference: a list/object where
the original expects a scalar becomes "" here (PHP would print "Array" with a warning).
"""
from __future__ import annotations

import re
from typing import Dict, List, Mapping, Optional, Sequence, Tuple

from .skill_similarity import canonical_skill_name

VALID_ROLE_KEYS = ("fullstack", "ml_engineer", "algorithm_engineer", "pentester")
_ROLE_NAME = {"fullstack": "Fullstack Developer", "ml_engineer": "Machine Learning Engineer",
              "algorithm_engineer": "Algorithm Engineer", "pentester": "Penetration Tester"}
_TRIM = " \t\n\r\0\x0b"

RULES_CHECKED = ["api_requirement_mapping", "db_entity_api_mapping", "security_requirement_testing_coverage",
                 "task_requirement_skill_mapping", "duplicate_keys", "dangling_references", "circular_dependencies"]


# ------------------------------------------------------------------ PHP value semantics
def iv(v) -> str:
    """PHP string interpolation / (string) cast of a scalar."""
    if v is None or v is False:
        return ""
    if v is True:
        return "1"
    if isinstance(v, float):
        return str(int(v)) if v.is_integer() and abs(v) < 1e15 else repr(v)
    if isinstance(v, (list, dict)):
        return ""
    return str(v)


def truthy(v) -> bool:
    return not (v is None or v is False or v == 0 and not isinstance(v, str) or v in ("", "0") or v == [] or v == {})


def pint(v) -> int:
    """PHP (int) cast."""
    if isinstance(v, bool):
        return int(v)
    if isinstance(v, int):
        return v
    if isinstance(v, float):
        return int(v)
    m = re.match(r"\s*[+-]?\d+", iv(v))
    return int(m.group()) if m else 0


def pbool(v) -> bool:
    return truthy(v) and not (isinstance(v, float) and v == 0.0)


def s(v, n: int = 2000) -> str:
    """qoyneP3_luma_str"""
    return iv(v).strip(_TRIM)[:n]


def _vals(v):
    if isinstance(v, dict):
        return list(v.values())
    return v if isinstance(v, list) else None


def l(v, n: int = 60) -> List[str]:
    """qoyneP3_luma_list: scalar items only, trimmed (400 chars), empties dropped, at most n."""
    items = _vals(v)
    if items is None:
        return []
    out: List[str] = []
    for x in items:
        if isinstance(x, (list, dict)):
            continue
        t = s(x, 400)
        if t != "":
            out.append(t)
        if len(out) >= n:
            break
    return out


def arr(v) -> list:
    """`is_array($x) ? $x : []` over a decoded JSON value."""
    items = _vals(v)
    return items if items is not None else []


def cast_array(v) -> list:
    """PHP (array) cast: null -> [], scalar -> [scalar], array -> its values."""
    if v is None:
        return []
    items = _vals(v)
    return items if items is not None else [v]


def dflt(d: Mapping, k: str, default):
    """`$d[$k] ?? $default`"""
    v = d.get(k) if isinstance(d, Mapping) else None
    return default if v is None else v


def uniq(xs: Sequence) -> list:
    seen, out = set(), []
    for x in xs:
        if x not in seen:
            seen.add(x)
            out.append(x)
    return out


def normalize_role_key(rk: str) -> str:
    from .roles import normalize_role_key as _n
    return _n(rk)


def role_name(rk: str, fallback: str = "") -> str:
    return _ROLE_NAME.get(rk.strip().lower(), fallback if fallback != "" else "Unknown Role")


# ------------------------------------------------------------------ helpers of the original file
_STOP = frozenset("""the and for with that this from have will shall system project implement implementation implements
build create provide allow allows using used data user users task tasks requirement requirements support supports should
must need needs into onto over under when where which their them then than also only each make makes work works area module
modules feature api model models database server endpoint endpoints service services application code file files component
components function functions method methods""".split())


def significant_words(text: str) -> List[str]:
    return [w for w in uniq(re.findall(r"[a-z]{4,}", text.lower())) if w not in _STOP]


def infer_link(text: str, candidates: Sequence[dict]) -> Optional[str]:
    words = significant_words(text)
    if not words:
        return None
    best, best_score, tied = None, 0, False
    for c in candidates:
        cw = set(significant_words(iv(c.get("text"))))
        if not cw:
            continue
        score = sum(1 for w in words if w in cw)
        if score < 2:
            continue
        if score > best_score:
            best, best_score, tied = c["key"], score, False
        elif score == best_score and c["key"] != best:
            tied = True
    return best if (not tied and best is not None) else None


def topo_sort(codes: Sequence[str], deps: Mapping[str, Sequence[str]]) -> Tuple[List[str], List[str]]:
    indeg = {c: 0 for c in codes}
    adj: Dict[str, List[str]] = {c: [] for c in codes}
    for c in codes:
        for d in deps.get(c, []):
            if d not in adj:
                continue
            adj[d].append(c)
            indeg[c] += 1
    queue = [c for c in codes if indeg[c] == 0]
    out: List[str] = []
    while queue:
        n = queue.pop(0)
        out.append(n)
        for m in adj[n]:
            indeg[m] -= 1
            if indeg[m] == 0:
                queue.append(m)
    dropped: List[str] = []
    if len(out) < len(codes):
        done = set(out)
        rem = [c for c in codes if c not in done]
        dropped = [f"{c} -> {d}" for c in rem for d in deps.get(c, []) if d in rem]
        out += rem
    return out, dropped


# ------------------------------------------------------------------ the compiler
def compile_blueprint(prior: Mapping[str, Mapping], ctx: Optional[Mapping] = None) -> dict:
    """prior: {agent_id: envelope dict}; ctx: {brief: {...}, source_files: [...], title, company_name}.
    Returns the original blueprint structure (without generated_at)."""
    ctx = ctx or {}
    brief = ctx.get("brief") or {}

    def get(aid):
        o = (prior.get(aid) or {}).get("output")
        return o if isinstance(o, dict) else {}

    p1, p2, p3, p4, p5, p6, p7, p8, p9, p10, p11 = (get(a) for a in (
        "agent_01_product", "agent_02_requirements", "agent_03_domain", "agent_04_architecture", "agent_05_data",
        "agent_06_api", "agent_07_ux", "agent_08_security", "agent_09_ai", "agent_10_testing", "agent_11_delivery"))

    conflicts: List[str] = []
    open_decisions: List[str] = []
    issues: List[dict] = []

    def add(issue, sev, art, expl, res):
        issues.append({"issue": issue, "severity": sev, "affected_artifact": art, "explanation": expl, "resolution": res})
        conflicts.append(f"{issue} -- {expl}")

    for aid, env in prior.items():
        for u in arr(env.get("unknowns")):
            open_decisions.append(f"[{aid}] " + s(u, 300))
        for c in arr(env.get("conflicts")):
            t = s(c, 300)
            conflicts.append(f"[{aid}] " + t)
            issues.append({"issue": "Agent-reported conflict", "severity": "medium", "affected_artifact": aid, "explanation": t,
                           "resolution": "open: reviewed by no deterministic rule -- flagged by the agent itself, needs human judgment"})

    # ---- requirements
    req_map: Dict[str, str] = {}
    reqs: List[dict] = []
    counters = {"FR": 0, "NFR": 0}
    for r in arr(p2.get("requirements")):
        if not isinstance(r, dict):
            continue
        desc = s(r.get("description"))
        if desc == "":
            continue
        typ = iv(dflt(r, "type", "FR")).upper()
        typ = typ if typ in ("FR", "NFR") else "FR"
        counters[typ] += 1
        final = f"{typ}-{counters[typ]:02d}"
        prov = s(r.get("key"), 40)
        if prov != "":
            req_map[prov.lower()] = final
        src = iv(dflt(r, "source", "derived_recommendation"))
        src = src if src in ("source_fact", "derived_recommendation") else "derived_recommendation"
        pri = iv(dflt(r, "priority", "medium")).lower()
        pri = pri if pri in ("high", "medium", "low") else "medium"
        cat = s(r.get("category"), 30).lower()
        if typ != "NFR" or cat not in ("security", "performance", "availability", "usability", "accessibility",
                                       "maintainability", "scalability", "compatibility", "privacy"):
            cat = ""
        reqs.append({"key": final, "type": typ, "title": s(dflt(r, "title", desc), 120), "description": desc, "priority": pri,
                     "acceptance_criteria": l(r.get("acceptance_criteria")), "source": src,
                     "related_actor": s(r.get("related_actor"), 100), "category": cat, "rationale": s(r.get("rationale")),
                     "business_rule": s(r.get("business_rule")), "depends_on": l(r.get("depends_on"), 10)})

    def remap(ids, n=10) -> List[str]:
        out = []
        for rid in l(ids, n):
            f = req_map.get(rid.lower())
            if f is not None and f not in out:
                out.append(f)
        return out

    # ---- milestones
    mkeys: Dict[str, bool] = {}
    milestones: List[dict] = []
    for i, m in enumerate(arr(p11.get("milestones"))):
        if not isinstance(m, dict):
            continue
        title = s(m.get("title"), 150)
        if title == "":
            continue
        raw = s(dflt(m, "key", f"M{i + 1}"), 20)
        key = raw if raw != "" else f"M{i + 1}"
        if key in mkeys:
            add("Duplicate milestone key", "medium", f'Milestone "{key}"', "More than one milestone was proposed with the same key.",
                f'auto-resolved: renamed to "{key}_{i + 1}"')
            key = f"{key}_{i + 1}"
        mkeys[key] = True
        milestones.append({"key": key, "title": title, "sequence": pint(dflt(m, "sequence", i + 1)),
                           "estimate_label": s(m.get("estimate_label"), 60), "objective": s(m.get("objective")),
                           "dependencies": l(m.get("dependencies"), 10), "deliverables": l(m.get("deliverables")),
                           "exit_criteria": l(m.get("exit_criteria"))})
    has_unplanned = False

    # ---- tasks
    seen_codes: Dict[str, bool] = {}
    prelim: Dict[str, dict] = {}
    raw_tasks = p11.get("tasks") if isinstance(p11.get("tasks"), (list, dict)) else []
    for i, t in enumerate(arr(raw_tasks)):
        if not isinstance(t, dict):
            continue
        desc = s(t.get("description"))
        title = s(t.get("title"), 150)
        if desc == "" and title == "":
            continue
        code = s(t.get("task_code"), 60)
        if code == "":
            code = f"TASK-{i + 1:03d}"
        orig, suffix = code, 2
        while code in seen_codes:
            code = f"{orig}_{suffix}"
            suffix += 1
        seen_codes[code] = True
        rk_raw = iv(t.get("role_key"))
        rk = normalize_role_key(rk_raw)
        if rk not in VALID_ROLE_KEYS:
            add("Unrecognized task role_key", "medium", f"Task {code}",
                f'role_key "{rk_raw}" is not one of QOYN\'s 4 real student roles.', 'auto-resolved: forced to "fullstack"')
            rk = "fullstack"
        mk = s(t.get("milestone_key"), 20)
        if mk == "" or mk not in mkeys:
            if not has_unplanned:
                milestones.append({"key": "M0", "title": "Unplanned", "sequence": 0, "estimate_label": "",
                                   "objective": "Tasks the AI planner did not assign to a real milestone.", "dependencies": [],
                                   "deliverables": [], "exit_criteria": []})
                mkeys["M0"] = True
                has_unplanned = True
            if mk != "":
                add("Dangling milestone reference on task", "medium", f"Task {code}",
                    f'milestone_key "{mk}" does not match any real milestone.', "auto-resolved: moved to Unplanned (M0)")
            mk = "M0"
        pri = iv(dflt(t, "priority", "medium")).lower()
        pri = pri if pri in ("high", "medium", "low") else "medium"
        eff = iv(dflt(t, "estimated_effort", "medium")).lower()
        eff = eff if eff in ("small", "medium", "large") else "medium"
        dif = iv(dflt(t, "difficulty", "intermediate")).lower()
        dif = dif if dif in ("beginner", "intermediate", "advanced") else "intermediate"
        skills = []
        for sk in arr(t.get("required_skills")) if isinstance(t.get("required_skills"), (list, dict)) else []:
            if not isinstance(sk, dict):
                continue
            name = s(sk.get("name"), 100)
            if name == "":
                continue
            lvl = iv(dflt(sk, "level", "intermediate")).lower()
            lvl = lvl if lvl in ("beginner", "intermediate", "advanced") else "intermediate"
            skills.append({"name": name, "level": lvl, "weight": max(1, min(5, pint(dflt(sk, "weight", 1))))})
        rids = remap(t.get("requirement_ids"))
        deps_raw = t.get("dependencies") if isinstance(t.get("dependencies"), (list, dict)) else []
        prelim[code] = {"task_code": code, "title": title if title != "" else desc[:150], "description": desc,
                        "role_key": rk, "role_name": role_name(rk), "milestone_key": mk, "priority": pri,
                        "estimated_effort": eff, "difficulty": dif, "prerequisites": l(t.get("prerequisites")),
                        "dependencies": uniq([s(d, 60) for d in arr(deps_raw)]), "required_skills": skills,
                        "deliverables": l(t.get("deliverables")), "affected_artifacts": l(t.get("affected_artifacts")),
                        "acceptance_criteria": l(t.get("acceptance_criteria")), "requirement_ids": rids,
                        # not part of the original output: the ids the agent gave that matched no requirement
                        "_unmatched_requirement_ids": [x for x in l(t.get("requirement_ids"), 10) if x.lower() not in req_map]}
        if not skills:
            add("Task has no required skills", "medium", f"Task {code}",
                "A task with zero required_skills cannot be matched to a student by skill.",
                "open: review recommended -- add at least one required skill")
        if not rids:
            add("Task not linked to any requirement", "low", f"Task {code}",
                "A task with zero requirement_ids has no traceability back to why it exists.",
                "open: review recommended -- link to the requirement(s) it implements")

    codes = list(prelim)
    deps_by: Dict[str, List[str]] = {}
    for code, t in prelim.items():
        keep = []
        for d in t["dependencies"]:
            if d == code:
                add("Self-dependency on task", "medium", f"Task {code}", "A task listed itself as its own dependency.",
                    "auto-resolved: self-dependency removed")
            elif d not in prelim:
                add("Dangling task dependency", "medium", f"Task {code}", f'Dependency references unknown task "{d}".',
                    "auto-resolved: dangling dependency removed")
            else:
                keep.append(d)
        deps_by[code] = keep
        t["dependencies"] = keep
    order, dropped = topo_sort(codes, deps_by)
    for edge in dropped:
        add("Circular task dependency", "high", "Tasks", f"Dependency cycle detected: {edge}.",
            "auto-resolved: cycle-causing edge dropped so the dependency graph stays acyclic")
        a, b = [x.strip() for x in edge.split("->")]
        if a in prelim:
            prelim[a]["dependencies"] = [d for d in prelim[a]["dependencies"] if d != b]
    tasks = [prelim[c] for c in order if c in prelim]

    used = uniq([t["milestone_key"] for t in tasks])
    milestones = sorted([m for m in milestones if m["key"] in used], key=lambda m: m["sequence"])
    mset = {m["key"] for m in milestones}
    mdeps: Dict[str, List[str]] = {}
    for m in milestones:
        keep = []
        for d in m["dependencies"]:
            if d == m["key"]:
                add("Self-dependency on milestone", "medium", f"Milestone {m['key']}", "A milestone listed itself as its own dependency.",
                    "auto-resolved: self-dependency removed")
            elif d not in mset:
                add("Dangling milestone dependency", "medium", f"Milestone {m['key']}",
                    f'Dependency references unknown/unused milestone "{d}".', "auto-resolved: dangling dependency removed")
            else:
                keep.append(d)
        m["dependencies"] = keep
        mdeps[m["key"]] = keep
    _, mdrop = topo_sort(list(mdeps), mdeps)
    for edge in mdrop:
        add("Circular milestone dependency", "high", "Milestones", f"Dependency cycle detected: {edge}.",
            "auto-resolved: cycle-causing edge dropped")
        a, b = [x.strip() for x in edge.split("->")]
        for m in milestones:
            if m["key"] == a:
                m["dependencies"] = [d for d in m["dependencies"] if d != b]

    # ---- team roles
    roles_with_tasks = uniq([t["role_key"] for t in tasks])
    team_roles, seen_roles = [], set()
    for r in arr(p11.get("team_roles")):
        if not isinstance(r, dict):
            continue
        rk = normalize_role_key(iv(r.get("role_key")))
        if rk not in VALID_ROLE_KEYS or rk not in roles_with_tasks or rk in seen_roles:
            continue
        seen_roles.add(rk)
        team_roles.append({"role_key": rk, "role_name": role_name(rk, iv(r.get("role_name"))), "why": s(r.get("why"), 500),
                           "collaboration_notes": s(r.get("collaboration_notes")),
                           "dependencies": uniq([x for x in (normalize_role_key(d) for d in l(r.get("dependencies"), 5))
                                                 if x in VALID_ROLE_KEYS])})
    for rk in roles_with_tasks:
        if rk not in seen_roles:
            team_roles.append({"role_key": rk, "role_name": role_name(rk), "why": "", "collaboration_notes": "", "dependencies": []})
    by_role: Dict[str, List[str]] = {}
    for t in tasks:
        by_role.setdefault(t["role_key"], []).append(t["task_code"])
    for tr in team_roles:
        tr["task_codes"] = by_role.get(tr["role_key"], [])

    # ---- project skills, facts, recommendations
    pref = iv(brief.get("preferred_technologies")).lower()
    source_files = list(ctx.get("source_files") or [])
    facts = [f"[{aid}] " + s(f, 300) for aid, env in prior.items() for f in arr(env.get("source_facts"))]
    recs = [f"[{aid}] " + s(r, 300) for aid, env in prior.items() for r in arr(env.get("derived_recommendations"))]
    agg: Dict[str, dict] = {}
    for t in tasks:
        for sk in t["required_skills"]:
            canon = canonical_skill_name(sk["name"])
            if canon == "":
                continue
            if canon not in agg:
                agg[canon] = {"name": sk["name"], "weight": 0,
                              "source": "COMPANY_CONFIRMED" if pref != "" and sk["name"].lower() in pref else "AI_DERIVED"}
            agg[canon]["weight"] += sk["weight"]
    project_skills = sorted([{"name": v["name"], "category": "technical", "weight": min(10, v["weight"]), "source": v["source"]}
                             for v in agg.values()], key=lambda x: -x["weight"])

    # ---- risks
    risks = []
    rank = {"low": 1, "medium": 2, "high": 3}
    for r in arr(p11.get("risks")):
        if not isinstance(r, dict):
            continue
        name = s(r.get("name"), 150)
        if name == "":
            continue
        prob = iv(dflt(r, "probability", "medium")).lower()
        prob = prob if prob in rank else "medium"
        imp = iv(dflt(r, "impact", "medium")).lower()
        imp = imp if imp in rank else "medium"
        sev = iv(dflt(r, "severity", "")).lower()
        if sev not in ("low", "medium", "high", "critical"):
            sc = rank[prob] * rank[imp]
            sev = "critical" if sc >= 9 else ("high" if sc >= 6 else ("medium" if sc >= 3 else "low"))
        risks.append({"name": name, "probability": prob, "impact": imp, "severity": sev, "mitigation": s(r.get("mitigation"), 400),
                      "contingency": s(r.get("contingency")), "owner": s(r.get("owner"), 100)})

    # ---- entities
    entity_names: List[str] = []
    entities: List[dict] = []
    for e in arr(p5.get("entities")):
        if not isinstance(e, dict):
            continue
        name = s(e.get("name"), 80)
        if name == "":
            continue
        if name in entity_names:
            add("Duplicate database entity", "medium", f'Entity "{name}"', "More than one entity was proposed with the same name.",
                "auto-resolved: later duplicate discarded, first definition kept")
            continue
        entity_names.append(name)
        attrs = []
        for a in arr(e.get("attributes")) if isinstance(e.get("attributes"), (list, dict)) else []:
            if not isinstance(a, dict):
                continue
            an = s(a.get("name"), 80)
            if an == "":
                continue
            attrs.append({"name": an, "type": s(dflt(a, "type", "string"), 60), "required": pbool(dflt(a, "required", False)),
                          "default_value": s(a.get("default_value"), 100)})
        fks = []
        for fk in arr(e.get("foreign_keys")) if isinstance(e.get("foreign_keys"), (list, dict)) else []:
            if not isinstance(fk, dict):
                continue
            field, ref = s(fk.get("field"), 80), s(fk.get("references_entity"), 80)
            if field == "" or ref == "":
                continue
            fks.append({"field": field, "references_entity": ref})
        entities.append({"name": name, "purpose": s(e.get("purpose")), "attributes": attrs,
                         "primary_key": s(dflt(e, "primary_key", "id"), 60), "foreign_keys": fks,
                         "relationships": l(e.get("relationships")), "constraints": l(e.get("constraints")),
                         "indexes": l(e.get("indexes")), "validation_rules": l(e.get("validation_rules")),
                         "lifecycle": s(e.get("lifecycle")), "delete_behavior": s(e.get("delete_behavior"))})
    for ent in entities:
        keep = []
        for fk in ent["foreign_keys"]:
            if fk["references_entity"] in entity_names:
                keep.append(fk)
            else:
                add("Dangling foreign key", "high", f'Entity "{ent["name"]}".{fk["field"]}',
                    f'Foreign key references unknown entity "{fk["references_entity"]}".', "auto-resolved: dangling foreign key removed")
        ent["foreign_keys"] = keep

    # ---- endpoints (rules 1 and 2)
    endpoints: List[dict] = []
    seen_ep = set()
    for ep in arr(p6.get("endpoints")):
        if not isinstance(ep, dict):
            continue
        path = s(ep.get("path"), 150)
        if path == "":
            continue
        method = s(dflt(ep, "method", "GET"), 10).upper()
        method = method if method in ("GET", "POST", "PUT", "PATCH", "DELETE") else "GET"
        purpose = s(ep.get("purpose"))
        ek = f"{method} {path}"
        if ek in seen_ep:
            add("Duplicate API endpoint", "medium", f"API {ek}", "The same method+path was proposed more than once.",
                "auto-resolved: later duplicate discarded, first definition kept")
            continue
        seen_ep.add(ek)
        rl = remap(ep.get("requirement_ids"))
        if not rl:
            inf = infer_link(purpose + " " + path, [{"key": r["key"], "text": r["title"] + " " + r["description"]} for r in reqs])
            if inf is not None:
                rl.append(inf)
        if not rl:
            add("API endpoint not linked to any requirement", "medium", f"API {method} {path}",
                "No explicit or inferable link to a requirement or use case.",
                "open: review recommended -- link this endpoint to the requirement(s) it implements")
        el: List[str] = []
        for en in l(ep.get("related_entities"), 8):
            for real in entity_names:
                if en.lower() == real.lower() and real not in el:
                    el.append(real)
        if not el and entity_names:
            inf = infer_link(purpose + " " + path, [{"key": n, "text": n} for n in entity_names])
            if inf is not None:
                el.append(inf)
        if not el and entity_names:
            add("API endpoint not linked to any database entity", "low", f"API {method} {path}",
                "No explicit or inferable link to a proposed database entity.",
                "open: review recommended -- link this endpoint to the entity/entities it operates on")

        def responses(key):
            out = []
            for x in arr(ep.get(key)) if isinstance(ep.get(key), (list, dict)) else []:
                if not isinstance(x, dict):
                    continue
                c = s(x.get("code"), 10)
                if c == "":
                    continue
                out.append({"code": c, "description": s(x.get("description"), 300)})
            return out
        errs = responses("error_responses") + [{"code": "", "description": x} for x in l(ep.get("errors"), 10)]
        endpoints.append({"method": method, "path": path, "purpose": purpose, "auth": s(ep.get("auth"), 100),
                          "authorization": s(ep.get("authorization")), "request_params": l(ep.get("request_params"), 15),
                          "request_shape": s(ep.get("request_shape")), "request_example": s(ep.get("request_example"), 800),
                          "response_shape": s(ep.get("response_shape")), "response_example": s(ep.get("response_example"), 800),
                          "success_responses": responses("success_responses"), "error_responses": errs,
                          "validation_rules": l(ep.get("validation_rules")), "business_rules": l(ep.get("business_rules")),
                          "side_effects": l(ep.get("side_effects")), "requirement_ids": rl, "related_entities": el})

    # ---- rule 3: security-critical requirements covered by Security and Testing
    kws = ["security", "secure", "encrypt", "password", "authenticat", "authoriz", "privacy", "compliance", "regulat", "gdpr",
           "vulnerab", "injection", "access control", "permission", "token", "session"]
    threats_txt = " ".join((iv(t.get("name")) + " " + iv(t.get("description")) + " " + iv(t.get("mitigation")))
                           if isinstance(t, dict) else "" for t in arr(p8.get("threats")))
    sec_blob = " ".join([iv(p8.get("authentication")), iv(p8.get("authorization")), iv(p8.get("input_validation")),
                         iv(p8.get("file_security")), iv(p8.get("secrets_handling")), iv(p8.get("privacy_notes")), threats_txt]).lower()
    test_blob = " ".join([iv(x) for x in cast_array(p10.get("security_tests"))] +
                         [(iv(a.get("requirement_ref")) + " " + iv(a.get("method"))) if isinstance(a, dict) else ""
                          for a in arr(p10.get("acceptance_tests"))]).lower()
    for r in reqs:
        hay = (r["title"] + " " + r["description"]).lower()
        if not any(k in hay for k in kws):
            continue
        words = significant_words(r["title"] + " " + r["description"])
        in_sec = any(w in sec_blob for w in words)
        in_test = r["key"].lower() in test_blob or any(w in test_blob for w in words)
        if not in_sec:
            add("Security-critical requirement not covered by Security section", "high", f"Requirement {r['key']} ({r['title']})",
                "This requirement matches security-sensitive vocabulary but the Security & Privacy section does not address it.",
                "open: review recommended -- add a corresponding control to the Security & Privacy section")
        if not in_test:
            add("Security-critical requirement not covered by a test", "high", f"Requirement {r['key']} ({r['title']})",
                "This requirement matches security-sensitive vocabulary but no test in the Testing & QA section covers it.",
                "open: review recommended -- add a security or acceptance test for this requirement")

    # ---- diagrams
    diagrams = []
    erd = s(p5.get("erd_mermaid"), 6000)
    if erd != "":
        diagrams.append({"key": "erd", "title": "Entity-Relationship Diagram", "mermaid": erd})
    arch = ["graph TD"]
    comp: Dict[str, str] = {}
    for c in arr(p4.get("components")):
        if not isinstance(c, dict):
            continue
        name = s(c.get("name"), 60)
        if name == "":
            continue
        # preg_replace without /u works per byte: a multi-byte character becomes several "_"
        cid = re.sub(r"[^A-Za-z0-9]", lambda m: "_" * len(m.group().encode("utf-8")), name) or f"C{len(comp)}"
        comp[name] = cid
        arch.append(f'  {cid}["' + name.replace('"', "'") + '"]')
    for c in arr(p4.get("components")):
        if not isinstance(c, dict):
            continue
        frm = comp.get(s(c.get("name"), 60))
        if frm is None:
            continue
        for tgt in cast_array(c.get("connects_to")):
            to = comp.get(s(tgt, 60))
            if to is not None:
                arch.append(f"  {frm} --> {to}")
    if comp:
        diagrams.append({"key": "architecture", "title": "System Architecture", "mermaid": "\n".join(arch)})
    site = ["graph TD"]
    screens_ids: Dict[str, str] = {}
    for i, sc in enumerate(arr(p7.get("screens"))):
        if not isinstance(sc, dict):
            continue
        name = s(sc.get("name"), 60)
        if name == "":
            continue
        screens_ids[name] = f"S{i}"
        site.append(f'  S{i}["' + name.replace('"', "'") + '"]')
    if screens_ids:
        diagrams.append({"key": "sitemap", "title": "Sitemap / Screen Flow", "mermaid": "\n".join(site)})

    # ---- sections A-Y
    def text(parts):
        return "\n\n".join(x for x in parts if truthy(x)).strip(_TRIM)

    def p(d, k):
        return truthy(d.get(k))

    sections: List[dict] = []
    scope = l(p1.get("in_scope"))
    sections.append({"key": "A", "title": "Executive Summary", "kind": "text", "content": text([
        "Purpose: " + s(p1.get("target_outcome")) if p(p1, "target_outcome") else "",
        "Problem: " + s(p1.get("problem_statement")) if p(p1, "problem_statement") else "",
        "Target Users: " + s(p1.get("target_users")) if p(p1, "target_users") else "",
        "Business Value: " + s(p1.get("business_value")) if p(p1, "business_value") else "",
        "Scope: " + "; ".join(scope) if scope else "",
        "Expected Outcome: " + s(p1.get("desired_future_state")) if p(p1, "desired_future_state") else ""])})
    sections.append({"key": "B", "title": "Project Context", "kind": "context", "context": {
        "company_context": iv(dflt(brief, "business_objective", "")),
        "constraints": l([dflt(brief, "constraints", ""), dflt(brief, "existing_systems", ""), dflt(brief, "preferred_technologies", "")]),
        "source_files": source_files, "source_facts": facts, "recommendations": recs,
        "assumptions": l(p1.get("assumptions")), "unknowns": open_decisions}})
    sections.append({"key": "C", "title": "Problem Definition", "kind": "text", "content": text([
        "Root Problem: " + s(p1.get("root_problem")) if p(p1, "root_problem") else "",
        "Current-State Pain Points:\n" + "\n".join(f"- {x}" for x in l(p1.get("current_state_pain_points")))
        if p(p1, "current_state_pain_points") else "",
        "Affected Users: " + ", ".join(l(p1.get("affected_users"))) if p(p1, "affected_users") else "",
        "Desired Future State: " + s(p1.get("desired_future_state")) if p(p1, "desired_future_state") else "",
        "Business Impact: " + s(p1.get("business_impact")) if p(p1, "business_impact") else ""])})
    kpis = []
    for k in arr(p1.get("kpis")) if isinstance(p1.get("kpis"), (list, dict)) else []:
        if not isinstance(k, dict):
            continue
        kn = s(k.get("name"), 150)
        if kn == "":
            continue
        kt = s(k.get("target"))
        kpis.append(f"KPI: {kn}" + (f" (target: {kt})" if kt != "" else ""))
    sections.append({"key": "D", "title": "Objectives & Success Metrics", "kind": "list", "items":
                     [f"Objective: {x}" for x in l(p1.get("objectives"))] + kpis +
                     [f"Success indicator: {x}" for x in l(p1.get("success_criteria"))]})
    sections.append({"key": "E", "title": "Scope", "kind": "list", "items":
                     [f"In scope: {x}" for x in l(p1.get("in_scope"))] + [f"Out of scope: {x}" for x in l(p1.get("out_of_scope"))] +
                     [f"Excluded: {x}" for x in l(p1.get("exclusions"))] + [f"Assumption: {x}" for x in l(p1.get("assumptions"))]})
    actors, personas = [], []
    for a in arr(p3.get("actors")) if isinstance(p3.get("actors"), (list, dict)) else []:
        if not isinstance(a, dict) or s(a.get("name"), 100) == "":
            continue
        actors.append({"name": s(a.get("name"), 100), "description": s(a.get("description")),
                       "responsibilities": l(a.get("responsibilities")), "goals": l(a.get("goals")),
                       "permissions": l(a.get("permissions")), "interacts_with": s(a.get("interacts_with"), 300),
                       "needs_constraints": l(a.get("needs_constraints"))})
    for pp in arr(p3.get("personas")) if isinstance(p3.get("personas"), (list, dict)) else []:
        if not isinstance(pp, dict) or s(pp.get("name"), 100) == "":
            continue
        personas.append({"name": s(pp.get("name"), 100), "goals": l(pp.get("goals")), "pain_points": l(pp.get("pain_points"))})
    sections.append({"key": "F", "title": "Actors & Personas", "kind": "actors", "actors": actors, "personas": personas})
    sections.append({"key": "G", "title": "Functional Requirements", "kind": "requirements",
                     "requirements": [r for r in reqs if r["type"] == "FR"]})
    sections.append({"key": "H", "title": "Non-Functional Requirements", "kind": "requirements",
                     "requirements": [r for r in reqs if r["type"] == "NFR"]})
    use_cases, journeys = [], []
    for uc in arr(p3.get("use_cases")) if isinstance(p3.get("use_cases"), (list, dict)) else []:
        if not isinstance(uc, dict) or s(uc.get("name"), 150) == "":
            continue
        use_cases.append({"name": s(uc.get("name"), 150), "actor": s(uc.get("actor"), 100), "preconditions": l(uc.get("preconditions")),
                          "trigger": s(uc.get("trigger"), 300), "happy_path": l(uc.get("happy_path")),
                          "alternative_flows": l(uc.get("alternative_flows")), "exceptions": l(uc.get("exceptions")),
                          "postconditions": l(uc.get("postconditions")), "related_requirements": remap(uc.get("related_requirements"))})
    for j in arr(p3.get("user_journeys")) if isinstance(p3.get("user_journeys"), (list, dict)) else []:
        if not isinstance(j, dict) or s(j.get("name"), 150) == "":
            continue
        journeys.append({"name": s(j.get("name"), 150), "actor": s(j.get("actor"), 100), "steps": l(j.get("steps"))})
    sections.append({"key": "I", "title": "User Journeys & Use Cases", "kind": "usecases", "use_cases": use_cases, "journeys": journeys})
    layers = p4.get("layers")
    sections.append({"key": "J", "title": "System Architecture", "kind": "text", "content": text([
        s(p4.get("overview")) if p(p4, "overview") else "",
        "Architecture style: " + s(dflt(p4, "architecture_style", "Not specified")),
        "Layers:\n" + "\n".join(("- " + iv(dflt(x, "name", "")) + ": " + iv(dflt(x, "description", ""))) if isinstance(x, dict) else ""
                                for x in arr(layers)) if truthy(layers) else "",
        "External integrations: " + ", ".join(l(p4.get("external_integrations"))) if p(p4, "external_integrations") else "",
        "Deployment topology: " + s(dflt(p4, "deployment_topology", "Not specified")),
        "Required technologies: " + ", ".join(l(p4.get("required_technologies"))) if p(p4, "required_technologies") else "",
        "Recommended technologies: " + ", ".join(l(p4.get("recommended_technologies"))) if p(p4, "recommended_technologies") else "",
        "Rationale: " + s(p4.get("technology_rationale")) if p(p4, "technology_rationale") else ""])})
    sections.append({"key": "K", "title": "Database Design", "kind": "entities", "entities": entities})
    sections.append({"key": "L", "title": "API Specification", "kind": "endpoints", "endpoints": endpoints})
    screens, forms = [], []
    for sc in arr(p7.get("screens")) if isinstance(p7.get("screens"), (list, dict)) else []:
        if not isinstance(sc, dict) or s(sc.get("name"), 100) == "":
            continue
        screens.append({"name": s(sc.get("name"), 100), "purpose": s(sc.get("purpose")), "user": s(sc.get("user"), 100),
                        "entry_point": s(sc.get("entry_point"), 200), "layout": s(sc.get("layout")),
                        "components": l(sc.get("components")), "fields": l(sc.get("fields")),
                        "loading_state": s(sc.get("loading_state"), 300), "empty_state": s(sc.get("empty_state"), 300),
                        "error_state": s(sc.get("error_state"), 300), "success_state": s(sc.get("success_state"), 300),
                        "states": l(sc.get("states"))})
    for f in arr(p7.get("forms")) if isinstance(p7.get("forms"), (list, dict)) else []:
        if not isinstance(f, dict) or s(f.get("name"), 100) == "":
            continue
        forms.append({"name": s(f.get("name"), 100), "fields": l(f.get("fields")), "validation": l(f.get("validation"))})
    sections.append({"key": "M", "title": "UI/UX Specification", "kind": "screens", "screens": screens, "forms": forms,
                     "navigation": l(p7.get("navigation")), "responsive_notes": s(p7.get("responsive_notes")),
                     "accessibility_notes": s(p7.get("accessibility_notes"))})
    sections.append({"key": "N", "title": "Security & Privacy", "kind": "text", "content": text([
        "Authentication: " + s(dflt(p8, "authentication", "Not specified")),
        "Authorization: " + s(dflt(p8, "authorization", "Not specified")),
        "Session Security: " + s(p8.get("session_security")) if p(p8, "session_security") else "",
        "CSRF Protection: " + s(p8.get("csrf_protection")) if p(p8, "csrf_protection") else "",
        "Input Validation: " + s(dflt(p8, "input_validation", "Not specified")),
        "Output Encoding: " + s(p8.get("output_encoding")) if p(p8, "output_encoding") else "",
        "File Security: " + s(p8.get("file_security")) if p(p8, "file_security") else "",
        "Secrets Handling: " + s(dflt(p8, "secrets_handling", "Not specified")),
        "Privacy: " + s(dflt(p8, "privacy_notes", "Not specified")),
        "Threats:\n" + "\n".join((f"- {iv(t.get('name'))}: {iv(t.get('description'))} -- Mitigation: {iv(t.get('mitigation'))}")
                                 if isinstance(t, dict) else "" for t in arr(p8.get("threats"))) if p(p8, "threats") else "",
        "Abuse Cases: " + "; ".join(l(p8.get("abuse_cases"))) if p(p8, "abuse_cases") else "",
        "Audit Events: " + ", ".join(l(p8.get("audit_events"))) if p(p8, "audit_events") else "",
        "Security Requirements:\n" + "\n".join(f"- {x}" for x in l(p8.get("security_requirements")))
        if p(p8, "security_requirements") else ""])})
    if not pbool(dflt(p9, "applicable", False)):
        o_content = "Not applicable to this project. " + s(dflt(p9, "not_applicable_reason",
                                                                "No AI/ML component is genuinely implied by the project material."))
    else:
        lines = []
        for u in arr(p9.get("ai_use_cases")) if isinstance(p9.get("ai_use_cases"), (list, dict)) else []:
            if not isinstance(u, dict) or s(u.get("name"), 150) == "":
                continue
            lines.append(f"- {s(u.get('name'), 150)}: inputs=" + s(u.get("inputs"), 150) + "; outputs=" + s(u.get("outputs"), 150)
                         + "; approach=" + s(u.get("model_approach"), 200)
                         + ("; candidates=" + ",".join(l(u.get("model_candidates"))) if truthy(u.get("model_candidates")) else "")
                         + ("; data=" + s(u.get("data"), 200) if truthy(u.get("data")) else "")
                         + ("; preprocessing=" + s(u.get("preprocessing"), 200) if truthy(u.get("preprocessing")) else "")
                         + ("; limitations=" + ",".join(l(u.get("limitations"))) if truthy(u.get("limitations")) else ""))
        o_content = text(["AI/ML Use Cases:\n" + "\n".join(lines) if lines else "",
                          "Datasets needed: " + ", ".join(l(p9.get("datasets_needed"))) if p(p9, "datasets_needed") else "",
                          "Evaluation approach: " + s(p9.get("evaluation_approach")) if p(p9, "evaluation_approach") else "",
                          "Fallback behavior: " + s(p9.get("fallback_behavior")) if p(p9, "fallback_behavior") else "",
                          "Monitoring: " + s(p9.get("monitoring_notes")) if p(p9, "monitoring_notes") else ""])
    sections.append({"key": "O", "title": "AI/ML/Data Layer", "kind": "text", "content": o_content})
    at_lines = []
    acc_tests = arr(p10.get("acceptance_tests")) if isinstance(p10.get("acceptance_tests"), (list, dict)) else []
    for at in acc_tests:
        if not isinstance(at, dict):
            continue
        ref = req_map.get(iv(dflt(at, "requirement_ref", "")).lower())
        final = ref if ref is not None else s(at.get("requirement_ref"), 20)
        method = s(at.get("method"), 300)
        if method == "":
            continue
        exp = s(at.get("expected_result"), 300)
        at_lines.append(f"Acceptance test for {final}: {method}" + (f" -- expected: {exp}" if exp != "" else ""))
    items = []
    for key, label in (("unit_tests", "Unit"), ("integration_tests", "Integration"), ("api_tests", "API"), ("e2e_tests", "E2E"),
                       ("security_tests", "Security"), ("performance_tests", "Performance"), ("accessibility_tests", "Accessibility")):
        items += [f"{label}: {x}" for x in l(p10.get(key))]
    items += at_lines
    if p(p10, "traceability_notes"):
        items.append("Traceability notes: " + s(p10.get("traceability_notes")))
    sections.append({"key": "P", "title": "Testing & QA", "kind": "list", "items": items})
    sections.append({"key": "Q", "title": "Project Plan", "kind": "milestones", "milestones": milestones})
    public_tasks = [{k: v for k, v in t.items() if not k.startswith("_")} for t in tasks]
    sections.append({"key": "R", "title": "Student Task Decomposition", "kind": "tasks", "tasks": public_tasks})
    sections.append({"key": "S", "title": "Team Roles", "kind": "roles", "roles": team_roles})
    skill_matrix(project_skills, public_tasks)
    sections.append({"key": "T", "title": "Skill Matrix", "kind": "skills", "skills": project_skills})
    sections.append({"key": "U", "title": "Risks & Mitigations", "kind": "risks", "risks": risks})
    dl = [f"Project: {x}" for x in l(p11.get("deliverables"))]
    for m in milestones:
        dl += [f"{m['key']} ({m['title']}): {d}" for d in m["deliverables"]]
    sections.append({"key": "V", "title": "Deliverables", "kind": "list", "items": dl})
    done = []
    for r in reqs:
        if r["priority"] != "high":
            continue
        if r["acceptance_criteria"]:
            done += [f"{r['key']} ({r['title']}) is done when: {ac}" for ac in r["acceptance_criteria"]]
        else:
            done.append(f"{r['key']} ({r['title']}) is implemented and verified against its own requirement description.")
    for m in milestones:
        done += [f"{m['key']} ({m['title']}) is done when: {ec}" for ec in m["exit_criteria"]]
    sections.append({"key": "W", "title": "Definition of Done", "kind": "list", "items": done or [
        "No high-priority requirements or milestone exit criteria were produced -- Definition of Done is unknown."]})
    eps_by: Dict[str, List[str]] = {}
    tests_by: Dict[str, List[str]] = {}
    for e in endpoints:
        for rid in e["requirement_ids"]:
            eps_by.setdefault(rid, []).append(f"{e['method']} {e['path']}")
    for at in acc_tests:
        if not isinstance(at, dict):
            continue
        f = req_map.get(iv(dflt(at, "requirement_ref", "")).lower())
        if f is not None:
            tests_by.setdefault(f, []).append(s(at.get("method")))
    trace_links = {r["key"]: {"endpoints": eps_by.get(r["key"], []), "tests": tests_by.get(r["key"], [])} for r in reqs}
    sections.append({"key": "X", "title": "Traceability Matrix", "kind": "traceability",
                     "rows": traceability_rows(reqs, public_tasks, trace_links)})
    sections.append({"key": "Y", "title": "Consistency Validation", "kind": "validation", "issues": issues,
                     "summary": validation_summary(issues, reqs, public_tasks, entities, endpoints)})

    return {"project": {"title": iv(ctx.get("title")), "company_name": iv(ctx.get("company_name"))},
            "sections": sections, "diagrams": diagrams, "requirements": reqs, "milestones": milestones, "tasks": public_tasks,
            "roles": team_roles, "skills": project_skills, "risks": risks, "open_decisions": open_decisions,
            "conflicts": conflicts, "endpoints": endpoints, "entities": entity_names,
            "validation": {"rules_checked": list(RULES_CHECKED), "issues": issues, "passed": not issues,
                           "high_severity_count": sum(1 for i in issues if i["severity"] == "high")},
            # not in the original output: inputs needed to refresh R/S/T/X after a company edits a task,
            # and the requirement ids each task gave that matched nothing (reported by compile_plan)
            "_trace_links": trace_links,
            "_unmatched_requirement_ids": {t["task_code"]: t["_unmatched_requirement_ids"] for t in tasks
                                           if t["_unmatched_requirement_ids"]}}


def skill_matrix(project_skills: List[dict], tasks: Sequence[Mapping]) -> None:
    """Section T enrichment: which roles / tasks need each project skill (in place)."""
    for ps in project_skills:
        roles, codes = [], []
        canon = canonical_skill_name(ps["name"])
        for t in tasks:
            for sk in t["required_skills"]:
                if canonical_skill_name(sk["name"]) != canon:
                    continue
                if t["role_name"] not in roles:
                    roles.append(t["role_name"])
                if t["task_code"] not in codes:
                    codes.append(t["task_code"])
        ps["related_roles"], ps["related_tasks"] = roles, codes


def traceability_rows(reqs: Sequence[Mapping], tasks: Sequence[Mapping], links: Mapping[str, Mapping]) -> List[dict]:
    """Section X (the original names the requirement column task_code and the chain requirement_ids)."""
    tasks_by: Dict[str, List[str]] = {}
    for t in tasks:
        for rid in t["requirement_ids"]:
            tasks_by.setdefault(rid, []).append(t["task_code"])
    return [{"task_code": r["key"], "requirement_ids": uniq(tasks_by.get(r["key"], []) + list(links.get(r["key"], {}).get("endpoints", []))
                                                            + list(links.get(r["key"], {}).get("tests", [])))} for r in reqs]


def validation_summary(issues, reqs, tasks, entities, endpoints) -> str:
    if issues:
        return (f"{len(issues)} issue(s) found across {len(reqs)} requirements, {len(tasks)} tasks, "
                f"{len(entities)} entities and {len(endpoints)} API endpoints.")
    return (f"All {len(reqs)} requirements, {len(tasks)} tasks, {len(entities)} entities, {len(endpoints)} API endpoints, and every "
            "security-critical requirement passed deterministic consistency validation with no issues found.")


# ------------------------------------------------------------------ markdown (qoyneP3_luma_render_markdown)
def render_markdown(bp: Mapping, generated_at: str) -> str:
    L: List[str] = []
    proj = bp.get("project") or {}
    L.append("# " + (proj.get("title") or "Project") + " -- QOYN Phase 3 Blueprint")
    L.append("Company: " + (proj.get("company_name") or "-"))
    L.append("Generated: " + generated_at)
    L.append("")
    j = "; ".join
    for sec in bp["sections"]:
        L.append(f"## {sec['key']}. {sec['title']}")
        k = sec["kind"]
        if k == "text":
            L.append(sec["content"] if iv(sec["content"]).strip(_TRIM) != "" else "_Not specified._")
        elif k == "list":
            its = [x for x in sec.get("items", []) if iv(x).strip(_TRIM) != ""]
            L += [f"- {x}" for x in its] if its else ["_None recorded._"]
        elif k == "context":
            c = sec.get("context", {})
            if truthy(c.get("company_context")):
                L.append("**Company context:** " + c["company_context"])
            for key, label in (("constraints", "Constraints:"), ("source_files", "Source files provided:"),
                               ("source_facts", "Provided facts (source_facts):"),
                               ("recommendations", "Recommendations (derived_recommendations):"),
                               ("assumptions", "Assumptions:"), ("unknowns", "Unknowns:")):
                if c.get(key):
                    L.append(f"**{label}**")
                    L += [f"- {x}" for x in c[key]]
        elif k == "actors":
            for a in sec.get("actors", []):
                L.append(f"- **{a['name']}** -- {a['description']}")
                if a["responsibilities"]:
                    L.append("  - Responsibilities: " + j(a["responsibilities"]))
                if a["goals"]:
                    L.append("  - Goals: " + j(a["goals"]))
                if a["permissions"]:
                    L.append("  - Permissions: " + j(a["permissions"]))
                if truthy(a["interacts_with"]):
                    L.append("  - Interaction: " + a["interacts_with"])
                if a["needs_constraints"]:
                    L.append("  - Needs/constraints: " + j(a["needs_constraints"]))
            for pp in sec.get("personas", []):
                L.append(f"- **Persona: {pp['name']}** -- goals: " + j(pp["goals"]) + "; pain points: " + j(pp["pain_points"]))
            if not sec.get("actors") and not sec.get("personas"):
                L.append("_None recorded._")
        elif k == "usecases":
            for uc in sec.get("use_cases", []):
                L.append(f"- **{uc['name']}** (actor: {uc['actor']})")
                if uc["preconditions"]:
                    L.append("  - Preconditions: " + j(uc["preconditions"]))
                if truthy(uc["trigger"]):
                    L.append("  - Trigger: " + uc["trigger"])
                if uc["happy_path"]:
                    L.append("  - Main flow: " + " -> ".join(uc["happy_path"]))
                if uc["alternative_flows"]:
                    L.append("  - Alternative flows: " + j(uc["alternative_flows"]))
                if uc["exceptions"]:
                    L.append("  - Exceptions: " + j(uc["exceptions"]))
                if uc["postconditions"]:
                    L.append("  - Postconditions: " + j(uc["postconditions"]))
                if uc["related_requirements"]:
                    L.append("  - Related requirements: " + ", ".join(uc["related_requirements"]))
            for jn in sec.get("journeys", []):
                L.append(f"- **Journey: {jn['name']}** (actor: {jn['actor']}) -- " + " -> ".join(jn["steps"]))
            if not sec.get("use_cases") and not sec.get("journeys"):
                L.append("_None recorded._")
        elif k == "entities":
            for e in sec.get("entities", []):
                attrs = ", ".join(f"{a['name']} ({a['type']}" + (", required" if a["required"] else "")
                                  + (f", default: {a['default_value']}" if a["default_value"] != "" else "") + ")" for a in e["attributes"])
                L.append(f"- **{e['name']}** -- {e['purpose']}")
                L.append(f"  - PK: {e['primary_key']}; Attributes: {attrs}")
                if e["foreign_keys"]:
                    L.append("  - FKs: " + ", ".join(f"{fk['field']} -> {fk['references_entity']}" for fk in e["foreign_keys"]))
                for key, label in (("relationships", "Relationships"), ("constraints", "Constraints"), ("indexes", "Indexes"),
                                   ("validation_rules", "Validation")):
                    if e[key]:
                        L.append(f"  - {label}: " + j(e[key]))
                if truthy(e["lifecycle"]):
                    L.append("  - Lifecycle: " + e["lifecycle"])
                if truthy(e.get("delete_behavior")):
                    L.append("  - Delete/update behavior: " + e["delete_behavior"])
            if not sec.get("entities"):
                L.append("_None recorded._")
        elif k == "endpoints":
            for e in sec.get("endpoints", []):
                L.append(f"- **{e['method']} {e['path']}** -- {e['purpose']}")
                L.append(f"  - Auth: {e['auth']}; Authorization: {e['authorization']}")
                if e["request_params"]:
                    L.append("  - Params: " + ", ".join(e["request_params"]))
                if truthy(e["request_example"]):
                    L.append(f"  - Request example: `{e['request_example']}`")
                if truthy(e["response_example"]):
                    L.append(f"  - Response example: `{e['response_example']}`")
                if e["success_responses"]:
                    L.append("  - Success: " + j(f"{r['code']} {r['description']}" for r in e["success_responses"]))
                if e["error_responses"]:
                    L.append("  - Errors: " + j(f"{r['code']} {r['description']}".strip(_TRIM) for r in e["error_responses"]))
                if e["validation_rules"]:
                    L.append("  - Validation: " + j(e["validation_rules"]))
                if e.get("business_rules"):
                    L.append("  - Business rules: " + j(e["business_rules"]))
                if e.get("side_effects"):
                    L.append("  - Side effects: " + j(e["side_effects"]))
                L.append("  - " + ("Implements: " + ",".join(e["requirement_ids"]) if e["requirement_ids"]
                                   else "UNLINKED -- see Consistency Validation")
                         + (" | Entities: " + ",".join(e["related_entities"]) if e["related_entities"] else ""))
            if not sec.get("endpoints"):
                L.append("_None recorded._")
        elif k == "screens":
            for sc in sec.get("screens", []):
                L.append(f"- **{sc['name']}** ({sc['user']}) -- {sc['purpose']}")
                if truthy(sc["entry_point"]):
                    L.append(f"  - Entry point: {sc['entry_point']}")
                if truthy(sc["layout"]):
                    L.append(f"  - Layout: {sc['layout']}")
                if sc["components"]:
                    L.append("  - Components: " + ", ".join(sc["components"]))
                if sc["fields"]:
                    L.append("  - Fields: " + ", ".join(sc["fields"]))
                st = [(n, sc[f"{n}_state"]) for n in ("loading", "empty", "error", "success") if truthy(sc[f"{n}_state"])]
                if st:
                    L.append("  - States: " + j(f"{n}: {v}" for n, v in st))
            for f in sec.get("forms", []):
                L.append(f"- **Form: {f['name']}** -- fields: " + ", ".join(f["fields"]) + "; validation: " + j(f["validation"]))
            if sec.get("navigation"):
                L.append("**Navigation:**")
                L += [f"- {n}" for n in sec["navigation"]]
            if truthy(sec.get("responsive_notes")):
                L.append("**Responsive:** " + sec["responsive_notes"])
            if truthy(sec.get("accessibility_notes")):
                L.append("**Accessibility:** " + sec["accessibility_notes"])
            if not sec.get("screens") and not sec.get("forms"):
                L.append("_None recorded._")
        elif k == "requirements":
            for r in sec.get("requirements", []):
                L.append(f"- **{r['key']}** [{r['priority']}]" + (f" ({r['category']})" if truthy(r.get("category")) else "")
                         + f" {r['title']} -- {r['description']} (_{r['source']}_)")
                if truthy(r.get("related_actor")):
                    L.append(f"  - Related actor: {r['related_actor']}")
                if truthy(r.get("rationale")):
                    L.append(f"  - Rationale: {r['rationale']}")
                if truthy(r.get("business_rule")):
                    L.append(f"  - Business rule: {r['business_rule']}")
                if r["acceptance_criteria"]:
                    L.append("  - Acceptance: " + j(r["acceptance_criteria"]))
                if r["depends_on"]:
                    L.append("  - Depends on: " + ", ".join(r["depends_on"]))
            if not sec.get("requirements"):
                L.append("_None recorded._")
        elif k == "milestones":
            for m in sec.get("milestones", []):
                L.append(f"- **{m['key']}** {m['title']} ({m['estimate_label']})")
                if truthy(m["objective"]):
                    L.append(f"  - Objective: {m['objective']}")
                if m["dependencies"]:
                    L.append("  - Depends on: " + ", ".join(m["dependencies"]))
                if m["deliverables"]:
                    L.append("  - Deliverables: " + j(m["deliverables"]))
                if m["exit_criteria"]:
                    L.append("  - Exit criteria: " + j(m["exit_criteria"]))
        elif k == "tasks":
            for t in sec.get("tasks", []):
                L.append(f"- **{t['task_code']}** [{t['role_name']}, {t['milestone_key']}, {t['difficulty']}] {t['title']}")
                L.append(f"  - {t['description']}")
                L.append("  - Skills: " + ", ".join(x["name"] for x in t["required_skills"]))
                if t["prerequisites"]:
                    L.append("  - Prerequisites: " + j(t["prerequisites"]))
                if t["dependencies"]:
                    L.append("  - Depends on: " + ", ".join(t["dependencies"]))
                if t["deliverables"]:
                    L.append("  - Deliverables: " + j(t["deliverables"]))
                if t.get("affected_artifacts"):
                    L.append("  - Affected artifacts: " + ", ".join(t["affected_artifacts"]))
                if t["acceptance_criteria"]:
                    L.append("  - Acceptance: " + j(t["acceptance_criteria"]))
                if t["requirement_ids"]:
                    L.append("  - Implements: " + ", ".join(t["requirement_ids"]))
        elif k == "roles":
            for r in sec.get("roles", []):
                L.append(f"- **{r['role_name']}** -- {r['why']}")
                if r.get("task_codes"):
                    L.append("  - Owns tasks: " + ", ".join(r["task_codes"]))
                if truthy(r.get("collaboration_notes")):
                    L.append(f"  - Collaboration: {r['collaboration_notes']}")
                if r.get("dependencies"):
                    L.append("  - Depends on roles: " + ", ".join(r["dependencies"]))
        elif k == "skills":
            for sk in sec.get("skills", []):
                L.append(f"- {sk['name']} (weight {iv(sk['weight'])}, {sk['source']})"
                         + (" -- roles: " + ", ".join(sk["related_roles"]) if sk.get("related_roles") else "")
                         + ("; tasks: " + ", ".join(sk["related_tasks"]) if sk.get("related_tasks") else ""))
        elif k == "risks":
            for r in sec.get("risks", []):
                L.append(f"- **{r['name']}** [{r['probability']}/{r['impact']}, severity: {r['severity']}] -- {r['mitigation']}")
                if truthy(r.get("contingency")):
                    L.append(f"  - Contingency: {r['contingency']}")
                if truthy(r.get("owner")):
                    L.append(f"  - Owner: {r['owner']}")
        elif k == "traceability":
            for r in sec.get("rows", []):
                L.append(f"- {r['task_code']} -> " + ", ".join(r["requirement_ids"]))
        elif k == "validation":
            L.append(sec.get("summary") or "")
            L.append("")
            for i in sec.get("issues", []):
                L.append(f"- **[{i['severity']}] {i['issue']}** -- {i['affected_artifact']}")
                L.append(f"  - {i['explanation']}")
                L.append(f"  - Resolution: {i['resolution']}")
        L.append("")
    if bp.get("diagrams"):
        L.append("## Diagrams")
        for d in bp["diagrams"]:
            L += [f"### {d['title']}", "```mermaid", d["mermaid"], "```", ""]
    return "\n".join(L)
