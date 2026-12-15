#!/usr/bin/env python3
"""Prove actual watchdog deadline, parent death, and inherited-lock release."""
import fcntl
import os
import pathlib
import subprocess
import sys
import tempfile
import time

watchdog = str(pathlib.Path(sys.argv[1]).resolve())
with tempfile.TemporaryDirectory() as d:
    lock = pathlib.Path(d) / "job.lock"
    with lock.open("w") as f:
        fcntl.flock(f, fcntl.LOCK_EX)
        start = time.monotonic()
        result = subprocess.run([watchdog, str(os.getpid()), "/bin/sleep", "60"],
                                pass_fds=(f.fileno(),), timeout=6)
        assert result.returncode == 124 and time.monotonic()-start < 6
        fcntl.flock(f, fcntl.LOCK_UN)
    # Explicit TERM must reap the supervisor's own child and release the lock.
    with lock.open("r+") as f:
        fcntl.flock(f, fcntl.LOCK_EX)
        p = subprocess.Popen([watchdog, str(os.getpid()), "/bin/sleep", "60"],
                             pass_fds=(f.fileno(),))
        time.sleep(0.25)
        p.terminate()
        assert p.wait(timeout=2)==123
        fcntl.flock(f, fcntl.LOCK_UN)
    with lock.open("r+") as f:
        fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)
    print("QEMU_WATCHDOG_TERM_REAP_LOCK_PASS")
    # A disposable parent opens and inherits the lock into the supervisor.
    # After it exits, PDEATHSIG must release the lock without waiting 60s.
    code = '''
import fcntl, os, subprocess, sys, time
f = open(sys.argv[2], "r+")
fcntl.flock(f, fcntl.LOCK_EX)
p = subprocess.Popen([sys.argv[1], str(os.getpid()), "/bin/sleep", "60"],
                     pass_fds=(f.fileno(),))
time.sleep(0.25)
os._exit(0)
'''
    subprocess.run([sys.executable, "-c", code, watchdog, str(lock)],check=True,timeout=4)
    with lock.open("r+") as f:
        until = time.monotonic()+1.5
        while True:
            try:
                fcntl.flock(f, fcntl.LOCK_EX | fcntl.LOCK_NB)
                break
            except BlockingIOError:
                assert time.monotonic()<until, "parent death leaked job lock"
                time.sleep(0.05)
    assert subprocess.run([watchdog, "1", "/bin/true"]).returncode==125
    assert subprocess.run([watchdog, str(os.getpid()), "/bin/true"]).returncode==0
print("QEMU_WATCHDOG_DEADLINE_PARENT_DEATH_LOCK_PASS")
