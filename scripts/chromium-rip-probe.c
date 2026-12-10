/*
 * Diagnostic-only tracing of OUR OWN Chromium --version subprocess.
 * Fixed binary derived from this trusted helper's dladdr object path.
 * No PID, URL, command, argument, sandbox switch or filesystem path accepted.
 * Output: fixed enum or bundled image and file-relative offset, never host
 * paths, raw register values, credentials, ASLR base addresses or stack dumps.
 */
#define _GNU_SOURCE
#include <dlfcn.h>
#include <errno.h>
#include <fcntl.h>
#include <limits.h>
#include <signal.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/ptrace.h>
#include <sys/types.h>
#include <sys/user.h>
#include <sys/wait.h>
#include <time.h>
#include <unistd.h>

#if !defined(__linux__) || !defined(__x86_64__)
#error "RIP diagnostics are available only on Linux x86_64"
#endif

int main(int argc, char **argv);

static double seconds_now(void) {
    struct timespec ts;
    return clock_gettime(CLOCK_MONOTONIC, &ts) == 0
        ? (double)ts.tv_sec + (double)ts.tv_nsec / 1000000000.0 : -1;
}

static int fixed_paths(char *browser, size_t browser_size, char *libdir, size_t dir_size) {
    Dl_info info;
    char path[PATH_MAX];
    char *slash;
    /* /proc/self/exe points to ld-linux, not the helper, under direct loader
     * invocation. dladdr(main) finds the ELF object in either launch mode. */
    if (!dladdr((void *)&main, &info) || !info.dli_fname ||
        !realpath(info.dli_fname, path)) {
        return 0;
    }
    slash = strrchr(path, '/');
    if (!slash || strcmp(slash + 1, "mcp-chromium-rip-probe")) {
        return 0;
    }
    *slash = '\0';
    return snprintf(libdir, dir_size, "%s", path) > 0 &&
        strlen(path) < dir_size &&
        snprintf(browser, browser_size, "%s/../chrome-headless-shell", path) > 0 &&
        strlen(path) + sizeof("/../chrome-headless-shell") < browser_size;
}

static int safe_name(const char *s) {
    size_t i, n = strlen(s);
    if (!n || n > 95) {
        return 0;
    }
    for (i = 0; i < n; ++i) {
        char c = s[i];
        if (!((c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') ||
              (c >= '0' && c <= '9') || c == '.' || c == '_' ||
              c == '-' || c == '+' || c == '~')) {
            return 0;
        }
    }
    return 1;
}

static void find_image(pid_t child, unsigned long long ip, const char *libdir,
                       char *name, size_t name_size, char *offset, size_t off_size) {
    char proc[80], line[8192];
    snprintf(proc, sizeof(proc), "/proc/%ld/maps", (long)child);
    FILE *f = fopen(proc, "r");
    if (!f) {
        return;
    }
    while (fgets(line, sizeof(line), f)) {
        unsigned long long start = 0, end = 0, fileoff = 0;
        char perms[5] = {0}, mapped[PATH_MAX] = {0};
        int fields = sscanf(line, "%llx-%llx %4s %llx %*s %*s %4095[^\n]",
                            &start, &end, perms, &fileoff, mapped);
        if (fields < 4 || !(start <= ip && ip < end)) {
            continue;
        }
        if (fields == 5) {
            const char *base = strrchr(mapped, '/');
            size_t len = strlen(libdir);
            int bundled = !strncmp(mapped, libdir, len) && mapped[len] == '/';
            int chrome = 0;
            base = base ? base + 1 : mapped;
            if (!strcmp(base, "chrome-headless-shell")) {
                char expected[PATH_MAX], resolved[PATH_MAX];
                if (snprintf(expected, sizeof(expected), "%s/../chrome-headless-shell", libdir) > 0 &&
                    realpath(expected, resolved) && !strcmp(mapped, resolved)) {
                    chrome = 1;
                }
            }
            if ((bundled || chrome) && safe_name(base) && strlen(base) < name_size) {
                snprintf(name, name_size, "%s", base);
                snprintf(offset, off_size, "%llx", ip - start + fileoff);
            }
        }
        break;
    }
    fclose(f);
}

int main(int argc, char **argv) {
    char browser[PATH_MAX], libdir[PATH_MAX];
    pid_t child;
    int live = 1, initial_exec_stop = 0;
    double start;
    (void)argv;
    if (argc != 1 || !fixed_paths(browser, sizeof(browser), libdir, sizeof(libdir))) {
        return 64;
    }
    child = fork();
    if (child < 0) {
        puts("MCPTRAP1 fork_failed");
        return 0;
    }
    if (!child) {
        if (ptrace(PTRACE_TRACEME, 0, NULL, NULL)) {
            _exit(70);
        }
        int null_fd = open("/dev/null", O_RDWR);
        if (null_fd >= 0) {
            (void)dup2(null_fd, STDOUT_FILENO);
            (void)dup2(null_fd, STDERR_FILENO);
            if (null_fd > STDERR_FILENO) {
                close(null_fd);
            }
        }
        char *const arguments[] = { browser, "--version", NULL };
        execv(browser, arguments);
        _exit(71);
    }
    start = seconds_now();
    while (1) {
        int status = 0, sig;
        pid_t caught = waitpid(child, &status, WNOHANG);
        if (caught < 0) {
            puts("MCPTRAP1 wait_failed");
            break;
        }
        if (!caught) {
            if (start < 0 || seconds_now() - start > 5.0) {
                puts("MCPTRAP1 timed_out");
                break;
            }
            const struct timespec delay = { 0, 10000000 };
            nanosleep(&delay, NULL);
            continue;
        }
        if (WIFEXITED(status)) {
            int code = WEXITSTATUS(status);
            puts(!initial_exec_stop && code == 70 ? "MCPTRAP1 ptrace_denied" :
                 !initial_exec_stop && code == 71 ? "MCPTRAP1 exec_failed" :
                 "MCPTRAP1 child_exited");
            live = 0;
            break;
        }
        if (WIFSIGNALED(status)) {
            puts("MCPTRAP1 child_signaled");
            live = 0;
            break;
        }
        if (!WIFSTOPPED(status)) {
            continue;
        }
        sig = WSTOPSIG(status);
        if (!initial_exec_stop && sig == SIGTRAP) {
            initial_exec_stop = 1;
            if (ptrace(PTRACE_SETOPTIONS, child, NULL, (void *)(uintptr_t)PTRACE_O_EXITKILL) ||
                ptrace(PTRACE_CONT, child, NULL, NULL)) {
                puts("MCPTRAP1 ptrace_denied");
                break;
            }
            continue;
        }
        if (initial_exec_stop && sig == SIGTRAP) {
            struct user_regs_struct regs;
            siginfo_t info;
            char module[100] = "unknown", offset[32] = "unknown";
            unsigned long long ip;
            int code = 0, adjusted = 0;
            if (ptrace(PTRACE_GETREGS, child, NULL, &regs)) {
                puts("MCPTRAP1 registers_unavailable");
                break;
            }
            if (!ptrace(PTRACE_GETSIGINFO, child, NULL, &info)) {
                code = info.si_code;
            }
            ip = (unsigned long long)regs.rip;
            /* On x86 INT3, RIP refers to the address after byte 0xCC. */
            if (ip > 0) {
                long instruction;
                errno = 0;
                instruction = ptrace(PTRACE_PEEKTEXT, child,
                                     (void *)(uintptr_t)(ip - 1), NULL);
                if (!(instruction == -1 && errno) &&
                    ((unsigned long)instruction & 0xffu) == 0xccu) {
                    --ip;
                    adjusted = 1;
                }
            }
            find_image(child, ip, libdir, module, sizeof(module), offset, sizeof(offset));
            printf("MCPTRAP1 trap %s %s %d %d\n", module, offset, code, adjusted);
            break;
        }
        if (ptrace(PTRACE_CONT, child, NULL, (void *)(uintptr_t)sig)) {
            puts("MCPTRAP1 continue_failed");
            break;
        }
    }
    if (live) {
        kill(child, SIGKILL);
        waitpid(child, NULL, 0);
    }
    return 0;
}
