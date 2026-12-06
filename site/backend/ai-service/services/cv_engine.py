from pathlib import Path
import re
import fitz
from docx import Document
import spacy
from qoyn_skill_intelligence import SkillExtractor

nlp = spacy.load("en_core_web_sm")

KNOWN_SKILLS = [
    "python", "sql", "machine learning", "deep learning",
    "javascript", "html", "css", "php", "mysql",
    "tensorflow", "scikit-learn", "pandas", "numpy",
    "networking", "security", "rest api", "fastapi",
    "flask", "docker", "git", "github", "linux"
]

ROLE_REQUIREMENTS = {
    "ml_engineer": ["python", "sql", "machine learning", "pandas", "numpy"],
    "fullstack": ["html", "css", "javascript", "php", "mysql"],
    "pentester": ["networking", "security", "sql", "linux"],
    "algorithm_engineer": ["python", "numpy", "machine learning"]
}

# Skill matching uses qoyn_skill_intelligence (token-boundary aliases) instead of
# plain substring checks, which fired on "digital" -> git and missed
# "sklearn"/"ML"/"JS". Output stays limited to the KNOWN_SKILLS names above:
# taxonomy ids outside this map are not reported.
_SKILL_ID_TO_KNOWN = {
    "python": "python", "sql": "sql", "machine_learning": "machine learning",
    "deep_learning": "deep learning", "javascript": "javascript", "html": "html",
    "css": "css", "php": "php", "mysql": "mysql", "tensorflow": "tensorflow",
    "scikit_learn": "scikit-learn", "pandas": "pandas", "numpy": "numpy",
    "networking": "networking", "cybersecurity": "security", "api": "rest api",
    "fastapi": "fastapi", "flask": "flask", "docker": "docker", "git": "git",
    "github": "github", "linux": "linux",
}
_skill_extractor = SkillExtractor(max_evidence=1_000_000)
# Only the implications the substring check already gave ("sql" inside "mysql",
# "git" inside "github"); other taxonomy implications are not applied.
_KEPT_IMPLICATIONS = {"mysql": "sql", "github": "git"}
# The extractor skips "github" glued to ".com"; the substring check counted
# GitHub profile links, so they still count.
_GITHUB_LINK = re.compile(r"(?<![\w+#])github\.(?:com|io)\b", re.IGNORECASE)

def extract_text_from_file(path: str) -> str:
    p = Path(path)
    if not p.exists():
        return ""

    ext = p.suffix.lower()

    if ext == ".pdf":
        text = ""
        doc = fitz.open(path)
        for page in doc:
            text += page.get_text()
        return text.strip()

    if ext == ".docx":
        doc = Document(path)
        return "\n".join([para.text for para in doc.paragraphs]).strip()

    if ext == ".doc":
        return ""

    return ""

def extract_skills_spacy(text: str):
    found = set()

    detected = set()
    for m in _skill_extractor.extract(text):
        # The taxonomy's "api" id also matches bare "API"; the reported name is
        # "rest api", so only REST mentions count (as before).
        if m.skill_id == "api" and not any("rest" in e["text"].lower() for e in m.evidence):
            continue
        detected.add(m.skill_id)
    if _GITHUB_LINK.search(text or ""):
        detected.add("github")
    detected |= {_KEPT_IMPLICATIONS[s] for s in detected if s in _KEPT_IMPLICATIONS}
    for skill_id in detected:
        name = _SKILL_ID_TO_KNOWN.get(skill_id)
        if name:
            found.add(name)

    doc = nlp(text)
    for ent in doc.ents:
        val = ent.text.strip().lower()
        if val in KNOWN_SKILLS:
            found.add(val)

    return sorted(found)

def extract_all_skill_names(text: str):
    """Every taxonomy skill found in the CV, as display names ("React",
    "Node.js", "Tailwind CSS"), most-mentioned first. extract_skills_spacy()
    keeps its narrower KNOWN_SKILLS output for the role-score formula; this
    full list is what gets stored on the student's profile, so CV skills
    outside those 22 (React, Laravel, MongoDB...) are no longer discarded."""
    names = []
    for m in _skill_extractor.extract(text or ""):
        if m.skill_id == "api" and not any("rest" in e["text"].lower() for e in m.evidence):
            continue
        names.append(m.name)
    if _GITHUB_LINK.search(text or "") and "GitHub" not in names:
        names.append("GitHub")
    return names

def extract_sections(text: str):
    lower = text.lower()
    return {
        "has_education": "education" in lower,
        "has_projects": "project" in lower or "projects" in lower,
        "has_experience": "experience" in lower,
        "has_github": "github" in lower,
        "has_linkedin": "linkedin" in lower,
    }

def score_cv(text: str, role_key: str):
    skills = extract_skills_spacy(text)
    sections = extract_sections(text)

    required = ROLE_REQUIREMENTS.get(role_key, [])
    matched_required = [s for s in required if s in skills]

    skill_score = (len(matched_required) / max(len(required), 1)) * 70
    section_score = 0

    if sections["has_projects"]:
        section_score += 10
    if sections["has_experience"]:
        section_score += 10
    if sections["has_github"]:
        section_score += 5
    if sections["has_linkedin"]:
        section_score += 5

    final_cv_score = round(min(skill_score + section_score, 100), 2)

    strengths = []
    weaknesses = []

    if matched_required:
        strengths.append(f"Matched required skills: {', '.join(matched_required)}")

    missing_required = [s for s in required if s not in skills]
    if missing_required:
        weaknesses.append(f"Missing role-related skills: {', '.join(missing_required)}")

    if not sections["has_projects"]:
        weaknesses.append("CV does not clearly include a projects section")
    if not sections["has_github"]:
        weaknesses.append("No GitHub mentioned in CV")

    return {
        "extracted_text": text,
        "skills": skills,
        "cv_score": final_cv_score,
        "strengths": strengths,
        "weaknesses": weaknesses,
        "missing_required_skills": missing_required
    }