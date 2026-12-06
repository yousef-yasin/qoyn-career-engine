---
topic: github
title: GitHub Integration
keywords: github, github link, github activity, connect github, github account, is github connected, github not connected
related_files: job_simulator.php
---

# GitHub Integration

**Be precise and honest here -- this is a commonly overstated feature.**

QOYN's only real GitHub integration today is a plain text link field ("GitHub / Project Link") inside the AI Job Simulator (`job_simulator.php`). It is not an OAuth connection, there is no linked GitHub account, and there is no stored access token.

There is currently **no live, automatic GitHub contribution sync**. Any "GitHub Activity" UI element that has existed on QOYN pages has intentionally shown a "not connected yet" empty state rather than fabricated activity data, because no real integration exists yet to power it.

If asked "is my GitHub connected" or "why is GitHub activity empty," the correct answer is: GitHub is not connected as an account, you can only add a project link inside the AI Job Simulator, and full activity sync does not exist yet.
