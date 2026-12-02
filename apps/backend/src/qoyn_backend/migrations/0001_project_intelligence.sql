-- QOYN project intelligence: organisations, users and tokens, student profiles and skills,
-- company projects, analysis runs (11 agents), plans, tasks, assignments, submissions, audit.
PRAGMA foreign_keys = ON;

CREATE TABLE organizations (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE users (
  id INTEGER PRIMARY KEY,
  role TEXT NOT NULL CHECK (role IN ('company', 'student', 'admin')),
  display_name TEXT NOT NULL,
  organization_id INTEGER REFERENCES organizations(id),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  CHECK (role <> 'company' OR organization_id IS NOT NULL)
);

CREATE TABLE api_tokens (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_sha256 TEXT NOT NULL UNIQUE,
  label TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  revoked_at TEXT
);

CREATE TABLE student_profiles (
  user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  path_role_key TEXT NOT NULL DEFAULT '',
  declared_role_key TEXT NOT NULL DEFAULT '',
  weekly_hours REAL NOT NULL DEFAULT 0 CHECK (weekly_hours >= 0 AND weekly_hours <= 80),
  profile_text TEXT NOT NULL DEFAULT '',
  declared_skills_json TEXT NOT NULL DEFAULT '[]',
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- claimed = from the student's own profile (Career Engine evidence); verified = demonstrated in a
-- submission the company accepted. A skill can exist in both states.
CREATE TABLE student_skills (
  id INTEGER PRIMARY KEY,
  user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  skill_key TEXT NOT NULL,
  esco_uri TEXT,
  label TEXT NOT NULL,
  status TEXT NOT NULL CHECK (status IN ('claimed', 'verified')),
  confidence REAL NOT NULL DEFAULT 0,
  evidence_json TEXT NOT NULL DEFAULT '[]',
  source_submission_id INTEGER REFERENCES submissions(id),
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (user_id, skill_key, status)
);

CREATE TABLE projects (
  id INTEGER PRIMARY KEY,
  organization_id INTEGER NOT NULL REFERENCES organizations(id),
  created_by INTEGER NOT NULL REFERENCES users(id),
  title TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN
    ('draft', 'analyzing', 'needs_clarification', 'plan_ready', 'analysis_failed', 'analysis_paused', 'approved', 'completed')),
  brief_json TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX projects_org ON projects(organization_id);

CREATE TABLE analysis_runs (
  id INTEGER PRIMARY KEY,
  project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
  status TEXT NOT NULL CHECK (status IN ('running', 'completed', 'failed', 'paused_due_to_quota')),
  llm TEXT NOT NULL,
  brief_sha256 TEXT NOT NULL,
  error TEXT NOT NULL DEFAULT '',
  trace_json TEXT NOT NULL DEFAULT '[]',
  started_at TEXT NOT NULL DEFAULT (datetime('now')),
  finished_at TEXT
);
-- at most one running analysis per project (original phase3_luma_active_run lock)
CREATE UNIQUE INDEX one_running_analysis ON analysis_runs(project_id) WHERE status = 'running';

CREATE TABLE agent_runs (
  run_id INTEGER NOT NULL REFERENCES analysis_runs(id) ON DELETE CASCADE,
  agent_id TEXT NOT NULL,
  status TEXT NOT NULL,
  attempts INTEGER NOT NULL DEFAULT 0,
  envelope_json TEXT,
  error TEXT NOT NULL DEFAULT '',
  failure_kind TEXT,
  updated_at TEXT NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (run_id, agent_id)
);

CREATE TABLE plans (
  id INTEGER PRIMARY KEY,
  project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
  run_id INTEGER NOT NULL REFERENCES analysis_runs(id),
  version INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'approved', 'superseded')),
  plan_json TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  approved_at TEXT,
  approved_by INTEGER REFERENCES users(id),
  UNIQUE (project_id, version)
);

CREATE TABLE tasks (
  id INTEGER PRIMARY KEY,
  project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
  plan_id INTEGER NOT NULL REFERENCES plans(id),
  task_code TEXT NOT NULL,
  title TEXT NOT NULL,
  role_key TEXT NOT NULL CHECK (role_key IN ('fullstack', 'ml_engineer', 'algorithm_engineer', 'pentester')),
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN
    ('open', 'assigned', 'submitted', 'revision_requested', 'accepted')),
  workload_hours REAL NOT NULL,
  due_date TEXT,
  sequence INTEGER NOT NULL,
  spec_json TEXT NOT NULL,
  UNIQUE (project_id, task_code)
);

CREATE TABLE assignments (
  id INTEGER PRIMARY KEY,
  task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
  student_id INTEGER NOT NULL REFERENCES users(id),
  status TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'completed', 'withdrawn')),
  weekly_hours REAL NOT NULL,
  match_json TEXT NOT NULL DEFAULT '{}',
  assigned_by INTEGER NOT NULL REFERENCES users(id),
  assigned_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE UNIQUE INDEX one_active_assignment ON assignments(task_id) WHERE status = 'active';

CREATE TABLE task_interests (
  task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
  student_id INTEGER NOT NULL REFERENCES users(id),
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (task_id, student_id)
);

CREATE TABLE submissions (
  id INTEGER PRIMARY KEY,
  task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
  student_id INTEGER NOT NULL REFERENCES users(id),
  summary TEXT NOT NULL,
  links_json TEXT NOT NULL DEFAULT '[]',
  status TEXT NOT NULL DEFAULT 'evaluated' CHECK (status IN ('evaluated', 'accepted', 'revision_requested')),
  evaluation_json TEXT NOT NULL,
  company_feedback TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  reviewed_at TEXT,
  reviewed_by INTEGER REFERENCES users(id)
);

CREATE TABLE submission_files (
  id INTEGER PRIMARY KEY,
  submission_id INTEGER NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  content_type TEXT NOT NULL,
  size_bytes INTEGER NOT NULL,
  sha256 TEXT NOT NULL,
  storage_path TEXT NOT NULL,
  text_extracted INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE audit_log (
  id INTEGER PRIMARY KEY,
  user_id INTEGER REFERENCES users(id),
  action TEXT NOT NULL,
  entity TEXT NOT NULL,
  entity_id INTEGER,
  detail_json TEXT NOT NULL DEFAULT '{}',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
