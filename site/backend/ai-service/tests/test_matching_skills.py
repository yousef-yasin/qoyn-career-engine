"""Auto Assign skill scoring (services/matching_engine.py).

    python -m unittest discover -s tests -p "test_matching_skills.py" -v

Regression: task skills arrive as {name, level, weight} objects (QOYN-converted
tasks) and were previously skill-less (match.php never read skills_json), so
skill_overlap_score was always 0. Role, skill and coin components must each be
scored independently, and a different skill that merely contains the
student's skill name ("React Router" vs "React") must not count.
"""
from __future__ import annotations

import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

from services import matching_engine as ME  # noqa: E402


def student(skills: str, coins: int = 0, role: str = "fullstack", path: str = "fullstack"):
    return {"id": 1, "full_name": "S", "coins": coins, "selected_role_key": role,
            "selected_path_role_key": path, "role_score": 0, "skills_text": skills}


def task(skills, role: str = "fullstack"):
    return {"id": 1, "task_code": "T", "role_key": role, "skills": skills}


class TestTaskSkills(unittest.TestCase):
    def test_object_skills_are_read(self):
        t = task([{"name": "React", "level": "beginner", "weight": 1}, {"name": "Tailwind CSS"}])
        self.assertEqual(ME.normalize_task_skills(t), {"react", "tailwind css"})

    def test_string_and_text_skills_still_work(self):
        self.assertEqual(ME.normalize_task_skills(task(["PHP", " MySQL "])), {"php", "mysql"})
        self.assertEqual(ME.normalize_task_skills(task("Git, Docker")), {"git", "docker"})


class TestOverlap(unittest.TestCase):
    def test_overlap_is_no_longer_always_zero(self):
        s = student("CSS, Git, HTML, JavaScript, MySQL, PHP, React")
        t = task([{"name": "React"}, {"name": "Tailwind CSS"}])
        self.assertAlmostEqual(ME.skill_overlap_score(s, t), 0.5)

    def test_aliases_are_the_same_skill(self):
        s = student("ReactJS, Node.js, Express")
        t = task([{"name": "React.js"}, {"name": "NodeJS"}, {"name": "Express.js"}])
        self.assertAlmostEqual(ME.skill_overlap_score(s, t), 1.0)

    def test_no_false_partial_matches(self):
        s = student("React, CSS, JavaScript")
        t = task([{"name": "React Router"}, {"name": "React Forms"}, {"name": "Tailwind CSS"}, {"name": "JavaScript Algorithms"}])
        self.assertEqual(ME.skill_overlap_score(s, t), 0.0)

    def test_empty_sides(self):
        self.assertEqual(ME.skill_overlap_score(student(""), task([{"name": "React"}])), 0.0)
        self.assertEqual(ME.skill_overlap_score(student("React"), task([])), 0.0)


class TestIndependentComponents(unittest.TestCase):
    def test_skill_changes_only_skill_component(self):
        t = task([{"name": "React"}, {"name": "PHP"}])
        a = ME.skill_overlap_score(student("React, PHP", coins=0), t)
        b = ME.skill_overlap_score(student("", coins=0), t)
        self.assertEqual((a, b), (1.0, 0.0))
        self.assertEqual(ME.coin_score(student("React, PHP", coins=0)), ME.coin_score(student("", coins=0)))
        self.assertEqual(ME.role_match_score(student("React, PHP"), t), ME.role_match_score(student(""), t))

    def test_coins_change_only_coin_component(self):
        t = task([{"name": "React"}])
        lo, hi = student("React", coins=0), student("React", coins=25000)
        self.assertLess(ME.coin_score(lo), ME.coin_score(hi))
        self.assertEqual(ME.skill_overlap_score(lo, t), ME.skill_overlap_score(hi, t))
        self.assertEqual(ME.role_match_score(lo, t), ME.role_match_score(hi, t))

    def test_role_changes_only_role_component(self):
        t = task([{"name": "React"}])
        fs, ml = student("React", role="fullstack", path="fullstack"), student("React", role="ml_engineer", path="ml_engineer")
        self.assertGreater(ME.role_match_score(fs, t), ME.role_match_score(ml, t))
        self.assertEqual(ME.skill_overlap_score(fs, t), ME.skill_overlap_score(ml, t))


if __name__ == "__main__":
    unittest.main()
