"""FAST_TEST_MODE agent checks: registration, identity, prompt loading, contracts, orchestration wiring,
for each of the 11 original agents. Fixture replies only -- these prove wiring, not output quality."""
import json

import pytest

from fast_mode import FastModeLLM, FastModeRefused, ensure_fast_mode_allowed, fixture_envelope
from qoyn_projects import agents as A
from qoyn_projects import orchestrator as O
from qoyn_projects.llm import LLMUnavailable, client_from_env
from qoyn_projects.luma_prompts import ROLE_PROMPTS, SHARED_RULES

ON = {"QOYN_FAST_TEST_MODE": "1"}
BRIEF = A.ProjectBrief(title="Clinic booking", brief="Patients book 20-minute slots online; staff manage schedules.",
                       goals=["Zero double bookings"], expected_deliverables=["Web app"], deadline="2027-03-01")
ORIGINAL_IDS = ["agent_01_product", "agent_02_requirements", "agent_03_domain", "agent_04_architecture", "agent_05_data",
                "agent_06_api", "agent_07_ux", "agent_08_security", "agent_09_ai", "agent_10_testing", "agent_11_delivery"]


@pytest.fixture(scope="module")
def fast_run():
    llm = FastModeLLM(ON)
    res = O.Orchestrator(llm, sleep=lambda s: None, max_workers=4).run(BRIEF)
    return llm, res


# ---------------------------------------------------------------- guard: never in production
def test_fast_mode_is_refused_in_production_and_off_by_default():
    with pytest.raises(FastModeRefused):
        ensure_fast_mode_allowed({})
    with pytest.raises(FastModeRefused):
        ensure_fast_mode_allowed({"QOYN_FAST_TEST_MODE": "1", "QOYN_ENV": "Production"})
    ensure_fast_mode_allowed(ON)


@pytest.mark.parametrize("provider", ["fast", "fixture", "mock", "fast-test-mode", "scripted"])
def test_production_provider_factory_cannot_select_a_fixture(provider):
    with pytest.raises(LLMUnavailable):
        client_from_env({"QOYN_LLM_PROVIDER": provider, "QOYN_FAST_TEST_MODE": "1"})


def test_fixture_is_not_part_of_the_installed_package():
    import qoyn_projects
    import pkgutil
    assert not [m.name for m in pkgutil.iter_modules(qoyn_projects.__path__) if "fast" in m.name or "fixture" in m.name]


# ---------------------------------------------------------------- registration and identity
def test_exactly_the_11_original_agents_are_registered_in_order():
    assert list(A.AGENT_ORDER) == ORIGINAL_IDS
    assert set(ROLE_PROMPTS) == set(ORIGINAL_IDS) and set(A.BY_ID) == set(ORIGINAL_IDS)
    for i, aid in enumerate(ORIGINAL_IDS):                     # dependencies point only backwards (a DAG)
        assert set(A.BY_ID[aid].depends_on) <= set(ORIGINAL_IDS[:i])


@pytest.mark.parametrize("aid", ORIGINAL_IDS)
def test_agent_identity_prompt_and_contract(aid):
    spec = A.BY_ID[aid]
    assert "{role_list}" not in spec.role_prompt                       # placeholder filled
    assert spec.role_prompt[:80] == ROLE_PROMPTS[aid][:80]              # loaded from the ported prompt table
    assert len(spec.role_prompt) > 200 and spec.output_keys
    prompt = A.build_prompt(aid, BRIEF, {})
    assert prompt.startswith(SHARED_RULES)                   # shared rules loaded verbatim
    assert f'Your agent id: "{aid}"' in prompt               # identity
    assert prompt.endswith(spec.role_prompt)                 # the agent's own (ported) role prompt
    assert "Clinic booking" in prompt                        # company material present
    for k in spec.output_keys:                               # the role prompt asks for every key it is validated on
        assert f'"{k}"' in spec.role_prompt or f'"output.{k}"' in spec.role_prompt, (aid, k)
    env, reason = A.parse_agent_reply(fixture_envelope(aid), aid)
    assert reason is None and env.agent_id == aid
    broken = json.loads(fixture_envelope(aid))
    del broken["output"][spec.output_keys[0]]
    assert A.parse_agent_reply(json.dumps(broken), aid) == (None, f"OUTPUT_MISSING_{spec.output_keys[0]}")
    other = json.loads(fixture_envelope(aid))
    other["agent_id"] = "agent_99_rogue"
    assert A.parse_agent_reply(json.dumps(other), aid)[0].agent_id == aid    # identity forced to the caller


# ---------------------------------------------------------------- orchestration wiring
def test_all_11_complete_once_each(fast_run):
    llm, res = fast_run
    assert res.status == O.RUN_COMPLETED
    assert sorted(a for a, _ in llm.calls) == sorted(ORIGINAL_IDS)
    assert all(s.status == O.COMPLETED and s.attempts == 1 for s in res.agents.values())
    assert [e["agent_id"] for e in res.trace if e["event"] == "call"].__len__() == 11
    assert all(e["model"] == FastModeLLM.name for e in res.trace if e["event"] == "call")


@pytest.mark.parametrize("aid", ORIGINAL_IDS)
def test_each_agent_receives_exactly_its_dependencies(fast_run, aid):
    llm, _ = fast_run
    prompt = next(p for a, p in llm.calls if a == aid)
    order = [a for a, _ in llm.calls]
    for other in ORIGINAL_IDS:
        assert (f"--- {other} ---" in prompt) == (other in A.BY_ID[aid].depends_on), (aid, other)
    for dep in A.BY_ID[aid].depends_on:
        assert order.index(dep) < order.index(aid)
        assert json.dumps(json.loads(fixture_envelope(dep))["output"], ensure_ascii=False, separators=(",", ":")) in prompt
