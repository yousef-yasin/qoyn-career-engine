-- Company review of optimizer team proposals (GET/POST /v1/allocation/proposals*).
-- Legacy QOYN projects/students live in an external read-only snapshot; they are referenced here by their
-- LEGACY ids only (no foreign keys into this database). The optimizer only proposes; the company decides.

-- Which organisation owns a legacy project. Set explicitly by an admin (qoyn_backend.admin link-legacy-project);
-- never inferred: the legacy snapshot does not record a project owner.
CREATE TABLE legacy_project_owners (
  legacy_project_id INTEGER PRIMARY KEY,
  organization_id INTEGER NOT NULL REFERENCES organizations(id),
  linked_by INTEGER REFERENCES users(id),
  linked_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX legacy_project_owners_org ON legacy_project_owners(organization_id);

-- One optimizer run that produced proposals (snapshot identified by its SHA-256).
CREATE TABLE allocation_runs (
  id INTEGER PRIMARY KEY,
  snapshot_name TEXT NOT NULL,
  snapshot_sha256 TEXT NOT NULL,
  solver_status TEXT NOT NULL,
  excluded_json TEXT NOT NULL DEFAULT '{}',
  created_by INTEGER REFERENCES users(id),
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- Status transitions: pending -> accepted | rejected (company of the owning organisation)
--                     pending -> superseded (a later run proposes a different team, or the snapshot changed)
-- accepted, rejected and superseded are final.
CREATE TABLE allocation_proposals (
  id INTEGER PRIMARY KEY,
  run_id INTEGER NOT NULL REFERENCES allocation_runs(id),
  legacy_project_id INTEGER NOT NULL,
  project_title TEXT NOT NULL,
  version INTEGER NOT NULL CHECK (version >= 1),
  content_sha256 TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'accepted', 'rejected', 'superseded')),
  team_json TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  decided_by INTEGER REFERENCES users(id),
  decided_org INTEGER REFERENCES organizations(id),
  decided_at TEXT,
  rejection_reason TEXT,
  superseded_at TEXT,
  UNIQUE (legacy_project_id, version),
  CHECK ((status IN ('accepted', 'rejected')) = (decided_at IS NOT NULL AND decided_by IS NOT NULL AND decided_org IS NOT NULL)),
  CHECK (rejection_reason IS NULL OR status = 'rejected'),
  CHECK ((status = 'superseded') = (superseded_at IS NOT NULL))
);
CREATE UNIQUE INDEX allocation_one_pending ON allocation_proposals(legacy_project_id) WHERE status = 'pending';
CREATE UNIQUE INDEX allocation_one_accepted ON allocation_proposals(legacy_project_id) WHERE status = 'accepted';

CREATE TABLE allocation_proposal_members (
  proposal_id INTEGER NOT NULL REFERENCES allocation_proposals(id),
  legacy_student_id INTEGER NOT NULL,
  fit_score REAL NOT NULL,
  PRIMARY KEY (proposal_id, legacy_student_id)
);
CREATE INDEX allocation_members_student ON allocation_proposal_members(legacy_student_id);

CREATE TABLE allocation_task_owners (
  proposal_id INTEGER NOT NULL REFERENCES allocation_proposals(id),
  task_code TEXT NOT NULL,
  legacy_student_id INTEGER NOT NULL,
  has_evidence INTEGER NOT NULL CHECK (has_evidence IN (0, 1)),
  PRIMARY KEY (proposal_id, task_code)
);
