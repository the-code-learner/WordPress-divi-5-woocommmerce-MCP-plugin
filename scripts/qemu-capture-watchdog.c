/* Fixed release-owned QEMU supervisor. No shell, network or remote commands.
 * Keeps inherited job lock until its own direct child exits. Parent death
 * kills supervisor and QEMU (including the fork/exec race). */
#define _GNU_SOURCE
#include <errno.h>
#include <limits.h>
#include <signal.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <sys/prctl.h>
#include <sys/types.h>
#include <sys/wait.h>
#include <time.h>
#include <unistd.h>

#ifndef MCP_WATCHDOG_SECONDS
#define MCP_WATCHDOG_SECONDS 145
#endif

static volatile sig_atomic_t stop_requested = 0;
static void stop_handler(int sig) { (void)sig; stop_requested=1; }

static int bind_parent(pid_t expected) {
    return expected > 1 && prctl(PR_SET_PDEATHSIG, SIGKILL) == 0
        && getppid() == expected;
}

int main(int argc, char **argv) {
    char *end = NULL;
    if (argc < 3) return 125;
    errno = 0;
    long p = strtol(argv[1], &end, 10);
    if (errno || !end || *end || p <= 1 || p > INT_MAX || !bind_parent((pid_t)p))
        return 125;
    struct sigaction action = {0};
    action.sa_handler=stop_handler;
    sigemptyset(&action.sa_mask);
    if(sigaction(SIGTERM,&action,NULL)) return 125;
    const pid_t parent = getpid();
    struct timespec start, now;
    if (clock_gettime(CLOCK_MONOTONIC, &start)) return 125;
    pid_t child = fork();
    if (child < 0) return 125;
    if (child == 0) {
        if (!bind_parent(parent)) _exit(125);
        execv(argv[2], &argv[2]);
        _exit(126);
    }
    for (;;) {
        int status = 0;
        pid_t got = waitpid(child, &status, WNOHANG);
        if (got == child) {
            if (WIFEXITED(status)) return WEXITSTATUS(status);
            if (WIFSIGNALED(status)) return 128 + WTERMSIG(status);
            return 125;
        }
        if (got < 0 && errno != EINTR) return 125;
        if (stop_requested) {
            if (kill(child,SIGKILL) && errno!=ESRCH) return 125;
            pid_t reaped;
            do { reaped=waitpid(child,&status,0); } while(reaped<0 && errno==EINTR);
            return reaped==child ? 123 : 125;
        }
        if (clock_gettime(CLOCK_MONOTONIC, &now) ||
            now.tv_sec - start.tv_sec >= MCP_WATCHDOG_SECONDS) {
            /* Only our own unreaped child; never a caller-selected PID. */
            if (kill(child, SIGKILL) && errno != ESRCH) return 125;
            while (waitpid(child, &status, 0) < 0 && errno == EINTR) {}
            return 124;
        }
        const struct timespec interval = {0, 50000000};
        nanosleep(&interval, NULL);
    }
}
