"""Memory-safe process pools for the batch scripts.

Each video worker loads torch + the FER ResNet + MediaPipe (~0.9 GB) and grows by
~90 MB per clip because native allocations (MediaPipe graph, torch.load) are not
handed back to the OS. Six long-lived workers on a 14 GB laptop therefore ran the
machine out of RAM (kernel OOM kill, Dec 8). Two fixes:

* ``safe_workers``: cap the worker count by the RAM that is actually free now.
* ``recycled_map``: run jobs in small batches, each in a fresh process pool, so
  leaks cannot pile up. (ProcessPoolExecutor(max_tasks_per_child=...) is not used:
  on Python 3.14 it can hang forever once the first worker retires.)
"""

from __future__ import annotations

import os
from collections.abc import Callable, Iterable, Iterator
from concurrent.futures import ProcessPoolExecutor
from typing import Any

PER_WORKER_GB = 1.6  # measured peak of one video worker (~0.9 GB) + leak headroom per batch
RESERVE_GB = 2.0  # leave this much for the desktop, browser, editor


def available_gb() -> float:
    try:
        with open("/proc/meminfo") as f:
            for line in f:
                if line.startswith("MemAvailable:"):
                    return int(line.split()[1]) / 1024 / 1024
    except OSError:
        pass
    return 4.0


def safe_workers(requested: int | None = None, per_worker_gb: float = PER_WORKER_GB) -> int:
    """Workers that fit in free RAM (and CPU), never more than ``requested``."""
    by_ram = int((available_gb() - RESERVE_GB) // per_worker_gb)
    by_cpu = max(1, (os.cpu_count() or 2) // 2)  # each worker already uses 2 torch threads
    n = max(1, min(by_ram, by_cpu))
    if requested and requested > 0:
        n = min(n, requested)
    return n


def recycled_map(fn: Callable[[Any], Any], jobs: Iterable[Any], workers: int,
                 tasks_per_child: int = 4) -> Iterator[Any]:
    """Like ProcessPoolExecutor.map (results in order), but every batch of
    ``workers * tasks_per_child`` jobs gets brand-new worker processes."""
    jobs = list(jobs)
    step = max(1, workers * tasks_per_child)
    for i in range(0, len(jobs), step):
        with ProcessPoolExecutor(max_workers=workers) as ex:
            yield from ex.map(fn, jobs[i:i + step])
