#!/usr/bin/env bash
# Free GitHub-hosted Ubuntu runner capacity inspection for a public repository.
# Runs only in the throwaway CI VM. Safe: no user paths, no deployment.
set -Eeuo pipefail

report() {
  local phase="$1" avail total used ram cpu
  avail="$(df -Pk / | awk 'END {print $4}')"
  total="$(df -Pk / | awk 'END {print $2}')"
  used="$(df -Pk / | awk 'END {print $3}')"
  ram="$(awk '/MemTotal:/ {printf "%d", $2/1024}' /proc/meminfo)"
  cpu="$(nproc)"
  printf '%s: total_gib=%s free_gib=%s used_gib=%s ram_mib=%s logical_cpus=%s\n' \
    "$phase" "$((total / 1048576))" "$((avail / 1048576))" \
    "$((used / 1048576))" "$ram" "$cpu" | tee -a "$GITHUB_STEP_SUMMARY"
}
report before
# Only directories of preinstalled, unrelated toolchains; CI VM is ephemeral.
# Never delete source, compiler, Python, Chromium libs, kernel or system packages.
for path in \
  /usr/share/dotnet \
  /usr/local/lib/android \
  /usr/local/share/powershell \
  /usr/share/swift \
  /usr/local/.ghcup \
  /opt/ghc \
  /opt/hostedtoolcache/CodeQL \
  /usr/local/julia \
  /usr/local/julia-1.10.0 \
  /opt/az \
  /usr/share/gradle \
  /opt/pipx
do
  if test -d "$path" && test ! -L "$path"; then
    sudo rm -rf -- "$path"
  fi
done
report after
# Only report size of root, not secret environment values.
test "$(df -Pk / | awk 'END {print $4}')" -ge 8388608
printf 'free_runner_capacity_test=passed\n' >> "$GITHUB_STEP_SUMMARY"
