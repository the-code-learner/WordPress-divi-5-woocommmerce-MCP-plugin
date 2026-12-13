/*
 * Fixed, offline shared-host capability probe for bundled QEMU.
 * No arguments, filesystem writes, external sockets, credentials or URLs.
 * Each result is one of a small number of public status tokens.
 */
#define _GNU_SOURCE
#include <errno.h>
#include <linux/membarrier.h>
#include <linux/memfd.h>
#include <sys/syscall.h>
#include <pthread.h>
#include <stdio.h>
#include <sys/epoll.h>
#include <sys/eventfd.h>
#include <sys/mman.h>
#include <sys/prctl.h>
#include <sys/resource.h>
#include <sys/timerfd.h>
#include <time.h>
#include <unistd.h>

static const char *status(int code) {
    if (code == 0) return "ok";
    if (code == EAGAIN) return "eagain";
    if (code == EPERM || code == EACCES) return "eperm";
    if (code == ENOMEM) return "enomem";
    if (code == ENOSYS) return "enosys";
    if (code == EMFILE || code == ENFILE) return "fd_limit";
    return "other";
}

static void *noop_thread(void *value) {
    (void)value;
    return NULL;
}

int main(int argc, char **argv) {
    (void)argv;
    if (argc != 1) return 64;

    pthread_t tid;
    int err = pthread_create(&tid, NULL, noop_thread, NULL);
    if (err == 0) {
        err = pthread_join(tid, NULL);
    }
    printf("pthread=%s\n", status(err));

    int fd = eventfd(0, EFD_CLOEXEC | EFD_NONBLOCK);
    err = fd < 0 ? errno : 0;
    if (fd >= 0) close(fd);
    printf("eventfd=%s\n", status(err));

    fd = epoll_create1(EPOLL_CLOEXEC);
    err = fd < 0 ? errno : 0;
    if (fd >= 0) close(fd);
    printf("epoll=%s\n", status(err));

    fd = timerfd_create(CLOCK_MONOTONIC, TFD_CLOEXEC | TFD_NONBLOCK);
    err = fd < 0 ? errno : 0;
    if (fd >= 0) close(fd);
    printf("timerfd=%s\n", status(err));

    void *p = mmap(NULL, 16u * 1024u * 1024u,
                   PROT_READ | PROT_WRITE,
                   MAP_PRIVATE | MAP_ANONYMOUS, -1, 0);
    err = p == MAP_FAILED ? errno : 0;
    if (p != MAP_FAILED) munmap(p, 16u * 1024u * 1024u);
    printf("mmap16m=%s\n", status(err));

    /*
     * TCG emits native code into executable memory. A writable anonymous
     * mmap succeeding does not establish that this host permits the small
     * RX / RWX protection transitions required by some QEMU versions.
     *
     * Probe just one 4-KiB mapping at a time: never write machine code,
     * never jump to it, and unmap immediately. No W+X page is left resident.
     * These calls change only this process's private memory protections.
     */
    const size_t page = 4096u;
    void *rx = mmap(NULL, page, PROT_READ | PROT_EXEC,
                    MAP_PRIVATE | MAP_ANONYMOUS, -1, 0);
    err = rx == MAP_FAILED ? errno : 0;
    if (rx != MAP_FAILED) munmap(rx, page);
    printf("mmap_rx4k=%s\n", status(err));

    void *jit = mmap(NULL, page, PROT_READ | PROT_WRITE,
                     MAP_PRIVATE | MAP_ANONYMOUS, -1, 0);
    err = jit == MAP_FAILED ? errno : 0;
    if (jit != MAP_FAILED) {
        err = mprotect(jit, page, PROT_READ | PROT_EXEC) == 0 ? 0 : errno;
    }
    printf("mprotect_rx4k=%s\n", status(err));
    if (jit != MAP_FAILED) {
        /* Return to writable protection before testing the RWX transition. */
        int rw_err = mprotect(jit, page, PROT_READ | PROT_WRITE);
        err = rw_err == 0
            ? (mprotect(jit, page, PROT_READ | PROT_WRITE | PROT_EXEC) == 0
                ? 0 : errno)
            : errno;
        printf("mprotect_rwx4k=%s\n", status(err));
        munmap(jit, page);
    } else {
        printf("mprotect_rwx4k=%s\n", status(err));
    }

    /*
     * QEMU 6.2 split-W^X TCG uses memfd + an RX shared view.
     * Create only a private 4-KiB anonymous memfd with a fixed name;
     * truncate to one page and map RX without writing or executing code.
     * Closing the fd and unmapping leave no filesystem object behind.
     */
    int jit_fd = -1;
#ifdef SYS_memfd_create
    jit_fd = (int)syscall(SYS_memfd_create, "qemu-jit-probe", MFD_CLOEXEC);
    err = jit_fd < 0 ? errno : 0;
#else
    err = ENOSYS;
#endif
    if (jit_fd >= 0) {
        if (ftruncate(jit_fd, (off_t)page) != 0) {
            err = errno;
        } else {
            void *memrx = mmap(NULL, page, PROT_READ | PROT_EXEC,
                               MAP_SHARED, jit_fd, 0);
            err = memrx == MAP_FAILED ? errno : 0;
            if (memrx != MAP_FAILED) munmap(memrx, page);
        }
        close(jit_fd);
    }
    printf("memfd_rx4k=%s\n", status(err));

    /*
     * Membarrier was implicated in a QEMU pre-monitor RCU failure upstream.
     * QUERY is read-only: do not invoke host-wide barrier commands on shared
     * hosting. Expose only fixed statuses, never the raw bitmask or errno.
     */
    long barrier_commands = syscall(SYS_membarrier, MEMBARRIER_CMD_QUERY, 0);
    err = barrier_commands < 0 ? errno : 0;
    printf("membarrier=%s\n", status(err));
    printf("membarrier_global=%s\n",
           barrier_commands >= 0 && (barrier_commands & MEMBARRIER_CMD_GLOBAL)
           ? "supported" : "not_supported");
    printf("membarrier_private=%s\n",
           barrier_commands >= 0 &&
           (barrier_commands & MEMBARRIER_CMD_PRIVATE_EXPEDITED)
           ? "supported" : "not_supported");

    int sc = prctl(PR_GET_SECCOMP, 0, 0, 0, 0);
    const char *seccomp = sc == 0 ? "disabled" :
                          sc == 1 ? "strict" :
                          sc == 2 ? "filtered" : "unknown";
    printf("seccomp=%s\n", seccomp);

    struct rlimit nproc;
    const char *bucket = "unknown";
    if (getrlimit(RLIMIT_NPROC, &nproc) == 0) {
        if (nproc.rlim_cur == RLIM_INFINITY) bucket = "unlimited";
        else if (nproc.rlim_cur < 32) bucket = "under32";
        else if (nproc.rlim_cur < 128) bucket = "32to127";
        else if (nproc.rlim_cur < 1024) bucket = "128to1023";
        else bucket = "1024plus";
    }
    printf("nproc=%s\n", bucket);
    return 0;
}
