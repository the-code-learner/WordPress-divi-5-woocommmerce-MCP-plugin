// Proof of concept, NOT a replacement for mmap() or Chromium pointer semantics.
// A 64-KiB file-backed window maps explicitly translated offsets into a large
// sparse logical arena. RLIMIT_AS still applies to every actual mapped window.
// Offline Linux-only test; no user content, network, or deployed browser.
#define _GNU_SOURCE
#define _FILE_OFFSET_BITS 64
#include <errno.h>
#include <fcntl.h>
#include <inttypes.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/mman.h>
#include <sys/resource.h>
#include <sys/stat.h>
#include <sys/types.h>
#include <unistd.h>

#define GIB UINT64_C(1073741824)
#define MIB UINT64_C(1048576)
#define WINDOW (64U * 1024U)

static uint64_t vm_kib(void) {
    FILE *f = fopen("/proc/self/status", "r");
    if (!f) return 0;
    char line[256];
    uint64_t result = 0;
    while (fgets(line, sizeof(line), f)) {
        if (sscanf(line, "VmSize: %" SCNu64 " kB", &result) == 1) break;
    }
    fclose(f);
    return result;
}

static uint64_t largest_vm_kib;
static unsigned char *fixed_window;

static int access_window(int fd, uint64_t logical, unsigned char byte, int write_mode) {
    // All exposed addresses are logical offsets, not native C pointers.
    off_t base = (off_t)(logical & ~((uint64_t)WINDOW - 1));
    size_t index = (size_t)(logical - (uint64_t)base);
    int flags = write_mode ? (PROT_READ | PROT_WRITE) : PROT_READ;
    // This replaces only our previously reserved window: it never overwrites other VMAs.
    // The returned native pointer remains identical while the logical file offset changes.
    unsigned char *p = mmap(fixed_window, WINDOW, flags,
                            MAP_SHARED | MAP_FIXED, fd, base);
    if (p == MAP_FAILED || p != fixed_window) return -1;
    uint64_t vm = vm_kib();
    if (vm > largest_vm_kib) largest_vm_kib = vm;
    if (write_mode) {
        p[index] = byte;
        if (msync(p, WINDOW, MS_SYNC) != 0) return -1;
    } else if (p[index] != byte) {
        return -1;
    }
    return 0;
}

int main(int argc, char **argv) {
    if (argc != 2 || (strcmp(argv[1], "1") && strcmp(argv[1], "8") &&
                      strcmp(argv[1], "32"))) {
        fprintf(stderr, "usage: %s 1|8|32 (logical GiB)\n", argv[0]);
        return 64;
    }
    uint64_t gib = (uint64_t)strtoul(argv[1], NULL, 10);
    uint64_t logical_bytes = gib * GIB;
    struct rlimit lim;
    if (getrlimit(RLIMIT_AS, &lim) != 0 || lim.rlim_cur == RLIM_INFINITY ||
        (uint64_t)lim.rlim_cur >= logical_bytes) {
        fprintf(stderr, "finite RLIMIT_AS smaller than the arena is required\n");
        return 65;
    }

    // Ordinary mmap fails even with NORESERVE: the address range itself counts.
    errno = 0;
    void *direct = mmap(NULL, (size_t)logical_bytes, PROT_NONE,
                        MAP_PRIVATE | MAP_ANONYMOUS | MAP_NORESERVE, -1, 0);
    int direct_errno = errno;
    if (direct != MAP_FAILED) {
        munmap(direct, (size_t)logical_bytes);
        fprintf(stderr, "unexpected direct mmap success\n");
        return 66;
    }
    if (direct_errno != ENOMEM) {
        fprintf(stderr, "unexpected direct mmap errno %d\n", direct_errno);
        return 66;
    }

    // Sparse backing: logical file length is huge, allocated disk blocks are not.
    // Avoid exposing names, untrusted input paths, and lingering large files.
    char file[] = "/tmp/divi-mmap-window-XXXXXX";
    int fd = mkstemp(file);
    if (fd < 0) { perror("mkstemp"); return 67; }
    if (unlink(file) != 0) { perror("unlink"); close(fd); return 67; }
    if (ftruncate(fd, (off_t)logical_bytes) != 0) {
        perror("ftruncate sparse backing"); close(fd); return 67;
    }
    // Reserve ONE small VMA and repeatedly remap it to different file offsets.
    fixed_window = mmap(NULL, WINDOW, PROT_NONE,
                        MAP_PRIVATE | MAP_ANONYMOUS, -1, 0);
    if (fixed_window == MAP_FAILED) {
        perror("reserve fixed window"); close(fd); return 67;
    }
    const uint64_t offsets[] = {17, GIB / 2 + 19, 3 * GIB / 4 + 29,
                                logical_bytes / 2 + 37, logical_bytes - WINDOW + 47};
    for (unsigned i = 0; i < sizeof(offsets) / sizeof(offsets[0]); ++i) {
        if (access_window(fd, offsets[i], (unsigned char)(91 + i), 1) != 0) {
            perror("window_write"); close(fd); return 68;
        }
    }
    // Mapping the same virtual address to older file offsets proves persistence.
    for (unsigned i = 0; i < sizeof(offsets) / sizeof(offsets[0]); ++i) {
        if (access_window(fd, offsets[i], (unsigned char)(91 + i), 0) != 0) {
            fprintf(stderr, "window_read failed at offset %" PRIu64 "\n", offsets[i]);
            close(fd); return 69;
        }
    }
    struct stat st;
    if (fstat(fd, &st) != 0) { perror("fstat"); close(fd); return 70; }
    printf("logical_gib=%" PRIu64 ",rlimit_as_mib=%" PRIu64 ",direct_mmap=ENOMEM,"
           "windowed_paged_io=passed,fixed_address_reused=passed,window_kib=%u,checkpoints=%zu,"
           "peak_vm_kib=%" PRIu64 ",disk_blocks_kib=%" PRIu64 "\n",
           gib, (uint64_t)lim.rlim_cur / MIB, WINDOW / 1024,
           sizeof(offsets) / sizeof(offsets[0]), largest_vm_kib,
           (uint64_t)st.st_blocks / 2);
    if (munmap(fixed_window, WINDOW) != 0) { perror("munmap"); close(fd); return 71; }
    close(fd);
    return 0;
}
