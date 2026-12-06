# -*- coding: utf-8 -*-
from pptx import Presentation
from pptx.util import Inches, Pt, Emu
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.enum.shapes import MSO_SHAPE, MSO_CONNECTOR

NAVY = RGBColor(0x0A, 0x2E, 0x5D)
NAVY2 = RGBColor(0x0D, 0x3A, 0x73)
INK = RGBColor(0x17, 0x1F, 0x2E)
MUTED = RGBColor(0x5c, 0x64, 0x72)
LINE = RGBColor(0xe7, 0xe1, 0xd2)
YELLOW = RGBColor(0xFF, 0xC2, 0x4A)
YELLOWDEEP = RGBColor(0x8f, 0x5c, 0x04)
CREAM = RGBColor(0xFB, 0xF6, 0xEC)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
GOOD = RGBColor(0x21, 0x5c, 0x42)
BAD = RGBColor(0x7a, 0x2a, 0x1f)

HEAD = "Montserrat"
BODY = "Poppins"

PAGE_PX = 794.0
SW, SH = Inches(8.27), Inches(11.69)
prs = Presentation()
prs.slide_width = SW
prs.slide_height = SH
BLANK = prs.slide_layouts[6]


def P(px):
    return Inches(px * 8.27 / PAGE_PX)


def slide():
    return prs.slides.add_slide(BLANK)


def bg(s, color):
    s.background.fill.solid(); s.background.fill.fore_color.rgb = color


def rect(s, x, y, w, h, fill=None, line=None, line_w=1.0):
    sp = s.shapes.add_shape(MSO_SHAPE.RECTANGLE, x, y, w, h)
    if fill is None: sp.fill.background()
    else: sp.fill.solid(); sp.fill.fore_color.rgb = fill
    if line is None: sp.line.fill.background()
    else: sp.line.color.rgb = line; sp.line.width = Pt(line_w)
    sp.shadow.inherit = False
    return sp


def hline(s, x, y, w, color=LINE, weight=1.5):
    ln = s.shapes.add_connector(MSO_CONNECTOR.STRAIGHT, x, y, x + w, y)
    ln.line.color.rgb = color; ln.line.width = Pt(weight)
    return ln


def text(s, x, y, w, h, t, size=11, color=INK, bold=False, font=BODY, align=PP_ALIGN.LEFT,
         anchor=MSO_ANCHOR.TOP, spacing=1.3, italic=False):
    tb = s.shapes.add_textbox(x, y, w, h)
    tf = tb.text_frame; tf.word_wrap = True; tf.vertical_anchor = anchor
    tf.margin_left = 0; tf.margin_right = 0; tf.margin_top = 0; tf.margin_bottom = 0
    lines = t.split("\n")
    for i, line in enumerate(lines):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        p.alignment = align
        p.line_spacing = spacing
        r = p.add_run(); r.text = line
        r.font.size = Pt(size); r.font.bold = bold; r.font.italic = italic
        r.font.name = font; r.font.color.rgb = color
    return tb


def rich(s, x, y, w, h, runs_lines, align=PP_ALIGN.LEFT, anchor=MSO_ANCHOR.TOP, spacing=1.3):
    """runs_lines: list of lines, each line is a list of (text, size, color, bold, font, italic)"""
    tb = s.shapes.add_textbox(x, y, w, h)
    tf = tb.text_frame; tf.word_wrap = True; tf.vertical_anchor = anchor
    tf.margin_left = 0; tf.margin_right = 0; tf.margin_top = 0; tf.margin_bottom = 0
    for i, line in enumerate(runs_lines):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        p.alignment = align
        p.line_spacing = spacing
        for (t_, size, color, bold, font, italic) in line:
            r = p.add_run(); r.text = t_
            r.font.size = Pt(size); r.font.bold = bold; r.font.name = font
            r.font.color.rgb = color; r.font.italic = italic
    return tb


def pic(s, path, x, y, w=None, h=None):
    return s.shapes.add_picture(path, x, y, width=w, height=h)


def header(s, section):
    rect(s, 0, 0, P(794), P(52), fill=NAVY)
    pic(s, LOGO_W, P(18), P(16), h=P(16))
    text(s, P(794 - 460 - 48), P(0), P(460), P(52), section, size=8.5, color=RGBColor(0xcf,0xe0,0xf5),
         bold=True, font=HEAD, align=PP_ALIGN.RIGHT, anchor=MSO_ANCHOR.MIDDLE)


def footer(s, pagenum):
    text(s, P(48), P(1123-30), P(200), P(24), "QOYN", size=9, color=NAVY, bold=True, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
    text(s, P(0), P(1123-30), P(794), P(24), "From Learning to Potential", size=9, color=MUTED, bold=True, font=HEAD,
         align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    text(s, P(794-200-48), P(1123-30), P(200), P(24), f"{pagenum:02d} / 12", size=9, color=NAVY, bold=True, font=HEAD,
         align=PP_ALIGN.RIGHT, anchor=MSO_ANCHOR.MIDDLE)


def kicker(s, x, y, t, color=YELLOWDEEP, w=650):
    text(s, x, y, P(w), P(20), t.upper(), size=10, color=color, bold=True, font=HEAD)


LOGO = "qoyn_logo_large.png"
LOGO_W = "qoyn_logo_white_small.png"
SHOT_CAPSTONE = "shot_capstone.png"
SHOT_PHASE2 = "shot_phase2.png"
SHOT_INTERESTS = "asset_profile_interests_tight.png"
SHOT_AIRESULTS_MED = "asset_ai_results_medium.png"
SHOT_PORTFOLIO = "asset_portfolio_stats.png"
SHOT_QPE = "asset_qpe_hero.png"
SHOT_QPEFACTORS = "asset_qpe_factors.png"
SHOT_COURSES = "asset_courses.png"
SHOT_COMPANYREQ = "asset_capstone_requirements.png"


# ============================================================= PAGE 1 — COVER
s = slide(); bg(s, CREAM)
text(s, P(48), P(34), P(400), P(40), "JORDAN 2076 HACKATHON\nSTAGE 2 — IDEA & PROPOSAL", size=9.5, color=NAVY,
     bold=True, font=HEAD, spacing=1.4)
rect(s, P(794-48-140), P(34), P(140), P(30), fill=YELLOW)
text(s, P(794-48-140), P(34), P(140), P(30), "AMMAN 2076", size=9.5, color=NAVY, bold=True, font=HEAD,
     align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
pic(s, LOGO, P(48), P(76), h=P(80))
rich(s, P(50), P(178), P(650), P(90), [
    [("FROM LEARNING", 30, NAVY, True, HEAD, False)],
    [("TO ", 30, NAVY, True, HEAD, False), ("POTENTIAL.", 30, YELLOWDEEP, True, HEAD, False)],
], spacing=1.05)
text(s, P(50), P(288), P(430), P(70),
     "An AI-powered learning-to-career ecosystem that transforms learning into measurable, evidence-based career readiness.",
     size=11.5, color=MUTED, font=BODY, spacing=1.4)
tags = ["Learning", "Skills", "Projects", "Evidence", "Career"]
tx = 50
for i, tg in enumerate(tags):
    text(s, P(tx), P(390), P(90), P(20), (tg + ("  →" if i < len(tags)-1 else "")).upper(), size=8.5,
         color=NAVY, bold=True, font=HEAD)
    tx += 18 + len(tg) * 7.5
rect(s, P(48), P(420-13), P(310), P(26), fill=NAVY)
text(s, P(68), P(420-13), P(290), P(26), "REAL QOYN OUTPUT — PHASE 3 AI ARCHITECT", size=8.5, color=WHITE,
     bold=True, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
rect(s, P(48), P(420), P(698), P(26), fill=RGBColor(0xee,0xf0,0xf3), line=RGBColor(0xe2,0xe5,0xea), line_w=0.75)
pic(s, SHOT_CAPSTONE, P(48), P(446), w=P(698), h=P(485))
rect(s, P(48), P(446), P(698), P(485), line=RGBColor(0x0a,0x20,0x40), line_w=0.75)
text(s, P(48), P(1123-36-40), P(300), P(60), "TRACK", size=9, color=MUTED, bold=True, font=HEAD)
text(s, P(48), P(1123-36-25), P(400), P(25), "Innovation in Education & Learning Systems", size=10, color=MUTED)
text(s, P(794-350-48), P(1123-36-58), P(350), P(20), "TEAM", size=9.5, color=YELLOWDEEP, bold=True, font=HEAD,
     align=PP_ALIGN.RIGHT)
rich(s, P(794-350-48), P(1123-36-46), P(350), P(46), [
    [("Yousef Yasin", 16, NAVY, True, HEAD, False)],
    [("Ruaa Hussin", 16, NAVY, True, HEAD, False)],
], align=PP_ALIGN.RIGHT, spacing=1.3)


# ============================================================= PAGE 2 — EXEC SUMMARY
s = slide(); bg(s, CREAM)
header(s, "EXECUTIVE SUMMARY")
kicker(s, P(48), P(80), "02 — Executive Summary")
text(s, P(48), P(97), P(698), P(70),
     "The missing connection between\nlearning and career readiness", size=25, color=NAVY, bold=True, font=HEAD,
     spacing=1.05)
text(s, P(48), P(178), P(698), P(45),
     "Students spend years learning without a system that connects what they know to what career they can realistically pursue.",
     size=13, color=INK, bold=True, spacing=1.4)
text(s, P(48), P(230), P(680), P(40),
     "QOYN is an AI-powered learning-to-career ecosystem connecting what a learner knows, builds, and performs — replacing self-reported claims with graded, auditable evidence.",
     size=11, color=INK, spacing=1.5)
blocks = [
    ("THE PROBLEM", "Practical ability is hard to measure — a CV lists skills, but the claim is self-reported and unverifiable."),
    ("THE SOLUTION", "A continuous AI loop that assesses, personalizes, and evaluates real projects with graded, auditable evidence."),
    ("OBJECTIVES", "Every pilot learner receives a skill-gap report, completes a graded project, and builds a consolidated evidence profile."),
    ("EXPECTED VALUE", "A stronger, more legible bridge between what a learner has done and what Jordan's labor market needs."),
]
bx, by, bw, bh = 48, 292, 333, 60
for i, (h_, p_) in enumerate(blocks):
    col = i % 2; row = i // 2
    x = bx + col * (bw + 28); y = by + row * (bh + 16)
    rect(s, P(x), P(y), P(4), P(bh), fill=YELLOW)
    text(s, P(x+14), P(y), P(bw-14), P(16), h_, size=10, color=NAVY, bold=True, font=HEAD)
    text(s, P(x+14), P(y+18), P(bw-14), P(bh-18), p_, size=9, color=MUTED, spacing=1.3)
rect(s, P(48), P(428), P(698), P(26), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_PHASE2, P(48), P(454), w=P(698), h=P(416))
rect(s, P(48), P(454), P(698), P(416), line=RGBColor(0x0a,0x20,0x40), line_w=0.75)
rich(s, P(48), P(878), P(698), P(30), [[("Real QOYN output — ", 9.5, NAVY, True, BODY, False),
    ("a learner's recorded project evidence: AI score, company score, final score, and coins.", 9.5, MUTED, False, BODY, False)]])
trad = ["Study", "Course", "Exam", "Grade", "Graduate"]
qoyn_row = ["Assess", "Discover", "Learn", "Build", "Evaluate", "Improve", "Prove", "Career"]
rw = 794 - 96
cw1 = rw / len(trad)
for i, t_ in enumerate(trad):
    rect(s, P(48+i*cw1), P(1123-76), P(cw1), P(38), fill=RGBColor(0xef,0xe9,0xd9))
    text(s, P(48+i*cw1), P(1123-76), P(cw1), P(38), t_, size=9, color=MUTED, bold=True, font=HEAD,
         align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
cw2 = rw / len(qoyn_row)
for i, t_ in enumerate(qoyn_row):
    isextra = i >= 5
    rect(s, P(48+i*cw2), P(1123-38), P(cw2), P(38), fill=(YELLOW if isextra else NAVY))
    text(s, P(48+i*cw2), P(1123-38), P(cw2), P(38), t_, size=9, color=(NAVY if isextra else WHITE), bold=True,
         font=HEAD, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)


# ============================================================= PAGE 3 — PROBLEM
s = slide(); bg(s, CREAM)
header(s, "PROBLEM STATEMENT & CONTEXT")
kicker(s, P(48), P(80), "03 — Problem Statement & Context")
rich(s, P(48), P(97), P(698), P(120), [
    [("Jordan's challenge is not only access to learning.", 21, NAVY, True, HEAD, False)],
    [("It is the ", 21, NAVY, True, HEAD, False), ("translation", 21, YELLOWDEEP, True, HEAD, False),
     (" of learning into", 21, NAVY, True, HEAD, False)],
    [("employable capability.", 21, NAVY, True, HEAD, False)],
], spacing=1.15)
stats = [
    ("21.4", "%", "Unemployment among Jordanians, Q3 2025 — real capacity, not a shortage of people.", "[1] Dept. of Statistics, Jordan"),
    ("51.0", "%", "of the unemployed hold education higher than secondary level.", "[1] Dept. of Statistics, Jordan"),
    ("38.9", "%", "Youth (15–24) unemployment, 2025 — school-to-work is where the gap bites.", "[2] World Bank, WDI 2025"),
]
sw_ = (698 - 28) / 3
for i, (n, u, d, src) in enumerate(stats):
    x = 48 + i * (sw_ + 14)
    rect(s, P(x), P(250), P(sw_), P(160), fill=NAVY)
    rich(s, P(x+18), P(262), P(sw_-36), P(50), [[(n, 38, YELLOW, True, HEAD, False), (u, 18, YELLOW, True, HEAD, False)]])
    text(s, P(x+18), P(316), P(sw_-36), P(60), d, size=9.5, color=RGBColor(0xdc,0xe6,0xf6), spacing=1.4)
    text(s, P(x+18), P(382), P(sw_-36), P(20), src, size=8, color=RGBColor(0x8f,0xa8,0xcc), bold=True)
gcells = [("Academic Learning", "Curricula cover fundamentals"), ("Practical Capability", "Limited hands-on evidence [3]"),
          ("Labor-Market Readiness", "Specific, evolving role needs")]
ggap = 50
cellw = (698 - 2*ggap) / 3
cx = 48
for i, (hh, dd) in enumerate(gcells):
    rect(s, P(cx), P(470), P(cellw), P(90), fill=CREAM, line=NAVY, line_w=1.5)
    text(s, P(cx+8), P(485), P(cellw-16), P(20), hh, size=11, color=NAVY, bold=True, font=HEAD, align=PP_ALIGN.CENTER)
    text(s, P(cx+8), P(508), P(cellw-16), P(40), dd, size=8.5, color=MUTED, align=PP_ALIGN.CENTER, spacing=1.3)
    cx += cellw
    if i < 2:
        rect(s, P(cx), P(500), P(ggap), P(30), fill=YELLOWDEEP)
        text(s, P(cx), P(500), P(ggap), P(30), "GAP", size=8, color=WHITE, bold=True, font=HEAD,
             align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
        cx += ggap
rect(s, P(48), P(575), P(698), P(70), fill=NAVY)
rich(s, P(68), P(588), P(660), P(45), [[("QOYN ", 11, YELLOW, True, HEAD, False),
    ("is the continuity layer across all three — personalized, practical, and evidence-based, without replacing any of them.",
     10.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False)]], spacing=1.4)
rect(s, P(48), P(670), P(6), P(150), fill=YELLOWDEEP)
text(s, P(70), P(680), P(650), P(18), "LEFT UNADDRESSED", size=9.5, color=YELLOWDEEP, bold=True, font=HEAD)
text(s, P(70), P(702), P(650), P(110),
     "This gap compounds with every graduating cohort: credentials keep describing what a learner knows, while "
     "employers keep hiring for what a learner can do — widening the distance between the education system's "
     "output and the labor market's actual needs.",
     size=13.5, color=NAVY, bold=True, font=HEAD, spacing=1.5)
refs = [
    ("[1]", "Department of Statistics — Jordan.", ' "Unemployment Rate Declined in the Kingdom to 16.2%," Labor Force Survey, Q3 2025, published 2 Dec 2025.'),
    ("[2]", "World Bank.", " World Development Indicators, youth unemployment (modeled ILO estimate), Jordan, 2025."),
    ("[3]", "MoDEE & The World Bank Group.", ' "Digital Skills Supply and Demand Gap Analysis," 2022 — curricula cover fundamentals "theoretically" but remain "deficient in hands-on or practical training."'),
]
ry = 950
for rn, rb, rt in refs:
    rich(s, P(48), P(ry), P(30), P(30), [[(rn, 9.5, YELLOWDEEP, True, HEAD, False)]])
    rich(s, P(74), P(ry), P(672), P(36), [[(rb, 9.5, INK, True, BODY, False), (rt, 9.5, MUTED, False, BODY, False)]], spacing=1.35)
    ry += 38
footer(s, 3)


# ============================================================= PAGE 4 — TARGET USERS
s = slide(); bg(s, CREAM)
header(s, "TARGET USERS")
kicker(s, P(48), P(80), "04 — Target Users")
rich(s, P(48), P(97), P(698), P(70), [
    [("The learner is stuck between", 21, NAVY, True, HEAD, False)],
    [('"what I studied" and "what I can ', 21, NAVY, True, HEAD, False), ("do.\"", 21, YELLOWDEEP, True, HEAD, False)],
], spacing=1.15)
personas = [
    ("01", "THE UNCERTAIN LEARNER", '"I finished the course, but I don\'t know if I can actually perform the role."',
     "an AI-generated project matched to the target role, evaluated with sandboxed evidence."),
    ("02", "THE UNVERIFIED LEARNER", '"My CV lists skills, but I have little evidence that proves them."',
     "a graded, evidence-backed result recorded per project — not a self-declared skill tag."),
    ("03", "THE LOST LEARNER", '"I don\'t know which skill to learn next or which career direction fits me."',
     "a skill-gap report tied to one target role, ranking exactly what to learn next."),
]
py = 230
for num, tag, quote, sol in personas:
    rect(s, P(48), P(py), P(150), P(96), fill=NAVY)
    rich(s, P(64), P(py+16), P(120), P(70), [[(num, 10, YELLOW, True, HEAD, False)], [(tag, 10, YELLOW, True, HEAD, False)]], spacing=1.3)
    rect(s, P(198), P(py), P(548), P(96), fill=WHITE, line=LINE, line_w=1)
    text(s, P(224), P(py+16), P(500), P(36), quote, size=13.5, color=NAVY, bold=True, font=HEAD, spacing=1.3)
    rich(s, P(224), P(py+58), P(500), P(30), [[("QOYN: ", 10, NAVY, True, BODY, False), (sol, 10, MUTED, False, BODY, False)]], spacing=1.4)
    py += 110
rect(s, P(48), P(685), P(698), P(26), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_INTERESTS, P(48), P(711), w=P(698), h=P(208))
rect(s, P(48), P(711), P(698), P(208), line=RGBColor(0x0a,0x20,0x40), line_w=0.75)
rich(s, P(48), P(929), P(698), P(30), [[("Real QOYN output — ", 9.5, NAVY, True, BODY, False),
    ("the Lost Learner's actual response: career-interest selection feeding a live AI recommendation, ranked \"High\" fit.",
     9.5, MUTED, False, BODY, False)]], spacing=1.4)
rect(s, P(48), P(975), P(280), P(15), fill=NAVY2)
text(s, P(48), P(975), P(280), P(15), "SECONDARY USERS: INSTITUTIONS & EMPLOYERS", size=8, color=WHITE, bold=True, font=HEAD,
     align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
snodes = [("Learner", "Evidence of ability + a realistic direction", NAVY, WHITE),
          ("Institution", "Practical evidence alongside coursework", YELLOW, NAVY),
          ("Employer", "Skill-verified candidates, not just a CV", NAVY2, WHITE)]
nw = (698 - 60) / 3
nx = 48
for i, (hh, dd, fillc, txc) in enumerate(snodes):
    rect(s, P(nx), P(1000), P(nw), P(68), fill=fillc)
    text(s, P(nx+10), P(1012), P(nw-20), P(20), hh, size=13, color=txc, bold=True, font=HEAD, align=PP_ALIGN.CENTER)
    text(s, P(nx+10), P(1034), P(nw-20), P(30), dd, size=8.5, color=txc, align=PP_ALIGN.CENTER, spacing=1.3)
    nx += nw
    if i < 2:
        text(s, P(nx), P(1000), P(30), P(68), "↔", size=16, color=NAVY, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
        nx += 30
footer(s, 4)


# ============================================================= PAGE 5 — OBJECTIVES
s = slide(); bg(s, CREAM)
header(s, "OBJECTIVES")
kicker(s, P(48), P(80), "05 — Objectives")
text(s, P(48), P(97), P(698), P(40), "Six measurable objectives for the pilot", size=22, color=NAVY, bold=True, font=HEAD)
objectives = [
    ("Give every pilot learner a role-specific skill-gap report.",
     "Share of learners with a completed report", "Within the pilot period",
     "ESCO / O*NET-sourced gap report, ranked missing skills"),
    ("Ensure every learner completes at least one AI-graded, evidence-based project before advancing.",
     "Share of learners with ≥ 1 graded submission", "Before completing their learning path",
     "AI + company + final score, recorded per project"),
    ("Deliver a career-readiness result with an actionable improvement path per career interest.",
     "Share of learners with a recorded readiness result", "By the end of each career pathway",
     "Ranked role fit + skill gap + a named \"next step\" skill"),
    ("Maintain one consolidated evidence profile per learner — projects, certificates, verified skills, QPE.",
     "Profile completeness across active learners", "Continuous, from first graded submission",
     "Live Portfolio page, shareable via a public link"),
    ("Connect qualifying learners to real company-defined project opportunities.",
     "Share of Phase-3-eligible learners matched to a task", "Upon Phase 3 unlock",
     "Role-gated team match + a real GitHub workspace"),
    ("Keep matching and evaluation deterministic and auditable — never an invented score.",
     "Share of decisions with a traceable rule", "Continuous",
     "Weighted-formula matching; evidence only lowers a score"),
]
oy = 210
for i, (stmt, measure, timeframe, output) in enumerate(objectives, 1):
    rect(s, P(48), P(oy), P(32), P(32), fill=NAVY)
    text(s, P(48), P(oy), P(32), P(32), str(i), size=14, color=YELLOW, bold=True, font=HEAD,
         align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    nlines = 2 if len(stmt) > 78 else 1
    text(s, P(100), P(oy), P(646), P(16*nlines), stmt, size=12.5, color=NAVY, bold=True, font=HEAD, spacing=1.3)
    my = oy + 16*nlines + 8
    mw = 646/3
    for j, (lab, val) in enumerate([("MEASURE", measure), ("TIMEFRAME", timeframe), ("EXPECTED OUTPUT", output)]):
        text(s, P(100+j*mw), P(my), P(mw-14), P(12), lab, size=7.8, color=YELLOWDEEP, bold=True, font=HEAD)
        text(s, P(100+j*mw), P(my+13), P(mw-14), P(30), val, size=9, color=MUTED, spacing=1.3)
    rowh = 16*nlines + 8 + 13 + 40
    hline(s, P(48), P(oy+rowh), P(698), color=LINE, weight=0.75)
    oy += rowh + 22
footer(s, 5)


# ============================================================= PAGE 6 — PROPOSED SOLUTION: ECOSYSTEM
s = slide(); bg(s, CREAM)
header(s, "PROPOSED SOLUTION — QOYN ECOSYSTEM")
kicker(s, P(48), P(80), "06 — Proposed Solution: QOYN Ecosystem")
rich(s, P(48), P(97), P(698), P(30), [
    [("A continuous learning-to-", 20, NAVY, True, HEAD, False), ("career", 20, YELLOWDEEP, True, HEAD, False),
     (" system", 20, NAVY, True, HEAD, False)]])
text(s, P(48), P(128), P(698), P(35),
     "Each stage below feeds the next: a learner's profile drives career and skill-gap discovery, which shape the courses and projects generated, evaluated, and consolidated into one evidence record.",
     size=9.5, color=MUTED, spacing=1.4)
rect(s, P(48), P(175), P(698), P(26), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_CAPSTONE, P(48), P(201), w=P(698), h=P(485))
rect(s, P(48), P(201), P(698), P(485), line=RGBColor(0x0a,0x20,0x40), line_w=0.75)
rich(s, P(48), P(696), P(698), P(40), [[("Real QOYN output — ", 9.5, NAVY, True, BODY, False),
    ("the AI Architect breaks a real company opportunity into roles, requirements (FR-01…FR-06), and a technology stack inside the Phase 3 capstone pipeline.",
     9.5, MUTED, False, BODY, False)]], spacing=1.4)
stages = [
    ("01","Student Profile","Live","AI extracts & structures skills, CV, projects."),
    ("02","Career Discovery","Live","AI matches the profile to real roles."),
    ("03","Skill Gap Analysis","Live","O*NET / ESCO comparison, have vs. need."),
    ("04","Courses & Learning","Live","Video + quiz + sandboxed code problems."),
    ("05","Project Generation","Live","AI generates a brief matched to role & level."),
    ("06","Project Evaluation","Live","Sandboxed execution — AI grades with evidence."),
    ("07","Improvement","Live","AI explains exactly what to fix."),
    ("08","Job Simulator","Live","AI produces a role-readiness verdict with a fix-it path."),
    ("09","Company Capstone","Live","Company opportunity, AI-matched team, real GitHub."),
    ("10","Portfolio & Evidence","Live","Grades, certificates & QPE score, consolidated in one Portfolio."),
]
sy = 750
colw = 349
for i, (num, tt, tag, dd) in enumerate(stages):
    col = i % 2; row = i // 2
    x = 48 + col * colw; y = sy + row * 42
    text(s, P(x), P(y), P(24), P(18), num, size=13, color=NAVY, bold=True, font=HEAD)
    rich(s, P(x+28), P(y), P(colw-40), P(16), [[(tt+"  ", 10.5, NAVY, True, HEAD, False), ("● "+tag.upper(), 8, GOOD, True, HEAD, False)]])
    text(s, P(x+28), P(y+16), P(colw-40), P(22), dd, size=8.5, color=MUTED, spacing=1.2)
footer(s, 6)


# ============================================================= PAGE 7 — PHASE 2 & PHASE 3
s = slide(); bg(s, CREAM)
header(s, "PROPOSED SOLUTION — PHASE 2 & PHASE 3")
kicker(s, P(48), P(70), "07 — Proposed Solution: Phase 2 & Phase 3")
rich(s, P(48), P(90), P(698), P(35), [[("From individual learning to ", 19, NAVY, True, HEAD, False),
    ("real-world application", 19, YELLOWDEEP, True, HEAD, False)]])
# Phase 2 block
rect(s, P(48), P(145), P(300), P(26), fill=NAVY)
text(s, P(48), P(145), P(300), P(26), "PHASE 2 — INDIVIDUAL DEVELOPMENT", size=9.5, color=WHITE, bold=True, font=HEAD,
     anchor=MSO_ANCHOR.MIDDLE, align=PP_ALIGN.CENTER)
text(s, P(48), P(180), P(500), P(45),
     "The learner builds and submits AI-generated projects on their own. Each submission is graded and recorded — the learner develops a track record before any team or company work begins.",
     size=10, color=MUTED, spacing=1.4)
rect(s, P(48), P(255), P(300), P(26), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_PHASE2, P(48), P(281), w=P(300), h=P(178))
rect(s, P(48), P(281), P(300), P(178), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
p2feats = [
    ("AI-generated project briefs", "Matched to the learner's target role and level."),
    ("AI + company review scoring", "Each submission carries an AI score and a reviewer score."),
    ("Coins & unlock progression", "29 real submissions shown — coins gate Phase 3 access."),
]
fy = 255
for hh, dd in p2feats:
    rect(s, P(370), P(fy), P(3), P(38), fill=YELLOW)
    text(s, P(382), P(fy), P(360), P(15), hh, size=10.5, color=NAVY, bold=True, font=HEAD)
    text(s, P(382), P(fy+15), P(360), P(24), dd, size=9, color=MUTED, spacing=1.3)
    fy += 47
text(s, P(0), P(465), P(794), P(20), "↓", size=16, color=YELLOWDEEP, bold=True, align=PP_ALIGN.CENTER)
# Phase 3 block
rect(s, P(48), P(490), P(400), P(26), fill=YELLOWDEEP)
text(s, P(48), P(490), P(400), P(26), "PHASE 3 — COMPANY & REAL-WORLD APPLICATION", size=9.5, color=WHITE, bold=True, font=HEAD,
     anchor=MSO_ANCHOR.MIDDLE, align=PP_ALIGN.CENTER)
text(s, P(48), P(525), P(698), P(60),
     "A company opportunity is decomposed by AI into roles and requirements, then handed to a role-matched team with a real GitHub workspace. Phase 3 does not replace Phase 2 — it extends the same profile, skills, and project history into team-based, company-defined work.",
     size=9.5, color=MUTED, spacing=1.35)
cwsteps = ["Company\nOpportunity","Role /\nRequirements","AI\nMatching","Team /\nLearner","Project","Evaluation","Evidence"]
cw3 = 698/len(cwsteps)
for i, cwt in enumerate(cwsteps):
    last = i == len(cwsteps)-1
    rect(s, P(48+i*cw3), P(590), P(cw3-3), P(38), fill=(YELLOW if last else WHITE), line=NAVY, line_w=1.25)
    text(s, P(48+i*cw3), P(590), P(cw3-3), P(38), cwt, size=7.5, color=NAVY, bold=True, font=HEAD,
         align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE, spacing=1.1)
rect(s, P(48), P(655), P(300), P(26), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_COMPANYREQ, P(48), P(681), w=P(300), h=P(108))
rect(s, P(48), P(681), P(300), P(108), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
text(s, P(48), P(793), P(300), P(30), "Real QOYN output — a company opportunity (\"Company: qoyn,\" a self-registered company account) decomposed into FR-01…FR-06.",
     size=8, color=MUTED, spacing=1.35)
p3feats = [
    ("Deterministic, role-gated matching", "matching_engine.py hard-gates by role family before scoring skill overlap, performance, and coin history."),
    ("Company accounts, not vetted “partners”", "Any organization can self-register as a company account (like student signup). We call these company opportunities, never “official partners.”"),
]
fy = 655
for hh, dd in p3feats:
    rect(s, P(370), P(fy), P(3), P(60), fill=YELLOW)
    text(s, P(382), P(fy), P(360), P(15), hh, size=10.5, color=NAVY, bold=True, font=HEAD)
    text(s, P(382), P(fy+15), P(360), P(46), dd, size=9, color=MUTED, spacing=1.35)
    fy += 92
rect(s, P(48), P(875), P(698), P(78), fill=NAVY)
rich(s, P(68), P(890), P(660), P(56), [[("GitHub — genuinely live, not a URL field. ", 10.5, YELLOW, True, BODY, False),
    ("QOYN runs a registered GitHub App (org ", 10, RGBColor(0xea,0xf1,0xfc), False, BODY, False),
    ("qoyn-team", 10, YELLOW, True, BODY, False),
    ("): on task setup it creates the team's repository and branch and adds the learner as a real collaborator; once the learner pushes real commits, it opens an actual pull request for review.",
     10, RGBColor(0xea,0xf1,0xfc), False, BODY, False)]], spacing=1.5)
footer(s, 7)


# ============================================================= PAGE 8 — AI INTELLIGENCE LAYER
s = slide(); bg(s, CREAM)
header(s, "PROPOSED SOLUTION — AI INTELLIGENCE LAYER")
kicker(s, P(48), P(70), "08 — Proposed Solution: AI Intelligence Layer")
rich(s, P(48), P(90), P(698), P(25), [[("Nine specialized engines. ", 19, NAVY, True, HEAD, False),
    ("One", 19, YELLOWDEEP, True, HEAD, False), (" evidence pipeline.", 19, NAVY, True, HEAD, False)]])
text(s, P(48), P(118), P(698), P(45),
     "Each engine takes a narrow, well-defined input — a résumé, a role's required skills, a submitted project — and returns a structured result. Deterministic logic then validates that result before it reaches the learner as a recommendation, a graded score, or a roadmap; no engine output is shown to a learner unchecked.",
     size=9, color=MUTED, spacing=1.4)
databar = ["Learner Data","Course Data","Career Data","Project Data","Company Data","Evidence"]
dx = 794/2 - sum(20+len(d)*6.2 for d in databar)/2 - (len(databar)-1)*4
for d in databar:
    w_ = 20+len(d)*6.2
    rect(s, P(dx), P(175), P(w_), P(24), line=NAVY, line_w=1)
    text(s, P(dx), P(175), P(w_), P(24), d, size=8.5, color=NAVY, bold=True, font=HEAD, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    dx += w_ + 8
text(s, P(0), P(208), P(794), P(18), "↓", size=14, color=YELLOWDEEP, align=PP_ALIGN.CENTER)
groups = [
    ("UNDERSTAND & RECOMMEND", [
        ("CV Engine", "Parses a resume (PDF/DOCX) into structured skills."),
        ("Skill-Gap Engine", "Profile vs. O*NET / ESCO role-skill data."),
        ("Semantic Matching Engine", "Embedding-based skill matching."),
        ("Recommender Engine", "Ranks career/role recommendations."),
        ("Readiness Engine", "Trained model scores role-readiness."),
    ]),
    ("LEARN & BUILD", [
        ("Roadmap Engine", "Generates the next-skill learning roadmap."),
        ("Project Engine", "Handles project/GitHub submission data."),
        ("Matching Engine", "Deterministic, role-gated learner↔task matching."),
    ]),
    ("EVALUATE & MENTOR", [
        ("Evidence Grader", "Sandboxed execution + static/visual analysis; evidence only lowers a score."),
        ("Mentor Engine", "RAG-grounded AI Mentor chat over the learner's own data. Engine & API live; chat UI is Next Phase — see page 09."),
    ]),
]
gw = (698-28)/3
gx = 48
gtop = 245
for ghdr, erows in groups:
    rect(s, P(gx), P(gtop), P(gw), P(1), line=LINE, line_w=1)  # placeholder to anchor
    rect(s, P(gx), P(gtop), P(gw), P(30), fill=NAVY)
    text(s, P(gx+10), P(gtop), P(gw-20), P(30), ghdr, size=9.5, color=WHITE, bold=True, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
    ey = gtop + 30
    for name, desc in erows:
        text(s, P(gx+12), P(ey+14), P(gw-24), P(14), name, size=10.5, color=NAVY, bold=True, font=HEAD)
        nlines = 2 if len(desc) > 42 else 1
        text(s, P(gx+12), P(ey+30), P(gw-24), P(13*nlines), desc, size=9, color=MUTED, spacing=1.35)
        rh = 14+16+13*nlines+14
        hline(s, P(gx), P(ey+rh), P(gw), color=LINE, weight=0.5)
        ey += rh
    rect(s, P(gx), P(gtop+30), P(gw), P(ey-gtop-30), line=LINE, line_w=0.75)
    gx += gw + 14
text(s, P(0), P(645), P(794), P(16), "↓", size=14, color=YELLOWDEEP, align=PP_ALIGN.CENTER)
outbar = ["Personalized Learning","Projects","Evaluation","Mentoring","Career Readiness"]
ox = 794/2 - sum(20+len(o)*6.2 for o in outbar)/2 - (len(outbar)-1)*4
for o in outbar:
    w_ = 20+len(o)*6.2
    rect(s, P(ox), P(672), P(w_), P(26), fill=NAVY)
    text(s, P(ox), P(672), P(w_), P(26), o, size=8.5, color=WHITE, bold=True, font=HEAD, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    ox += w_ + 8
props = [("AUDITABLE","every decision traceable"),("DETERMINISTIC","rules, not guesses"),("EVIDENCE-GATED","score only moves down")]
pw = (698-20)/3
pxx = 48
for hh, dd in props:
    rect(s, P(pxx), P(723), P(pw), P(65), line=NAVY, line_w=1.5)
    text(s, P(pxx+6), P(738), P(pw-12), P(16), hh, size=10, color=NAVY, bold=True, font=HEAD, align=PP_ALIGN.CENTER)
    text(s, P(pxx+6), P(756), P(pw-12), P(24), dd, size=8, color=MUTED, align=PP_ALIGN.CENTER, spacing=1.3)
    pxx += pw + 10
rect(s, P(48), P(840), P(698), P(85), fill=NAVY)
rich(s, P(74), P(857), P(646), P(60), [[("Nine engines, verified in the codebase. ", 11.5, YELLOW, True, BODY, False),
    ("Earlier drafts of this proposal miscounted QOYN's AI layer — the accurate figure, confirmed against ai-service/services/, is nine specialized engines plus a dedicated evidence grader. All nine are implemented and running today.",
     11.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False)]], spacing=1.6)
footer(s, 8)


# ============================================================= PAGE 9 — PRODUCT EVIDENCE
s = slide(); bg(s, CREAM)
header(s, "PROPOSED SOLUTION — PRODUCT EVIDENCE")
kicker(s, P(48), P(70), "09 — Proposed Solution: Product Evidence")
rich(s, P(48), P(90), P(698), P(35), [[("From learning activity to a ", 17, NAVY, True, HEAD, False),
    ("portable record of ability", 17, YELLOWDEEP, True, HEAD, False)]])
chain = ["Course","Skill","Project","GitHub /\nSubmission","Evaluation","Score","Portfolio","Career\nReadiness"]
cw4 = 698/len(chain)
for i, c in enumerate(chain):
    last = i == len(chain)-1
    rect(s, P(48+i*cw4), P(172), P(cw4-2), P(40), fill=(YELLOW if last else NAVY))
    text(s, P(48+i*cw4), P(172), P(cw4-2), P(40), c, size=7.2, color=(NAVY if last else WHITE), bold=True, font=HEAD,
         align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE, spacing=1.1)
# two-column evidence row: courses + QPE
colw2 = (698-16)/2
rich(s, P(48), P(222), P(colw2), P(14), [[("● LIVE — COURSES", 8.5, GOOD, True, HEAD, False)]])
rect(s, P(48), P(240), P(colw2), P(96), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
pic(s, SHOT_COURSES, P(48), P(240), w=P(colw2), h=P(96))
text(s, P(48), P(340), P(colw2), P(30),
     "Real QOYN output — real course catalog; every video requires a quiz or a sandboxed (Judge0-graded) coding problem.",
     size=8, color=MUTED, spacing=1.35)
rich(s, P(48+colw2+16), P(222), P(colw2), P(14), [[("● LIVE — QOYN POTENTIAL ENGINE (QPE)", 8.5, GOOD, True, HEAD, False)]])
rect(s, P(48+colw2+16), P(240), P(colw2), P(96), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
pic(s, SHOT_QPEFACTORS, P(48+colw2+16), P(240), w=P(colw2), h=P(96))
text(s, P(48+colw2+16), P(340), P(colw2), P(45),
     "Real QOYN output — the 0–100 QPE score recomputes live from six weighted, real-activity factors: Learning Velocity, Consistency, Problem Solving, Skills & Knowledge, Interview/CV Readiness, Projects Quality.",
     size=8, color=MUTED, spacing=1.35)
# AI evaluation / job simulator
rich(s, P(48), P(398), P(698), P(14), [[("● LIVE — AI EVALUATION, SCORE & JOB SIMULATOR", 8.5, GOOD, True, HEAD, False)]])
rect(s, P(48), P(416), P(698), P(225), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
pic(s, SHOT_AIRESULTS_MED, P(48), P(416), w=P(698), h=P(225))
text(s, P(48), P(645), P(698), P(45),
     "Real QOYN output — this AI Career Results screen is QOYN's readiness verdict / Job Simulator: ranked role fit with reasoning and a skill gap sourced from ESCO/O*NET, computed for this profile in real time. The company-opportunity pathway (Company → Requirements → AI Matching → Team → Project → Evaluation → Evidence) is detailed on page 07.",
     size=8.5, color=MUTED, spacing=1.4)
# portfolio strip
rich(s, P(48), P(700), P(698), P(14), [[("● LIVE — PORTFOLIO (CONSOLIDATED + PUBLICLY SHAREABLE)", 8.5, GOOD, True, HEAD, False)]])
rect(s, P(48), P(718), P(698), P(66), line=RGBColor(0x0a,0x20,0x40), line_w=0.5)
pic(s, SHOT_PORTFOLIO, P(48), P(718), w=P(698), h=P(66))
# GitHub + AI Mentor box
rect(s, P(48), P(800), P(698), P(88), fill=NAVY)
rich(s, P(68), P(812), P(660), P(32), [[("GitHub in the evidence chain. ", 10, YELLOW, True, BODY, False),
    ("Phase 3 submissions run on a real registered GitHub App (org ", 9.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False),
    ("qoyn-team", 9.5, YELLOW, True, BODY, False),
    ("): a real repository, branch, collaborator access, and pull request — not a pasted link.",
     9.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False)]], spacing=1.4)
rich(s, P(68), P(852), P(660), P(30), [[("AI Mentor. ", 10, YELLOW, True, BODY, False),
    ("A real, RAG-grounded mentor engine (", 9.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False),
    ("mentor_engine.py", 9.5, YELLOW, True, BODY, False),
    (", live at /mentor/chat) is implemented and callable today; a learner-facing chat UI for it is ", 9.5, RGBColor(0xea,0xf1,0xfc), False, BODY, False),
    ("Next Phase.", 9.5, YELLOW, True, BODY, False)]], spacing=1.4)
rect(s, P(48), P(902), P(4), P(45), fill=YELLOW)
text(s, P(62), P(902), P(684), P(45),
     "Certificate generation is implemented (triggered on qualifying milestones); achievement badges are not yet populated — Next Phase. “Download CV” exists in the UI but is not yet wired to a generator — Next Phase.",
     size=8.5, color=MUTED, spacing=1.4)
footer(s, 9)


# ============================================================= PAGE 10 — TRACK ALIGNMENT
s = slide(); bg(s, CREAM)
header(s, "TRACK ALIGNMENT")
kicker(s, P(48), P(80), "10 — Track Alignment")
rich(s, P(48), P(97), P(698), P(50), [[("Why QOYN fits ", 18, NAVY, True, HEAD, False),
    ("AMMAN 2076", 18, YELLOWDEEP, True, HEAD, False),
    (" — Innovation in Education & Learning Systems", 18, NAVY, True, HEAD, False)]], spacing=1.25)
aligns = [
    ("1","How people learn","Personalized paths driven by real skill gaps, not a fixed curriculum."),
    ("2","How ability is developed","Project-based, practical learning — courses feed directly into AI-generated projects."),
    ("3","How progress is evaluated","Evidence-based assessment: sandboxed execution and AI + reviewer scoring, never self-declared."),
    ("4","How skills are demonstrated","Real projects, real GitHub repositories, and a consolidated, shareable portfolio."),
    ("5","How education connects to careers","Career and skill-gap data plus real company opportunities and a role-readiness result."),
]
ay = 190
for n, hh, dd in aligns:
    text(s, P(48), P(ay), P(22), P(20), n, size=16, color=YELLOWDEEP, bold=True, font=HEAD)
    text(s, P(76), P(ay), P(670), P(18), hh, size=13, color=NAVY, bold=True, font=HEAD)
    text(s, P(76), P(ay+20), P(670), P(24), dd, size=10.5, color=MUTED, spacing=1.4)
    hline(s, P(48), P(ay+66), P(698), color=LINE, weight=0.75)
    ay += 88
text(s, P(48), P(665), P(650), P(16), "TRADITIONAL EDUCATION VS. QOYN", size=9.5, color=YELLOWDEEP, bold=True, font=HEAD)
headers = ["Dimension","LMS","Career Platform","AI Tutor","QOYN"]
rows = [
    ("Content delivery","Yes","—","Partial","Yes"),
    ("Personalization","—","Partial","Partial","Yes"),
    ("Skill-gap analysis","—","Partial","—","Yes"),
    ("Practical project generation","—","—","—","Yes"),
    ("Evidence-based evaluation","—","—","—","Yes"),
    ("Real company opportunities","—","Partial","—","Yes"),
    ("Evidence of ability","—","—","—","Yes"),
]
colws = [0.30,0.14,0.20,0.14,0.22]
tx0, ty0, tw0 = 48, 730, 698
xs = []
acc = tx0
for cw_ in colws:
    xs.append(acc); acc += tw0*cw_
xs.append(acc)
rect(s, P(xs[4]), P(ty0), P(xs[5]-xs[4]), P(28+7*33), fill=RGBColor(0xee,0xf1,0xfe))
for i, hcell in enumerate(headers):
    isq = i == 4
    if isq:
        rect(s, P(xs[i]), P(ty0), P(xs[i+1]-xs[i]), P(28), fill=NAVY)
    text(s, P(xs[i]), P(ty0), P(xs[i+1]-xs[i]-6), P(28), hcell.upper(), size=8, color=(WHITE if isq else MUTED),
         bold=True, font=HEAD, align=(PP_ALIGN.LEFT if i==0 else PP_ALIGN.CENTER), anchor=MSO_ANCHOR.MIDDLE)
hline(s, P(tx0), P(ty0+28), P(tw0), color=NAVY, weight=1.5)
ry0 = ty0 + 28
for row in rows:
    for i, cell in enumerate(row):
        isq = i == 4
        text(s, P(xs[i]), P(ry0), P(xs[i+1]-xs[i]-6), P(33), cell, size=9.5, color=(NAVY if isq else (INK if i==0 else MUTED)),
             bold=(i==0 or isq), font=(HEAD if isq else BODY), align=(PP_ALIGN.LEFT if i==0 else PP_ALIGN.CENTER),
             anchor=MSO_ANCHOR.MIDDLE)
    hline(s, P(tx0), P(ry0+33), P(tw0), color=LINE, weight=0.75)
    ry0 += 33
footer(s, 10)


# ============================================================= PAGE 11 — EXPECTED OUTCOMES & IMPACT
s = slide(); bg(s, CREAM)
header(s, "EXPECTED OUTCOMES & IMPACT")
kicker(s, P(48), P(80), "11 — Expected Outcomes & Impact")
rich(s, P(48), P(97), P(698), P(50), [[("Reimagining how people learn, develop skills, and enter the ", 18, NAVY, True, HEAD, False),
    ("workforce", 18, YELLOWDEEP, True, HEAD, False)]], spacing=1.2)
impacts = [
    ("LEARNER IMPACT", NAVY, [
        ("Clearer direction", "Ranked role fit + a named next skill, not guesswork."),
        ("Real, portable evidence", "Measured by profile completeness and graded submissions."),
    ]),
    ("INSTITUTION IMPACT", NAVY2, [
        ("Visibility into practical capability", "Measured by share of learners with graded project evidence."),
        ("A project-based evidence pipeline", "Complements coursework instead of replacing it."),
    ]),
    ("EMPLOYER / COMPANY IMPACT", YELLOWDEEP, [
        ("Evidence-backed candidates", "A graded artifact, not just a CV line."),
        ("Direct exposure to real work", "Measured by company-opportunity completion rate."),
    ]),
    ("JORDAN WORKFORCE IMPACT", NAVY, [
        ("Stronger school-to-work transition", "Addresses the 38.9% youth unemployment gap [p.03]."),
        ("A replicable pilot model", "Measured by learners retained through Phase 3."),
    ]),
]
gw2 = (698-22)/2
positions = [(48,200),(48+gw2+22,200),(48,200+245),(48+gw2+22,200+245)]
for (hdr, color, rows), (gx2, gy2) in zip(impacts, positions):
    rect(s, P(gx2), P(gy2), P(gw2), P(215), line=LINE, line_w=0.75)
    rect(s, P(gx2), P(gy2), P(gw2), P(34), fill=color)
    text(s, P(gx2+16), P(gy2), P(gw2-32), P(34), hdr, size=11, color=WHITE, bold=True, font=HEAD, anchor=MSO_ANCHOR.MIDDLE)
    iy = gy2+34
    for hh, dd in rows:
        text(s, P(gx2+16), P(iy+14), P(gw2-32), P(15), hh, size=10.5, color=NAVY, bold=True, font=HEAD)
        text(s, P(gx2+16), P(iy+31), P(gw2-32), P(35), dd, size=9, color=MUTED, spacing=1.35)
        iy += 90
text(s, P(48), P(790), P(200), P(20), "FEASIBILITY ROADMAP", size=9.5, color=WHITE, bold=True, font=HEAD)
rect(s, P(48), P(790), P(190), P(20), fill=MUTED)
text(s, P(48), P(790), P(190), P(20), "FEASIBILITY ROADMAP", size=8.5, color=WHITE, bold=True, font=HEAD, anchor=MSO_ANCHOR.MIDDLE, align=PP_ALIGN.CENTER)
roadmap = [
    ("Current Foundation","All ten pipeline stages live today", True),
    ("Pilot","Real learners, real graded projects", True),
    ("Market Data Integration","Source-backed, geography-labeled demand data", False),
    ("Institutional Integration","Partner with universities & training centers", False),
    ("Scaling","National rollout across career tracks", False),
]
rw2 = 698/5
rx = 48
for hh, dd, now in roadmap:
    rect(s, P(rx), P(818), P(rw2), P(90), fill=(NAVY if now else None), line=NAVY, line_w=1.25)
    text(s, P(rx+6), P(834), P(rw2-12), P(30), hh, size=10, color=(WHITE if now else NAVY), bold=True, font=HEAD, align=PP_ALIGN.CENTER, spacing=1.15)
    text(s, P(rx+6), P(866), P(rw2-12), P(38), dd, size=7.5, color=(RGBColor(0xbc,0xd0,0xea) if now else MUTED), align=PP_ALIGN.CENTER, spacing=1.3)
    rx += rw2
rich(s, P(48), P(928), P(698), P(45), [[("Feasibility is demonstrated, not projected: ", 10.5, NAVY, True, BODY, False),
    ("the first two roadmap stages — the full ten-stage pipeline and a real pilot cohort — are already live and running, not a concept awaiting funding.",
     10.5, MUTED, False, BODY, False)]], spacing=1.5)
footer(s, 11)


# ============================================================= PAGE 12 — CLOSING
s = slide(); bg(s, CREAM)
pic(s, LOGO, P(794/2 - 220/2), P(110), h=P(52))
rich(s, P(80), P(200), P(634), P(80), [
    [("QOYN doesn't replace education.", 19, NAVY, True, HEAD, False)],
    [("It transforms what education can produce.", 19, YELLOWDEEP, True, HEAD, False)],
], align=PP_ALIGN.CENTER, spacing=1.3)
terms = ["LEARNING","PRACTICE","INTELLIGENCE","EVIDENCE","CAREER READINESS"]
tw_total = sum(30+len(t)*7.5 for t in terms) + (len(terms)-1)*26
sx = (794 - tw_total)/2
tyy = 380
for i, t_ in enumerate(terms):
    w_ = 30+len(t_)*7.5
    rect(s, P(sx), P(tyy), P(w_), P(34), line=NAVY, line_w=1.5)
    text(s, P(sx), P(tyy), P(w_), P(34), t_, size=9.5, color=NAVY, bold=True, font=HEAD, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
    sx += w_
    if i < len(terms)-1:
        text(s, P(sx), P(tyy), P(26), P(34), "+", size=15, color=YELLOWDEEP, bold=True, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
        sx += 26
text(s, P(0), P(450), P(794), P(30), "=", size=20, color=YELLOWDEEP, bold=True, align=PP_ALIGN.CENTER)
rect(s, P(794/2-100), P(485), P(200), P(40), fill=NAVY)
text(s, P(794/2-100), P(485), P(200), P(40), "QOYN", size=15, color=WHITE, bold=True, font=HEAD, align=PP_ALIGN.CENTER, anchor=MSO_ANCHOR.MIDDLE)
rich(s, P(0), P(560), P(794), P(50), [
    [("FROM LEARNING", 15, MUTED, True, HEAD, False)],
    [("TO POTENTIAL.", 15, YELLOWDEEP, True, HEAD, False)],
], align=PP_ALIGN.CENTER, spacing=1.3)
text(s, P(0), P(640), P(794), P(16), "PROJECT TEAM", size=9.5, color=MUTED, bold=True, font=HEAD, align=PP_ALIGN.CENTER)
text(s, P(0), P(660), P(794), P(30), "Yousef Yasin  ·  Ruaa Hussin", size=18, color=NAVY, bold=True, font=HEAD, align=PP_ALIGN.CENTER)
rich(s, P(0), P(700), P(794), P(20), [[("AMMAN 2076", 10, NAVY, True, BODY, False),
    (" — Innovation in Education & Learning Systems", 10, MUTED, False, BODY, False)]], align=PP_ALIGN.CENTER)
rect(s, P(794/2-170), P(790), P(340), P(20), fill=RGBColor(0xee,0xf0,0xf3))
pic(s, SHOT_QPE, P(794/2-170), P(810), w=P(340), h=P(121))
footer(s, 12)


prs.save("QOYN_Jordan_2076_Stage_2_Proposal.pptx")
print("Saved PPTX")
