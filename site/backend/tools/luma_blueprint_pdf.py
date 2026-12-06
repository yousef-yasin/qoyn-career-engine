#!/usr/bin/env python3
"""
utbn-backend/tools/luma_blueprint_pdf.py

Renders a QOYN Phase 3 Luma Blueprint (already-compiled JSON, produced by
lib/luma_blueprint_compiler.php) into a professional, complete, paginated
PDF document (spec section 19: cover page, table of contents, every
Blueprint section, diagrams with source notation).

Reuses PyMuPDF (fitz) -- the SAME PDF library this project already depends
on for tools/pdf_to_images.py and the ai-service PDF-text-extraction path
-- rather than introducing a second PDF dependency. The codebase's other
PDF-GENERATION path (api/certificate_download.php, via the wkhtmltopdf
binary) was verified NOT installed on this machine, so this script is the
one that is actually reusable/available end-to-end here.

Usage: python luma_blueprint_pdf.py --json <blueprint.json> --out <out.pdf>
Prints {"ok": true, "pages": N} or {"ok": false, "error": "..."} to stdout.
"""
import argparse
import json
import sys
import textwrap

try:
    import fitz  # PyMuPDF
except Exception as e:
    print(json.dumps({"ok": False, "error": "PYMUPDF_NOT_INSTALLED", "detail": str(e)}))
    sys.exit(2)

PAGE_W, PAGE_H = 595, 842  # A4 points
MARGIN = 50
NAVY = (10 / 255, 46 / 255, 93 / 255)
GRAY = (0.35, 0.35, 0.35)
BLACK = (0.05, 0.05, 0.05)


class PdfWriter:
    def __init__(self):
        self.doc = fitz.open()
        self.page = None
        self.y = MARGIN

    def new_page(self):
        self.page = self.doc.new_page(width=PAGE_W, height=PAGE_H)
        self.y = MARGIN
        return self.page

    def ensure_space(self, needed):
        if self.y + needed > PAGE_H - MARGIN:
            self.new_page()

    def text(self, s, size=10, color=BLACK, bold=False, indent=0, gap=4, wrap_width=95):
        if s is None:
            s = ""
        font = "helv-bold" if bold else "helv"
        wrapped = []
        for line in str(s).split("\n"):
            if line.strip() == "":
                wrapped.append("")
                continue
            wrapped.extend(textwrap.wrap(line, width=wrap_width) or [""])
        for line in wrapped:
            self.ensure_space(size + gap)
            self.page.insert_text((MARGIN + indent, self.y + size), line, fontsize=size, fontname="helv", color=color)
            self.y += size + gap

    def heading(self, s, size=15, gap_before=14, gap_after=8):
        self.ensure_space(size + gap_before + gap_after)
        self.y += gap_before
        self.page.insert_text((MARGIN, self.y + size), s, fontsize=size, fontname="helv", color=NAVY)
        self.y += size + gap_after

    def hr(self):
        self.ensure_space(10)
        self.page.draw_line((MARGIN, self.y), (PAGE_W - MARGIN, self.y), color=(0.85, 0.85, 0.85), width=0.6)
        self.y += 10


def stamp_footer(doc, footer_label: str):
    """Adds a consistent footer (running document label + page N of M) to
    every page except the cover (index 0), which stays clean per standard
    document convention."""
    total = doc.page_count
    footer_y_line = PAGE_H - MARGIN + 14
    footer_y_text = PAGE_H - MARGIN + 26
    for i in range(1, total):
        page = doc[i]
        page.draw_line((MARGIN, footer_y_line), (PAGE_W - MARGIN, footer_y_line), color=(0.85, 0.85, 0.85), width=0.5)
        page.insert_text((MARGIN, footer_y_text), footer_label, fontsize=8, fontname="helv", color=GRAY)
        page_num = f"Page {i + 1} of {total}"
        text_width = fitz.get_text_length(page_num, fontname="helv", fontsize=8)
        page.insert_text((PAGE_W - MARGIN - text_width, footer_y_text), page_num, fontsize=8, fontname="helv", color=GRAY)


def render_cover(w: PdfWriter, blueprint: dict):
    w.new_page()
    w.y = 260
    proj = blueprint.get("project", {}) or {}
    w.page.insert_text((MARGIN, w.y), "QOYN Phase 3 -- Project Blueprint", fontsize=22, fontname="helv", color=NAVY)
    w.y += 40
    w.page.insert_text((MARGIN, w.y), str(proj.get("title") or "Untitled Project"), fontsize=16, fontname="helv", color=BLACK)
    w.y += 26
    w.page.insert_text((MARGIN, w.y), "Company: " + str(proj.get("company_name") or "-"), fontsize=11, fontname="helv", color=GRAY)
    w.y += 18
    w.page.insert_text((MARGIN, w.y), "Blueprint version: " + str(blueprint.get("version", "-")), fontsize=11, fontname="helv", color=GRAY)
    w.y += 18
    w.page.insert_text((MARGIN, w.y), "Generated: " + str(blueprint.get("generated_at", "-")), fontsize=11, fontname="helv", color=GRAY)


def render_toc(w: PdfWriter, sections: list):
    w.new_page()
    w.heading("Table of Contents", gap_before=0)
    for s in sections:
        w.text(f"{s.get('key')}.  {s.get('title')}", size=11, gap=6)


def render_requirements(w: PdfWriter, reqs: list):
    if not reqs:
        w.text("None recorded.", color=GRAY)
        return
    for r in reqs:
        cat = f" ({r.get('category')})" if r.get("category") else ""
        w.text(f"{r.get('key')}  [{r.get('priority')}]{cat}  {r.get('title')}", bold=True, size=10)
        w.text(r.get("description", ""), indent=10, size=9, color=GRAY)
        if r.get("related_actor"):
            w.text(f"Related actor: {r.get('related_actor')}", indent=10, size=8)
        if r.get("rationale"):
            w.text(f"Rationale: {r.get('rationale')}", indent=10, size=8)
        if r.get("business_rule"):
            w.text(f"Business rule: {r.get('business_rule')}", indent=10, size=8)
        for ac in r.get("acceptance_criteria") or []:
            w.text(f"- {ac}", indent=18, size=9)
        if r.get("depends_on"):
            w.text(f"Depends on: {', '.join(r.get('depends_on'))}", indent=10, size=8)
        w.text(f"Source: {r.get('source')}", indent=10, size=8, color=GRAY, gap=10)


def render_context(w: PdfWriter, ctx: dict):
    ctx = ctx or {}
    def block(label, items):
        if not items:
            return
        w.text(f"{label}:", bold=True, size=10, gap=4)
        for it in items:
            w.text(f"- {it}", indent=10, size=9)
        w.text("", gap=6)
    if ctx.get("company_context"):
        w.text("Company context:", bold=True, size=10)
        w.text(ctx.get("company_context"), indent=10, size=9, color=GRAY, gap=8)
    block("Constraints", ctx.get("constraints"))
    block("Source files provided", ctx.get("source_files"))
    block("Provided facts (source_facts)", ctx.get("source_facts"))
    block("Recommendations (derived_recommendations)", ctx.get("recommendations"))
    block("Assumptions", ctx.get("assumptions"))
    block("Unknowns", ctx.get("unknowns"))


def render_actors(w: PdfWriter, actors: list, personas: list):
    if not actors and not personas:
        w.text("None recorded.", color=GRAY)
        return
    for a in actors or []:
        w.text(f"{a.get('name')}", bold=True, size=10)
        w.text(a.get("description", ""), indent=10, size=9, color=GRAY)
        if a.get("responsibilities"): w.text("Responsibilities: " + "; ".join(a["responsibilities"]), indent=10, size=8)
        if a.get("goals"): w.text("Goals: " + "; ".join(a["goals"]), indent=10, size=8)
        if a.get("permissions"): w.text("Permissions: " + "; ".join(a["permissions"]), indent=10, size=8)
        if a.get("interacts_with"): w.text("Interaction: " + a["interacts_with"], indent=10, size=8)
        if a.get("needs_constraints"): w.text("Needs/constraints: " + "; ".join(a["needs_constraints"]), indent=10, size=8)
        w.text("", gap=8)
    for p in personas or []:
        w.text(f"Persona: {p.get('name')}", bold=True, size=10)
        w.text("Goals: " + "; ".join(p.get("goals") or []), indent=10, size=8)
        w.text("Pain points: " + "; ".join(p.get("pain_points") or []), indent=10, size=8, gap=8)


def render_usecases(w: PdfWriter, use_cases: list, journeys: list):
    if not use_cases and not journeys:
        w.text("None recorded.", color=GRAY)
        return
    for u in use_cases or []:
        w.text(f"{u.get('name')} (actor: {u.get('actor')})", bold=True, size=10)
        if u.get("preconditions"): w.text("Preconditions: " + "; ".join(u["preconditions"]), indent=10, size=8)
        if u.get("trigger"): w.text("Trigger: " + u["trigger"], indent=10, size=8)
        if u.get("happy_path"): w.text("Main flow: " + " -> ".join(u["happy_path"]), indent=10, size=8)
        if u.get("alternative_flows"): w.text("Alternative flows: " + "; ".join(u["alternative_flows"]), indent=10, size=8)
        if u.get("exceptions"): w.text("Exceptions: " + "; ".join(u["exceptions"]), indent=10, size=8)
        if u.get("postconditions"): w.text("Postconditions: " + "; ".join(u["postconditions"]), indent=10, size=8)
        if u.get("related_requirements"): w.text("Related requirements: " + ", ".join(u["related_requirements"]), indent=10, size=8)
        w.text("", gap=8)
    for j in journeys or []:
        w.text(f"Journey: {j.get('name')} (actor: {j.get('actor')})", bold=True, size=10)
        w.text(" -> ".join(j.get("steps") or []), indent=10, size=8, gap=8)


def render_entities(w: PdfWriter, entities: list):
    if not entities:
        w.text("None recorded.", color=GRAY)
        return
    for e in entities:
        w.text(f"{e.get('name')}", bold=True, size=10)
        w.text(e.get("purpose", ""), indent=10, size=9, color=GRAY)
        def fmt_attr(a):
            extra = []
            if a.get("required"): extra.append("required")
            if a.get("default_value"): extra.append(f"default: {a.get('default_value')}")
            suffix = f", {', '.join(extra)}" if extra else ""
            return f"{a.get('name')} ({a.get('type')}{suffix})"
        attrs = ", ".join([fmt_attr(a) for a in (e.get("attributes") or [])])
        w.text(f"PK: {e.get('primary_key')}; Attributes: {attrs}", indent=10, size=8, wrap_width=100)
        fks = e.get("foreign_keys") or []
        if fks: w.text("FKs: " + ", ".join([f"{fk.get('field')} -> {fk.get('references_entity')}" for fk in fks]), indent=10, size=8)
        if e.get("relationships"): w.text("Relationships: " + "; ".join(e["relationships"]), indent=10, size=8)
        if e.get("constraints"): w.text("Constraints: " + "; ".join(e["constraints"]), indent=10, size=8)
        if e.get("indexes"): w.text("Indexes: " + "; ".join(e["indexes"]), indent=10, size=8)
        if e.get("validation_rules"): w.text("Validation: " + "; ".join(e["validation_rules"]), indent=10, size=8)
        if e.get("lifecycle"): w.text("Lifecycle: " + e["lifecycle"], indent=10, size=8)
        if e.get("delete_behavior"): w.text("Delete/update behavior: " + e["delete_behavior"], indent=10, size=8)
        w.text("", gap=8)


def render_endpoints(w: PdfWriter, endpoints: list):
    if not endpoints:
        w.text("None recorded.", color=GRAY)
        return
    for e in endpoints:
        w.text(f"{e.get('method')} {e.get('path')}", bold=True, size=10)
        w.text(e.get("purpose", ""), indent=10, size=9, color=GRAY)
        w.text(f"Auth: {e.get('auth')}; Authorization: {e.get('authorization')}", indent=10, size=8)
        if e.get("request_params"): w.text("Params: " + ", ".join(e["request_params"]), indent=10, size=8)
        if e.get("request_example"): w.text("Request example: " + e["request_example"], indent=10, size=8, wrap_width=100)
        if e.get("response_example"): w.text("Response example: " + e["response_example"], indent=10, size=8, wrap_width=100)
        sr = e.get("success_responses") or []
        if sr: w.text("Success: " + "; ".join([f"{r.get('code')} {r.get('description')}" for r in sr]), indent=10, size=8)
        er = e.get("error_responses") or []
        if er: w.text("Errors: " + "; ".join([f"{r.get('code')} {r.get('description')}".strip() for r in er]), indent=10, size=8)
        if e.get("validation_rules"): w.text("Validation: " + "; ".join(e["validation_rules"]), indent=10, size=8)
        if e.get("business_rules"): w.text("Business rules: " + "; ".join(e["business_rules"]), indent=10, size=8)
        if e.get("side_effects"): w.text("Side effects: " + "; ".join(e["side_effects"]), indent=10, size=8)
        links = ("Implements: " + ", ".join(e["requirement_ids"])) if e.get("requirement_ids") else "UNLINKED -- see Consistency Validation"
        if e.get("related_entities"): links += " | Entities: " + ", ".join(e["related_entities"])
        w.text(links, indent=10, size=8, gap=8)


def render_screens(w: PdfWriter, screens: list, forms: list, navigation: list, responsive_notes: str, accessibility_notes: str):
    if not screens and not forms:
        w.text("None recorded.", color=GRAY)
    for sc in screens or []:
        w.text(f"{sc.get('name')} ({sc.get('user', '')})", bold=True, size=10)
        w.text(sc.get("purpose", ""), indent=10, size=9, color=GRAY)
        if sc.get("entry_point"): w.text("Entry point: " + sc["entry_point"], indent=10, size=8)
        if sc.get("layout"): w.text("Layout: " + sc["layout"], indent=10, size=8)
        if sc.get("components"): w.text("Components: " + ", ".join(sc["components"]), indent=10, size=8)
        if sc.get("fields"): w.text("Fields: " + ", ".join(sc["fields"]), indent=10, size=8)
        states = [f"{k}: {v}" for k, v in [("loading", sc.get("loading_state")), ("empty", sc.get("empty_state")), ("error", sc.get("error_state")), ("success", sc.get("success_state"))] if v]
        if states: w.text("States: " + "; ".join(states), indent=10, size=8)
        w.text("", gap=8)
    for f in forms or []:
        w.text(f"Form: {f.get('name')}", bold=True, size=10)
        w.text("Fields: " + ", ".join(f.get("fields") or []), indent=10, size=8)
        w.text("Validation: " + "; ".join(f.get("validation") or []), indent=10, size=8, gap=8)
    if navigation:
        w.text("Navigation:", bold=True, size=10)
        for n in navigation:
            w.text(f"- {n}", indent=10, size=9)
    if responsive_notes:
        w.text("Responsive: " + responsive_notes, size=9, gap=6)
    if accessibility_notes:
        w.text("Accessibility: " + accessibility_notes, size=9)


def render_roles(w: PdfWriter, roles: list):
    if not roles:
        w.text("None recorded.", color=GRAY)
        return
    for r in roles:
        w.text(f"{r.get('role_name')}", bold=True, size=10)
        w.text(r.get("why", ""), indent=10, size=9, color=GRAY)
        if r.get("task_codes"): w.text("Owns tasks: " + ", ".join(r["task_codes"]), indent=10, size=8)
        if r.get("collaboration_notes"): w.text("Collaboration: " + r["collaboration_notes"], indent=10, size=8)
        if r.get("dependencies"): w.text("Depends on roles: " + ", ".join(r["dependencies"]), indent=10, size=8)
        w.text("", gap=8)


def render_tasks(w: PdfWriter, tasks: list):
    if not tasks:
        w.text("None recorded.", color=GRAY)
        return
    for t in tasks:
        skills = ", ".join([s.get("name", "") for s in (t.get("required_skills") or [])])
        w.text(f"{t.get('task_code')}  [{t.get('role_name')} | {t.get('milestone_key')} | {t.get('difficulty', '')}]  {t.get('title')}", bold=True, size=10)
        w.text(t.get("description", ""), indent=10, size=9, color=GRAY)
        if skills:
            w.text(f"Skills: {skills}", indent=10, size=8)
        if t.get("prerequisites"):
            w.text(f"Prerequisites: {'; '.join(t['prerequisites'])}", indent=10, size=8)
        deps = t.get("dependencies") or []
        if deps:
            w.text(f"Depends on: {', '.join(deps)}", indent=10, size=8)
        if t.get("deliverables"):
            w.text(f"Deliverables: {'; '.join(t['deliverables'])}", indent=10, size=8)
        if t.get("acceptance_criteria"):
            w.text(f"Acceptance: {'; '.join(t['acceptance_criteria'])}", indent=10, size=8)
        if t.get("requirement_ids"):
            w.text(f"Implements: {', '.join(t['requirement_ids'])}", indent=10, size=8)
        if t.get("affected_artifacts"):
            w.text(f"Affected artifacts: {', '.join(t['affected_artifacts'])}", indent=10, size=8)
        w.text("", gap=8)


def render_milestones(w: PdfWriter, milestones: list):
    if not milestones:
        w.text("None recorded.", color=GRAY)
        return
    for m in milestones:
        w.text(f"{m.get('key')}  {m.get('title')}  ({m.get('estimate_label', '')})", bold=True, size=10)
        if m.get("objective"): w.text("Objective: " + m["objective"], indent=10, size=8)
        if m.get("dependencies"): w.text("Depends on: " + ", ".join(m["dependencies"]), indent=10, size=8)
        if m.get("deliverables"): w.text("Deliverables: " + "; ".join(m["deliverables"]), indent=10, size=8)
        if m.get("exit_criteria"): w.text("Exit criteria: " + "; ".join(m["exit_criteria"]), indent=10, size=8)
        w.text("", gap=6)


def render_skills(w: PdfWriter, skills: list):
    if not skills:
        w.text("None recorded.", color=GRAY)
        return
    for s in skills:
        extra = []
        if s.get("related_roles"): extra.append("roles: " + ", ".join(s["related_roles"]))
        if s.get("related_tasks"): extra.append("tasks: " + ", ".join(s["related_tasks"]))
        suffix = (" -- " + "; ".join(extra)) if extra else ""
        w.text(f"{s.get('name')}  --  weight {s.get('weight')}  ({s.get('source')}){suffix}", size=10)


def render_risks(w: PdfWriter, risks: list):
    if not risks:
        w.text("None recorded.", color=GRAY)
        return
    for r in risks:
        w.text(f"{r.get('name')}  [{r.get('probability')}/{r.get('impact')}, severity: {r.get('severity', '')}]", bold=True, size=10)
        w.text(r.get("mitigation", ""), indent=10, size=9, color=GRAY)
        if r.get("contingency"): w.text("Contingency: " + r["contingency"], indent=10, size=8)
        if r.get("owner"): w.text("Owner: " + r["owner"], indent=10, size=8)
        w.text("", gap=6)


def render_traceability(w: PdfWriter, rows: list):
    if not rows:
        w.text("None recorded.", color=GRAY)
        return
    for r in rows:
        reqs = ", ".join(r.get("requirement_ids") or []) or "-"
        w.text(f"{r.get('task_code')}  ->  {reqs}", size=9)


SEVERITY_COLOR = {"high": (0.75, 0.15, 0.15), "medium": (0.75, 0.55, 0.05), "low": (0.15, 0.55, 0.2)}


def render_validation(w: PdfWriter, issues: list, summary: str):
    if summary:
        w.text(summary, size=10, gap=10)
    if not issues:
        w.text("No consistency issues detected.", color=GRAY)
        return
    for i in issues:
        severity = str(i.get("severity", "medium")).lower()
        color = SEVERITY_COLOR.get(severity, GRAY)
        w.text(f"[{severity.upper()}] {i.get('issue', '')}", bold=True, size=10, color=color)
        if i.get("affected_artifact"):
            w.text("Affected artifact: " + i["affected_artifact"], indent=10, size=8)
        if i.get("explanation"):
            w.text("Explanation: " + i["explanation"], indent=10, size=8, wrap_width=100)
        if i.get("resolution"):
            w.text("Resolution: " + i["resolution"], indent=10, size=8, wrap_width=100)
        w.text("", gap=8)


def render_list(w: PdfWriter, items: list):
    items = [i for i in (items or []) if str(i).strip() != ""]
    if not items:
        w.text("None recorded.", color=GRAY)
        return
    for it in items:
        w.text(f"- {it}", size=10)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--json", required=True)
    ap.add_argument("--out", required=True)
    args = ap.parse_args()

    with open(args.json, "r", encoding="utf-8") as f:
        blueprint = json.load(f)

    w = PdfWriter()
    render_cover(w, blueprint)

    sections = blueprint.get("sections") or []
    render_toc(w, sections)

    for s in sections:
        w.new_page()
        w.heading(f"{s.get('key')}. {s.get('title')}", gap_before=0)
        kind = s.get("kind")
        if kind == "text":
            w.text(s.get("content") or "Not specified.")
        elif kind == "list":
            render_list(w, s.get("items"))
        elif kind == "context":
            render_context(w, s.get("context"))
        elif kind == "actors":
            render_actors(w, s.get("actors"), s.get("personas"))
        elif kind == "usecases":
            render_usecases(w, s.get("use_cases"), s.get("journeys"))
        elif kind == "entities":
            render_entities(w, s.get("entities"))
        elif kind == "endpoints":
            render_endpoints(w, s.get("endpoints"))
        elif kind == "screens":
            render_screens(w, s.get("screens"), s.get("forms"), s.get("navigation"), s.get("responsive_notes"), s.get("accessibility_notes"))
        elif kind == "roles":
            render_roles(w, s.get("roles"))
        elif kind == "requirements":
            render_requirements(w, s.get("requirements"))
        elif kind == "milestones":
            render_milestones(w, s.get("milestones"))
        elif kind == "tasks":
            render_tasks(w, s.get("tasks"))
        elif kind == "skills":
            render_skills(w, s.get("skills"))
        elif kind == "risks":
            render_risks(w, s.get("risks"))
        elif kind == "traceability":
            render_traceability(w, s.get("rows"))
        elif kind == "validation":
            render_validation(w, s.get("issues"), s.get("summary"))
        else:
            w.text("Not specified.", color=GRAY)

    diagrams = blueprint.get("diagrams") or []
    if diagrams:
        w.new_page()
        w.heading("Diagrams (Mermaid source)", gap_before=0)
        for d in diagrams:
            w.text(d.get("title", ""), bold=True, size=12, gap=8)
            w.text(d.get("mermaid", ""), size=8, color=GRAY, wrap_width=110)
            w.text("", gap=12)

    open_decisions = blueprint.get("open_decisions") or []
    if open_decisions:
        w.new_page()
        w.heading("Open Decisions / Unknowns", gap_before=0)
        render_list(w, open_decisions)

    proj = blueprint.get("project", {}) or {}
    footer_label = "QOYN Phase 3 -- Project Blueprint | " + str(proj.get("title") or "Untitled Project")
    if len(footer_label) > 90:
        footer_label = footer_label[:87] + "..."
    stamp_footer(w.doc, footer_label)

    w.doc.save(args.out)
    print(json.dumps({"ok": True, "pages": w.doc.page_count}))


if __name__ == "__main__":
    raise SystemExit(main())
