// Diagnostic ptrace controller, x86_64 Linux only, disposable CI process.
// It builds NO Chromium and does not change or inject into the browser binary.
// Stops on the FIRST kernel SIGSEGV / SIGTRAP, before Chromium's signal handlers.
// Raw ASLR addresses exist only in ephemeral local stderr, never CI artifacts.
#define _GNU_SOURCE
#include <errno.h>
#include <inttypes.h>
#include <signal.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/ptrace.h>
#include <sys/resource.h>
#include <sys/types.h>
#include <sys/user.h>
#include <sys/wait.h>
#include <unistd.h>

static void abandon(pid_t pid, const char *why) {
  fprintf(stderr, "ptrace_status=failed reason=%s\n", why);
  if (pid > 0) kill(pid, SIGKILL);
}

static uintptr_t executable_base(pid_t pid) {
  char file[80];
  snprintf(file, sizeof(file), "/proc/%ld/maps", (long)pid);
  FILE *fp = fopen(file, "r");
  if (!fp) return 0;
  char line[1024];
  uintptr_t result = 0;
  while (fgets(line, sizeof(line), fp)) {
    unsigned long start = 0, end = 0, offset = 0, inode = 0;
    unsigned maj = 0, min = 0;
    char perms[8] = {0}, path[512] = {0};
    int fields = sscanf(line, "%lx-%lx %7s %lx %x:%x %lu %511s",
                        &start, &end, perms, &offset, &maj, &min, &inode, path);
    if (fields == 8 && offset == 0 &&
        (strstr(path, "chrome-headless-shell") || strstr(path, "/headless-shell"))) {
      result = (uintptr_t)start;
      break;
    }
  }
  fclose(fp);
  return result;
}

static int report_fault(pid_t pid, int sig) {
  struct user_regs_struct reg;
  siginfo_t info;
  memset(&reg, 0, sizeof(reg));
  memset(&info, 0, sizeof(info));
  if (ptrace(PTRACE_GETREGS, pid, 0, &reg) == -1) return -1;
  if (ptrace(PTRACE_GETSIGINFO, pid, 0, &info) == -1) return -1;
  uintptr_t base = executable_base(pid);
  uintptr_t rip = (uintptr_t)reg.rip;
  uintptr_t module_offset = base && rip >= base ? rip - base : 0;
  fprintf(stderr,
    "ptrace_fault signal=%s code=%d addr=0x%" PRIxPTR
    " rip=0x%" PRIxPTR " module_offset=0x%" PRIxPTR
    " rax=0x%" PRIx64 " rbx=0x%" PRIx64 " rcx=0x%" PRIx64
    " rdx=0x%" PRIx64 " rdi=0x%" PRIx64 " rsi=0x%" PRIx64 "\n",
    sig == SIGSEGV ? "SIGSEGV" : sig == SIGTRAP ? "SIGTRAP" : "OTHER",
    info.si_code, (uintptr_t)info.si_addr, rip, module_offset,
    (uint64_t)reg.rax, (uint64_t)reg.rbx, (uint64_t)reg.rcx,
    (uint64_t)reg.rdx, (uint64_t)reg.rdi, (uint64_t)reg.rsi);
  return 0;
}

int main(int argc, char **argv) {
#if !defined(__x86_64__) || !defined(__linux__)
  fprintf(stderr, "ptrace_status=unsupported_architecture\n");
  return 64;
#endif
  if (argc != 4) {
    fprintf(stderr, "ptrace_status=invalid_args\n");
    return 64;
  }
  // Hard-coded experimental ceiling list, no arbitrary high-privilege shell.
  if (strcmp(argv[3], "2048") && strcmp(argv[3], "4096"))
    return 64;
  const uint64_t mib = (uint64_t)strtoul(argv[3], NULL, 10);
  pid_t pid = fork();
  if (pid < 0) { perror("fork"); return 65; }
  if (pid == 0) {
    if (ptrace(PTRACE_TRACEME, 0, 0, 0) == -1) _exit(125);
    raise(SIGSTOP);
    struct rlimit max_address = {mib * 1048576ULL, mib * 1048576ULL};
    struct rlimit no_cores = {0, 0};
    if (setrlimit(RLIMIT_AS, &max_address) != 0 ||
        setrlimit(RLIMIT_CORE, &no_cores) != 0) _exit(126);
    if (setenv("LD_PRELOAD", argv[2], 1) != 0 ||
        setenv("DIVI_LOVA_WINDOW_MODE", "window", 1) != 0) _exit(126);
    execl(argv[1], argv[1], "--version", (char *)NULL);
    _exit(127);
  }
  alarm(22);
  int st = 0, captured = 0;
  if (waitpid(pid, &st, 0) != pid || !WIFSTOPPED(st)) {
    abandon(pid, "missing_initial_stop");
    return 65;
  }
  if (ptrace(PTRACE_SETOPTIONS, pid, 0,
             (void *)(uintptr_t)(PTRACE_O_TRACEEXEC | PTRACE_O_EXITKILL)) == -1) {
    abandon(pid, "cannot_set_options");
    return 65;
  }
  if (ptrace(PTRACE_CONT, pid, 0, 0) == -1) {
    abandon(pid, "cannot_continue");
    return 65;
  }
  for (int step = 0; step < 300; ++step) {
    pid_t got = waitpid(pid, &st, 0);
    if (got != pid) break;
    if (WIFEXITED(st) || WIFSIGNALED(st)) break;
    if (!WIFSTOPPED(st)) break;
    int sig = WSTOPSIG(st);
    unsigned event = ((unsigned)st >> 16);
    if (sig == SIGTRAP && event == PTRACE_EVENT_EXEC) {
      // Exec ptrace event is NOT a real Chromium int3.
      if (ptrace(PTRACE_CONT, pid, 0, 0) == -1) break;
      continue;
    }
    if (sig == SIGSEGV || sig == SIGTRAP) {
      if (report_fault(pid, sig) == 0) captured = 1;
      kill(pid, SIGKILL);  // never create a core or continue past invalid pointers
      waitpid(pid, &st, 0);
      return captured ? 0 : 66;
    }
    // Deliver unrelated genuine signals normally (e.g. SIGCHLD).
    if (ptrace(PTRACE_CONT, pid, 0, (void *)(uintptr_t)sig) == -1) break;
  }
  abandon(pid, "terminated_without_captured_fault");
  waitpid(pid, &st, 0);
  return 67;
}
