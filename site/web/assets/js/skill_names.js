// Display names for skills. The AI service returns canonical skill keys in
// lower case ("html", "node.js"); the skills catalog stores display names
// ("HTML", "Node.js"). qoyneSkillLabel() maps both to one consistent label,
// display only: values sent to the backend are never changed.
(function () {
  const KNOWN = {
    "html": "HTML", "html5": "HTML5", "css": "CSS", "css3": "CSS3", "javascript": "JavaScript", "js": "JavaScript",
    "typescript": "TypeScript", "php": "PHP", "mysql": "MySQL", "sql": "SQL", "postgresql": "PostgreSQL",
    "mongodb": "MongoDB", "sqlite": "SQLite", "redis": "Redis", "git": "Git", "github": "GitHub", "gitlab": "GitLab",
    "react": "React", "react.js": "React", "reactjs": "React", "vue": "Vue.js", "vue.js": "Vue.js", "angular": "Angular",
    "node": "Node.js", "node.js": "Node.js", "nodejs": "Node.js", "express": "Express.js", "express.js": "Express.js",
    "next.js": "Next.js", "nextjs": "Next.js", "laravel": "Laravel", "django": "Django", "flask": "Flask", "fastapi": "FastAPI",
    "tailwind": "Tailwind CSS", "tailwind css": "Tailwind CSS", "bootstrap": "Bootstrap", "jquery": "jQuery",
    "rest": "REST APIs", "rest api": "REST APIs", "rest apis": "REST APIs", "api": "APIs", "apis": "APIs", "graphql": "GraphQL",
    "json": "JSON", "ajax": "AJAX", "docker": "Docker", "kubernetes": "Kubernetes", "linux": "Linux", "bash": "Bash",
    "aws": "AWS", "gcp": "GCP", "azure": "Azure", "ci/cd": "CI/CD", "python": "Python", "java": "Java", "c": "C",
    "c++": "C++", "cpp": "C++", "c#": "C#", "go": "Go", "rust": "Rust", "numpy": "NumPy", "pandas": "pandas",
    "scikit-learn": "scikit-learn", "sklearn": "scikit-learn", "tensorflow": "TensorFlow", "pytorch": "PyTorch",
    "keras": "Keras", "nlp": "NLP", "ml": "Machine Learning", "machine learning": "Machine Learning",
    "deep learning": "Deep Learning", "oop": "OOP", "dsa": "Data Structures & Algorithms", "owasp": "OWASP",
    "nmap": "Nmap", "burp suite": "Burp Suite", "metasploit": "Metasploit", "wireshark": "Wireshark", "xss": "XSS",
    "sql injection": "SQL Injection", "tcp/ip": "TCP/IP", "http": "HTTP", "https": "HTTPS", "ui/ux": "UI/UX", "figma": "Figma",
  };
  function qoyneSkillLabel(name) {
    const raw = String(name ?? "").trim();
    if (!raw) return raw;
    const known = KNOWN[raw.toLowerCase()];
    if (known) return known;
    // Leave names that already carry their own casing ("Express.js", "iOS").
    if (raw !== raw.toLowerCase()) return raw;
    return raw.replace(/(^|[\s\-\/])([a-z])/g, (m, sep, ch) => sep + ch.toUpperCase());
  }
  // Labels for a list, de-duplicated case-insensitively, order kept.
  function qoyneSkillLabels(list) {
    const seen = new Set(), out = [];
    (Array.isArray(list) ? list : []).forEach((s) => {
      const label = qoyneSkillLabel(s && typeof s === "object" ? (s.name ?? s.skill ?? "") : s);
      const k = label.toLowerCase();
      if (label && !seen.has(k)) { seen.add(k); out.push(label); }
    });
    return out;
  }
  window.qoyneSkillLabel = qoyneSkillLabel;
  window.qoyneSkillLabels = qoyneSkillLabels;
})();
