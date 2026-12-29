#!/bin/sh
set -eu
php bin/check.php
php tests/test.php
php tests/guardrails.php
python3 tests/test_chunks.py
python3 tests/metrics_test.py
python3 tests/concurrency.py
python3 tests/api_test.py
python3 tests/retrieval.py
python3 eval/score4.py --verify
python3 eval/recheck.py --verify
python3 eval/benchmark4.py
python3 tests/ui.py
python3 tests/research_ui.py
python3 tests/bench_ui.py
node --check public/assets/app.js
node --check public/assets/desk.js
node --check public/assets/bench.js
