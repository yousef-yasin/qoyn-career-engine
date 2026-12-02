"""QOYN project intelligence.

Company project -> 11 Luma agents (ported from the original platform's lib/luma_agents.php and
lib/luma_orchestrator.php) -> compiled project plan (tasks, dependencies, workload, rubrics) ->
task-student matching (original ai-service matching_engine, extended with verified skills and
availability) -> submission evaluation with Career Engine evidence.

No web framework and no database here: storage and HTTP live in apps/backend.
"""
__version__ = "0.1.0"
